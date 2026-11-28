<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Email pemasok wajib beralamat gmail.com.
 *
 * Keputusan pengguna: komunikasi ke pemasok memakai satu kanal (Gmail),
 * jadi domain lain ditolak. Format email sendiri tetap divalidasi oleh
 * aturan `email` yang dipasang bersama rule ini; rule ini khusus memeriksa
 * domainnya dan hanya berjalan bila nilainya memang sebuah email.
 *
 * Nilai kosong dilewatkan (email opsional) — gunakan `nullable` di sisi
 * aturan validasi.
 */
class EmailGmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = trim((string) $value);

        if ($email === '') {
            return;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $fail('Format email tidak valid.');

            return;
        }

        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));

        if ($domain !== 'gmail.com') {
            $fail('Email pemasok harus memakai domain gmail.com.');
        }
    }
}
