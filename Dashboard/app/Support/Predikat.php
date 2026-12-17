<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Skala predikat, dipakai bersama oleh Admin dan Pembimbing. */
class Predikat
{
    public const LABEL = [
        'A' => 'Sangat Baik',
        'B' => 'Baik',
        'C' => 'Cukup',
        'D' => 'Kurang',
        'E' => 'Sangat Kurang',
    ];

    private const DEFAULT = ['A' => 90, 'B' => 80, 'C' => 70, 'D' => 60];

    private static ?array $skala = null;

    /** Nilai minimum A sampai D. Di bawah D otomatis E. */
    public static function skala(): array
    {
        if (self::$skala === null) {
            $db = DB::table('skala_predikat')->pluck('nilai_min', 'predikat');

            self::$skala = [];
            foreach (self::DEFAULT as $kode => $min) {
                self::$skala[$kode] = (float) ($db[$kode] ?? $min);
            }
        }

        return self::$skala;
    }

    public static function simpan(array $min): void
    {
        foreach (array_keys(self::DEFAULT) as $kode) {
            DB::table('skala_predikat')->updateOrInsert(['predikat' => $kode], ['nilai_min' => $min[$kode]]);
        }

        self::$skala = null;
    }

    public static function tentukan(float $nilai): string
    {
        foreach (self::skala() as $kode => $min) {
            if (round($nilai, 2) >= $min) {
                return $kode;
            }
        }

        return 'E';
    }

    public static function label(string $kode): string
    {
        return self::LABEL[$kode] ?? '-';
    }
}
