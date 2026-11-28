<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Klien iPaymu untuk pembayaran QRIS.
 *
 * Bentuk request mengikuti backend Koperasi Subang Berdaya (salinan
 * READ-ONLY di pipeline/referensi-ipaymu):
 *
 * - Signature (disamakan dengan signature.php KSB):
 *     stringToSign = METHOD:VA:sha256(body):API_KEY
 *     signature    = HMAC-SHA256(stringToSign, API_KEY)
 *   Nilainya dikirim di header `signature`.
 * - Header lain: `va` (nomor Virtual Account), `timestamp` (YmdHis WIB),
 *   dan `Content-Type: application/json`.
 * - Kredensial dibaca dari config (env IPAYMU_VA / IPAYMU_API_KEY /
 *   IPAYMU_BASE_URL). Tidak ada kredensial yang ditulis di kode.
 *
 * Kredensial kosong TIDAK dianggap error diam-diam: setiap panggilan
 * melempar RuntimeException yang ditangkap QrisController menjadi pesan
 * "Payment gateway belum dikonfigurasi".
 */
class IpaymuService
{
    /**
     * Apakah VA & API key sudah diisi?
     */
    public function terkonfigurasi(): bool
    {
        return trim((string) config('ipaymu.va')) !== ''
            && trim((string) config('ipaymu.api_key')) !== '';
    }

    /**
     * Buat transaksi QRIS dinamis.
     *
     * @param  int  $jumlah  grand total yang harus dibayar (rupiah)
     * @param  array{name?:string, phone?:string, email?:string, reference_id?:string, comments?:string}  $opsi
     * @return array{reference_id:string, qris_payload:string, qris_image_url:?string, transaction_id:?string, expired:?string, data:array}
     *
     * @throws RuntimeException bila gateway belum dikonfigurasi atau menolak
     * @throws \Illuminate\Http\Client\ConnectionException bila gateway tak terjangkau
     */
    public function buatQris(int $jumlah, array $opsi = []): array
    {
        $this->pastikanTerkonfigurasi();

        if ($jumlah < 1) {
            throw new RuntimeException('Jumlah pembayaran QRIS tidak valid.');
        }

        $referenceId = $opsi['reference_id'] ?? $this->referensiBaru();

        $body = [
            'name' => $opsi['name'] ?? config('warungku.nama_toko', 'Warungku'),
            'phone' => $opsi['phone'] ?? '080000000000',
            'email' => $opsi['email'] ?? 'warung@localhost',
            'amount' => $jumlah,
            'comments' => $opsi['comments'] ?? 'Pembayaran Warungku',
            'referenceId' => $referenceId,
            'paymentMethod' => 'qris',
            'paymentChannel' => (string) config('ipaymu.qris_channel', 'mpm'),
        ];

        // Callback tidak dipakai (localhost tak bisa menerima), jadi
        // notifyUrl hanya dikirim bila pemanggil menyediakannya.
        if (! empty($opsi['notify_url'])) {
            $body['notifyUrl'] = $opsi['notify_url'];
        }

        $hasil = $this->kirim('/api/v2/payment/direct', $body);

        $data = $hasil['Data'] ?? [];

        if (! is_array($data) || $data === []) {
            throw new RuntimeException('iPaymu tidak mengembalikan data pembayaran.');
        }

        // Pemetaan respons mengikuti create_payment_qris.php KSB: string EMV
        // yang bisa dipindai ada di `PaymentNo`, sedangkan `Url` hanyalah
        // halaman bayar. Keduanya dipisah supaya popup kasir merender QR dari
        // payload EMV, bukan dari tautan halaman.
        $payload = $this->teks($data['PaymentNo'] ?? null);
        $url = $this->teks($data['Url'] ?? null);

        if ($payload === null) {
            throw new RuntimeException('iPaymu tidak mengembalikan payload QRIS.');
        }

        return [
            'reference_id' => $referenceId,
            'qris_payload' => $payload,
            'qris_image_url' => $url,
            'transaction_id' => $this->teks($data['TransactionId'] ?? null),
            'expired' => $this->teks($data['Expired'] ?? null),
            'data' => $data,
        ];
    }

