@extends('layouts.admin', ['active' => 'kelola'])
@section('title', 'Kelola Data')

@php
    $tabs = [
        'siswa' => ['Data Siswa (NISN)', $counts['siswa'], 'graduation'],
        'pembimbing' => ['Data Pembimbing', $counts['pembimbing'], 'user-check'],
        'mitra' => ['Mitra DUDI', $counts['mitra'], 'building'],
    ];
    $aksi = [
        'siswa' => ['judul' => 'Detail Siswa', 'form' => 'formSiswaEdit', 'update' => 'admin.kelola.siswa.update', 'destroy' => 'admin.kelola.siswa.destroy', 'jenis' => 'siswa'],
        'pembimbing' => ['judul' => 'Detail Pembimbing', 'form' => 'formGuruEdit', 'update' => 'admin.kelola.guru.update', 'destroy' => 'admin.kelola.guru.destroy', 'jenis' => 'pembimbing'],
        'mitra' => ['judul' => 'Detail Mitra DUDI', 'form' => 'formMitraEdit', 'update' => 'admin.kelola.mitra.update', 'destroy' => 'admin.kelola.mitra.destroy', 'jenis' => 'mitra'],
    ][$tab];
    $keep = request()->only(['q', 'periode', 'per']);
    $eS = $errors->getBag('siswa');
    $eG = $errors->getBag('guru');
    $eM = $errors->getBag('mitra');
    $eSE = $errors->getBag('siswa_edit');
    $eGE = $errors->getBag('guru_edit');
    $eME = $errors->getBag('mitra_edit');
    $autoOpen = null;
    foreach (['siswa' => 'modalSiswa', 'guru' => 'modalGuru', 'mitra' => 'modalMitra', 'siswa_edit' => 'modalSiswaEdit', 'guru_edit' => 'modalGuruEdit', 'mitra_edit' => 'modalMitraEdit'] as $bag => $id) {
        if ($errors->getBag($bag)->any()) { $autoOpen = $id; break; }
    }
    $editAction = fn ($bag, $route) => ($errors->getBag($bag)->any() && old('_id')) ? route($route, old('_id')) : '';
    $tombol = ['siswa' => ['modalSiswa', 'Tambah Siswa Baru'], 'pembimbing' => ['modalGuru', 'Tambah Pembimbing Baru'], 'mitra' => ['modalMitra', 'Tambah Mitra DUDI Baru']][$tab];
@endphp

