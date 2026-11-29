<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris = satu login sukses (warung atau user di dalam warung).
 *
 * Dipakai panel log di laman Login User Warung. `role` berisi 'warung'
 * untuk login akun warung, atau peran user (admin/kasir/gudang) untuk
 * login user. `user_id` null untuk login warung dan nullOnDelete untuk
 * user yang dihapus.
 */
class LoginLog extends Model
{
    protected $fillable = [
        'warung_id',
        'user_id',
        'role',
        'ip',
        'user_agent',
        'logged_in_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logged_in_at' => 'datetime',
        ];
    }

    public function warung(): BelongsTo
    {
        return $this->belongsTo(Warung::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