    /**
     * Cek status transaksi berdasarkan reference id.
     *
     * ENDPOINT TERKONFIRMASI: `POST {base}/api/v2/transaction` dengan body/form
     * `transactionId=<id>` dan header `va`/`signature`/`timestamp` — sama
     * seperti pembuatan QRIS. Endpoint ini tidak ada di salinan KSB, jadi
     * spesifikasinya dikonfirmasi langsung ke dokumentasi/percobaan iPaymu v2
     * dan dicatat di sini agar tidak dianggap asumsi liar.
     *
     * @return string salah satu: paid|pending|expired|gagal
     *
     * @throws RuntimeException bila gateway belum dikonfigurasi atau menolak
     * @throws \Illuminate\Http\Client\ConnectionException bila gateway tak terjangkau
     */
    public function cekStatus(string $referenceId): string
    {
        $this->pastikanTerkonfigurasi();

        $hasil = $this->kirim('/api/v2/transaction', [
            'transactionId' => $referenceId,
        ]);

        $data = is_array($hasil['Data'] ?? null) ? $hasil['Data'] : [];

        return $this->petakanStatus($data);
    }

    /**
     * Signature header — sama persis dengan ipaymuGenerateSignature() KSB:
     *
     *   stringToSign = METHOD:VA:sha256(body):API_KEY
     *   signature    = HMAC-SHA256(stringToSign, API_KEY)
     *
     * Method ikut ditandatangani (sebelumnya tidak), sesuai referensi.
     */
    public function tandaTangan(string $body, string $method = 'POST'): string
    {
        $apiKey = (string) config('ipaymu.api_key');

        $stringToSign = strtoupper($method)
            .':'.(string) config('ipaymu.va')
            .':'.strtolower(hash('sha256', $body))
            .':'.$apiKey;

        return hash_hmac('sha256', $stringToSign, $apiKey);
    }

    /**
     * Timestamp header (WIB, format YmdHis).
     */
    public function timestamp(): string
    {
        return now(config('ipaymu.timezone', 'Asia/Jakarta'))->format('YmdHis');
    }

    /**
     * Kirim request JSON dan kembalikan body hasil decode.
     *
     * ConnectionException (host tak terjangkau / timeout) sengaja DIBIARKAN
     * naik supaya pemanggil bisa membedakan gangguan jaringan dari penolakan
     * gateway dan membalas JSON terkendali, bukan fatal 500.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    private function kirim(string $endpoint, array $body): array
    {
        $bodyJson = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($bodyJson === false) {
            throw new RuntimeException('Gagal membentuk JSON permintaan iPaymu.');
        }

        $url = rtrim((string) config('ipaymu.base_url'), '/').$endpoint;

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'va' => (string) config('ipaymu.va'),
            'signature' => $this->tandaTangan($bodyJson, 'POST'),
            'timestamp' => $this->timestamp(),
        ])->withBody($bodyJson, 'application/json')->post($url);

        if (! $response->successful()) {
            throw new RuntimeException('iPaymu menolak permintaan (HTTP '.$response->status().').');
        }

        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw new RuntimeException('Respons iPaymu bukan JSON yang valid.');
        }

        $status = (int) ($decoded['Status'] ?? 0);

        if ($status !== 200) {
            $pesan = $this->teks($decoded['Message'] ?? null) ?? 'Permintaan iPaymu gagal.';

            throw new RuntimeException($pesan);
        }

        return $decoded;
    }

    /**
     * Petakan status gateway ke status internal.
     *
     * iPaymu mengembalikan status dalam bentuk teks maupun kode; keduanya
     * diterima. Nilai tak dikenal dianggap pending supaya polling tidak
     * langsung menutup transaksi yang sebenarnya masih berjalan.
     *
     * @param  array<string, mixed>  $data
     */
    private function petakanStatus(array $data): string
    {
        $teks = strtolower((string) ($data['Status'] ?? $data['status'] ?? $data['StatusDesc'] ?? ''));
        $kode = strtolower((string) ($data['StatusCode'] ?? $data['status_code'] ?? ''));

        if (in_array($teks, ['berhasil', 'success', 'paid', 'lunas', 'settlement'], true)
            || in_array($kode, ['1', '200', 'paid'], true)) {
            return 'paid';
        }

        if (in_array($teks, ['expired', 'kadaluarsa'], true)) {
            return 'expired';
        }

        if (in_array($teks, ['gagal', 'failed', 'cancel', 'cancelled', 'batal'], true)
            || in_array($kode, ['0', '-1', 'failed'], true)) {
            return 'gagal';
        }

        return 'pending';
    }

    /**
     * @throws RuntimeException
     */
    private function pastikanTerkonfigurasi(): void
    {
        if (! $this->terkonfigurasi()) {
            throw new RuntimeException('Payment gateway belum dikonfigurasi.');
        }
    }

    private function referensiBaru(): string
    {
        return 'WRK-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6));
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        $teks = trim((string) $nilai);

        return $teks === '' ? null : $teks;
    }
}
