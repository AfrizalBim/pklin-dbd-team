<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\{Mitra, Penempatan, Periode};
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class LaporanController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const JAM_MASUK_DEFAULT = '08:00';

    /** Halaman Laporan & Rekap */
    public function index(Request $request)
    {
        $d = $this->kumpulkan($request);

        $per  = (int) ($d['per']);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator(
            $d['semua']->forPage($page, $per)->values(),
            $d['semua']->count(),
            $per,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('guru.laporan-rekap', [
            'rows'           => $rows,
            'stats'          => $d['stats'],
            'bulan'          => $d['bulan'],
            'hariIni'        => $d['hariIni'],
            'mitraId'        => $d['mitraId'],
            'mitraList'      => $d['mitraList'],
            'periodeList'    => $d['periodeList'],
            'periodeDipilih' => $d['periodeDipilih'],
        ]);
    }

    /** Ekspor Excel (CSV dengan BOM + pemisah ';' agar terbuka rapi di Excel Indonesia) */
    public function excel(Request $request)
    {
        $d = $this->kumpulkan($request);
        $nama = 'rekap-presensi-' . $d['bulan'] . '.csv';

        return response()->streamDownload(function () use ($d) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['No', 'Nama', 'NISN', 'Kelas', 'Mitra DUDI', 'Pembimbing DUDI',
                'Hadir (Hari)', 'Terlambat (Kali)', 'Izin/Sakit (Hari)', 'Alpha (Hari)', 'Kehadiran'], ';');
            foreach ($d['semua'] as $i => $r) {
                fputcsv($out, [$i + 1, $r->nama, $r->nis, $r->kelas, $r->mitra, $r->dudi,
                    $r->hadir, $r->terlambat, $r->izin, $r->alpha, $r->persenLabel], ';');
            }
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Halaman cetak (dibuka di tab baru, lalu Ctrl+P / Simpan PDF) */
    public function cetak(Request $request)
    {
        $d = $this->kumpulkan($request);

        return view('guru.laporan-cetak', [
            'rows'           => $d['semua'],
            'stats'          => $d['stats'],
            'bulan'          => $d['bulan'],
            'bulanLabel'     => Carbon::createFromFormat('Y-m', $d['bulan'], self::TZ)->translatedFormat('F Y'),
            'periodeDipilih' => $d['periodeDipilih'],
            'guru'           => $d['guru'],
            'hariIni'        => $d['hariIni'],
        ]);
    }

    // ------------------------------------------------------------------

    private function kumpulkan(Request $request): array
    {
        // ASUMSI: relasi User -> Guru ($user->guru)
        $guru = $request->user()->guru;
        abort_if(! $guru, 403, 'Akun ini tidak terhubung dengan data guru.');

        $input = $request->validate([
            'q'       => 'nullable|string|max:100',
            'bulan'   => 'nullable|date_format:Y-m',
            'mitra'   => 'nullable|integer',
            'periode' => 'nullable|integer',
            'per'     => 'nullable|in:5,10,25,50',
        ]);

        $q       = trim($input['q'] ?? '');
        $mitraId = (int) ($input['mitra'] ?? 0);
        $per     = (int) ($input['per'] ?? 10);

        // Bulan rekap: default bulan ini, tidak boleh melewati bulan ini
        $hariIni = now(self::TZ)->startOfDay();
        $bulan   = $input['bulan'] ?? $hariIni->format('Y-m');
        if ($bulan > $hariIni->format('Y-m')) {
            $bulan = $hariIni->format('Y-m');
        }
        $awalBulan  = Carbon::createFromFormat('Y-m-d', $bulan . '-01', self::TZ)->startOfDay();
        $akhirBulan = $awalBulan->copy()->endOfMonth()->startOfDay();
        $akhirRekap = $akhirBulan->gt($hariIni) ? $hariIni->copy() : $akhirBulan->copy();

        // Periode
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')
            ->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Dropdown mitra: semua mitra yang dibimbing guru ini pada periode terpilih
        $mitraList = Mitra::whereIn('id', Penempatan::query()
                ->where('id_guru', $guru->id)
                ->when($pid, fn ($x) => $x->where('id_periode', $pid))
                ->select('id_mitra'))
            ->orderBy('nama_instansi')
            ->get(['id', 'nama_instansi']);

        // Penempatan guru yang beririsan dengan bulan terpilih
        $penempatan = Penempatan::query()
            ->where('penempatan.id_guru', $guru->id)
            ->where('penempatan.status', 'aktif')
            ->when($pid, fn ($x) => $x->where('penempatan.id_periode', $pid))
            ->where('penempatan.tanggal_mulai', '<=', $akhirBulan->toDateString())
            ->where('penempatan.tanggal_selesai', '>=', $awalBulan->toDateString())
            ->whereHas('siswa')
            ->when($mitraId, fn ($x) => $x->where('penempatan.id_mitra', $mitraId))
            ->when($q !== '', function ($x) use ($q) {
                $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
                $x->where(fn ($y) => $y
                    ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                        ->whereRaw('LOWER(nama) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])))
                    ->orWhereHas('mitra', fn ($z) => $z
                        ->whereRaw('LOWER(nama_instansi) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nama_pembimbing) LIKE ?', [$like])));
            })
            ->with([
                'siswa', 'mitra.aturan',
                'presensi' => fn ($x) => $x->whereBetween('tanggal', [$awalBulan->toDateString(), $akhirRekap->toDateString()]),
            ])
            ->get();

        $semua = $penempatan
            ->map(fn (Penempatan $p) => $this->hitungBaris($p, $awalBulan, $akhirRekap, $hariIni, $periodeDipilih, $bulan))
            ->sortBy(fn ($r) => mb_strtolower($r->nama))
            ->values();

        $persen = $semua->pluck('persen')->filter(fn ($v) => $v !== null);
        $stats = [
            'total' => $semua->count(),
            'mitra' => $semua->pluck('mitra_id')->unique()->count(),
            'rata'  => $persen->isNotEmpty() ? round($persen->avg(), 1) : null,
            'izin'  => $semua->sum('izin'),
            'alpha' => $semua->sum('alpha'),
        ];

        return compact('guru', 'semua', 'stats', 'bulan', 'hariIni', 'mitraId', 'mitraList',
            'periodeList', 'periodeDipilih', 'per');
    }

    /**
     * Rekap satu siswa pada rentang [awalBulan, akhirRekap].
     * Hari efektif = hari Senin-Jumat dalam masa penempatan (plus hari lain yang ada presensinya);
     * hari ini tanpa presensi tidak dihitung alpha (masih "belum presensi").
     * ASUMSI: belum ada tabel hari libur, jadi hari libur nasional tanpa presensi terhitung alpha.
     */
    private function hitungBaris(Penempatan $p, Carbon $awal, Carbon $akhir, Carbon $hariIni, ?Periode $periode, string $bulan): object
    {
        $aturan   = $p->mitra?->aturan->first();
        $jamMasuk = substr((string) ($aturan->jam_masuk ?? self::JAM_MASUK_DEFAULT), 0, 5);

        $dari   = Carbon::parse($p->tanggal_mulai, self::TZ)->startOfDay();
        $dari   = $dari->gt($awal) ? $dari : $awal->copy();
        $sampai = Carbon::parse($p->tanggal_selesai, self::TZ)->startOfDay();
        $sampai = $sampai->lt($akhir) ? $sampai : $akhir->copy();

        $peta = $p->presensi->keyBy(fn ($x) => Carbon::parse($x->tanggal)->toDateString());

        $hadir = $terlambat = $izin = $alpha = $efektif = 0;
        $harian = [];

        if ($dari->lte($sampai)) {
            foreach (CarbonPeriod::create($dari, $sampai) as $hari) {
                $tgl = $hari->toDateString();
                $pr  = $peta->get($tgl);
                $ada = $pr && in_array($pr->status_kehadiran, ['hadir', 'izin'], true);

                if (! $ada && $hari->isWeekend()) {
                    continue; // akhir pekan tanpa presensi
                }

                $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
                $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;

                if ($ada && $pr->status_kehadiran === 'hadir') {
                    $telat = $wm !== null && $wm > $jamMasuk;
                    $telat ? $terlambat++ : $hadir++;
                    $st = $telat ? 'terlambat' : 'hadir';
                    $efektif++;
                } elseif ($ada) {
                    $izin++;
                    $st = 'izin';
                    $efektif++;
                } elseif ($hari->lt($hariIni)) {
                    $alpha++;
                    $st = 'alpha';
                    $efektif++;
                } else {
                    $st = 'belum';
                }

                $harian[] = [
                    'tanggal' => $hari->translatedFormat('D, d/m/Y'),
                    'status'  => $st,
                    'masuk'   => $wm,
                    'pulang'  => $wp,
                    'ket'     => $st === 'izin' ? ($pr->catatan ?: 'Izin / Sakit') : null,
                ];
            }
        }

        $persen = $efektif > 0 ? min(100, ($hadir + $terlambat) / $efektif * 100) : null;
        $kelasPct = $persen === null ? 'none' : ($persen >= 90 ? 'good' : ($persen >= 75 ? 'warn' : 'bad'));
        $persenLabel = $persen === null ? '-' : number_format($persen, 1, ',', '.') . '%';

        return (object) [
            'mitra_id'    => $p->id_mitra,
            'nama'        => $p->siswa->nama,
            'nis'         => $p->siswa->nis,
            'kelas'       => $p->siswa->kelas,
            'mitra'       => $p->mitra?->nama_instansi,
            'dudi'        => $p->mitra?->nama_pembimbing,
            'alamat'      => $p->mitra?->alamat,   // ASUMSI: kolom mitra.alamat
            'hadir'       => $hadir,
            'terlambat'   => $terlambat,
            'izin'        => $izin,
            'alpha'       => $alpha,
            'persen'      => $persen,
            'persenLabel' => $persenLabel,
            'kelasPct'    => $kelasPct,

            // Dipakai tombol "Detail" -> modal rekap (JSON di data-rekap)
            'detail' => [
                'nama'        => $p->siswa->nama,
                'nis'         => $p->siswa->nis,
                'kelas'       => $p->siswa->kelas,
                'mitra'       => $p->mitra?->nama_instansi,
                'dudi'        => $p->mitra?->nama_pembimbing,
                'bulan'       => Carbon::createFromFormat('Y-m', $bulan, self::TZ)->translatedFormat('F Y'),
                'periode'     => $periode ? 'TA ' . $periode->tahun_ajaran . ' - Semester ' . ucfirst($periode->semester) : null,
                'hadir'       => $hadir,
                'terlambat'   => $terlambat,
                'izin'        => $izin,
                'alpha'       => $alpha,
                'hari_efektif'=> $efektif,
                'persen'      => $persenLabel,
                'harian'      => $harian,
            ],
        ];
    }
}
