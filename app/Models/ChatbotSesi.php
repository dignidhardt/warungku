<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatbotSesi extends Model
{
    use MilikWarung;

    protected $table = 'chatbot_sesies';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warung_id',
        'pengguna_id',
        'judul',
        'dibuat_pada',
        'diperbarui_pada',
        'disembunyikan_pada',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dibuat_pada' => 'datetime',
            'diperbarui_pada' => 'datetime',
            'disembunyikan_pada' => 'datetime',
        ];
    }

    public function scopeTampak(Builder $q): Builder
    {
        return $q->whereNull('disembunyikan_pada');
    }

    public function pesans(): HasMany
    {
        return $this->hasMany(ChatbotPesan::class, 'sesi_id');
    }
}
