<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Aturan;
use App\Models\HariLibur;
use App\Models\Mitra;
use App\Models\Periode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Kelola jadwal PKL oleh Mitra (DUDI) untuk dirinya sendiri.
 * Mitra diambil dari akun yang sedang login, bukan dari URL,
 * sehingga satu mitra tidak bisa mengubah jadwal mitra lain.
 */
class JadwalController extends Controller
{
    private const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    /* ===================== HALAMAN JADWAL ===================== */

    public function index(Request $request)
    {
        $mitra = $this->mitra($request);
        $tab   = $request->query('tab') === 'merah' ? 'merah' : 'jadwal';

        // Periode hanya untuk tampilan topbar; jadwal berlaku per mitra
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')
            ->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeDipilih = $periodeList->firstWhere('id', (int) $request->query('periode'))
            ?? $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();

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
                $radius->isEmpty()               => '-',
                $radius->min() == $radius->max() => $radius->min().' m',
                default                          => $radius->min().' - '.$radius->max().' m',
            },
        ];

        $semuaLibur = HariLibur::where('id_mitra', $mitra->id);
        $statsMerah = [
            'total'    => (clone $semuaLibur)->count(),
            'nasional' => (clone $semuaLibur)->whereIn('jenis', ['nasional', 'cuti'])->count(),
            'mitra'    => (clone $semuaLibur)->where('jenis', 'mitra')->count(),
        ];
        $jumlahLibur = $statsMerah['total'];

        $q = trim((string) $request->query('q'));

        $libur = (clone $semuaLibur)
            ->when($q !== '', fn ($x) => $x->whereRaw('LOWER(keterangan) LIKE ?', [
                '%'.addcslashes(mb_strtolower($q), '%_\\').'%',
            ]))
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

        return view('mitra.jadwal', compact(
            'mitra', 'tab', 'stats', 'statsMerah', 'jumlahLibur', 'jadwal',
            'libur', 'jenisList', 'periodeList', 'periodeDipilih'
        ));
    }

    /* ===================== JADWAL HARIAN ===================== */

    public function update(Request $request, int $hari): RedirectResponse
    {
        abort_unless(isset(self::HARI[$hari]), 404);
        $mitra = $this->mitra($request);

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

        if ($validator->fails()) {
            return back()->with('gagal', $validator->errors()->first());
        }

        $data  = $validator->validated();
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

    public function liburStore(Request $request): RedirectResponse
    {
        return $this->simpanLibur($request, $this->mitra($request), new HariLibur, 'Tanggal merah berhasil ditambahkan.');
    }

    public function liburUpdate(Request $request, int $libur): RedirectResponse
    {
        $mitra = $this->mitra($request);

        return $this->simpanLibur($request, $mitra, $this->liburMilik($mitra, $libur), 'Tanggal merah berhasil diperbarui.');
    }

    public function liburDestroy(Request $request, int $libur): RedirectResponse
    {
        $this->liburMilik($this->mitra($request), $libur)->delete();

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

    private function mitra(Request $request): Mitra
    {
        return Mitra::where('id_user', $request->user()->id)->firstOrFail();
    }

    /** Tanggal merah harus milik mitra yang login, selain itu 404. */
    private function liburMilik(Mitra $mitra, int $id): HariLibur
    {
        return HariLibur::where('id_mitra', $mitra->id)->findOrFail($id);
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