@section('content')
  @if ($autoOpen)<span data-auto-open="{{ $autoOpen }}" hidden></span>@endif

  <div>
    <h1 class="page-title">Kelola Data</h1>
    <p class="page-sub">Manajemen terpusat identitas siswa Praktik Kerja Lapangan (PKL), kuota guru pembimbing sekolah, data mitra DUDI, serta kontrol kredensial presensi mandiri.</p>
  </div>

  @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
  @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

  <section class="card panel">
    <div class="tabs-row">
      <div class="tabs">
        @foreach ($tabs as $key => [$label, $count, $ico])
          <a href="{{ route('admin.kelola.index', ['tab' => $key] + $keep) }}" class="tab {{ $key === $tab ? 'active' : '' }}">
            <x-icon :name="$ico" :size="14" /> {{ $label }} <span class="count">{{ $count }}</span>
          </a>
        @endforeach
      </div>
    </div>

    <form method="GET" action="{{ route('admin.kelola.index') }}" class="filter-bar">
      <input type="hidden" name="tab" value="{{ $tab }}">
      @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter:</span>

      @if ($tab === 'siswa')
        <select name="jurusan" class="sel" onchange="this.form.submit()">
          <option value="">Semua Kelas &amp; Jurusan</option>
          @foreach ($jurusanList as $j)<option value="{{ $j }}" @selected($j === $jur)>{{ $j }}</option>@endforeach
        </select>
        <select name="mitra" class="sel" onchange="this.form.submit()">
          <option value="">Semua Mitra DUDI</option>
          @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
        </select>
        <select name="guru" class="sel" onchange="this.form.submit()">
          <option value="">Semua Pembimbing Sekolah</option>
          @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) $guruId === $g->id)>{{ $g->nama }}</option>@endforeach
        </select>
      @elseif ($tab === 'pembimbing')
        <select name="urut" class="sel" onchange="this.form.submit()">
          <option value="az" @selected($urut === 'az')>Urutkan Nama (A - Z)</option>
          <option value="za" @selected($urut === 'za')>Urutkan Nama (Z - A)</option>
        </select>
      @else
        <select name="urut" class="sel" onchange="this.form.submit()">
          <option value="az" @selected($urut === 'az')>Urutkan Instansi (A - Z)</option>
          <option value="za" @selected($urut === 'za')>Urutkan Instansi (Z - A)</option>
        </select>
      @endif

      <button type="button" class="btn-primary" data-modal-open="{{ $tombol[0] }}"><x-icon name="plus" :size="16" /> {{ $tombol[1] }}</button>
    </form>

    <div class="table-wrap">
      <table class="tbl">
        <thead>
          @if ($tab === 'siswa')
            <tr><th class="chk"><input type="checkbox" id="checkAll"></th><th>NISN &amp; Nama Siswa</th><th>Kelas &amp; Jurusan</th><th>Lokasi Mitra PKL</th><th>Pembimbing Sekolah</th><th class="aksi">Aksi</th></tr>
          @elseif ($tab === 'pembimbing')
            <tr><th class="chk"><input type="checkbox" id="checkAll"></th><th>Nama &amp; NIP</th><th>Email</th><th>No. Tlp</th><th class="aksi">Aksi</th></tr>
          @else
            <tr><th class="chk"><input type="checkbox" id="checkAll"></th><th>Nama Instansi</th><th>Nama Mitra Dudi</th><th>Alamat</th><th>No. Tlp</th><th class="aksi">Aksi</th></tr>
          @endif
        </thead>
        <tbody>
          @forelse ($rows as $x)
            <tr>
              <td class="chk"><input type="checkbox" class="rowchk"></td>
              @if ($tab === 'siswa')
                <td><b>{{ $x->nama }}</b><span class="cell-sub">{{ $x->nis }}</span></td>
                <td class="strong">{{ $x->kelas }}</td>
                <td>
                  @if ($x->lokasi)
                    <span class="strong">{{ $x->lokasi }}</span>
                  @else
                    <span class="badge-warn"><x-icon name="alert" :size="12" /> Belum Ditempatkan</span>
                    <span class="cell-sub">Menunggu konfirmasi kuota mitra</span>
                  @endif
                </td>
                <td>@if ($x->guru_nama)<b>{{ $x->guru_nama }}</b><span class="cell-sub">NIP. {{ $x->guru_nip }}</span>@else - @endif</td>
              @elseif ($tab === 'pembimbing')
                <td><b>{{ $x->nama }}</b><span class="cell-sub">NIP. {{ $x->nip }}</span></td>
                <td>{{ $x->email }}</td>
                <td>{{ $x->no_telp ?? '-' }}</td>
              @else
                <td class="strong">{{ $x->nama_instansi }}</td>
                <td class="strong">{{ $x->nama_pembimbing }}</td>
                <td>{{ $x->alamat }}</td>
                <td>{{ $x->no_telp ?? '-' }}</td>
              @endif
              <td class="aksi">
                <button type="button" class="ib" title="Lihat"
                        data-view="{{ json_encode($x->view) }}" data-title="{{ $aksi['judul'] }}"><x-icon name="eye" :size="16" /></button>
                <button type="button" class="ib ib-blue" title="Ubah"
                        data-edit="{{ json_encode($x->edit) }}" data-form="{{ $aksi['form'] }}"
                        data-action="{{ route($aksi['update'], $x->id) }}" data-id="{{ $x->id }}"><x-icon name="pencil" :size="16" /></button>
                <button type="button" class="ib ib-red" title="Hapus"
                        data-delete="{{ route($aksi['destroy'], $x->id) }}" data-kind="{{ $aksi['jenis'] }}"
                        data-name="{{ $x->nama ?? $x->nama_instansi }}"><x-icon name="trash" :size="16" /></button>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="empty">Data tidak ditemukan.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
{{-- ===== Lihat detail (dipakai semua tab) ===== --}}
<div class="modal js-modal" id="modalLihat" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="lihatJudul">Detail</h3>
    <div class="dl-grid" id="lihatBody"></div>
  </div>
