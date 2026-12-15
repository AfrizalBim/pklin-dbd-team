<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Guru, Mitra, Periode, Siswa, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KelolaDataController extends Controller
{
    private array $pesan = [
        'required' => ':attribute wajib diisi.',
        'unique' => ':attribute sudah terdaftar.',
        'email' => 'Format :attribute tidak valid.',
        'min' => ':attribute minimal :min karakter.',
        'max' => ':attribute terlalu panjang (maksimal :max).',
        'alpha_dash' => ':attribute hanya boleh huruf, angka, strip, dan garis bawah.',
        'in' => ':attribute tidak valid.',
        'numeric' => ':attribute harus berupa angka.',
        'between' => ':attribute harus antara :min dan :max.',
    ];

    private array $atribut = [
        'nama' => 'Nama', 'nis' => 'NIS', 'nip' => 'NIP', 'kelas' => 'Kelas',
        'no_telp' => 'No. telp', 'email' => 'Email', 'alamat' => 'Alamat', 'username' => 'Username',
        'password' => 'Kata sandi', 'nama_instansi' => 'Nama instansi', 'nama_pembimbing' => 'Nama pembimbing',
        'latitude' => 'Latitude', 'longitude' => 'Longitude',
    ];

    public function index(Request $request)
    {
        $input = $request->validate([
            'tab' => 'nullable|in:siswa,pembimbing,mitra',
            'q' => 'nullable|string|max:100',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
            'jurusan' => 'nullable|string|max:50',
            'penempatan' => 'nullable|in:sudah,belum',
            'guru' => 'nullable|integer',
            'mitra' => 'nullable|integer',
            'urut' => 'nullable|in:az,za',
        ]);
        $tab = $input['tab'] ?? 'siswa';
        $q = $input['q'] ?? '';
        $per = (int) ($input['per'] ?? 10);
        $jur = $input['jurusan'] ?? '';
        $penempatan = $input['penempatan'] ?? '';
        $guruId = $input['guru'] ?? null;
        $mitraId = $input['mitra'] ?? null;
        $dir = ($input['urut'] ?? 'az') === 'za' ? 'desc' : 'asc';

        // Tahun ajaran (periode)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->firstWhere('status', 'aktif') ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;
        $aktif = fn ($x) => $x->where('status', 'aktif')->when($pid, fn ($y) => $y->where('id_periode', $pid));

        if ($tab === 'siswa') {
            $rows = Siswa::with(['user', 'penempatan' => fn ($x) => $aktif($x)->latest('id'), 'penempatan.mitra', 'penempatan.guru'])
                ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%")))
                ->when($jur, fn ($x) => $x->where(fn ($y) => $y->where('kelas', 'like', "% $jur")->orWhere('kelas', 'like', "% $jur %")))
                ->when($penempatan === 'sudah', fn ($x) => $x->whereHas('penempatan', $aktif))
                ->when($penempatan === 'belum', fn ($x) => $x->whereDoesntHave('penempatan', $aktif))
                ->when($guruId, fn ($x) => $x->whereHas('penempatan', fn ($y) => $aktif($y)->where('id_guru', $guruId)))
                ->when($mitraId, fn ($x) => $x->whereHas('penempatan', fn ($y) => $aktif($y)->where('id_mitra', $mitraId)))
                ->orderBy('nama')
                ->paginate($per)->withQueryString()
                ->through(function ($s) {
                    $p = $s->penempatan->first();
                    $s->lokasi = $p?->mitra?->nama_instansi;
                    $s->guru_nama = $p?->guru?->nama;
                    $s->guru_nip = $p?->guru?->nip;
                    $s->view = [
                        'Nama' => $s->nama, 'NIS' => $s->nis, 'Kelas & Jurusan' => $s->kelas,
                        'No. Telp' => $s->no_telp, 'Email' => $s->email, 'Alamat' => $s->alamat,
                        'Lokasi Mitra PKL' => $s->lokasi ?? 'Belum ditempatkan',
                        'Pembimbing Sekolah' => $s->guru_nama ? $s->guru_nama . ' (NIP. ' . $s->guru_nip . ')' : null,
                        'Username' => $s->user?->username, 'Status Akun' => ucfirst($s->user?->status ?? '-'),
                    ];
                    $s->edit = [
                        'nama' => $s->nama, 'nis' => $s->nis, 'kelas' => $s->kelas, 'no_telp' => $s->no_telp,
                        'email' => $s->email, 'alamat' => $s->alamat, 'username' => $s->user?->username,
                    ];
                    return $s;
                });
        } elseif ($tab === 'pembimbing') {
            $rows = Guru::with('user')->withCount(['penempatan as jml' => $aktif])
                ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama', 'like', "%$q%")->orWhere('nip', 'like', "%$q%")->orWhere('email', 'like', "%$q%")))
                ->orderBy('nama', $dir)->paginate($per)->withQueryString()
                ->through(function ($g) {
                    $g->view = [
                        'Nama' => $g->nama, 'NIP' => $g->nip, 'Email' => $g->email, 'No. Telp' => $g->no_telp,
                        'Siswa Bimbingan Aktif' => $g->jml . ' siswa',
                        'Username' => $g->user?->username, 'Status Akun' => ucfirst($g->user?->status ?? '-'),
                    ];
                    $g->edit = ['nama' => $g->nama, 'nip' => $g->nip, 'email' => $g->email, 'no_telp' => $g->no_telp, 'username' => $g->user?->username];
                    return $g;
                });
        } else {
            $rows = Mitra::with('user')->withCount(['penempatan as jml' => $aktif])
                ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama_instansi', 'like', "%$q%")->orWhere('nama_pembimbing', 'like', "%$q%")->orWhere('alamat', 'like', "%$q%")))
                ->orderBy('nama_instansi', $dir)->paginate($per)->withQueryString()
                ->through(function ($m) {
                    $m->view = [
                        'Nama Instansi' => $m->nama_instansi, 'Nama Pembimbing' => $m->nama_pembimbing,
                        'Alamat' => $m->alamat, 'No. Telp' => $m->no_telp,
                        'Koordinat' => $m->latitude . ', ' . $m->longitude,
                        'Siswa Magang Aktif' => $m->jml . ' siswa',
                        'Username' => $m->user?->username, 'Status Akun' => ucfirst($m->user?->status ?? '-'),
                    ];
                    $m->edit = [
                        'nama_instansi' => $m->nama_instansi, 'nama_pembimbing' => $m->nama_pembimbing, 'alamat' => $m->alamat,
                        'no_telp' => $m->no_telp, 'latitude' => $m->latitude, 'longitude' => $m->longitude, 'username' => $m->user?->username,
                    ];
                    return $m;
                });
        }

        $jurusanList = Siswa::distinct()->pluck('kelas')
            ->map(fn ($k) => preg_match('/^(?:X|XI|XII)\s+(.+?)(?:\s+\d+)?$/i', trim($k), $m) ? strtoupper($m[1]) : null)
            ->filter()->unique()->sort()->values();
        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);
        $mitraList = Mitra::orderBy('nama_instansi')->get(['id', 'nama_instansi']);
        $counts = ['siswa' => Siswa::count(), 'pembimbing' => Guru::count(), 'mitra' => Mitra::count()];
        $urut = $dir === 'desc' ? 'za' : 'az';

        return view('admin.kelola-data', compact(
            'tab', 'q', 'rows', 'counts', 'jur', 'penempatan', 'guruId','mitraId', 'urut',
            'jurusanList', 'guruList', 'mitraList', 'periodeList', 'periodeDipilih'
        ));
    }

    // ===================== TAMBAH =====================

    public function storeSiswa(Request $request)
    {
        $d = $request->validateWithBag('siswa', [
            'nama' => 'required|string|max:100',
            'nis' => 'required|string|max:30|unique:siswa,nis',
            'kelas' => 'required|string|max:100',
            'no_telp' => 'nullable|string|max:20',
            'email' => 'required|email|max:100',
            'alamat' => 'nullable|string|max:500',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'password' => 'required|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['nama'], 'username' => $d['username'], 'password' => $d['password'], 'role' => 'siswa', 'status' => 'aktif']);
            Siswa::create([
                'id_user' => $u->id, 'nis' => $d['nis'], 'nama' => $d['nama'], 'kelas' => $d['kelas'],
                'no_telp' => $d['no_telp'] ?? null, 'email' => $d['email'], 'alamat' => $d['alamat'] ?? null,
            ]);
        });

        return redirect()->route('admin.kelola.index', ['tab' => 'siswa'])->with('sukses', 'Siswa "' . $d['nama'] . '" berhasil ditambahkan.');
    }

    public function storeGuru(Request $request)
    {
        $d = $request->validateWithBag('guru', [
            'nama' => 'required|string|max:255',
            'nip' => 'required|string|max:30|unique:guru,nip',
            'email' => 'required|email|max:100',
            'no_telp' => 'nullable|string|max:20',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'password' => 'required|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['nama'], 'username' => $d['username'], 'password' => $d['password'], 'role' => 'guru', 'status' => 'aktif']);
            Guru::create(['id_user' => $u->id, 'nip' => $d['nip'], 'nama' => $d['nama'], 'email' => $d['email'], 'no_telp' => $d['no_telp'] ?? null]);
        });

        return redirect()->route('admin.kelola.index', ['tab' => 'pembimbing'])->with('sukses', 'Pembimbing "' . $d['nama'] . '" berhasil ditambahkan.');
    }

    public function storeMitra(Request $request)
    {
        $d = $request->validateWithBag('mitra', [
            'nama_instansi' => 'required|string|max:150',
            'nama_pembimbing' => 'required|string|max:100',
            'alamat' => 'required|string|max:500',
            'no_telp' => 'nullable|string|max:20',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'password' => 'required|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['nama_instansi'], 'username' => $d['username'], 'password' => $d['password'], 'role' => 'mitra', 'status' => 'aktif']);
            Mitra::create([
                'id_user' => $u->id, 'nama_instansi' => $d['nama_instansi'], 'nama_pembimbing' => $d['nama_pembimbing'],
                'alamat' => $d['alamat'], 'latitude' => $d['latitude'], 'longitude' => $d['longitude'], 'no_telp' => $d['no_telp'] ?? null,
            ]);
        });

        return redirect()->route('admin.kelola.index', ['tab' => 'mitra'])->with('sukses', 'Mitra "' . $d['nama_instansi'] . '" berhasil ditambahkan.');
    }

    // ===================== UBAH =====================

    public function updateSiswa(Request $request, Siswa $siswa)
    {
        $d = $request->validateWithBag('siswa_edit', [
            'nama' => 'required|string|max:100',
            'nis' => ['required', 'string', 'max:30', Rule::unique('siswa', 'nis')->ignore($siswa->id)],
            'kelas' => 'required|string|max:100',
            'no_telp' => 'nullable|string|max:20',
            'email' => 'required|email|max:100',
            'alamat' => 'nullable|string|max:500',
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($siswa->id_user)],
            'password' => 'nullable|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d, $siswa) {
            $this->updateAkun($siswa->user, $d['nama'], $d['username'], $d['password'] ?? null);
            $siswa->update([
                'nis' => $d['nis'], 'nama' => $d['nama'], 'kelas' => $d['kelas'],
                'no_telp' => $d['no_telp'] ?? null, 'email' => $d['email'], 'alamat' => $d['alamat'] ?? null,
            ]);
        });

        return back()->with('sukses', 'Data siswa "' . $d['nama'] . '" berhasil diperbarui.');
    }

    public function updateGuru(Request $request, Guru $guru)
    {
        $d = $request->validateWithBag('guru_edit', [
            'nama' => 'required|string|max:255',
            'nip' => ['required', 'string', 'max:30', Rule::unique('guru', 'nip')->ignore($guru->id)],
            'email' => 'required|email|max:100',
            'no_telp' => 'nullable|string|max:20',
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($guru->id_user)],
            'password' => 'nullable|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d, $guru) {
            $this->updateAkun($guru->user, $d['nama'], $d['username'], $d['password'] ?? null);
            $guru->update(['nip' => $d['nip'], 'nama' => $d['nama'], 'email' => $d['email'], 'no_telp' => $d['no_telp'] ?? null]);
        });

        return back()->with('sukses', 'Data pembimbing "' . $d['nama'] . '" berhasil diperbarui.');
    }

    public function updateMitra(Request $request, Mitra $mitra)
    {
        $d = $request->validateWithBag('mitra_edit', [
            'nama_instansi' => 'required|string|max:150',
            'nama_pembimbing' => 'required|string|max:100',
            'alamat' => 'required|string|max:500',
            'no_telp' => 'nullable|string|max:20',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($mitra->id_user)],
            'password' => 'nullable|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d, $mitra) {
            $this->updateAkun($mitra->user, $d['nama_instansi'], $d['username'], $d['password'] ?? null);
            $mitra->update([
                'nama_instansi' => $d['nama_instansi'], 'nama_pembimbing' => $d['nama_pembimbing'], 'alamat' => $d['alamat'],
                'latitude' => $d['latitude'], 'longitude' => $d['longitude'], 'no_telp' => $d['no_telp'] ?? null,
            ]);
        });

        return back()->with('sukses', 'Data mitra "' . $d['nama_instansi'] . '" berhasil diperbarui.');
    }

    // ===================== HAPUS =====================

    public function destroySiswa(Siswa $siswa)
    {
        if ($siswa->penempatan()->where('status', 'aktif')->exists()) {
            return back()->with('gagal', 'Siswa "' . $siswa->nama . '" tidak bisa dihapus karena masih memiliki penempatan PKL aktif.');
        }
        DB::transaction(function () use ($siswa) {
            $siswa->user?->update(['status' => 'nonaktif']);
            $siswa->delete();
        });

        return back()->with('sukses', 'Siswa "' . $siswa->nama . '" berhasil dihapus.');
    }

    public function destroyGuru(Guru $guru)
    {
        if ($guru->penempatan()->where('status', 'aktif')->exists()) {
            return back()->with('gagal', 'Pembimbing "' . $guru->nama . '" tidak bisa dihapus karena masih membimbing siswa aktif.');
        }
        DB::transaction(function () use ($guru) {
            $guru->user?->update(['status' => 'nonaktif']);
            $guru->delete();
        });

        return back()->with('sukses', 'Pembimbing "' . $guru->nama . '" berhasil dihapus.');
    }

    public function destroyMitra(Mitra $mitra)
    {
        if ($mitra->penempatan()->where('status', 'aktif')->exists()) {
            return back()->with('gagal', 'Mitra "' . $mitra->nama_instansi . '" tidak bisa dihapus karena masih memiliki siswa magang aktif.');
        }
        DB::transaction(function () use ($mitra) {
            $mitra->user?->update(['status' => 'nonaktif']);
            $mitra->delete();
        });

        return back()->with('sukses', 'Mitra "' . $mitra->nama_instansi . '" berhasil dihapus.');
    }

    private function updateAkun(?User $user, string $nama, string $username, ?string $password): void
    {
        if (! $user) {
            return;
        }
        $user->name = $nama;
        $user->username = $username;
        if ($password) {
            $user->password = $password;
        }
        $user->save();
    }
}