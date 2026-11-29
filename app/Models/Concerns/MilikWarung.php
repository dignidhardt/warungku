<?php

namespace App\Models\Concerns;

use App\Models\Warung;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scoping data per warung (multi-tenant S3b).
 *
 * Setiap model data inti memakai trait ini sehingga:
 * - Query baru OTOMATIS ter-scope ke warung aktif (`currentWarung()`),
 *   termasuk relasi (`$kategori->produk()`, `$transaksi->returs()`, ...).
 * - Saat TIDAK ada warung aktif (tinker, seeder, test lama), query hanya
 *   melihat baris tanpa warung (`warung_id IS NULL`). Ini menjaga data
 *   legacy tetap terbaca dan membuat "user tanpa warung" melihat daftar
 *   kosong di instalasi yang sudah ter-backfill.
 * - Create baru otomatis diberi `warung_id` warung aktif bila belum diisi.
 *
 * Query lintas warung oleh admin DEV (tinker/seed) tetap bisa lewat
 * `Model::withoutGlobalScope('warung')`.
 *
 * `User` menimpa `scopeWarungSaatTanpaWarung()` menjadi false: query
 * autentikasi (login password/Google) berjalan saat belum ada warung aktif,
 * jadi user tidak boleh disaring `warung_id IS NULL` di sana.
 */
trait MilikWarung
{
    protected static function bootMilikWarung(): void
    {
        static::addGlobalScope('warung', function (Builder $query) {
            $warung = currentWarung();

            if ($warung !== null) {
                $query->where('warung_id', $warung->getKey());

                return;
            }

            if (static::scopeWarungSaatTanpaWarung()) {
                $query->whereNull('warung_id');
            }
        });

        static::creating(function (Model $model) {
            if ($model->getAttribute('warung_id') !== null) {
                return;
            }

            $warung = currentWarung();

            if ($warung !== null) {
                $model->setAttribute('warung_id', $warung->getKey());
            }
        });
    }

    /**
     * Saring `warung_id IS NULL` saat tidak ada warung aktif?
     *
     * Sebagian besar model: ya (daftar kosong untuk user tanpa warung).
     * `User`: tidak (login harus tetap menemukan akun sebelum warung aktif).
     */
    public static function scopeWarungSaatTanpaWarung(): bool
    {
        return true;
    }

    /**
     * Scope eksplisit untuk satu warung, mis. `Model::forWarung($warung)`.
     * Global scope tetap berlaku; bila ingin benar-benar lintas warung,
     * pakai `Model::withoutGlobalScope('warung')`.
     */
    public function scopeForWarung(Builder $query, ?Warung $warung): Builder
    {
        if ($warung === null) {
            return $query->whereNull('warung_id');
        }

        return $query->where('warung_id', $warung->getKey());
    }

    public function warung(): BelongsTo
    {
        return $this->belongsTo(Warung::class);
    }
}
