<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UmpanBalikHalaman extends Model
{
    protected $table = 'umpan_balik_halamans';

    protected $fillable = ['halaman', 'suara'];
}
