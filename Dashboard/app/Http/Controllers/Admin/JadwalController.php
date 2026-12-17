<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aturan;
use App\Models\Guru;
use App\Models\HariLibur;
use App\Models\Mitra;
use App\Models\Periode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class JadwalController extends Controller
{
    private const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    /* ===================== DAFTAR MITRA ===================== */

    public function index(Request $request)
    {
        $guruId = $request->query('guru');
        $status = $request->query('status');
        $q      = trim((string) $request->query('q'));
        $per    = $this->perPage($request);

        // Periode: pilihan dari URL, kalau tidak ada pakai yang sedang berjalan
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'status']);
        $periode = $periodeList->firstWhere('id', (int) $request->query('periode'))
            ?? $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();

        // Siswa terhubung ke mitra lewat penempatan
        $penempatanAktif = fn ($x) => $x->where('status', 'aktif')
            ->when($periode, fn ($y) => $y->where('id_periode', $periode->id))
            ->whereHas('siswa');

        // "Terjadwal" = minimal punya satu hari berstatus masuk
        $hariMasuk = fn ($x) => $x->where('status', 'masuk')->whereNotNull('hari');

        $total = Mitra::count();
        $sudah = Mitra::whereHas('aturan', $hariMasuk)->count();
        $stats = ['total' => $total, 'sudah' => $sudah, 'belum' => $total - $sudah];

        $rows = Mitra::query()
            ->with(['aturan', 'penempatan' => $penempatanAktif, 'penempatan.guru'])
            ->withCount(['penempatan as jml' => $penempatanAktif, 'hariLibur as jml_libur'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('nama_instansi', 'like', "%{$q}%")
                ->orWhere('nama_pembimbing', 'like', "%{$q}%")
                ->orWhere('alamat', 'like', "%{$q}%")))
            ->when($guruId, fn ($query) => $query->whereHas('penempatan', fn ($x) => $penempatanAktif($x)->where('id_guru', $guruId)))
            ->when($status === 'sudah', fn ($query) => $query->whereHas('aturan', $hariMasuk))
            ->when($status === 'belum', fn ($query) => $query->whereDoesntHave('aturan', $hariMasuk))
            ->orderBy('nama_instansi')
            ->paginate($per)
            ->withQueryString()
            ->through(function (Mitra $m) {
                $guru      = $m->penempatan->pluck('guru.nama')->filter()->unique()->implode(', ') ?: '-';
                $perHari   = $m->aturan->whereNotNull('hari')->keyBy('hari');
                $terjadwal = $perHari->contains('status', 'masuk');

                // Kosong = JS menampilkan "Jadwal belum diatur"
                $jadwal = $perHari->isEmpty() ? [] : collect(self::HARI)->map(function ($nama, $hari) use ($perHari) {
                    $j     = $perHari->get($hari);
                    $masuk = $j?->status === 'masuk';

                    return [
                        'hari'   => $nama,
                        'status' => $masuk ? 'Masuk' : 'Libur',
                        'jam'    => $masuk ? $this->jam($j->jam_masuk).' - '.$this->jam($j->jam_pulang) : '-',
                        'batas'  => $masuk ? (int) $j->batas_menit.' menit' : '-',
                        'radius' => $masuk ? $j->radius_gps.' m' : '-',
                    ];
                })->values()->all();

                return (object) [
                    'id'        => $m->id,
                    'nama'      => $m->nama_instansi,
                    'alamat'    => $m->alamat,
                    'dudi'      => $m->nama_pembimbing,
                    'guru'      => $guru,
                    'jml'       => $m->jml,
                    'terjadwal' => $terjadwal,
                    // Nama key mengikuti public/js/pklin.js
                    'detail'    => [
                        'nama'    => $m->nama_instansi,
                        'alamat'  => $m->alamat,
                        'dudi'    => $m->nama_pembimbing,
                        'no_telp' => $m->no_telp,
                        'guru'    => $guru,
                        'jml'     => $m->jml,
                        // dikirim sebagai teks agar angka 0 tidak tampil "-"
                        'libur'   => (string) $m->jml_libur,
                        'status'  => $terjadwal ? 'Sudah Terjadwal' : 'Belum Terjadwal',
                        'jadwal'  => $jadwal,
                    ],
                ];
            });

        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);

        return view('admin.kelola-jadwal', compact('stats', 'rows', 'guruList', 'guruId', 'status'));
    }

    /* ===================== HALAMAN EDIT ===================== */

    public function edit(Request $request, Mitra $mitra)
    {
        $tab     = $request->query('tab') === 'merah' ? 'merah' : 'jadwal';
        $perHari = $mitra->aturan()->get()->keyBy('hari');

        // Selalu 7 baris; hari yang belum diatur tampil sebagai libur
        $jadwal = collect(self::HARI)->map(function ($nama, $hari) use ($perHari) {
            $j      = $perHari->get($hari);
            $masuk  = $j?->status === 'masuk';
            $jamIn  = $masuk ? $this->jam($j->jam_masuk) : null;
            $jamOut = $masuk ? $this->jam($j->jam_pulang) : null;
            $batas  = $masuk ? $j->batas_menit : null;
            $radius = $masuk ? $j->radius_gps : null;

            return (object) [
                'hari'        => $hari,
                'nama'        => $nama,
                'status'      => $masuk ? 'masuk' : 'libur',
                'masuk'       => $jamIn,
                'keluar'      => $jamOut,
                'masukLabel'  => $jamIn ? "{$jamIn} WIB" : null,
                'keluarLabel' => $jamOut ? "{$jamOut} WIB" : null,
                'batas'       => $batas,
                'radius'      => $radius,
                // Sesuaikan dengan JS yang mengisi #jadwalDetailBody
                'detail'      => [
                    'Hari'           => $nama,
                    'Status'         => $masuk ? 'Masuk' : 'Libur',
                    'Jam Masuk'      => $jamIn ? "{$jamIn} WIB" : '-',
                    'Jam Keluar'     => $jamOut ? "{$jamOut} WIB" : '-',
                    'Batas Presensi' => $masuk ? "{$batas} Menit" : '-',
                    'Radius'         => $masuk ? "{$radius} m" : '-',
                ],
            ];
        })->values();

        $radius = $jadwal->pluck('radius')->filter();
        $stats  = [
            'mingguan' => $jadwal->count(),
            'aktif'    => $jadwal->where('status', 'masuk')->count(),
            'radius'   => match (true) {
                $radius->isEmpty()             => '-',
                $radius->min() == $radius->max() => $radius->min().' m',
                default                        => $radius->min().' - '.$radius->max().' m',
            },
        ];

        $semuaLibur = HariLibur::where('id_mitra', $mitra->id);
        $statsMerah = [
            'total'    => (clone $semuaLibur)->count(),
            'nasional' => (clone $semuaLibur)->whereIn('jenis', ['nasional', 'cuti'])->count(),
            'mitra'    => (clone $semuaLibur)->where('jenis', 'mitra')->count(),
        ];
        $jumlahLibur = $statsMerah['total'];

        $libur = (clone $semuaLibur)
            ->orderBy('tanggal')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(function (HariLibur $l) {
                $tgl = $l->tanggal->locale('id');

                return (object) [
                    'id'         => $l->id,
                    'tanggal'    => $tgl->format('Y-m-d'),
                    'tglLabel'   => $tgl->translatedFormat('d F Y'),
                    'hari'       => $tgl->translatedFormat('l'),
                    'keterangan' => $l->keterangan,
                    'jenis'      => $l->jenis,
                    'jenisLabel' => HariLibur::JENIS[$l->jenis] ?? $l->jenis,
                ];
            });

        $jenisList = HariLibur::JENIS;

        $u = [
            'jadwal'       => route('admin.jadwal.edit', $mitra),
            'merah'        => route('admin.jadwal.edit', ['mitra' => $mitra, 'tab' => 'merah']),
            'update'       => route('admin.jadwal.update', [$mitra, '__HARI__']),
            'liburStore'   => route('admin.jadwal.libur.store', $mitra),
            'liburUpdate'  => route('admin.jadwal.libur.update', [$mitra, '__ID__']),
            'liburDestroy' => route('admin.jadwal.libur.destroy', [$mitra, '__ID__']),
        ];

        return view('admin.kelola-jadwal-edit', compact(
            'mitra', 'tab', 'stats', 'statsMerah', 'jumlahLibur', 'jadwal', 'libur', 'jenisList', 'u'
        ));
    }

    /* ===================== JADWAL HARIAN ===================== */

    public function update(Request $request, Mitra $mitra, int $hari): RedirectResponse
    {
        abort_unless(isset(self::HARI[$hari]), 404);

        $validator = Validator::make($request->all(), [
            'status'      => ['required', Rule::in(['masuk', 'libur'])],
            'jam_masuk'   => ['exclude_if:status,libur', 'required', 'date_format:H:i'],
            'jam_keluar'  => ['exclude_if:status,libur', 'required', 'date_format:H:i', 'after:jam_masuk'],
            'batas_menit' => ['exclude_if:status,libur', 'required', 'integer', 'between:0,60'],
            'radius_gps'  => ['exclude_if:status,libur', 'required', 'integer', 'between:1,100'],
        ], [], [
            'jam_masuk'   => 'jam masuk',
            'jam_keluar'  => 'jam keluar',
            'batas_menit' => 'batas presensi',
            'radius_gps'  => 'radius presensi',
        ]);

        // _kelola.blade.php hanya menampilkan session sukses/gagal
        if ($validator->fails()) {
            return back()->with('gagal', $validator->errors()->first());
        }

        $data = $validator->validated();

        $masuk = $data['status'] === 'masuk';

        // Nama input form "jam_keluar", nama kolom di tabel "jam_pulang"
        Aturan::updateOrCreate(['id_mitra' => $mitra->id, 'hari' => $hari], [
            'status'      => $data['status'],
            'jam_masuk'   => $masuk ? $data['jam_masuk'] : null,
            'jam_pulang'  => $masuk ? $data['jam_keluar'] : null,
            'batas_menit' => $masuk ? $data['batas_menit'] : null,
            'radius_gps'  => $masuk ? $data['radius_gps'] : null,
        ]);

        return back()->with('sukses', 'Jadwal hari '.self::HARI[$hari].' berhasil disimpan.');
    }

    /* ===================== TANGGAL MERAH ===================== */

    public function liburStore(Request $request, Mitra $mitra): RedirectResponse
    {
        return $this->simpanLibur($request, $mitra, new HariLibur, 'Tanggal merah berhasil ditambahkan.');
    }

    public function liburUpdate(Request $request, Mitra $mitra, HariLibur $libur): RedirectResponse
    {
        $this->pastikanMilik($mitra, $libur);

        return $this->simpanLibur($request, $mitra, $libur, 'Tanggal merah berhasil diperbarui.');
    }

    public function liburDestroy(Mitra $mitra, HariLibur $libur): RedirectResponse
    {
        $this->pastikanMilik($mitra, $libur);
        $libur->delete();

        return back()->with('sukses', 'Tanggal merah berhasil dihapus.');
    }

    private function simpanLibur(Request $request, Mitra $mitra, HariLibur $libur, string $pesan): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'tanggal'    => ['required', 'date_format:Y-m-d'],
            'keterangan' => ['required', 'string', 'max:200'],
            'jenis'      => ['required', Rule::in(array_keys(HariLibur::JENIS))],
        ]);

        if ($validator->fails()) {
            return back()->with('gagal', $validator->errors()->first());
        }

        $data = $validator->validated();

        $dobel = HariLibur::where('id_mitra', $mitra->id)
            ->whereDate('tanggal', $data['tanggal'])
            ->when($libur->exists, fn ($q) => $q->whereKeyNot($libur->id))
            ->exists();

        if ($dobel) {
            return back()->with('gagal', 'Tanggal '.Carbon::parse($data['tanggal'])->format('d-m-Y').' sudah terdaftar.');
        }

        $data['id_mitra'] = $mitra->id;
        $libur->fill($data)->save();

        return back()->with('sukses', $pesan);
    }

    /* ===================== HELPER ===================== */

    private function pastikanMilik(Mitra $mitra, HariLibur $libur): void
    {
        abort_unless((int) $libur->id_mitra === $mitra->id, 404);
    }

    private function perPage(Request $request): int
    {
        $per = (int) $request->query('per', 10);

        return in_array($per, [5, 10, 25, 50], true) ? $per : 10;
    }

    private function jam(?string $waktu): ?string
    {
        return $waktu ? substr($waktu, 0, 5) : null;
    }
}
