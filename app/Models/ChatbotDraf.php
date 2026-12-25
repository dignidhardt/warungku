<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;

class ChatbotDraf extends Model
{
    use MilikWarung;

    protected $table = 'chatbot_drafs';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warung_id',
        'pengguna_id',
        'sesi_id',
        'tipe',
        'payload',
        'siap',
        'dibuat_pada',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'siap' => 'boolean',
            'dibuat_pada' => 'datetime',
        ];
    }
}
