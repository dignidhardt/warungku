<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatbotPesan extends Model
{
    use MilikWarung;

    protected $table = 'chatbot_pesans';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warung_id',
        'pengguna_id',
        'peran',
        'isi',
        'sesi_id',
        'dibuat_pada',
        'disembunyikan_pada',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dibuat_pada' => 'datetime',
            'disembunyikan_pada' => 'datetime',
        ];
    }

    public function scopeTampak(Builder $q): Builder
    {
        return $q->whereNull('disembunyikan_pada');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pengguna_id');
    }
}
