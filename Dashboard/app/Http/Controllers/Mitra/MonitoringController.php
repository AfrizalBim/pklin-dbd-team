<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\{Mitra, Penempatan, Periode, Presensi, Siswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class MonitoringController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const JAM_MASUK_DEFAULT = '08:00';
    private const JAM_PULANG_DEFAULT = '16:00';
    private const RADIUS_DEFAULT = 50;

    /** Awalan catatan untuk membedakan "sakit" dari "izin" (keduanya disimpan sebagai status izin). */
    private const AWALAN_SAKIT = 'Sakit: ';

    public function index(Request $request)
    {
        $mitra = $this->mitra($request);

        $input = $request->validate([
            'q'       => 'nullable|string|max:100',
            'tanggal' => 'nullable|date_format:Y-m-d',
            'status'  => 'nullable|in:hadir,terlambat,izin,belum,alpha',
            'per'     => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);

        $q      = trim($input['q'] ?? '');
        $status = $input['status'] ?? '';
        $per    = (int) ($input['per'] ?? 10);

        // Tanggal: default hari ini (WIB), tidak boleh melewati hari ini
        $hariIni = now(self::TZ)->toDateString();
        $tgl     = min($input['tanggal'] ?? $hariIni, $hariIni);

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')
            ->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0))
            ?? $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();

        $penempatan = $this->dasar($mitra, $periodeDipilih?->id, $tgl)
            ->when($q !== '', fn ($x) => $this->cari($x, $q))
            ->with([
                'siswa', 'mitra',
                'presensi' => fn ($x) => $x->where('tanggal', $tgl),
            ])
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get();

        $aturan = $mitra->aturan()->get();
        $semua  = $penempatan->map(fn (Penempatan $p) => $this->baris($p, $aturan, $tgl, $hariIni))->values();

        // Statistik tidak terpengaruh filter status
        $stats = [
            'total' => $semua->count(),
            'hadir' => $semua->whereIn('status', ['hadir', 'terlambat'])->count(),
            'izin'  => $semua->where('status', 'izin')->count(),
            'belum' => $semua->where('status', 'belum')->count(),
            'alpha' => $semua->where('status', 'alpha')->count(),
        ];

        $tampil = $status === '' ? $semua : $semua->where('status', $status)->values();

        $page = min(
            max(1, LengthAwarePaginator::resolveCurrentPage()),
            max(1, (int) ceil($tampil->count() / $per))
        );
        $rows = new LengthAwarePaginator(
            $tampil->forPage($page, $per)->values(),
            $tampil->count(), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('mitra.monitoring', compact(
            'mitra', 'rows', 'stats', 'q', 'tgl', 'hariIni', 'status', 'periodeList', 'periodeDipilih'
        ));
    }

    /**
     * Ubah status presensi satu siswa pada satu tanggal (hadir, izin, sakit, alpha).
     * "Terlambat" tidak bisa dipilih karena dihitung dari jam masuk.
     */
    public function ubahStatus(Request $request, int $penempatan): RedirectResponse
    {
        $mitra = $this->mitra($request);
        $hariIni = now(self::TZ)->toDateString();

        $validator = Validator::make($request->all(), [
            'tanggal'          => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$hariIni],
            'status_kehadiran' => ['required', 'in:hadir,izin,sakit,alpha'],
            'catatan'          => ['nullable', 'string', 'max:500', 'required_if:status_kehadiran,izin,sakit,alpha'],
        ], [
            'catatan.required_if' => 'Alasan / catatan wajib diisi untuk izin, sakit, atau alpha.',
        ], [
            'tanggal'          => 'tanggal',
            'status_kehadiran' => 'status presensi',
        ]);

        if ($validator->fails()) {
            return back()->with('gagal', $validator->errors()->first());
        }

        $data = $validator->validated();

        // Siswa harus bimbingan mitra ini dan penempatannya berlaku pada tanggal tsb
        $p = $this->dasar($mitra, null, $data['tanggal'])->whereKey($penempatan)->with('siswa')->firstOrFail();

        $status  = $data['status_kehadiran'];
        $catatan = trim((string) ($data['catatan'] ?? ''));

        if ($status === 'sakit') {
            $catatan = self::AWALAN_SAKIT.$catatan;
        }

        Presensi::updateOrCreate(
            ['id_penempatan' => $p->id, 'tanggal' => $data['tanggal']],
            [
                // Sakit disimpan sebagai izin, dibedakan lewat awalan catatan
                'status_kehadiran' => $status === 'sakit' ? 'izin' : $status,
                'catatan'          => $catatan !== '' ? $catatan : null,
            ]
        );

        return back()->with('sukses', 'Status presensi '.$p->siswa->nama.' berhasil disimpan.');
    }

    /* ===================== HELPER ===================== */

    private function mitra(Request $request): Mitra
    {
        return Mitra::where('id_user', $request->user()->id)->firstOrFail();
    }

    /** Penempatan aktif di mitra ini yang berlaku pada tanggal tsb. */
    private function dasar(Mitra $mitra, ?int $periodeId, string $tgl): Builder
    {
        return Penempatan::query()
            ->where('penempatan.id_mitra', $mitra->id)
            ->where('penempatan.status', 'aktif')
            ->when($periodeId, fn ($x) => $x->where('penempatan.id_periode', $periodeId))
            ->where('penempatan.tanggal_mulai', '<=', $tgl)
            ->where('penempatan.tanggal_selesai', '>=', $tgl)
            ->whereHas('siswa');
    }

    private function cari(Builder $query, string $q): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';

        return $query->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
            ->whereRaw('LOWER(nama) LIKE ?', [$like])
            ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
            ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])));
    }

    /**
     * Status tampilan:
     *  hadir     = hadir, masuk <= jam masuk jadwal (atau jam masuk kosong)
     *  terlambat = hadir, masuk > jam masuk jadwal
     *  izin      = izin / sakit
     *  alpha     = dicatat alpha, atau tanpa presensi di tanggal yang sudah lewat
     *  belum     = tanpa presensi pada hari ini
     */
    private function baris(Penempatan $p, $aturanMitra, string $tgl, string $hariIni): object
    {
        $pr = $p->presensi->first();

        // Jadwal sesuai hari pada tanggal yang dipilih (1 = Senin ... 7 = Minggu)
        $hari   = Carbon::parse($tgl)->dayOfWeekIso;
        $aturan = $aturanMitra->firstWhere('hari', $hari)
            ?? $aturanMitra->first(fn ($a) => $a->jam_masuk !== null);

        $jamMasuk  = $aturan?->jam_masuk ? substr($aturan->jam_masuk, 0, 5) : self::JAM_MASUK_DEFAULT;
        $jamPulang = $aturan?->jam_pulang ? substr($aturan->jam_pulang, 0, 5) : self::JAM_PULANG_DEFAULT;
        $radius    = (int) ($aturan?->radius_gps ?: self::RADIUS_DEFAULT);

        $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
        $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;
        $jm = $pr?->jarak_masuk_meter;

        $statusDb = match (true) {
            in_array($pr?->status_kehadiran, ['hadir', 'izin'], true) => $pr->status_kehadiran,
            $pr?->status_kehadiran === 'alpha' => 'alpha',
            default => $tgl < $hariIni ? 'alpha' : 'belum',
        };
        $tepat = $wm ? $wm <= $jamMasuk : null;
        $st    = $statusDb === 'hadir' && $tepat === false ? 'terlambat' : $statusDb;

        $label = [
            'hadir' => 'Hadir Tepat Waktu', 'terlambat' => 'Terlambat',
            'izin' => 'Izin / Sakit', 'belum' => 'Belum Presensi', 'alpha' => 'Alpha',
        ][$st];

        // Untuk form edit: pisahkan "sakit" dari "izin"
        $catatanDb = (string) $pr?->catatan;
        $sakit     = $statusDb === 'izin' && str_starts_with($catatanDb, self::AWALAN_SAKIT);
        $raw       = match (true) {
            $sakit            => 'sakit',
            $statusDb === 'belum' => '',
            default           => $statusDb,
        };
        $catatanAsli = $sakit ? substr($catatanDb, strlen(self::AWALAN_SAKIT)) : $catatanDb;

        $ket   = $st === 'izin' ? ($pr->foto_bukti ? 'Surat Dokter Diunggah' : ($pr->catatan ?: 'Izin')) : null;
        $masuk = $wm ?? ($st === 'izin' ? $pr->created_at?->timezone(self::TZ)->format('H:i') : null);

        return (object) [
            'id'          => $p->id, // id penempatan, dipakai route ubah status
            'nama'        => $p->siswa->nama,
            'nis'         => $p->siswa->nis,
            'kelas'       => $p->siswa->kelas,
            'status'      => $st,
            'raw'         => $raw,
            'catatanAsli' => $catatanAsli,
            'masuk'       => $masuk,
            'pulang'      => $wp,
            'jarak'       => $jm,
            'akurat'      => $jm !== null ? $jm <= $radius : null,
            'ket'         => $ket,

            // Dibaca pop up detail (pklin.js)
            'detail' => [
                'nama'         => $p->siswa->nama,
                'nis'          => $p->siswa->nis,
                'kelas'        => $p->siswa->kelas,
                'mitra'        => $p->mitra?->nama_instansi,
                'tanggal'      => Carbon::parse($tgl)->format('d/m/Y'),
                'status'       => $st === 'terlambat' ? 'hadir' : $st,
                'status_label' => $label,
                'radius'       => $radius,
                'masuk' => [
                    'waktu' => $wm,
                    'ket'   => $wm ? ($tepat ? 'Tepat Waktu' : 'Terlambat, batas '.$jamMasuk) : null,
                    'jarak' => $jm,
                    'lat'   => $pr?->latitude_masuk,
                    'lng'   => $pr?->longitude_masuk,
                    'foto'  => $this->foto($pr?->foto_masuk),
                ],
                'pulang' => [
                    'waktu' => $wp,
                    'ket'   => $wp ? ($wp >= $jamPulang ? 'Sesuai jadwal' : 'Lebih awal, jadwal '.$jamPulang) : null,
                    'jarak' => $pr?->jarak_pulang_meter,
                    'lat'   => $pr?->latitude_pulang,
                    'lng'   => $pr?->longitude_pulang,
                    'foto'  => $this->foto($pr?->foto_pulang),
                ],
                'bukti'   => $this->foto($pr?->foto_bukti),
                'catatan' => $pr?->catatan,
            ],
        ];
    }

    private function foto(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : asset('storage/'.ltrim($path, '/'));
    }
}
