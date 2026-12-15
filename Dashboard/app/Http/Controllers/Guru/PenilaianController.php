<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\{AspekPenilaian, Mitra, Penempatan, Penilaian, Periode, Siswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PenilaianController extends Controller
{

    /** Predikat: kode => [batas minimum, label]. Urut dari tertinggi. */
    private const PREDIKAT = [
        'A' => [90, 'Sangat Baik'],
        'B' => [80, 'Baik'],
        'C' => [70, 'Cukup'],
        'D' => [0,  'Kurang'],
    ];

    public function index(Request $request)
    {
        $d = $this->olah($request);

        $per = $d['per'];
        $total = $d['tampil']->count();
        $lastPage = max(1, (int) ceil($total / $per));
        $page = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $lastPage);

        $rows = new LengthAwarePaginator(
            $d['tampil']->forPage($page, $per)->values(),
            $total, $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('guru.penilaian', [
            'rows' => $rows,
            'stats' => $d['stats'],
            'q' => $d['q'],
            'mitraId' => $d['mitraId'], 'mitraList' => $d['mitraList'],
            'predikat' => $d['predikat'], 'predikatList' => $d['predikatList'],
            'aspek' => $d['aspek'],
            'periodeList' => $d['periodeList'], 'periodeDipilih' => $d['periodeDipilih'],
        ]);
    }

    /** Halaman siap cetak (Ctrl+P / Simpan sebagai PDF). Memuat semua baris, tanpa paginasi. */
    public function cetak(Request $request)
    {
        $d = $this->olah($request);
        $p = $d['periodeDipilih'];

        return view('guru.penilaian-cetak', [
            'baris' => $d['tampil'],
            'stats' => $d['stats'],
            'aspek' => $d['aspek'],
            'taLabel' => $p ? 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester) : '-',
            'namaMitra' => $d['mitraList']->firstWhere('id', $d['mitraId'])?->nama_instansi ?? 'Semua Mitra DUDI',
            'namaPredikat' => $this->labelPredikat($d['predikat']),
            'namaGuru' => $d['guru']->nama,
        ]);
    }

    // /** Ekspor .xlsx tanpa paket tambahan (ZipArchive). */
    public function excel(Request $request)
    {
        $d = $this->olah($request);
        $b = fn ($v) => ['v' => $v, 'b' => true];
        $p = $d['periodeDipilih'];

        $judulAspek = $d['aspek']->map(fn ($a) => $a->nama_aspek . ' (' . $this->angka((float) $a->bobot) . '%)')->all();

        $baris = [
            [$b('Laporan Penilaian Siswa PKL')],
            ['Periode: ' . ($p ? $p->tahun_ajaran . ' - ' . $p->semester : '-')],
            ['Filter: ' . $d['filterTeks']],
            [],
            array_map($b, array_merge(
                ['No', 'Nama', 'NIS', 'Kelas', 'Mitra DUDI', 'Pembimbing Lapangan'],
                $judulAspek,
                ['Nilai DUDI', 'Nilai Akhir', 'Predikat']
            )),
        ];

        foreach ($d['tampil'] as $i => $r) {
            $nilaiAspek = collect($r->detail['aspek'])->map(fn ($a) => $a['nilai'] ?? '-')->all();
            $baris[] = array_merge(
                [$i + 1, $r->nama, (string) $r->nis, $r->kelas, $r->mitra ?? '-', $r->dudi ?? '-'],
                $nilaiAspek,
                [
                    $r->sudah ? round($r->nilaiDudiAngka, 2) : '-',
                    $r->sudah ? round($r->akhirAngka, 2) : '-',
                    $r->sudah ? $r->predikat . ' (' . $r->predikatLabel . ')' : 'Belum diinput',
                ]
            );
        }

        $baris[] = [];
        $baris[] = [$b('Siswa dinilai'), $d['stats']['dinilai']];
        $baris[] = [$b('Nilai belum diinput'), $d['stats']['belum']];
        $baris[] = [$b('Rata-rata nilai'), $d['stats']['rata']];
        $baris[] = [$b('Predikat A'), $d['stats']['sangatBaik']];

        $lebar = array_merge([6, 28, 14, 14, 30, 24], array_fill(0, $d['aspek']->count(), 16), [12, 12, 22]);
        $path = $this->buatXlsx($baris, $lebar);

        return response()->download($path, 'penilaian-pkl-' . now('Asia/Jakarta')->format('Ymd') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Simpan bobot aspek (PUT). Total harus tepat 100%.
     * Nilai akhir dihitung dari bobot saat halaman dibuka, jadi otomatis terhitung ulang.
     */
    public function bobot(Request $request)
    {
        $v = Validator::make($request->all(), [
            'bobot' => 'required|array',
            'bobot.*' => 'required|numeric|min:0|max:100',
        ], [], ['bobot.*' => 'bobot']);

        if ($v->fails()) {
            return back()->with('gagal', $v->errors()->first());
        }

        $bobot = collect($request->input('bobot'))->mapWithKeys(fn ($n, $id) => [(int) $id => (float) $n]);
        $idAspek = AspekPenilaian::pluck('id')->map(fn ($i) => (int) $i);

        if ($idAspek->diff($bobot->keys())->isNotEmpty() || $bobot->keys()->diff($idAspek)->isNotEmpty()) {
            return back()->with('gagal', 'Daftar aspek tidak sesuai. Muat ulang halaman lalu coba lagi.');
        }

        if (abs($bobot->sum() - 100) > 0.01) {
            return back()->with('gagal', 'Total bobot harus tepat 100% (saat ini ' . $this->angka($bobot->sum()) . '%).');
        }

        DB::transaction(function () use ($bobot) {
            foreach ($bobot as $id => $nilai) {
                AspekPenilaian::whereKey($id)->update(['bobot' => $nilai]);
            }
        });

        return back()->with('sukses', 'Bobot nilai berhasil disimpan.');
    }

    // ------------------------------------------------------------------
    // Pengolahan data (dipakai index, cetak, excel)
    // ------------------------------------------------------------------

    private function olah(Request $request): array
    {
        // ASUMSI: relasi User -> Guru ($user->guru)
        $guru = $request->user()->guru;
        abort_if(! $guru, 403, 'Akun ini tidak terhubung dengan data guru.');

        $in = $request->validate([
            'q' => 'nullable|string|max:100',
            'mitra' => 'nullable|integer',
            'predikat' => 'nullable|in:A,B,C,D,belum',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);

        $q = trim($in['q'] ?? '');
        $mitraId = (int) ($in['mitra'] ?? 0);
        $predikat = $in['predikat'] ?? '';
        $per = (int) ($in['per'] ?? 10);

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true)) ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($in['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Aspek penilaian (bobot berlaku global)
        $aspek = AspekPenilaian::orderBy('id')->get();

        // Dropdown mitra: hanya mitra yang dibimbing guru ini pada periode terpilih
        $mitraList = Mitra::whereIn('id', Penempatan::query()
                ->where('id_guru', $guru->id)
                ->when($pid, fn ($x) => $x->where('id_periode', $pid))
                ->select('id_mitra'))
            ->orderBy('nama_instansi')
            ->get(['id', 'nama_instansi']);

        // Penempatan siswa bimbingan guru ini (ASUMSI: status 'aktif' atau 'selesai')
        $penempatan = Penempatan::query()
            ->where('penempatan.id_guru', $guru->id)
            ->whereIn('penempatan.status', ['aktif', 'selesai'])
            ->when($pid, fn ($x) => $x->where('penempatan.id_periode', $pid))
            ->whereHas('siswa')
            ->when($mitraId, fn ($x) => $x->where('penempatan.id_mitra', $mitraId))
            ->when($q !== '', fn ($x) => $this->cari($x, $q))
            ->with(['siswa', 'mitra'])
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get();

        // Nilai tiap penempatan. ASUMSI: Penilaian (id_penempatan, catatan) hasMany detail (id_aspek, nilai)
        $nilai = Penilaian::with('detail')
            ->whereIn('id_penempatan', $penempatan->pluck('id'))
            ->get()
            ->keyBy('id_penempatan');

        $semua = $penempatan->map(fn (Penempatan $p) => $this->hitung($p, $nilai->get($p->id), $aspek))->values();

        // Statistik (setelah filter pencarian & mitra, sebelum filter predikat)
        $sudah = $semua->where('sudah', true);
        $stats = [
            'dinilai' => $sudah->count(),
            'belum' => $semua->count() - $sudah->count(),
            'rata' => $sudah->isNotEmpty() ? $this->angka($sudah->avg('akhirAngka')) : '-',
            'sangatBaik' => $sudah->where('predikat', 'A')->count(),
        ];

        // Filter predikat
        $tampil = match ($predikat) {
            '' => $semua,
            'belum' => $semua->where('sudah', false)->values(),
            default => $semua->where('predikat', $predikat)->values(),
        };

        // Ringkasan filter (untuk excel)
        $filter = ['Pembimbing ' . $guru->nama];
        if ($mitraId && ($m = $mitraList->firstWhere('id', $mitraId))) {
            $filter[] = 'Mitra ' . $m->nama_instansi;
        }
        if ($predikat !== '') {
            $filter[] = 'Predikat ' . $this->labelPredikat($predikat);
        }
        if ($q !== '') {
            $filter[] = 'Pencarian "' . $q . '"';
        }

        return [
            'guru' => $guru, 'q' => $q, 'per' => $per, 'aspek' => $aspek,
            'semua' => $semua, 'tampil' => $tampil, 'stats' => $stats,
            'mitraId' => $mitraId, 'mitraList' => $mitraList,
            'predikat' => $predikat, 'predikatList' => collect(self::PREDIKAT)->map(fn ($v) => $v[1])->all(),
            'periodeList' => $periodeList, 'periodeDipilih' => $periodeDipilih,
            'filterTeks' => implode('; ', $filter),
        ];
    }

    private function cari(Builder $query, string $q): Builder
    {
        $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';

        return $query->where(fn ($y) => $y
            ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                ->whereRaw('LOWER(nama) LIKE ?', [$like])
                ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
                ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])))
            ->orWhereHas('mitra', fn ($z) => $z
                ->whereRaw('LOWER(nama_instansi) LIKE ?', [$like])
                ->orWhereRaw('LOWER(nama_pembimbing) LIKE ?', [$like])));
    }

    /**
     * Nilai satu siswa.
     *  sudah      = semua aspek sudah punya nilai
     *  nilaiDudi  = rata-rata nilai seluruh aspek
     *  akhir      = rata-rata tertimbang: sum(nilai x bobot) / sum(bobot)
     */
    private function hitung(Penempatan $p, ?Penilaian $pn, Collection $aspek): object
    {
        $map = $pn ? $pn->detail->pluck('nilai', 'id_aspek') : collect();
        $sudah = $pn !== null && $aspek->isNotEmpty()
            && $aspek->every(fn ($a) => $map->get($a->id) !== null);

        $totalBobot = (float) $aspek->sum('bobot');
        $nilaiDudi = $akhir = null;
        $predikat = $predikatLabel = null;

        if ($sudah) {
            $nilaiDudi = (float) $aspek->avg(fn ($a) => (float) $map->get($a->id));
            $akhir = $totalBobot > 0
                ? $aspek->sum(fn ($a) => (float) $map->get($a->id) * (float) $a->bobot) / $totalBobot
                : $nilaiDudi;
            [$predikat, $predikatLabel] = $this->tentukanPredikat($akhir);
        }

        $rincian = $aspek->map(fn ($a) => [
            'nama' => $a->nama_aspek,
            'bobot' => (float) $a->bobot,
            'nilai' => $map->get($a->id) !== null ? (float) $map->get($a->id) : null,
            'kontribusi' => ($map->get($a->id) !== null && $totalBobot > 0)
                ? round((float) $map->get($a->id) * (float) $a->bobot / $totalBobot, 2) : null,
        ])->values()->all();

        return (object) [
            'nama' => $p->siswa->nama,
            'nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas,
            'mitra' => $p->mitra?->nama_instansi,
            'dudi' => $p->mitra?->nama_pembimbing,
            'sudah' => $sudah,
            'nilaiDudi' => $nilaiDudi !== null ? $this->angka($nilaiDudi) : null,
            'nilaiDudiAngka' => $nilaiDudi,
            'akhir' => $akhir !== null ? $this->angka($akhir) : null,
            'nilaiAngka' => $aspek->mapWithKeys(fn ($a) => [$a->id => $map->get($a->id) !== null ? (float) $map->get($a->id) : null,])->all(),
            'akhirAngka' => $akhir,
            'predikat' => $predikat,
            'predikatLabel' => $predikatLabel,
            'detail' => [
                'nama' => $p->siswa->nama,
                'nis' => $p->siswa->nis,
                'kelas' => $p->siswa->kelas,
                'mitra' => $p->mitra?->nama_instansi,
                'dudi' => $p->mitra?->nama_pembimbing,
                'sudah' => $sudah,
                'nilaiDudi' => $nilaiDudi !== null ? $this->angka($nilaiDudi) : null,
                'akhir' => $akhir !== null ? $this->angka($akhir) : null,
                'predikat' => $predikat,
                'predikatLabel' => $predikatLabel,
                'aspek' => $rincian,
                'catatan' => $pn?->catatan,
            ],
        ];
    }

    private function tentukanPredikat(float $nilai): array
    {
        foreach (self::PREDIKAT as $kode => [$min, $label]) {
            if ($nilai >= $min) {
                return [$kode, $label];
            }
        }

        return ['D', self::PREDIKAT['D'][1]];
    }

    private function labelPredikat(string $kode): string
    {
        return match (true) {
            $kode === '' => 'Semua Predikat',
            $kode === 'belum' => 'Nilai Belum Diinput',
            default => $kode . ' (' . self::PREDIKAT[$kode][1] . ')',
        };
    }

    private function angka(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',') ?: '0';
    }



    /**
         * @param  array<int, array<int, mixed>>  $baris  sel berupa nilai, atau ['v' => nilai, 'b' => true] untuk tebal
         * @param  array<int, int>  $lebar  lebar kolom
         * @return string path file sementara
         */
        protected function buatXlsx(array $baris, array $lebar): string
        {
            $esc = fn ($v) => htmlspecialchars(
                preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v),
                ENT_XML1 | ENT_QUOTES, 'UTF-8'
            );

            $data = '';
            foreach (array_values($baris) as $r => $sel) {
                $n = $r + 1;
                $data .= '<row r="' . $n . '">';
                foreach (array_values($sel) as $c => $cell) {
                    $tebal = is_array($cell) && ! empty($cell['b']);
                    $nilai = is_array($cell) ? ($cell['v'] ?? null) : $cell;
                    if ($nilai === null || $nilai === '') {
                        continue;
                    }
                    $ref = chr(65 + $c) . $n;
                    $s = $tebal ? ' s="1"' : '';
                    $data .= (is_int($nilai) || is_float($nilai))
                        ? '<c r="' . $ref . '"' . $s . '><v>' . $nilai . '</v></c>'
                        : '<c r="' . $ref . '" t="inlineStr"' . $s . '><is><t xml:space="preserve">' . $esc($nilai) . '</t></is></c>';
                }
                $data .= '</row>';
            }

            $cols = '';
            foreach (array_values($lebar) as $i => $w) {
                $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
            }

            $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

            $tempDir = storage_path('app/temp');
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }
            if (! is_writable($tempDir)) {
                throw new \RuntimeException('Folder temporary tidak memiliki izin tulis.');
            }
            $path = tempnam($tempDir, 'rekap_');
            if ($path === false) {
                throw new \RuntimeException('Gagal membuat file temporary.');
            }

            $zip = new \ZipArchive();
            $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

            $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rekap" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="' . $ns . '"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $head . '<worksheet xmlns="' . $ns . '"><cols>' . $cols . '</cols><sheetData>' . $data . '</sheetData></worksheet>');

            $zip->close();

            return $path;
        }


}
