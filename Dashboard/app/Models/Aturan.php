<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Aturan extends Model
{
    protected $table = 'aturan';

    protected $fillable = ['id_mitra', 'hari', 'status', 'jam_masuk', 'jam_pulang', 'batas_menit', 'radius_gps'];
}
