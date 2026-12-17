<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Guru\PenilaianController as PenilaianPembimbing;
use App\Models\{AspekPenilaian, DetailPenilaian, Mitra, Penempatan, Penilaian, Periode, Siswa};
use App\Support\Predikat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PenilaianController extends PenilaianPembimbing
{
    public function index(Request $request)
    {
        $mitra = $this->mitra($request);

        $in = $request->validate([
            'q'        => 'nullable|string|max:100',
            'status'   => 'nullable|in:sudah,belum',
            'predikat' => 'nullable|in:A,B,C,D,E',
            'per'      => 'nullable|in:5,10,25,50',
            'periode'  => 'nullable|integer',
        ]);

        $q        = trim($in['q'] ?? '');
        $status   = $in['status'] ?? '';
        $predikat = $in['predikat'] ?? '';
        $per      = (int) ($in['per'] ?? 10);

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')
            ->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($in['periode'] ?? 0))
            ?? $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();

        // Bobot aspek berlaku global (diatur di halaman Admin/Guru)
        $aspek = AspekPenilaian::orderBy('id')->get();

        $penempatan = $this->dasar($mitra, $periodeDipilih?->id)
            ->when($q !== '', fn ($x) => $this->cari($x, $q))
            ->with(['siswa', 'mitra'])
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get();

        $nilai = Penilaian::with('detail')
            ->whereIn('id_penempatan', $penempatan->pluck('id'))
            ->get()
            ->keyBy('id_penempatan');

        $semua = $penempatan->map(function (Penempatan $p) use ($nilai, $aspek) {
            $r = $this->hitung($p, $nilai->get($p->id), $aspek);
            $r->id    = $p->id;                     // id penempatan, dipakai route simpan
            $r->nilai = $r->nilaiAngka;             // nilai per aspek, dibaca view
            // Format yang dibaca public/js/pklin.js untuk pop up edit
            $r->edit  = ['nilai' => $r->nilaiAngka, 'catatan' => $r->detail['catatan']];

            return $r;
        })->values();

        // Statistik tidak terpengaruh filter status dan predikat
        $sudah = $semua->where('sudah', true);
        $stats = [
            'total'      => $semua->count(),
            'sudah'      => $sudah->count(),
            'belum'      => $semua->count() - $sudah->count(),
            'rata'       => $sudah->isNotEmpty() ? $this->angka($sudah->avg('akhirAngka')) : '-',
            'sangatBaik' => $sudah->where('predikat', 'A')->count(),
        ];

        $tampil = $semua
            ->when($status === 'sudah', fn ($c) => $c->where('sudah', true))
            ->when($status === 'belum', fn ($c) => $c->where('sudah', false))
            ->when($predikat !== '', fn ($c) => $c->where('predikat', $predikat))
            ->values();

        $page = min(
            max(1, LengthAwarePaginator::resolveCurrentPage()),
            max(1, (int) ceil($tampil->count() / $per))
        );
        $rows = new LengthAwarePaginator(
            $tampil->forPage($page, $per)->values(),
            $tampil->count(), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $predikatList = Predikat::LABEL;

        return view('mitra.penilaian', compact(
            'mitra', 'rows', 'stats', 'q', 'status', 'predikat', 'predikatList',
            'aspek', 'periodeList', 'periodeDipilih'
        ));
    }

    /** Input / edit nilai satu siswa. Semua aspek wajib diisi (0 sampai 100). */
    public function simpan(Request $request, int $penempatan): RedirectResponse
    {
        $mitra = $this->mitra($request);

        // Siswa harus bimbingan mitra ini
        $p = $this->dasar($mitra, null)->whereKey($penempatan)->with('siswa')->firstOrFail();

        $aspek = AspekPenilaian::orderBy('id')->get();
        if ($aspek->isEmpty()) {
            return back()->with('gagal', 'Aspek penilaian belum ada.');
        }

        $aturan = ['nilai' => 'required|array', 'catatan' => 'nullable|string|max:1000'];
        $nama   = [];
        foreach ($aspek as $a) {
            $aturan["nilai.{$a->id}"] = 'required|numeric|between:0,100';
            $nama["nilai.{$a->id}"]   = 'Nilai '.$a->nama_aspek;
        }

        $v = Validator::make($request->all(), $aturan, [], $nama);
        if ($v->fails()) {
            return back()->with('gagal', $v->errors()->first());
        }

        $nilai = $request->input('nilai');

        DB::transaction(function () use ($request, $p, $aspek, $nilai) {
            $akhir = $this->nilaiAkhir($aspek, $nilai);

            $penilaian = Penilaian::updateOrCreate(['id_penempatan' => $p->id], [
                'nilai_akhir' => round($akhir, 2),
                'predikat'    => Predikat::tentukan($akhir),
                'catatan'     => (string) $request->input('catatan'), // kolom tidak boleh NULL
                'status'      => 'final',
            ]);

            foreach ($aspek as $a) {
                DetailPenilaian::updateOrCreate(
                    ['id_penilaian' => $penilaian->id, 'id_aspek_penilaian' => $a->id],
                    ['nilai' => $nilai[$a->id]]
                );
            }
        });

        return back()->with('sukses', 'Nilai "'.$p->siswa->nama.'" berhasil disimpan.');
    }

    /* ===================== HELPER ===================== */

    private function mitra(Request $request): Mitra
    {
        return Mitra::where('id_user', $request->user()->id)->firstOrFail();
    }

    /** Penempatan siswa di mitra ini (aktif atau selesai), opsional per periode. */
    private function dasar(Mitra $mitra, ?int $periodeId)
    {
        return Penempatan::query()
            ->where('penempatan.id_mitra', $mitra->id)
            ->whereIn('penempatan.status', ['aktif', 'selesai'])
            ->when($periodeId, fn ($x) => $x->where('penempatan.id_periode', $periodeId))
            ->whereHas('siswa');
    }

    /** Rata-rata tertimbang: sum(nilai x bobot) / sum(bobot). Sama dengan rumus di hitung(). */
    private function nilaiAkhir($aspek, array $nilai): float
    {
        $bobot = (float) $aspek->sum('bobot');

        return $bobot > 0
            ? $aspek->sum(fn ($a) => (float) $nilai[$a->id] * (float) $a->bobot) / $bobot
            : (float) $aspek->avg(fn ($a) => (float) $nilai[$a->id]);
    }
}