</div>

{{-- ===== Konfirmasi hapus (dipakai semua tab) ===== --}}
<div class="modal js-modal" id="modalHapus" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Hapus Data</h3>
    <p class="del-text" id="hapusTeks"></p>
    <form method="POST" id="formHapus" action="">
      @csrf
      @method('DELETE')
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-danger">Ya, Hapus</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Tambah Siswa ===== --}}
<div class="modal js-modal" id="modalSiswa" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Siswa Baru</h3>
    <form method="POST" action="{{ route('admin.kelola.siswa.store') }}">
      @csrf
      <div class="fm-grid">
        <x-field bag="siswa" name="nama" label="Nama Lengkap" :full="true" />
        <x-field bag="siswa" name="nis" label="NIS" />
        <x-field bag="siswa" name="kelas" label="Kelas&Jurusan" hint="Contoh: XII RPL 1" />
        <x-field bag="siswa" name="no_telp" label="No. Telp" :required="false" />
        <x-field bag="siswa" name="email" label="Email" type="email" />
        <div class="fm-field full">
          <label for="siswa-alamat">Alamat</label>
          <textarea id="siswa-alamat" name="alamat" class="fm-input">{{ $eS->any() ? old('alamat') : '' }}</textarea>
        </div>
        <div class="fm-sep">Akun login siswa</div>
        <x-field bag="siswa" name="username" label="Username" />
        <x-field bag="siswa" name="password" label="Kata Sandi" type="password" hint="Minimal 6 karakter" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Siswa</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Ubah Siswa ===== --}}
<div class="modal js-modal" id="modalSiswaEdit" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Ubah Data Siswa</h3>
    <form method="POST" id="formSiswaEdit" action="{{ $editAction('siswa_edit', 'admin.kelola.siswa.update') }}">
      @csrf
      @method('PUT')
      <input type="hidden" name="_id" value="{{ $eSE->any() ? old('_id') : '' }}">
      <div class="fm-grid">
        <x-field bag="siswa_edit" name="nama" label="Nama Lengkap" :full="true" />
        <x-field bag="siswa_edit" name="nis" label="NIS" />
        <x-field bag="siswa_edit" name="kelas" label="Kelas&Jurusan" hint="Contoh: XII RPL 1" />
        <x-field bag="siswa_edit" name="no_telp" label="No. Telp" :required="false" />
        <x-field bag="siswa_edit" name="email" label="Email" type="email" />
        <div class="fm-field full">
          <label for="siswa_edit-alamat">Alamat</label>
          <textarea id="siswa_edit-alamat" name="alamat" class="fm-input">{{ $eSE->any() ? old('alamat') : '' }}</textarea>
        </div>
        <div class="fm-sep">Akun login siswa</div>
        <x-field bag="siswa_edit" name="username" label="Username" />
        <x-field bag="siswa_edit" name="password" label="Kata Sandi Baru" type="password" :required="false" hint="Kosongkan jika tidak diubah" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Tambah Pembimbing ===== --}}
<div class="modal js-modal" id="modalGuru" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Pembimbing Baru</h3>
    <form method="POST" action="{{ route('admin.kelola.guru.store') }}">
      @csrf
      <div class="fm-grid">
        <x-field bag="guru" name="nama" label="Nama Lengkap Pembimbing" :full="true" />
        <x-field bag="guru" name="nip" label="NIP" />
        <x-field bag="guru" name="no_telp" label="No. Telp" :required="false" />
        <x-field bag="guru" name="email" label="Email" type="email" :full="true" />
        <div class="fm-sep">Akun login pembimbing</div>
        <x-field bag="guru" name="username" label="Username" />
        <x-field bag="guru" name="password" label="Kata Sandi" type="password" hint="Minimal 6 karakter" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Pembimbing</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Ubah Pembimbing ===== --}}
