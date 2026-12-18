<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\{Guru, Mitra, Penempatan, Periode, Siswa};
use Illuminate\Http\Request;

class GuruDashboardController extends Controller
{
    private const STATUS_PRESENSI = ['hadir', 'izin', 'alpha'];

    public function __invoke(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:hadir,izin,belum,alpha',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
            'mitra' => 'nullable|integer',
            'kelas' => 'nullable|string|max:100',
        ]);
        $q = $input['q'] ?? '';
        $status = $input['status'] ?? '';
        $per = (int) ($input['per'] ?? 10);
        $mitraId = (int) ($input['mitra'] ?? 0);
        $kelas = $input['kelas'] ?? '';

        $guru = Guru::where('id_user', $request->user()->id)->firstOrFail();
        $today = now('Asia/Jakarta')->toDateString();

        // Tahun ajaran (periode)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->firstWhere('status', 'aktif') ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Siswa bimbingan guru ini (pada periode terpilih)
        $base = fn () => Penempatan::where('id_guru', $guru->id)->where('status', 'aktif')
            ->when($pid, fn ($x) => $x->where('id_periode', $pid));

        // Hitung penempatan yang presensi hari ini berstatus tertentu
        $hitung = fn (string $st) => $base()
            ->whereHas('presensi', fn ($x) => $x->whereDate('tanggal', $today)->where('status_kehadiran', $st))
            ->count();

        $total = $base()->count();
        $hadir = $hitung('hadir');
        $izin = $hitung('izin');
        $alpha = $hitung('alpha');

        $stats = [
            'total' => $total,
            'hadir' => $hadir,
            'izin' => $izin,
            'alpha' => $alpha,
            'belum' => max(0, $total - $hadir - $izin - $alpha),
            'mitra' => $base()->distinct()->count('id_mitra'),
        ];

        // Daftar mitra untuk dropdown filter (hanya mitra bimbingan guru ini)
        $mitraList = Mitra::whereIn('id', $base()->select('id_mitra'))
            ->orderBy('nama_instansi')
            ->get(['id', 'nama_instansi']);
        
        $kelasList = Siswa::whereIn('id', $base()->select('id_siswa'))
            ->whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');

        $query = $base()
            ->with(['siswa', 'mitra.aturan', 'presensi' => fn ($x) => $x->whereDate('tanggal', $today)])
            ->when($mitraId, fn ($x) => $x->where('id_mitra', $mitraId))
            ->when($kelas !== '', fn ($x) => $x->whereHas('siswa', fn ($y) => $y->where('kelas', $kelas)))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y
                ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                    ->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%")))
                ->orWhereHas('mitra', fn ($z) => $z->where('nama_instansi', 'like', "%$q%"))));

        if (in_array($status, self::STATUS_PRESENSI, true)) {
            $query->whereHas('presensi', fn ($x) => $x->whereDate('tanggal', $today)->where('status_kehadiran', $status));
        } elseif ($status === 'belum') {
            $query->whereDoesntHave('presensi', fn ($x) => $x->whereDate('tanggal', $today)->whereIn('status_kehadiran', self::STATUS_PRESENSI));
        }

        $rows = $query->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->paginate($per)->withQueryString()
            ->through(fn ($p) => $this->baris($p, $today));

        return view('guru.dashboard', compact(
            'guru', 'rows', 'q', 'status', 'stats', 'periodeList', 'periodeDipilih', 'mitraList', 'mitraId',
            'kelas', 'kelasList'
        ));
    }

    private function baris(Penempatan $p, string $today): object
    {
        $pr = $p->presensi->first();
        $aturan = $p->mitra?->aturan->first();
        $jamMasuk = substr((string) ($aturan->jam_masuk ?? '08:00:00'), 0, 5);
        $jamPulang = substr((string) ($aturan->jam_pulang ?? '16:00:00'), 0, 5);
        $radius = (int) ($aturan->radius_gps ?? 50);

        // Status: hadir, izin, alpha, atau belum presensi
        $st = in_array($pr?->status_kehadiran, self::STATUS_PRESENSI, true) ? $pr->status_kehadiran : 'belum';
        $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
        $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;
        $jm = $pr?->jarak_masuk_meter;
        $tepat = $wm ? $wm <= $jamMasuk : null;

        $fotoMasuk = $this->foto($pr?->foto_masuk);
        $label = [
            'hadir' => 'Hadir', 'izin' => 'Izin', 'alpha' => 'Alpha', 'belum' => 'Belum Presensi',
        ][$st];

        return (object) [
            'nama' => $p->siswa->nama,
            'nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas,
            'mitra' => $p->mitra?->nama_instansi,
            'dudi' => $p->mitra?->nama_pembimbing,   // sesuaikan dengan kolom DUDI di tabel mitra
            'alamat' => $p->mitra?->alamat,        // sesuaikan nama kolom alamat
            'status' => $st,
            'foto' => $fotoMasuk,
            'masuk' => $wm,
            'pulang' => $wp,
            'tepat' => $tepat,
            'jarak' => $jm,
            'akurat' => $jm !== null ? $jm <= $radius : null,
            'ket' => $st === 'izin' ? ($pr->foto_bukti ? 'Surat Dokter Diunggah' : ($pr->catatan ?: 'Izin')) : null,
            'detail' => [
                'nama' => $p->siswa->nama,
                'nis' => $p->siswa->nis,
                'kelas' => $p->siswa->kelas,
                'mitra' => $p->mitra?->nama_instansi,
                'tanggal' => now('Asia/Jakarta')->format('d/m/Y'),
                'status' => $st,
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