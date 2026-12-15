<?php

namespace App\Http\Controllers;

use App\Models\ChatbotPesan;
use App\Services\ChatbotException;
use App\Services\ChatbotService;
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
            : ChatbotPesan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->getKey())
                ->where('pengguna_id', $penggunaId)
                ->orderByDesc('dibuat_pada')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->reverse()
                ->values();

        return view('chatbot.index', [
            'pesans' => $pesans,
            'warung' => $warung,
        ]);
    }

    public function kirim(Request $request): RedirectResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return redirect()->route('warungku.index')
                ->with('error', 'Pilih warung dulu untuk memakai Chatbot.');
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return redirect()->route('chatbot.index')
                ->with('error', 'Akun Anda tidak terikat pengguna. Minta admin memperbaikinya dulu.');
        }

        $mentah = $request->input('pesan', '');
        $pesan = is_string($mentah) ? trim($mentah) : '';

        if ($pesan === '') {
            return redirect()->route('chatbot.index')
                ->withErrors(['pesan' => 'Pesan tidak boleh kosong.'])
                ->withInput();
        }

        $maks = (int) config('chatbot.pesan_max', 2000);
        if (mb_strlen($pesan) > $maks) {
            return redirect()->route('chatbot.index')
                ->withErrors(['pesan' => 'Pesan terlalu panjang. Maksimal '.$maks.' karakter.'])
                ->withInput();
        }

        try {
            $this->service->kirim($warung, (int) $penggunaId, $pesan);
        } catch (ChatbotException $e) {
            return redirect()->route('chatbot.index')
                ->with('error', $e->getMessage());
        }

        return new RedirectResponse(route('chatbot.index').'#bawah');
    }

    public function hapus(): RedirectResponse
    {
        $warung = currentWarung();
        if ($warung === null) {
            return redirect()->route('warungku.index')
                ->with('error', 'Pilih warung dulu untuk memakai Chatbot.');
        }

        $penggunaId = auth()->user()?->pengguna_id;
        if ($penggunaId === null) {
            return redirect()->route('chatbot.index')
                ->with('error', 'Akun Anda tidak terikat pengguna.');
        }

        ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', $penggunaId)
            ->delete();

        return redirect()->route('chatbot.index')
            ->with('success', 'Percakapan dihapus.');
    }
}
