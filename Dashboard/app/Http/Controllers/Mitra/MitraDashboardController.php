<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\{Mitra, Penempatan, Periode, Siswa};
use Illuminate\Http\Request;

class MitraDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:hadir,izin,belum',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);
        $q = $input['q'] ?? '';
        $status = $input['status'] ?? '';
        $per = (int) ($input['per'] ?? 10);

        $mitra = Mitra::where('id_user', $request->user()->id)->firstOrFail();
        $aturan = $mitra->aturan()->latest('id')->first();
        $today = now('Asia/Jakarta')->toDateString();

        // Tahun ajaran (periode)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->firstWhere('status', 'aktif') ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Siswa magang di mitra ini
        $base = fn () => Penempatan::where('id_mitra', $mitra->id)->where('status', 'aktif')
            ->when($pid, fn ($x) => $x->where('id_periode', $pid));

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
        ];

        $query = $base()->with(['siswa', 'presensi' => fn ($x) => $x->whereDate('tanggal', $today)])
            ->when($q, fn ($x) => $x->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                ->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%"))));

        if ($status === 'hadir' || $status === 'izin') {
            $query->whereHas('presensi', fn ($x) => $x->whereDate('tanggal', $today)->where('status_kehadiran', $status));
        } elseif ($status === 'belum') {
            $query->whereDoesntHave('presensi', fn ($x) => $x->whereDate('tanggal', $today)->whereIn('status_kehadiran', ['hadir', 'izin']));
        }

        $rows = $query->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->paginate($per)->withQueryString()
            ->through(fn ($p) => $this->baris($p, $mitra, $aturan));

        return view('mitra.dashboard', compact('mitra', 'rows', 'q', 'status', 'stats', 'periodeList', 'periodeDipilih'));
    }

    private function baris(Penempatan $p, Mitra $mitra, $aturan): object
    {
        $pr = $p->presensi->first();
        $jamMasuk = substr((string) ($aturan->jam_masuk ?? '08:00:00'), 0, 5);
        $jamPulang = substr((string) ($aturan->jam_pulang ?? '16:00:00'), 0, 5);
        $radius = (int) ($aturan->radius_gps ?? 50);

        // Hanya 3 status: hadir, izin, belum presensi
        $st = in_array($pr?->status_kehadiran, ['hadir', 'izin'], true) ? $pr->status_kehadiran : 'belum';
        $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
        $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;
        $tepat = $wm ? $wm <= $jamMasuk : null;
        $fotoMasuk = $this->foto($pr?->foto_masuk);
        $label = ['hadir' => 'Hadir', 'izin' => 'Izin', 'belum' => 'Belum Presensi'][$st];

        return (object) [
            'nama' => $p->siswa->nama,
            'nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas,
            'mitra' => $mitra->nama_instansi,
            'status' => $st,
            'foto' => $fotoMasuk,
            'masuk' => $wm,
            'tepat' => $tepat,
            'ket' => $st === 'izin' ? ($pr->foto_bukti ? 'Surat Dokter Diunggah' : ($pr->catatan ?: 'Izin')) : null,
            'detail' => [
                'nama' => $p->siswa->nama,
                'nis' => $p->siswa->nis,
                'kelas' => $p->siswa->kelas,
                'mitra' => $mitra->nama_instansi,
                'tanggal' => now('Asia/Jakarta')->format('d/m/Y'),
                'status' => $st,
                'status_label' => $label,
                'radius' => $radius,
                'masuk' => [
                    'waktu' => $wm,
                    'ket' => $wm ? ($tepat ? 'Tepat Waktu' : 'Terlambat, batas ' . $jamMasuk) : null,
                    'jarak' => $pr?->jarak_masuk_meter,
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
