<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Guru, Mitra, Penempatan, Periode, Siswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MonitoringPresensiController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const JAM_MASUK_DEFAULT = '08:00:00';
    private const JAM_PULANG_DEFAULT = '16:00:00';
    private const RADIUS_DEFAULT = 50;

    /**
     * Batas jam masuk milik mitra dari penempatan yang sedang diperiksa.
     * Dipakai di dalam subquery presensi (tabel penempatan = query luar).
     * Fallback ke jam default bila mitra belum punya aturan.
     */
    private function sqlBatasMasuk(): string
    {
        return "COALESCE((SELECT a.jam_masuk FROM aturan a WHERE a.id_mitra = penempatan.id_mitra ORDER BY a.id LIMIT 1), '"
            . self::JAM_MASUK_DEFAULT . "')";
    }

    public function index(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'tanggal' => 'nullable|date_format:Y-m-d',
            'kelas' => 'nullable|string|max:100',
            'mitra' => 'nullable|integer',
            'guru' => 'nullable|integer',
            'status' => 'nullable|in:hadir,terlambat,izin,belum',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);

        $q = trim($input['q'] ?? '');
        $kelas = $input['kelas'] ?? '';
        $mitraId = (int) ($input['mitra'] ?? 0);
        $guruId = (int) ($input['guru'] ?? 0);
        $status = $input['status'] ?? '';
        $per = (int) ($input['per'] ?? 10);

        // Tanggal: default hari ini (WIB), tidak boleh melewati hari ini
        $hariIni = now(self::TZ)->toDateString();
        $tgl = $input['tanggal'] ?? $hariIni;
        if ($tgl > $hariIni) {
            $tgl = $hariIni;
        }

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true)) ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Dasar: penempatan aktif pada tanggal tsb, mengikuti filter (kecuali status)
        $dasar = fn (): Builder => $this->dasar($pid, $tgl, $q, $kelas, $mitraId, $guruId);

        // Kartu statistik: rincian status dari hasil filter (tidak terpengaruh filter status)
        $total = $dasar()->count();
        $stats = [
            'total' => $total,
            'tepat' => $this->terapkanStatus($dasar(), 'hadir', $tgl)->count(),
            'telat' => $this->terapkanStatus($dasar(), 'terlambat', $tgl)->count(),
            'izin' => $this->terapkanStatus($dasar(), 'izin', $tgl)->count(),
            'belum' => $this->terapkanStatus($dasar(), 'belum', $tgl)->count(),
        ];

        // Tabel
        $rows = $this->terapkanStatus($dasar(), $status, $tgl)
            ->with([
                'siswa', 'guru', 'mitra.aturan',
                'presensi' => fn ($x) => $x->where('tanggal', $tgl),
            ])
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->paginate($per)->withQueryString()
            ->through(fn (Penempatan $p) => $this->baris($p, $tgl));

        // Dropdown filter
        $kelasList = Siswa::whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');
        $mitraList = Mitra::orderBy('nama_instansi')->get(['id', 'nama_instansi']);
        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);

        return view('admin.monitoring-presensi', compact(
            'rows', 'stats', 'q', 'tgl', 'hariIni', 'kelas', 'kelasList',
            'mitraId', 'mitraList', 'guruId', 'guruList', 'status',
            'periodeList', 'periodeDipilih'
        ));
    }

    private function dasar(?int $pid, string $tgl, string $q, string $kelas, int $mitraId, int $guruId): Builder
    {
        return Penempatan::query()
            ->where('penempatan.status', 'aktif')
            ->when($pid, fn ($x) => $x->where('penempatan.id_periode', $pid))
            ->where('penempatan.tanggal_mulai', '<=', $tgl)
            ->where('penempatan.tanggal_selesai', '>=', $tgl)
            ->whereHas('siswa') 
            ->when($kelas !== '', fn ($x) => $x->whereHas('siswa', fn ($y) => $y->where('kelas', $kelas)))
            ->when($mitraId, fn ($x) => $x->where('penempatan.id_mitra', $mitraId))
            ->when($guruId, fn ($x) => $x->where('penempatan.id_guru', $guruId))
            ->when($q !== '', function ($x) use ($q) {
                $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
                $x->where(fn ($y) => $y
                    ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                        ->whereRaw('LOWER(nama) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])))
                    ->orWhereHas('mitra', fn ($z) => $z->whereRaw('LOWER(nama_instansi) LIKE ?', [$like]))
                    ->orWhereHas('guru', fn ($z) => $z->whereRaw('LOWER(nama) LIKE ?', [$like])));
            });
    }

    /**
     * Status tampilan:
     *  hadir     = hadir & masuk <= batas jam masuk mitra (atau jam masuk kosong)
     *  terlambat = hadir & masuk > batas jam masuk mitra
     *  izin      = izin / sakit
     *  belum     = tidak ada presensi hadir/izin pada tanggal tsb
     */
    private function terapkanStatus(Builder $query, string $status, string $tgl): Builder
    {
        $batas = $this->sqlBatasMasuk();
        $pada = fn ($x) => $x->where('presensi.tanggal', $tgl);

        return match ($status) {
            'hadir' => $query->whereHas('presensi', fn ($x) => $pada($x)
                ->where('presensi.status_kehadiran', 'hadir')
                ->where(fn ($y) => $y->whereNull('presensi.waktu_masuk')
                    ->orWhereRaw("presensi.waktu_masuk <= $batas"))),
            'terlambat' => $query->whereHas('presensi', fn ($x) => $pada($x)
                ->where('presensi.status_kehadiran', 'hadir')
                ->whereRaw("presensi.waktu_masuk > $batas")),
            'izin' => $query->whereHas('presensi', fn ($x) => $pada($x)
                ->where('presensi.status_kehadiran', 'izin')),
            'belum' => $query->whereDoesntHave('presensi', fn ($x) => $pada($x)
                ->whereIn('presensi.status_kehadiran', ['hadir', 'izin'])),
            default => $query,
        };
    }

    private function baris(Penempatan $p, string $tgl): object
    {
        $pr = $p->presensi->first();
        $aturan = $p->mitra?->aturan->first();
        $jamMasuk = substr((string) ($aturan->jam_masuk ?? self::JAM_MASUK_DEFAULT), 0, 5);
        $jamPulang = substr((string) ($aturan->jam_pulang ?? self::JAM_PULANG_DEFAULT), 0, 5);
        $radius = (int) ($aturan->radius_gps ?? self::RADIUS_DEFAULT);

        $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
        $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;
        $jm = $pr?->jarak_masuk_meter;

        $statusDb = in_array($pr?->status_kehadiran, ['hadir', 'izin'], true) ? $pr->status_kehadiran : 'belum';
        $tepat = $wm ? $wm <= $jamMasuk : null;
        $st = $statusDb === 'hadir' && $tepat === false ? 'terlambat' : $statusDb;

        $label = [
            'hadir' => 'Hadir Tepat Waktu', 'terlambat' => 'Terlambat',
            'izin' => 'Izin / Sakit', 'belum' => 'Belum Presensi',
        ][$st];

        $fotoMasuk = $this->foto($pr?->foto_masuk);
        $ket = $st === 'izin' ? ($pr->foto_bukti ? 'Surat Dokter Diunggah' : ($pr->catatan ?: 'Izin')) : null;
        $masuk = $wm ?? ($st === 'izin' ? $pr->created_at?->timezone(self::TZ)->format('H:i') : null);

        return (object) [
            'nama' => $p->siswa->nama,
            'nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas,
            'mitra' => $p->mitra?->nama_instansi,
            'dudi' => $p->mitra?->nama_pembimbing,
            'guru' => $p->guru?->nama,
            'status' => $st,
            'masuk' => $masuk,
            'pulang' => $wp,
            'jarak' => $jm,
            'akurat' => $jm !== null ? $jm <= $radius : null,
            'ket' => $ket,
        
            'detail' => [
                'nama' => $p->siswa->nama,
                'nis' => $p->siswa->nis,
                'kelas' => $p->siswa->kelas,
                'mitra' => $p->mitra?->nama_instansi,
                'tanggal' => \Carbon\Carbon::parse($tgl)->format('d/m/Y'),
                
                'status' => $st === 'terlambat' ? 'hadir' : $st,
                'status_label' => $label,
                'radius' => $radius,
                'masuk' => [
                    'waktu' => $wm,
                    'ket' => $wm ? ($tepat ? 'Tepat Waktu' : 'Terlambat, batas ' . $jamMasuk) : null,
                    'jarak' => $jm,
                    'lat' => $pr?->latitude_masuk,
                    'lng' => $pr?->longitude_masuk,
                    'foto' => $fotoMasuk,
                ],
                'pulang' => [
                    'waktu' => $wp,
                    'ket' => $wp ? ($wp >= $jamPulang ? 'Sesuai jadwal' : 'Lebih awal, jadwal ' . $jamPulang) : null,
                    'jarak' => $pr?->jarak_pulang_meter,
                    'lat' => $pr?->latitude_pulang,
                    'lng' => $pr?->longitude_pulang,
                    'foto' => $this->foto($pr?->foto_pulang),
                ],
                'bukti' => $this->foto($pr?->foto_bukti),
                'catatan' => $pr?->catatan,
            ],
        ];
    }

    private function foto(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        return preg_match('#^https?://#', $path) ? $path : asset('storage/' . ltrim($path, '/'));
    }
}
