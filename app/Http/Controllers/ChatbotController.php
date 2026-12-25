<?php

namespace App\Http\Controllers;

use App\Models\ChatbotPesan;
use App\Models\Warung;
use App\Services\ChatbotException;
use App\Services\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

        $penggunaId = auth()->user()?->pengguna_id;

        $pesans = $penggunaId === null
            ? collect()
            : $this->riwayatPesans($warung, (int) $penggunaId);

        return view('chatbot.index', [
            'pesans' => $pesans,
            'warung' => $warung,
        ]);
    }

    public function riwayatHalaman(Request $request): View|RedirectResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return redirect()->route('warungku.index')
                ->with('error', 'Pilih warung dulu untuk memakai Chatbot.');
        }

        $penggunaId = auth()->user()?->pengguna_id;

        $pesans = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', (int) ($penggunaId ?? 0))
            ->whereNull('disembunyikan_pada')
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('chatbot.riwayat', [
            'pesans' => $pesans,
            'warung' => $warung,
        ]);
    }

    public function riwayatData(): JsonResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return response()->json(['ok' => false, 'galat' => 'Pilih warung dulu untuk memakai Chatbot.'], 403);
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return response()->json(['ok' => false, 'galat' => 'Akun Anda tidak terikat pengguna.'], 403);
        }

        $daftar = $this->riwayatPesans($warung, (int) $penggunaId)
            ->map(fn ($pesan) => $this->bentukPesan($pesan))
            ->values();

        return response()->json(['ok' => true, 'pesans' => $daftar]);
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
            $this->service->kirim($warung, (int) $penggunaId, $pesan);
        } catch (ChatbotException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'galat' => $e->getMessage()], 503);
            }

            return redirect()->route('chatbot.index')
                ->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            $dua = ChatbotPesan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->getKey())
                ->where('pengguna_id', $penggunaId)
                ->whereNull('disembunyikan_pada')
                ->orderByDesc('id')
                ->limit(2)
                ->get()
                ->reverse()
                ->values()
                ->map(fn ($pesan) => $this->bentukPesan($pesan))
                ->values();

            return response()->json(['ok' => true, 'pesans' => $dua]);
        }

        return new RedirectResponse(route('chatbot.index').'#bawah');
    }

    public function hapus(Request $request): RedirectResponse|JsonResponse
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

        ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', $penggunaId)
            ->whereNull('disembunyikan_pada')
            ->update(['disembunyikan_pada' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('chatbot.riwayat')
            ->with('success', 'Riwayat disembunyikan dari tampilan. Arsip percakapan tetap tersimpan.');
    }

    private function riwayatPesans(Warung $warung, int $penggunaId)
    {
        return ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', $penggunaId)
            ->whereNull('disembunyikan_pada')
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();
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
