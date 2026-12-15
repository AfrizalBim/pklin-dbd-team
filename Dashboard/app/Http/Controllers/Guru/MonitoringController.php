<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Mitra;
use App\Models\Penempatan;
use App\Models\Periode;
use App\Models\Presensi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class MonitoringController extends Controller
{
    private const PER_PAGE = 10;
    private const TZ = 'Asia/Jakarta';

    public function index(Request $request)
    {
        $guru     = $request->user()->guru;          // ASUMSI: relasi User -> Guru (pembimbing)
        $hariIni  = Carbon::now(self::TZ)->toDateString();

        // ---- Input filter ----
        $q       = trim((string) $request->query('q', ''));
        $mitraId = $request->query('mitra');
        $status  = (string) $request->query('status', '');

        $tgl = $request->query('tanggal', $hariIni);
        try {
            $tgl = Carbon::parse($tgl, self::TZ)->toDateString();
        } catch (\Throwable $e) {
            $tgl = $hariIni;
        }
        if ($tgl > $hariIni) {
            $tgl = $hariIni; // tidak boleh melebihi hari ini
        }

        // ---- Periode (TA & Semester) ----
        $periodeList = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();
        $periodeDipilih = $request->filled('periode')
            ? $periodeList->firstWhere('id', (int) $request->query('periode'))
            : null;
        $periodeDipilih ??= $periodeList->firstWhere('aktif', true) ?? $periodeList->first();

        // ---- Daftar mitra untuk dropdown (hanya yang dibimbing guru ini) ----
        $baseQuery = Penempatan::query()
            ->where('guru_id', $guru->id)
            ->when($periodeDipilih, fn ($qr) => $qr->where('periode_id', $periodeDipilih->id));

        $mitraList = Mitra::whereIn('id', (clone $baseQuery)->pluck('mitra_id')->unique())
            ->orderBy('nama_instansi')
            ->get(['id', 'nama_instansi']);

        // ---- Data penempatan + pencarian + filter mitra ----
        $penempatan = (clone $baseQuery)
            ->with(['siswa', 'mitra'])
            ->when($mitraId, fn ($qr) => $qr->where('mitra_id', (int) $mitraId))
            ->when($q !== '', function ($qr) use ($q) {
                $like = '%' . $q . '%';
                $qr->where(function ($w) use ($like) {
                    $w->whereHas('siswa', fn ($s) => $s->where('nama', 'like', $like)
                                                          ->orWhere('nis', 'like', $like))
                      ->orWhereHas('mitra', fn ($m) => $m->where('nama_instansi', 'like', $like))
                      ->orWhere('pembimbing_dudi', 'like', $like);
                });
            })
            ->get()
            ->sortBy(fn ($p) => $p->siswa->nama)
            ->values();

        // ---- Presensi pada tanggal terpilih, di-index per penempatan ----
        $presensi = Presensi::whereDate('tanggal', $tgl)
            ->whereIn('penempatan_id', $penempatan->pluck('id'))
            ->get()
            ->keyBy('penempatan_id');

        // ---- Bentuk baris untuk tabel ----
        $semua = $penempatan->map(fn ($p) => $this->buildRow($p, $presensi->get($p->id), $tgl, $hariIni));

        // ---- Statistik (dihitung sebelum filter status) ----
        $stats = [
            'total'  => $semua->count(),
            'mitra'  => $semua->pluck('mitra_id')->unique()->count(),
            'hadir'  => $semua->whereIn('status', ['hadir', 'terlambat'])->count(),
            'izin'   => $semua->where('status', 'izin')->count(),
            'belum'  => $semua->where('status', 'belum')->count(),
            'alpha'  => $semua->where('status', 'alpha')->count(),
        ];

        // ---- Filter status (status turunan, jadi difilter di collection) ----
        $filtered = $status !== ''
            ? $semua->filter(fn ($r) => $status === 'hadir'
                ? in_array($r->status, ['hadir', 'terlambat'], true) && $r->status === 'hadir'
                : $r->status === $status)->values()
            : $semua;

        // ---- Pagination manual ----
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator(
            $filtered->forPage($page, self::PER_PAGE)->values(),
            $filtered->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('guru.monitoring', compact(
            'rows', 'stats', 'q', 'tgl', 'hariIni', 'status',
            'mitraId', 'mitraList', 'periodeList', 'periodeDipilih'
        ));
    }

    /**
     * Susun satu baris data monitoring dari penempatan + presensi (jika ada).
     */
    private function buildRow(Penempatan $p, ?Presensi $pr, string $tgl, string $hariIni): object
    {
        $mitra = $p->mitra;

        // Tentukan status
        if ($pr) {
            $status = match ($pr->status) {
                'izin', 'sakit' => 'izin',
                'terlambat'     => 'terlambat',
                'alpha'         => 'alpha',
                default         => 'hadir',
            };
        } else {
            $status = $tgl < $hariIni ? 'alpha' : 'belum';
        }

        $jarak  = $pr?->jarak;                         // meter
        $radius = $mitra->radius ?? 100;               // meter, default 100
        $akurat = $jarak !== null && $jarak <= $radius;

        $masuk  = $pr?->jam_masuk  ? Carbon::parse($pr->jam_masuk)->format('H:i')  : null;
        $pulang = $pr?->jam_pulang ? Carbon::parse($pr->jam_pulang)->format('H:i') : null;

        return (object) [
            'id'       => $p->id,
            'mitra_id' => $p->mitra_id,
            'nama'     => $p->siswa->nama,
            'nis'      => $p->siswa->nis,
            'kelas'    => $p->siswa->kelas,
            'mitra'    => $mitra->nama_instansi ?? null,
            'dudi'     => $p->pembimbing_dudi ?? null,
            'alamat'   => $mitra->alamat ?? null,
            'masuk'    => $masuk,
            'pulang'   => $pulang,
            'status'   => $status,
            'ket'      => $pr?->keterangan,
            'jarak'    => $jarak,
            'akurat'   => $akurat,
            // Dipakai tombol "Detail" -> modal (JSON di data-detail)
            'detail'   => [
                'nama'       => $p->siswa->nama,
                'nis'        => $p->siswa->nis,
                'kelas'      => $p->siswa->kelas,
                'mitra'      => $mitra->nama_instansi ?? '-',
                'alamat'     => $mitra->alamat ?? '-',
                'tanggal'    => Carbon::parse($tgl)->translatedFormat('d F Y'),
                'status'     => $status,
                'masuk'      => $masuk,
                'pulang'     => $pulang,
                'keterangan' => $pr?->keterangan,
                'jarak'      => $jarak !== null ? round($jarak) : null,
                'radius'     => $radius,
                'akurat'     => $akurat,
                'lat'        => $pr?->latitude,
                'lng'        => $pr?->longitude,
                'foto'       => $pr?->foto ? asset('storage/' . $pr->foto) : null,
            ],
        ];
    }
}