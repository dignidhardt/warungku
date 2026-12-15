<?php

namespace App\Services;

use RuntimeException;

/**
 * Kegagalan memanggil layanan AI chatbot. Pesan selalu ramah untuk
 * pengguna — tidak pernah memuat body respons mentah atau kunci API.
 */
class ChatbotException extends RuntimeException
{
    public function __construct(string $pesan = 'Asisten AI sedang tidak bisa dihubungi. Coba lagi sebentar lagi.')
    {
        parent::__construct($pesan);
    }
}
