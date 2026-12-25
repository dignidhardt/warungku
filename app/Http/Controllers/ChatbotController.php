<?php

namespace App\Http\Controllers;

use App\Http\Controllers\LaporanController;
use App\Models\ChatbotPesan;
use App\Models\ChatbotSesi;
use App\Models\Warung;
use App\Services\ChatbotException;
use App\Services\ChatbotService;
use App\Services\LaporanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatbotController extends Controller
{
    public function __construct(private readonly ChatbotService $service) {}

    public function index(): View|RedirectResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return redirect()->route('warungku.index')
                ->with('error', 'Pilih warung dulu untuk memakai Chatbot.');
        }

        return view('chatbot.index');
    }

    public function sesiIndex(): JsonResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna.'], 403);
        }

        $daftar = ChatbotSesi::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', (int) $penggunaId)
            ->whereNull('disembunyikan_pada')
            ->orderByDesc('diperbarui_pada')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (ChatbotSesi $sesi) => [
                'id' => (int) $sesi->id,
                'judul' => (string) $sesi->judul,
                'waktu' => optional($sesi->diperbarui_pada ?? $sesi->dibuat_pada)->format('d-m-Y H:i'),
            ])
            ->values();

        return response()->json(['ok' => true, 'sesi' => $daftar]);
    }

    public function sesiPesan(int $id): JsonResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna.'], 403);
        }

        $sesi = $this->sesiUntuk([
            'warung_id' => $warung->getKey(),
            'pengguna_id' => (int) $penggunaId,
            'id' => $id,
        ]);

        if ($sesi === null) {
            return response()->json(['ok' => false, 'galat' => 'Sesi tidak ditemukan.'], 404);
        }

        $pesans = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', (int) $penggunaId)
            ->where('sesi_id', $id)
            ->whereNull('disembunyikan_pada')
            ->orderBy('dibuat_pada')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatbotPesan $pesan) => $this->bentukPesan($pesan))
            ->values();

        return response()->json([
            'ok' => true,
            'sesi' => $this->bentukSesi($sesi),
            'pesans' => $pesans,
        ]);
    }

    public function sesiBaru(): JsonResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna.'], 403);
        }

        $warungId = $warung->getKey();
        $penggunaId = (int) $penggunaId;

        $kosong = ChatbotSesi::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('pengguna_id', $penggunaId)
            ->whereNull('disembunyikan_pada')
            ->whereDoesntHave('pesans', fn ($q) => $q->withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('pengguna_id', $penggunaId)
                ->whereNull('disembunyikan_pada'))
            ->orderByDesc('diperbarui_pada')
            ->orderByDesc('id')
            ->first();

        $sesi = $kosong ?? ChatbotSesi::create([
            'warung_id' => $warungId,
            'pengguna_id' => $penggunaId,
            'judul' => '',
            'dibuat_pada' => now(),
            'diperbarui_pada' => now(),
        ]);

        return response()->json(['ok' => true, 'sesi' => $this->bentukSesi($sesi)]);
    }

    public function kirim(Request $request): RedirectResponse|JsonResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
            }

            return redirect()->route('warungku.index')
                ->with('error', 'Pilih warung dulu untuk memakai Chatbot.');
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna. Minta admin memperbaikinya dulu.'], 403);
            }

            return redirect()->route('chatbot.index')
                ->with('error', 'Akun Anda tidak terikat pengguna. Minta admin memperbaikinya dulu.');
        }

        $validasi = $request->validate([
            'sesi_id' => ['nullable', 'integer'],
            'model' => ['nullable', 'string'],
        ]);

        $model = isset($validasi['model']) ? (string) $validasi['model'] : null;
        if ($model !== null && $model !== '' && ! array_key_exists($model, config('chatbot.model_pilihan', []))) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Model tidak dikenali.'], 422);
            }

            return redirect()->route('chatbot.index')->withErrors(['model' => 'Model tidak dikenali.']);
        }

        $sesiId = isset($validasi['sesi_id']) ? (int) $validasi['sesi_id'] : null;
        if ($sesiId !== null) {
            $ada = $this->sesiUntuk([
                'warung_id' => $warung->getKey(),
                'pengguna_id' => (int) $penggunaId,
                'id' => $sesiId,
            ]);

            if ($ada === null) {
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'galat' => 'Sesi tidak ditemukan.'], 404);
                }

                return redirect()->route('chatbot.index')->with('error', 'Sesi tidak ditemukan.');
            }
        }

        $mentah = $request->input('pesan', '');
        $pesan = is_string($mentah) ? trim($mentah) : '';

        if ($pesan === '') {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Pesan tidak boleh kosong.'], 422);
            }

            return redirect()->route('chatbot.index')
                ->withErrors(['pesan' => 'Pesan tidak boleh kosong.'])
                ->withInput();
        }

        $maks = (int) config('chatbot.pesan_max', 2000);
        if (mb_strlen($pesan) > $maks) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Pesan terlalu panjang. Maksimal '.$maks.' karakter.'], 422);
            }

            return redirect()->route('chatbot.index')
                ->withErrors(['pesan' => 'Pesan terlalu panjang. Maksimal '.$maks.' karakter.'])
                ->withInput();
        }

        try {
            $this->service->kirim($warung, (int) $penggunaId, $pesan, $sesiId, $model);
        } catch (ChatbotException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => $e->getMessage()], 503);
            }

            return redirect()->route('chatbot.index')
                ->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            $sesiAktifId = $this->service->sesiTerakhirId();
            $sesiAktif = $sesiAktifId === null ? null : $this->sesiUntuk([
                'warung_id' => $warung->getKey(),
                'pengguna_id' => (int) $penggunaId,
                'id' => $sesiAktifId,
            ]);

            $dua = ChatbotPesan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->getKey())
                ->where('pengguna_id', $penggunaId)
                ->where('sesi_id', $sesiAktifId)
                ->whereNull('disembunyikan_pada')
                ->orderByDesc('id')
                ->limit(2)
                ->get()
                ->reverse()
                ->values()
                ->map(fn (ChatbotPesan $baris) => $this->bentukPesan($baris))
                ->values();

            return response()->json([
                'ok' => true,
                'sesi_id' => $sesiAktifId,
                'sesi' => $sesiAktif === null ? null : $this->bentukSesi($sesiAktif),
                'pesans' => $dua,
            ]);
        }

        return new RedirectResponse(route('chatbot.index').'#bawah');
    }

    public function kirimStream(Request $request): StreamedResponse|JsonResponse|RedirectResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna. Minta admin memperbaikinya dulu.'], 403);
        }

        $validasi = $request->validate([
            'sesi_id' => ['nullable', 'integer'],
            'model' => ['nullable', 'string'],
        ]);

        $model = isset($validasi['model']) ? (string) $validasi['model'] : null;
        if ($model !== null && $model !== '' && ! array_key_exists($model, config('chatbot.model_pilihan', []))) {
            return response()->json(['ok' => false, 'galat' => 'Model tidak dikenali.'], 422);
        }
        $modelKey = $model !== null && $model !== '' ? $model : null;

        $sesiId = isset($validasi['sesi_id']) ? (int) $validasi['sesi_id'] : null;
        if ($sesiId !== null) {
            $ada = $this->sesiUntuk([
                'warung_id' => $warung->getKey(),
                'pengguna_id' => (int) $penggunaId,
                'id' => $sesiId,
            ]);

            if ($ada === null) {
                return response()->json(['ok' => false, 'galat' => 'Sesi tidak ditemukan.'], 404);
            }
        }

        $mentah = $request->input('pesan', '');
        $pesan = is_string($mentah) ? trim($mentah) : '';

        if ($pesan === '') {
            return response()->json(['ok' => false, 'galat' => 'Pesan tidak boleh kosong.'], 422);
        }

        $maks = (int) config('chatbot.pesan_max', 2000);
        if (mb_strlen($pesan) > $maks) {
            return response()->json(['ok' => false, 'galat' => 'Pesan terlalu panjang. Maksimal '.$maks.' karakter.'], 422);
        }

        $warungId = $warung->getKey();
        $penggunaId = (int) $penggunaId;

        return response()->stream(function () use ($warung, $warungId, $penggunaId, $pesan, $sesiId, $modelKey) {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            ignore_user_abort(true);

            try {
                $request->session()->save();
            } catch (\Throwable) {
            }

            $kirimEvent = function (array $ev): void {
                echo 'data: '.json_encode($ev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };

            try {
                $hasil = $this->service->kirimStream(
                    $warung,
                    $penggunaId,
                    $pesan,
                    $sesiId,
                    $modelKey,
                    function (string $delta) use ($kirimEvent): void {
                        $kirimEvent(['tipe' => 'delta', 'teks' => $delta]);
                    },
                    function (int $putaran) use ($kirimEvent): void {
                        $kirimEvent(['tipe' => 'putaran', 'ke' => $putaran]);
                    }
                );

                $sesi = ChatbotSesi::withoutGlobalScope('warung')
                    ->where('warung_id', $warungId)
                    ->where('pengguna_id', $penggunaId)
                    ->where('id', $hasil['sesi_id'])
                    ->first();

                $pesans = ChatbotPesan::withoutGlobalScope('warung')
                    ->where('warung_id', $warungId)
                    ->where('pengguna_id', $penggunaId)
                    ->where('sesi_id', $hasil['sesi_id'])
                    ->whereNull('disembunyikan_pada')
                    ->orderByDesc('dibuat_pada')
                    ->orderByDesc('id')
                    ->limit(2)
                    ->get()
                    ->reverse()
                    ->values()
                    ->map(fn ($p) => $this->bentukPesan($p))
                    ->all();

                $kirimEvent([
                    'tipe' => 'selesai',
                    'ok' => true,
                    'sesi_id' => (int) $hasil['sesi_id'],
                    'sesi' => $sesi ? $this->bentukSesi($sesi) : null,
                    'pesans' => $pesans,
                ]);
            } catch (ChatbotException $e) {
                $kirimEvent([
                    'tipe' => 'galat',
                    'ok' => false,
                    'galat' => $e->getMessage() !== '' ? $e->getMessage() : 'Asisten AI sedang tidak bisa menjawab. Coba lagi beberapa saat.',
                ]);
            } catch (\Throwable $e) {
                Log::error('Chatbot stream: '.get_class($e));
                $kirimEvent([
                    'tipe' => 'galat',
                    'ok' => false,
                    'galat' => 'Terjadi kesalahan saat memproses pesan.',
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function sesiHapus(int $id, Request $request): RedirectResponse|JsonResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
            }

            return redirect()->route('warungku.index')
                ->with('error', 'Pilih warung dulu untuk memakai Chatbot.');
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna.'], 403);
            }

            return redirect()->route('chatbot.index')
                ->with('error', 'Akun Anda tidak terikat pengguna.');
        }

        $ada = $this->sesiUntuk([
            'warung_id' => $warung->getKey(),
            'pengguna_id' => (int) $penggunaId,
            'id' => $id,
        ]);

        if ($ada === null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => 'Sesi tidak ditemukan.'], 404);
            }

            return redirect()->route('chatbot.index')->with('error', 'Sesi tidak ditemukan.');
        }

        DB::transaction(function () use ($warung, $penggunaId, $id) {
            ChatbotSesi::withoutGlobalScope('warung')
                ->where('id', $id)
                ->where('warung_id', $warung->getKey())
                ->where('pengguna_id', (int) $penggunaId)
                ->whereNull('disembunyikan_pada')
                ->update(['disembunyikan_pada' => now()]);

            ChatbotPesan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->getKey())
                ->where('pengguna_id', (int) $penggunaId)
                ->where('sesi_id', $id)
                ->whereNull('disembunyikan_pada')
                ->update(['disembunyikan_pada' => now()]);
        });

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('chatbot.index')
            ->with('success', 'Sesi disembunyikan dari tampilan. Arsip tetap tersimpan.');
    }

    public function unduh(Request $request): mixed
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $tipe = $request->query('tipe');
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');

        $tanggalValid = fn (mixed $nilai): bool => is_string($nilai)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) === 1
            && checkdate((int) substr($nilai, 5, 2), (int) substr($nilai, 8, 2), (int) substr($nilai, 0, 4)) === true;

        if (! in_array($tipe, ['pdf', 'excel'], true) || ! $tanggalValid($dari) || ! $tanggalValid($sampai)) {
            abort(404);
        }

        $sub = Request::create(
            route($tipe === 'excel' ? 'laporan.excel' : 'laporan.pdf'),
            'GET',
            ['dari' => $dari, 'sampai' => $sampai]
        );
        $sub->setUserResolver(fn () => $request->user());

        $lap = app(LaporanController::class);

        return $tipe === 'excel'
            ? $lap->exportExcel($sub)
            : $lap->exportPdf($sub, app(LaporanService::class));
    }

    private function sesiUntuk(array $kondisi): ?ChatbotSesi
    {
        return ChatbotSesi::withoutGlobalScope('warung')
            ->where('warung_id', $kondisi['warung_id'])
            ->where('pengguna_id', $kondisi['pengguna_id'])
            ->where('id', $kondisi['id'])
            ->whereNull('disembunyikan_pada')
            ->first();
    }

    private function bentukSesi(ChatbotSesi $sesi): array
    {
        return [
            'id' => (int) $sesi->id,
            'judul' => (string) $sesi->judul,
            'waktu' => optional($sesi->diperbarui_pada ?? $sesi->dibuat_pada)->format('d-m-Y H:i'),
        ];
    }

    private function bentukPesan(ChatbotPesan $pesan): array
    {
        return [
            'peran' => $pesan->peran,
            'isi' => $pesan->isi,
            'waktu' => optional($pesan->dibuat_pada)->format('d-m-Y H:i'),
        ];
    }
}
