<?php

namespace App\Listeners;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Catat setiap login SUKSES ke `login_logs` (S3a).
 *
 * Dipasang sebagai listener event `Login` supaya berlaku di SEMUA jalur
 * login (password di /login, login Google, login user di laman warung)
 * tanpa mengubah controller satu per satu:
 * - guard `warung`  -> satu baris role 'warung', user_id null, warung_id =
 *   id warung (login akun warung).
 * - guard `web`     -> satu baris role user (admin/kasir/gudang), warung_id
 *   diambil dari users.warung_id (warung pemilik user).
 *
 * Bila akun user belum punya `warung_id` (data lama di luar backfill, atau
 * akun yang dibuat manual), warung diambil dari sesi guard `warung` yang
 * sedang aktif — jalur /warung/user/login selalu punya sesi itu. Tanpa
 * keduanya, baris log dilewati daripada melanggar foreign key.
 *
 * Listener ditemukan otomatis oleh Laravel (app/Listeners).
 */
class CatatLogin
{
    public function handle(Login $event): void
    {
        if ($event->guard === 'warung') {
            $warungId = $event->user->getAuthIdentifier();

            if ($warungId === null) {
                return;
            }

            $this->simpan((int) $warungId, null, 'warung');

            return;
        }

        if ($event->guard !== 'web' || ! $event->user instanceof User) {
            return;
        }

        $user = $event->user;

        // Tenant user diutamakan. Bila akun belum punya warung_id (mis. user
        // baru yang dibuat admin sebelum S3b), pakai warung yang sedang aktif
        // di sesi — jalur /warung/user/login selalu punya sesi warung.
        $warungId = $user->warung_id ?: Auth::guard('warung')->id();

        // Tanpa warung sama sekali, baris log tidak bisa ditempatkan dan akan
        // melanggar foreign key. Lewati saja daripada membuat login gagal.
        if ($warungId === null) {
            return;
        }

        $this->simpan((int) $warungId, (int) $user->getAuthIdentifier(), (string) $user->role);
    }

    private function simpan(int $warungId, ?int $userId, string $role): void
    {
        try {
            $request = request();
            $userAgent = $request?->userAgent();

            LoginLog::create([
                'warung_id' => $warungId,
                'user_id' => $userId,
                'role' => $role,
                'ip' => (string) ($request?->ip() ?? '0.0.0.0'),
                'user_agent' => $userAgent !== null ? mb_substr((string) $userAgent, 0, 255) : null,
                'logged_in_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Pencatatan log adalah efek samping: kegagalan DB (blip, lock
            // timeout) TIDAK boleh menggagalkan login yang sebenarnya sah.
            Log::warning('login_logs gagal: '.$e->getMessage());
        }
    }
}
