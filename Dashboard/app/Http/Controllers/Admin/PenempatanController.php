<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{Siswa,Guru,Mitra,Penempatan, Periode};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PenempatanController extends Controller
{
     private array $pesan = [
        'required' => ':attribute wajib diisi.',
        'exists' => ':attribute tidak valid.',
        'date' => ':attribute bukan tanggal yang valid.',
        'after_or_equal' => ':attribute tidak boleh sebelum tanggal mulai.',
        'in' => ':attribute tidak valid.',
    ];

    private array $atribut = [
        'id_siswa' => 'Siswa', 'id_mitra' => 'Mitra DUDI', 'id_guru' => 'Pembimbing sekolah',
        'tanggal_mulai' => 'Tanggal mulai', 'tanggal_selesai' => 'Tanggal selesai', 'siswa_ids' => 'Siswa',
    ];

    // Hanya penempatan aktif pada periode terpilih
    private function aktif(?int $pid): \Closure
    {
        return fn ($x) => $x->where('status', 'aktif')->when($pid, fn ($y) => $y->where('id_periode', $pid));
    }

    private function periodeDipilih(Request $request)
    {
        $list = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status', 'tanggal_mulai', 'tanggal_selesai']);
        $aktif = $list->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true)) ?? $list->first();
        $idReq = (int) ($request->input('periode') ?: $request->input('id_periode'));
        $dipilih = $list->firstWhere('id', $idReq) ?? $aktif;

        return [$list, $dipilih];
    }

    public function index(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
            'jurusan' => 'nullable|string|max:50',
            'mitra' => 'nullable|integer',
            'guru' => 'nullable|integer',
            'status' => 'nullable|in:sudah,belum',
        ]);
        $q = $input['q'] ?? '';
        $per = (int) ($input['per'] ?? 10);
        $jur = $input['jurusan'] ?? '';
        $mitraId = $input['mitra'] ?? null;
        $guruId = $input['guru'] ?? null;
        $status = $input['status'] ?? '';

        [$periodeList, $periodeDipilih] = $this->periodeDipilih($request);
        $pid = $periodeDipilih?->id;
        $aktif = $this->aktif($pid);

        $rows = Siswa::with(['penempatan' => fn ($x) => $aktif($x)->latest('id'), 'penempatan.mitra', 'penempatan.guru'])
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%")
                ->orWhereHas('penempatan', fn ($p) => $aktif($p)->where(fn ($z) => $z
                    ->whereHas('mitra', fn ($m) => $m->where('nama_instansi', 'like', "%$q%"))
                    ->orWhereHas('guru', fn ($g) => $g->where('nama', 'like', "%$q%"))))))
            ->when($jur, fn ($x) => $x->where(fn ($y) => $y->where('kelas', 'like', "% $jur")->orWhere('kelas', 'like', "% $jur %")))
            ->when($status === 'sudah', fn ($x) => $x->whereHas('penempatan', $aktif))
            ->when($status === 'belum', fn ($x) => $x->whereDoesntHave('penempatan', $aktif))
            ->when($mitraId, fn ($x) => $x->whereHas('penempatan', fn ($y) => $aktif($y)->where('id_mitra', $mitraId)))
            ->when($guruId, fn ($x) => $x->whereHas('penempatan', fn ($y) => $aktif($y)->where('id_guru', $guruId)))
            ->orderBy('nama')
            ->paginate($per)->withQueryString()
            ->through(function ($s) {
                $p = $s->penempatan->first();

                // Dipakai langsung oleh kolom tabel di view
                $s->pen_id = $p?->id;
                $s->mitra_nama = $p?->mitra?->nama_instansi;
                $s->mitra_pembimbing = $p?->mitra?->nama_pembimbing;
                $s->mitra_alamat = $p?->mitra?->alamat;
                $s->guru_nama = $p?->guru?->nama;

                // Modal "Lihat"
                $s->view = [
                    'Nama' => $s->nama, 'NIS' => $s->nis, 'Kelas & Jurusan' => $s->kelas,
                    'Lokasi Mitra DUDI' => $p?->mitra?->nama_instansi ?? 'Belum ditempatkan',
                    'Alamat Mitra' => $p?->mitra?->alamat,
                    'Pembimbing Lapangan' => $p?->mitra?->nama_pembimbing,
                    'Pembimbing Sekolah' => $p?->guru ? $p->guru->nama . ' (NIP. ' . $p->guru->nip . ')' : null,
                    'Tanggal Mulai' => $p?->tanggal_mulai?->translatedFormat('d F Y'),
                    'Tanggal Selesai' => $p?->tanggal_selesai?->translatedFormat('d F Y'),
                ];

                // Modal "Ubah" (key = atribut name di form formPlotEdit)
                $s->edit = $p ? [
                    'siswa_label' => $s->nama . ' (' . $s->nis . ')',
                    'id_mitra' => $p->id_mitra, 'id_guru' => $p->id_guru,
                    'tanggal_mulai' => $p->tanggal_mulai?->format('Y-m-d'),
                    'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
                ] : null;

                return $s;
            });

        $total = Siswa::count();
        $sudah = Siswa::whereHas('penempatan', $aktif)->count();
        $stats = ['total' => $total, 'sudah' => $sudah, 'belum' => $total - $sudah];

        $jurusanList = Siswa::distinct()->pluck('kelas')
            ->map(fn ($k) => preg_match('/^(?:X|XI|XII)\s+(.+?)(?:\s+\d+)?$/i', trim($k), $m) ? strtoupper($m[1]) : null)
            ->filter()->unique()->sort()->values();
        $mitraList = Mitra::orderBy('nama_instansi')->get(['id', 'nama_instansi']);
        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);

        $defMulai = $periodeDipilih?->tanggal_mulai?->format('Y-m-d');
        $defSelesai = $periodeDipilih?->tanggal_selesai?->format('Y-m-d');

        return view('admin.penempatan', compact(
            'rows', 'stats', 'q', 'jur', 'mitraId', 'guruId', 'status',
            'jurusanList', 'mitraList', 'guruList', 'periodeList', 'periodeDipilih',
            'defMulai', 'defSelesai'
        ));
    }

    // Tambah penempatan untuk satu siswa (tombol "+ Penempatan")
    public function store(Request $request)
    {
        [, $periode] = $this->periodeDipilih($request);
        if (! $periode) {
            return back()->with('gagal', 'Belum ada periode PKL. Buat periode terlebih dahulu.');
        }

        $d = $request->validateWithBag('penempatan', [
            'id_siswa' => ['required', 'integer', Rule::exists('siswa', 'id')->whereNull('deleted_at'), Rule::unique('penempatan', 'id_siswa')->where('id_periode', $periode->id)],
            'id_mitra' => ['required', 'integer', Rule::exists('mitra', 'id')->whereNull('deleted_at')],
            'id_guru' => ['required', 'integer', Rule::exists('guru', 'id')->whereNull('deleted_at')],
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ], $this->pesan + ['unique' => 'Siswa ini sudah memiliki penempatan pada periode ini.'], $this->atribut);

        Penempatan::create([
            'id_siswa' => $d['id_siswa'], 'id_mitra' => $d['id_mitra'], 'id_guru' => $d['id_guru'],
            'id_periode' => $periode->id,
            'tanggal_mulai' => $d['tanggal_mulai'] ?? $periode->tanggal_mulai,
            'tanggal_selesai' => $d['tanggal_selesai'] ?? $periode->tanggal_selesai,
            'status' => 'aktif',
        ]);

        return back()->with('sukses', 'Penempatan siswa berhasil ditambahkan.');
    }

    // Tempatkan banyak siswa sekaligus (checkbox)
    public function bulk(Request $request)
    {
        [, $periode] = $this->periodeDipilih($request);
        if (! $periode) {
            return back()->with('gagal', 'Belum ada periode PKL. Buat periode terlebih dahulu.');
        }

        $d = $request->validateWithBag('penempatan_bulk', [
            'siswa_ids' => 'required|array|min:1',
            'siswa_ids.*' => ['integer', Rule::exists('siswa', 'id')->whereNull('deleted_at')],
            'id_mitra' => ['required', 'integer', Rule::exists('mitra', 'id')->whereNull('deleted_at')],
            'id_guru' => ['required', 'integer', Rule::exists('guru', 'id')->whereNull('deleted_at')],
        ], $this->pesan, $this->atribut);

        $sudah = Penempatan::where('id_periode', $periode->id)->whereIn('id_siswa', $d['siswa_ids'])->pluck('id_siswa')->all();
        $baru = array_values(array_diff($d['siswa_ids'], $sudah));

        DB::transaction(function () use ($baru, $d, $periode) {
            foreach ($baru as $idSiswa) {
                Penempatan::create([
                    'id_siswa' => $idSiswa, 'id_mitra' => $d['id_mitra'], 'id_guru' => $d['id_guru'],
                    'id_periode' => $periode->id, 'tanggal_mulai' => $periode->tanggal_mulai,
                    'tanggal_selesai' => $periode->tanggal_selesai, 'status' => 'aktif',
                ]);
            }
        });

        $pesan = count($baru) . ' siswa berhasil ditempatkan.';
        if ($sudah) {
            $pesan .= ' ' . count($sudah) . ' siswa dilewati karena sudah memiliki penempatan.';
        }

        return back()->with('sukses', $pesan);
    }

    public function update(Request $request, Penempatan $penempatan)
    {
        $d = $request->validateWithBag('penempatan_edit', [
            'id_mitra' => ['required', 'integer', Rule::exists('mitra', 'id')->whereNull('deleted_at')],
            'id_guru' => ['required', 'integer', Rule::exists('guru', 'id')->whereNull('deleted_at')],
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
        ], $this->pesan, $this->atribut);

        $penempatan->update($d);

        return back()->with('sukses', 'Penempatan "' . $penempatan->siswa?->nama . '" berhasil diperbarui.');
    }

    public function destroy(Penempatan $penempatan)
    {
        if ($penempatan->presensi()->exists() || $penempatan->kegiatan()->exists() || $penempatan->penilaian()->exists()) {
            return back()->with('gagal', 'Penempatan tidak dapat dihapus karena siswa sudah memiliki data presensi/kegiatan/penilaian.');
        }

        $nama = $penempatan->siswa?->nama;
        $penempatan->delete();

        return back()->with('sukses', 'Penempatan "' . $nama . '" berhasil dihapus.');
    }
}