<div class="modal js-modal" id="modalGuruEdit" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Ubah Data Pembimbing</h3>
    <form method="POST" id="formGuruEdit" action="{{ $editAction('guru_edit', 'admin.kelola.guru.update') }}">
      @csrf
      @method('PUT')
      <input type="hidden" name="_id" value="{{ $eGE->any() ? old('_id') : '' }}">
      <div class="fm-grid">
        <x-field bag="guru_edit" name="nama" label="Nama Lengkap Pembimbing" :full="true" />
        <x-field bag="guru_edit" name="nip" label="NIP" />
        <x-field bag="guru_edit" name="no_telp" label="No. Telp" :required="false" />
        <x-field bag="guru_edit" name="email" label="Email" type="email" :full="true" />
        <div class="fm-sep">Akun login pembimbing</div>
        <x-field bag="guru_edit" name="username" label="Username" />
        <x-field bag="guru_edit" name="password" label="Kata Sandi Baru" type="password" :required="false" hint="Kosongkan jika tidak diubah" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Tambah Mitra DUDI ===== --}}
<div class="modal js-modal" id="modalMitra" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Mitra DUDI Baru</h3>
    <form method="POST" action="{{ route('admin.kelola.mitra.store') }}">
      @csrf
      <div class="fm-grid">
        <x-field bag="mitra" name="nama_instansi" label="Nama Instansi" :full="true" />
        <x-field bag="mitra" name="nama_pembimbing" label="Nama Mitra Dudi" />
        <x-field bag="mitra" name="no_telp" label="No. Telp" :required="false" />
        <div class="fm-field full">
          <label for="mitra-alamat">Alamat <i>*</i></label>
          <textarea id="mitra-alamat" name="alamat" class="fm-input {{ $eM->has('alamat') ? 'invalid' : '' }}" required>{{ $eM->any() ? old('alamat') : '' }}</textarea>
          @if ($eM->has('alamat'))<span class="fm-err">{{ $eM->first('alamat') }}</span>@endif
        </div>
        <x-field bag="mitra" name="latitude" label="Latitude" hint="Contoh: -7.6051000 (klik kanan lokasi di Google Maps)" />
        <x-field bag="mitra" name="longitude" label="Longitude" hint="Contoh: 111.9042000" />
        <div class="fm-sep">Akun login mitra</div>
        <x-field bag="mitra" name="username" label="Username" />
        <x-field bag="mitra" name="password" label="Kata Sandi" type="password" hint="Minimal 6 karakter" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Mitra</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Ubah Mitra DUDI ===== --}}
<div class="modal js-modal" id="modalMitraEdit" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Ubah Data Mitra DUDI</h3>
    <form method="POST" id="formMitraEdit" action="{{ $editAction('mitra_edit', 'admin.kelola.mitra.update') }}">
      @csrf
      @method('PUT')
      <input type="hidden" name="_id" value="{{ $eME->any() ? old('_id') : '' }}">
      <div class="fm-grid">
        <x-field bag="mitra_edit" name="nama_instansi" label="Nama Instansi" :full="true" />
        <x-field bag="mitra_edit" name="nama_pembimbing" label="Nama Mitra Dudi" />
        <x-field bag="mitra_edit" name="no_telp" label="No. Telp" :required="false" />
        <div class="fm-field full">
          <label for="mitra_edit-alamat">Alamat <i>*</i></label>
          <textarea id="mitra_edit-alamat" name="alamat" class="fm-input {{ $eME->has('alamat') ? 'invalid' : '' }}" required>{{ $eME->any() ? old('alamat') : '' }}</textarea>
          @if ($eME->has('alamat'))<span class="fm-err">{{ $eME->first('alamat') }}</span>@endif
        </div>
        <x-field bag="mitra_edit" name="latitude" label="Latitude" />
        <x-field bag="mitra_edit" name="longitude" label="Longitude" />
        <div class="fm-sep">Akun login mitra</div>
        <x-field bag="mitra_edit" name="username" label="Username" />
        <x-field bag="mitra_edit" name="password" label="Kata Sandi Baru" type="password" :required="false" hint="Kosongkan jika tidak diubah" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
@endsection