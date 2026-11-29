<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Pastikan id yang dikirim milik warung aktif.
 *
 * `exists:` bawaan Laravel memeriksa tabel secara mentah, sehingga id milik
 * warung lain ikut lolos lalu `findOrFail` di controller bisa mengambil data
 * lintas tenant (atau menyimpan relasi yang salah). Aturan ini melakukan
 * lookup lewat model yang sudah ter-scope global `MilikWarung`, jadi baris
 * warung lain tidak ditemukan.
 *
 * Nilai kosong dilewatkan (pakai `nullable` bila kolom opsional).
 */
class MilikWarungRule implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        private readonly string $model,
        private readonly ?string $pesan = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
            $fail($this->pesan ?? 'Nilai ini tidak valid.');

            return;
        }

        $model = $this->model;

        if ($model::query()->whereKey((int) $value)->doesntExist()) {
            $fail($this->pesan ?? 'Data ini tidak ditemukan di warung aktif.');
        }
    }
}
