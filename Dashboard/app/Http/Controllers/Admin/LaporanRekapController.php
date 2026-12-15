<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Guru, HariLibur, Mitra, Penempatan, Periode, Siswa};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class LaporanRekapController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const JAM_MASUK_DEFAULT = '08:00';

    /** Hari kerja (ISO: 1 = Senin ... 7 = Minggu). Tambahkan 6 bila sekolah masuk hari Sabtu. */
    private const HARI_KERJA = [1, 2, 3, 4, 5, 6, 7];

    public function index(Request $request)
    {
        $d = $this->olah($request);

        // Paginasi manual: angka rekap dihitung di PHP, bukan di SQL
        $per = $d['per'];
        $total = $d['semua']->count();
        $lastPage = max(1, (int) ceil($total / $per));
        $page = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $lastPage);

        $rows = new LengthAwarePaginator(
            $d['semua']->forPage($page, $per)->values(),
            $total, $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.laporan-rekap', [
            'rows' => $rows,
            'stats' => $d['stats'],
            'bulan' => $d['bulan'],
            'hariIni' => $d['hariIni'],
            'kelas' => $d['kelas'], 'kelasList' => $d['kelasList'],
            'mitraId' => $d['mitraId'], 'mitraList' => $d['mitraList'],
            'guruId' => $d['guruId'], 'guruList' => $d['guruList'],
            'periodeList' => $d['periodeList'], 'periodeDipilih' => $d['periodeDipilih'],
        ]);
    }

    /** Halaman siap cetak (Ctrl+P / Simpan sebagai PDF). Memuat semua baris, tanpa paginasi. */
    public function cetak(Request $request)
    {
        $d = $this->olah($request);
        $p = $d['periodeDipilih'];

        return view('admin.laporan-cetak', [
            'baris' => $d['semua'],
            'stats' => $d['stats'],
            'bulanLabel' => $d['bulanLabel'],
            'taLabel' => $p ? 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester) : '-',
            'namaKelas' => $d['kelas'] !== '' ? $d['kelas'] : 'Semua Kelas',
            'namaMitra' => $d['mitraList']->firstWhere('id', $d['mitraId'])?->nama_instansi ?? 'Semua Mitra DUDI',
            'namaGuru' => $d['guruList']->firstWhere('id', $d['guruId'])?->nama ?? 'Semua Pembimbing',
        ]);
    }

    /** Ekspor .xlsx tanpa paket tambahan (ZipArchive). */
    public function excel(Request $request)
    {
        $d = $this->olah($request);
        $b = fn ($v) => ['v' => $v, 'b' => true];

        $baris = [
            [$b('Laporan & Rekap Presensi Siswa PKL')],
            ['Bulan: ' . $d['bulanLabel']],
            ['Periode: ' . ($d['periodeDipilih'] ? $d['periodeDipilih']->tahun_ajaran . ' - ' . $d['periodeDipilih']->semester : '-')],
            ['Filter: ' . $d['filterTeks']],
            [],
            array_map($b, ['No', 'Nama', 'NIS', 'Kelas', 'Mitra DUDI', 'Pembimbing Lapangan', 'Pembimbing Sekolah',
                'Hari Efektif', 'Hadir', 'Terlambat (kali)', 'Izin/Sakit', 'Alpha', 'Kehadiran (%)']),
        ];

        foreach ($d['semua'] as $i => $r) {
            $baris[] = [
                $i + 1, $r->nama, (string) $r->nis, $r->kelas, $r->mitra ?? '-', $r->dudi ?? '-', $r->guru ?? '-',
                $r->efektif, $r->hadir, $r->terlambat, $r->izin, $r->alpha,
                $r->persen !== null ? round($r->persen, 1) : '-',
            ];
        }

        $baris[] = [];
        $baris[] = [$b('Total siswa'), $d['stats']['total']];
        $baris[] = [$b('Rata-rata kehadiran'), $d['stats']['rata'] !== null ? round($d['stats']['rata'], 1) . '%' : '-'];
        $baris[] = [$b('Total izin/sakit (hari)'), $d['stats']['izin']];
        $baris[] = [$b('Total alpha (hari)'), $d['stats']['alpha']];

        $path = $this->buatXlsx($baris, [6, 28, 14, 14, 30, 24, 24, 12, 8, 14, 12, 8, 14]);
        $nama = 'rekap-presensi-' . $d['bulan'] . '.xlsx';

        return response()->download($path, $nama, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    // ------------------------------------------------------------------
    // Pengolahan data (dipakai index, cetak, excel)
    // ------------------------------------------------------------------

    private function olah(Request $request): array
    {
        $in = $request->validate([
            'q' => 'nullable|string|max:100',
            'bulan' => 'nullable|date_format:Y-m',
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
        $per = (int) ($in['per'] ?? 10);

        // Bulan rekap (default bulan ini, tidak boleh bulan depan)
        $hariIni = now(self::TZ)->startOfDay();
        $bulan = $in['bulan'] ?? $hariIni->format('Y-m');
        if ($bulan > $hariIni->format('Y-m')) {
            $bulan = $hariIni->format('Y-m');
        }
        $awal = $bulan . '-01';
        $akhir = Carbon::parse($awal)->endOfMonth()->format('Y-m-d');
        $bulanLabel = Carbon::parse($awal)->locale('id')->translatedFormat('F Y');

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true)) ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($in['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Penempatan aktif yang masa PKL-nya beririsan dengan bulan tsb
        $penempatan = Penempatan::query()
            ->where('penempatan.status', 'aktif')
            ->when($pid, fn ($x) => $x->where('penempatan.id_periode', $pid))
            ->where('penempatan.tanggal_mulai', '<=', $akhir)
            ->where('penempatan.tanggal_selesai', '>=', $awal)
            ->whereHas('siswa') // siswa yang sudah dihapus (soft delete) tidak ikut
            ->when($kelas !== '', fn ($x) => $x->whereHas('siswa', fn ($y) => $y->where('kelas', $kelas)))
            ->when($mitraId, fn ($x) => $x->where('penempatan.id_mitra', $mitraId))
            ->when($guruId, fn ($x) => $x->where('penempatan.id_guru', $guruId))
            ->when($q !== '', fn ($x) => $this->cari($x, $q))
            ->with([
                'siswa', 'guru', 'mitra.aturan',
                'presensi' => fn ($x) => $x->whereBetween('tanggal', [$awal, $akhir]),
            ])
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get();

        // Hari libur per mitra pada bulan tsb: [id_mitra => [tanggal => idx]]
        $libur = HariLibur::whereIn('id_mitra', $penempatan->pluck('id_mitra')->unique()->all())
            ->whereBetween('tanggal', [$awal, $akhir])
            ->get(['id_mitra', 'tanggal'])
            ->groupBy('id_mitra')
            ->map(fn ($g) => array_flip($g->map(fn ($h) => $h->tanggal->format('Y-m-d'))->all()));

        $semua = $penempatan->map(fn (Penempatan $p) => $this->hitung(
            $p, $awal, $akhir, $hariIni->format('Y-m-d'), $libur->get($p->id_mitra, [])
        ))->values();

        $persen = $semua->pluck('persen')->filter(fn ($v) => $v !== null);
        $stats = [
            'total' => $semua->count(),
            'rata' => $persen->isNotEmpty() ? $persen->avg() : null,
            'izin' => (int) $semua->sum('izin'),
            'alpha' => (int) $semua->sum('alpha'),
        ];

        $kelasList = Siswa::whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');
        $mitraList = Mitra::orderBy('nama_instansi')->get(['id', 'nama_instansi']);
        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);

        // Ringkasan filter (untuk cetak & excel)
        $filter = [];
        if ($kelas !== '') {
            $filter[] = 'Kelas ' . $kelas;
        }
        if ($mitraId && ($m = $mitraList->firstWhere('id', $mitraId))) {
            $filter[] = 'Mitra ' . $m->nama_instansi;
        }
        if ($guruId && ($g = $guruList->firstWhere('id', $guruId))) {
            $filter[] = 'Pembimbing ' . $g->nama;
        }
        if ($q !== '') {
            $filter[] = 'Pencarian "' . $q . '"';
        }

        return compact(
            'semua', 'stats', 'bulan', 'bulanLabel', 'hariIni', 'per',
            'kelas', 'kelasList', 'mitraId', 'mitraList', 'guruId', 'guruList',
            'periodeList', 'periodeDipilih'
        ) + ['filterTeks' => $filter ? implode('; ', $filter) : 'Semua data'];
    }

    private function cari(Builder $query, string $q): Builder
    {
        $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';

        return $query->where(fn ($y) => $y
            ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                ->whereRaw('LOWER(nama) LIKE ?', [$like])
                ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
                ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])))
            ->orWhereHas('mitra', fn ($z) => $z->whereRaw('LOWER(nama_instansi) LIKE ?', [$like]))
            ->orWhereHas('guru', fn ($z) => $z->whereRaw('LOWER(nama) LIKE ?', [$like])));
    }

    /**
     * Rekap satu siswa selama satu bulan.
     *
     * Hari efektif = hari kerja (bukan libur mitra) dalam masa PKL, dari awal bulan sampai kemarin
     * (hari ini ikut dihitung hanya jika siswa sudah hadir/izin, supaya tidak langsung "alpha").
     * Alpha  = hari efektif tanpa presensi hadir/izin.
     * Persen = hadir / hari efektif (maks. 100%).
     */
    private function hitung(Penempatan $p, string $awal, string $akhir, string $hariIni, array $libur): object
    {
        $aturan = $p->mitra?->aturan->first();
        $jamMasuk = substr((string) ($aturan->jam_masuk ?? self::JAM_MASUK_DEFAULT), 0, 5);

        // Rentang yang dihitung: irisan bulan, masa PKL, dan batas hari ini (string Y-m-d)
        $mulai = max($awal, $p->tanggal_mulai?->format('Y-m-d') ?? $awal);
        $selesai = min($akhir, $p->tanggal_selesai?->format('Y-m-d') ?? $akhir, $hariIni);

        $rec = $p->presensi->keyBy(fn ($r) => $r->tanggal->format('Y-m-d'));
        $hadir = $terlambat = $izin = $alpha = $efektif = 0;
        $harian = [];

        for ($d = Carbon::parse($mulai); $d->format('Y-m-d') <= $selesai; $d->addDay()) {
            $tgl = $d->format('Y-m-d');
            $pr = $rec->get($tgl);
            $st = $pr?->status_kehadiran;
            $kerja = in_array($d->dayOfWeekIso, self::HARI_KERJA, true) && ! isset($libur[$tgl]);
            $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
            $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;

            if ($st === 'hadir') {
                $hadir++;
                $telat = $wm !== null && $wm > $jamMasuk;
                $terlambat += $telat ? 1 : 0;
                $efektif += $kerja ? 1 : 0;
                $kode = $telat ? 'terlambat' : 'hadir';
            } elseif ($st === 'izin') {
                $izin++;
                $efektif += $kerja ? 1 : 0;
                $kode = 'izin';
            } elseif ($kerja && $tgl < $hariIni) {
                $alpha++;
                $efektif++;
                $kode = 'alpha';
            } else {
                continue; // akhir pekan, libur, atau hari ini yang belum presensi
            }

            $harian[] = [
                'tanggal' => $d->format('d/m/Y'),
                'hari' => $d->copy()->locale('id')->isoFormat('dddd'),
                'status' => $kode,
                'masuk' => $wm,
                'pulang' => $wp,
                'ket' => $st === 'izin' ? ($pr->catatan ?: 'Izin') : null,
            ];
        }

        $persen = $efektif > 0 ? min(100, $hadir / $efektif * 100) : null;
        $persenLabel = $persen !== null ? number_format($persen, 1, ',', '.') . '%' : '-';
        $kelasPct = $persen === null ? 'grey' : ($persen >= 90 ? 'green' : ($persen >= 75 ? 'amber' : 'red'));

        return (object) [
            'nama' => $p->siswa->nama,
            'nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas,
            'mitra' => $p->mitra?->nama_instansi,
            'dudi' => $p->mitra?->nama_pembimbing,
            'guru' => $p->guru?->nama,
            'hadir' => $hadir,
            'terlambat' => $terlambat,
            'izin' => $izin,
            'alpha' => $alpha,
            'efektif' => $efektif,
            'persen' => $persen,
            'persenLabel' => $persenLabel,
            'kelasPct' => $kelasPct, // green >= 90, amber >= 75, red < 75, grey = belum ada hari efektif
            'detail' => [
                'nama' => $p->siswa->nama,
                'nis' => $p->siswa->nis,
                'kelas' => $p->siswa->kelas,
                'mitra' => $p->mitra?->nama_instansi,
                'dudi' => $p->mitra?->nama_pembimbing,
                'guru' => $p->guru?->nama,
                'bulan' => Carbon::parse($awal)->locale('id')->translatedFormat('F Y'),
                'hadir' => $hadir, 'terlambat' => $terlambat, 'izin' => $izin, 'alpha' => $alpha,
                'efektif' => $efektif,
                'persen' => $persenLabel,
                'harian' => $harian,
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Penulis .xlsx minimal
    // ------------------------------------------------------------------

    /**
     * @param  array<int, array<int, mixed>>  $baris  sel berupa nilai, atau ['v' => nilai, 'b' => true] untuk tebal
     * @param  array<int, int>  $lebar  lebar kolom
     * @return string path file sementara
     */
    private function buatXlsx(array $baris, array $lebar): string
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
            if (!is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }
            if (!is_writable($tempDir)) {
                throw new \RuntimeException(
                    'Folder temporary tidak memiliki izin tulis.'
                );
            }
            $path = tempnam($tempDir, 'rekap_');

            if ($path === false) {
                throw new \RuntimeException(
                    'Gagal membuat file temporary.'
                );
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
