<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HariLibur extends Model
{
    public const JENIS = [
        'nasional' => 'Libur Nasional',
        'cuti'     => 'Cuti Bersama',
        'mitra'    => 'Kebijakan Mitra',
    ];

    protected $table = 'hari_libur';

    protected $fillable = ['id_mitra', 'tanggal', 'keterangan', 'jenis'];

    protected $casts = ['tanggal' => 'date'];
}
