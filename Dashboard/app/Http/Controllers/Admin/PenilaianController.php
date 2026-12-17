<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Guru\PenilaianController as PenilaianPembimbing;
use App\Models\{AspekPenilaian, DetailPenilaian, Guru, Mitra, Penempatan, Penilaian, Periode, Siswa};
use App\Support\Predikat;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Mewarisi perhitungan nilai dan pembuat Excel dari controller pembimbing. */
class PenilaianController extends PenilaianPembimbing
{
    public function index(Request $request)
    {
        $d = $this->data($request);

        $total = $d['semua']->count();
        $page = min(max(1, LengthAwarePaginator::resolveCurrentPage()), max(1, (int) ceil($total / $d['per'])));
        $rows = new LengthAwarePaginator(
            $d['semua']->forPage($page, $d['per'])->values(),
            $total, $d['per'], $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.penilaian', [
            'rows' => $rows,
            'skala' => Predikat::skala(),
            'kelasList' => Siswa::distinct()->orderBy('kelas')->pluck('kelas'),
            'mitraList' => Mitra::orderBy('nama_instansi')->get(['id', 'nama_instansi']),
            'guruList' => Guru::orderBy('nama')->get(['id', 'nama']),
        ] + $d);
    }

    public function cetak(Request $request)
    {
        $d = $this->data($request);

        return view('admin.penilaian-cetak', [
            'baris' => $d['semua'],
            'stats' => $d['stats'],
            'aspek' => $d['aspek'],
            'taLabel' => $this->labelPeriode($d['periode']),
            'namaKelas' => $d['kelas'] ?: 'Semua Kelas',
            'namaMitra' => Mitra::find($d['mitraId'])?->nama_instansi ?? 'Semua Mitra DUDI',
            'namaGuru' => Guru::find($d['guruId'])?->nama ?? 'Semua Pembimbing',
        ]);
    }

    public function excel(Request $request)
    {
        $d = $this->data($request);
        $b = fn ($v) => ['v' => $v, 'b' => true];

        $baris = [
            [$b('Laporan Penilaian Siswa PKL')],
            ['Periode: ' . $this->labelPeriode($d['periode'])],
            [],
            array_map($b, array_merge(
                ['No', 'Nama', 'NIS', 'Kelas', 'Mitra DUDI', 'Pembimbing Lapangan', 'Pembimbing Sekolah'],
                $d['aspek']->map(fn ($a) => $a->nama_aspek . ' (' . $this->angka((float) $a->bobot) . '%)')->all(),
                ['Nilai DUDI', 'Nilai Akhir', 'Predikat']
            )),
        ];

        foreach ($d['semua'] as $i => $r) {
            $baris[] = array_merge(
                [$i + 1, $r->nama, (string) $r->nis, $r->kelas, $r->mitra ?? '-', $r->dudi ?? '-', $r->guru ?? '-'],
                array_map(fn ($n) => $n ?? '-', array_values($r->nilaiAngka)),
                [
                    $r->sudah ? round($r->nilaiDudiAngka, 2) : '-',
                    $r->sudah ? round($r->akhirAngka, 2) : '-',
                    $r->sudah ? $r->predikat . ' (' . $r->predikatLabel . ')' : 'Belum diinput',
                ]
            );
        }

        $lebar = array_merge([6, 28, 14, 14, 30, 24, 24], array_fill(0, $d['aspek']->count(), 16), [12, 12, 22]);

        return response()->download($this->buatXlsx($baris, $lebar), 'penilaian-pkl-' . now('Asia/Jakarta')->format('Ymd') . '.xlsx')
            ->deleteFileAfterSend(true);
    }

    /** Input / edit nilai satu siswa. */
    public function simpan(Request $request, Penempatan $penempatan)
    {
        abort_unless(in_array($penempatan->status, ['aktif', 'selesai'], true), 404);

        $aspek = AspekPenilaian::orderBy('id')->get();
        $aturan = ['nilai' => 'required|array', 'catatan' => 'nullable|string|max:1000'];
        $nama = [];
        foreach ($aspek as $a) {
            $aturan["nilai.{$a->id}"] = 'required|numeric|between:0,100';
            $nama["nilai.{$a->id}"] = 'Nilai ' . $a->nama_aspek;
        }

        $v = Validator::make($request->all(), $aturan, [], $nama);
        if ($v->fails() || $aspek->isEmpty()) {
            return back()->with('gagal', $v->errors()->first() ?: 'Aspek penilaian belum ada.');
        }

        $nilai = $request->input('nilai');

        DB::transaction(function () use ($request, $penempatan, $aspek, $nilai) {
            $akhir = $this->nilaiAkhir($aspek, $nilai);

            $penilaian = Penilaian::updateOrCreate(['id_penempatan' => $penempatan->id], [
                'nilai_akhir' => round($akhir, 2),
                'predikat' => Predikat::tentukan($akhir),
                'catatan' => (string) $request->input('catatan'), // kolom tidak boleh NULL
                'status' => 'final',
            ]);

            foreach ($aspek as $a) {
                DetailPenilaian::updateOrCreate(
                    ['id_penilaian' => $penilaian->id, 'id_aspek_penilaian' => $a->id],
                    ['nilai' => $nilai[$a->id]]
                );
            }
        });

        return back()->with('sukses', 'Nilai "' . $penempatan->siswa?->nama . '" berhasil disimpan.');
    }

    /** Batas minimum predikat A-D (tombol "Input Bobot Nilai"). */
    public function skala(Request $request)
    {
        $v = Validator::make($request->all(), [
            'min.A' => 'required|numeric|between:1,100',
            'min.B' => 'required|numeric|between:1,100|lt:min.A',
            'min.C' => 'required|numeric|between:1,100|lt:min.B',
            'min.D' => 'required|numeric|between:1,100|lt:min.C',
        ]);

        if ($v->fails()) {
            return back()->with('gagal', 'Batas harus menurun: A > B > C > D, antara 1 dan 100.');
        }

        DB::transaction(function () use ($request) {
            Predikat::simpan($request->input('min'));

            // Hitung ulang predikat yang sudah tersimpan
            Penilaian::query()->each(fn ($p) => $p->update(['predikat' => Predikat::tentukan($p->nilai_akhir)]));
        });

        return back()->with('sukses', 'Skala predikat berhasil disimpan.');
    }

    private function data(Request $request): array
    {
        $in = $request->validate([
            'q' => 'nullable|string|max:100',
            'kelas' => 'nullable|string|max:100',
            'mitra' => 'nullable|integer',
            'guru' => 'nullable|integer',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);
        $q = trim($in['q'] ?? '');
        $kelas = $in['kelas'] ?? '';
        $mitraId = (int) ($in['mitra'] ?? 0);
        $guruId = (int) ($in['guru'] ?? 0);

        $list = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $periode = $list->firstWhere('id', (int) ($in['periode'] ?? 0))
            ?? $list->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $list->first();

        $penempatan = Penempatan::query()
            ->whereIn('status', ['aktif', 'selesai'])
            ->when($periode, fn ($x) => $x->where('id_periode', $periode->id))
            ->whereHas('siswa', fn ($x) => $x->when($kelas !== '', fn ($y) => $y->where('kelas', $kelas)))
            ->when($mitraId, fn ($x) => $x->where('id_mitra', $mitraId))
            ->when($guruId, fn ($x) => $x->where('id_guru', $guruId))
            ->when($q !== '', fn ($x) => $this->cari($x, $q))
            ->with(['siswa', 'mitra', 'guru'])
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->get();

        $aspek = AspekPenilaian::orderBy('id')->get();
        $nilai = Penilaian::with('detail')->whereIn('id_penempatan', $penempatan->pluck('id'))->get()->keyBy('id_penempatan');

        $semua = $penempatan->map(function (Penempatan $p) use ($nilai, $aspek) {
            $r = $this->hitung($p, $nilai->get($p->id), $aspek);
            $r->id = $p->id;
            $r->guru = $p->guru?->nama;
            // Format yang dibaca public/js/pklin.js
            $r->edit = ['nilai' => $r->nilaiAngka, 'catatan' => $r->detail['catatan']];

            return $r;
        })->values();

        $sudah = $semua->where('sudah', true);

        return [
            'semua' => $semua, 'aspek' => $aspek, 'periode' => $periode,
            'q' => $q, 'per' => (int) ($in['per'] ?? 10),
            'kelas' => $kelas, 'mitraId' => $mitraId, 'guruId' => $guruId,
            'stats' => [
                'dinilai' => $sudah->count(),
                'belum' => $semua->count() - $sudah->count(),
                'rata' => $sudah->isNotEmpty() ? $this->angka($sudah->avg('akhirAngka')) : '-',
                'sangatBaik' => $sudah->where('predikat', 'A')->count(),
            ],
        ];
    }

    /** Rata-rata tertimbang, sama dengan rumus di hitung(). */
    private function nilaiAkhir($aspek, array $nilai): float
    {
        $bobot = (float) $aspek->sum('bobot');

        return $bobot > 0
            ? $aspek->sum(fn ($a) => (float) $nilai[$a->id] * (float) $a->bobot) / $bobot
            : (float) $aspek->avg(fn ($a) => (float) $nilai[$a->id]);
    }

    private function labelPeriode(?Periode $p): string
    {
        return $p ? 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester) : '-';
    }
}
