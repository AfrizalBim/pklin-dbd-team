@extends('layouts.admin', ['active' => 'penilaian'])
@section('title', 'Penilaian Siswa PKL')

@php
    $paramExport = request()->except(['page', 'per']);
    $keep = request()->only(['q', 'periode', 'per']);
@endphp

@section('content')
  <div class="page-head">
    <div>
      <h1 class="page-title">Penilaian Siswa PKL</h1>
      <p class="page-sub">Rekapitulasi nilai kompetensi teknis, kedisiplinan, dan laporan akhir siswa PKL dari pembimbing DUDI dan sekolah.</p>
    </div>
    <div class="head-actions">
      <a class="btn-outline" href="{{ route('admin.penilaian.excel', $paramExport) }}"><x-icon name="file-text" :size="16" class="ico-green" /> Ekspor Excel</a>
      <a class="btn-primary" href="{{ route('admin.penilaian.cetak', $paramExport) }}" target="_blank" rel="noopener"><x-icon name="printer" :size="16" /> Cetak PDF</a>
    </div>
  </div>

  @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
  @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

  <div class="stats stats-4 mon-stats">
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL SISWA DINILAI</span><span class="stat-ico blue"><x-icon name="star" :size="18" /></span></div>
      <div class="stat-val"><b class="c-blue">{{ $stats['dinilai'] }}</b><span>Siswa</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">NILAI BELUM DIINPUT</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
      <div class="stat-val"><b class="c-amber">{{ $stats['belum'] }}</b><span>Siswa</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">RATA-RATA NILAI PKL</span><span class="stat-ico green"><x-icon name="check-circle" :size="18" /></span></div>
      <div class="stat-val"><b class="green">{{ $stats['rata'] }}</b><span>Skala 100</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">PREDIKAT SANGAT BAIK (A)</span><span class="stat-ico red"><x-icon name="sparkles" :size="18" /></span></div>
      <div class="stat-val"><b class="c-red">{{ $stats['sangatBaik'] }}</b><span>Siswa</span></div></div>
  </div>

  <section class="card panel">
    <form method="GET" action="{{ route('admin.penilaian.index') }}" class="filter-bar">
      @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter:</span>
      <select name="kelas" class="sel" onchange="this.form.submit()">
        <option value="">Semua Kelas</option>
        @foreach ($kelasList as $k)<option value="{{ $k }}" @selected($k === $kelas)>{{ $k }}</option>@endforeach
      </select>
      <select name="mitra" class="sel" onchange="this.form.submit()">
        <option value="">Semua Mitra DUDI</option>
        @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
      </select>
      <select name="guru" class="sel" onchange="this.form.submit()">
        <option value="">Semua Pembimbing</option>
        @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) $guruId === $g->id)>{{ $g->nama }}</option>@endforeach
      </select>
      <button type="button" class="btn-primary" data-modal-open="modalSkala"><x-icon name="plus" :size="16" /> Input Bobot Nilai</button>
    </form>

    <div class="table-wrap">
      <table class="tbl pg-table">
        <thead>
          <tr><th>Siswa</th><th>Mitra DUDI &amp; Pembimbing</th><th class="c">Nilai Dudi</th><th class="c">Nilai Akhir &amp; Predikat</th><th class="aksi">Aksi</th></tr>
        </thead>
        <tbody>
          @forelse ($rows as $r)
            <tr>
              <td>
                <b>{{ $r->nama }}</b>
                <span class="sub">NIS: {{ $r->nis }} &middot; {{ $r->kelas }}</span>
              </td>
              <td>
                <b>{{ $r->mitra ?? '-' }}</b>
                <span class="sub">Pembimbing: {{ $r->dudi ?? '-' }}</span>
              </td>
              <td class="c strong">@if ($r->sudah){{ $r->nilaiDudi }}@else<span class="dash">-----</span>@endif</td>
              <td class="c">
                @if ($r->sudah)
                  <span class="pd pd-{{ $r->predikat }}">{{ $r->akhir }} &mdash; {{ $r->predikat }} ({{ $r->predikatLabel }})</span>
                @else
                  <span class="pd pd-belum">Nilai Belum Diinput</span>
                @endif
              </td>
              <td class="aksi">
                <div class="aksi-btns">
                  <button type="button" class="btn-primary sm" data-nilai-detail="{{ json_encode($r->detail) }}">Detail</button>
                  <button type="button" class="btn-outline sm" data-nilai-edit data-judul="{{ $r->sudah ? 'Edit Nilai' : 'Input Nilai' }}"
                          data-action="{{ route('admin.penilaian.simpan', $r->id) }}" data-nama="{{ $r->nama }}"
                          data-nilai="{{ json_encode($r->edit) }}"><x-icon name="pencil" :size="14" /> Edit Nilai</button>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="empty">Tidak ada data siswa yang cocok dengan filter ini.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
{{-- ===== Pop up detail nilai (kode sama dengan halaman mitra) ===== --}}
<div class="modal js-modal" id="modalNilaiDetail" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Detail Penilaian Siswa</h3>
    <div id="nilaiDetailBody"></div>
  </div>
</div>

{{-- ===== Pop up input / edit nilai (kode sama dengan halaman mitra) ===== --}}
<div class="modal js-modal" id="modalNilai" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="nilaiJudul">Input Nilai</h3>
    <p class="del-text">Penilaian untuk <b id="nilaiNama"></b>. Isi nilai tiap aspek dengan skala 0 sampai 100.</p>
    <form method="POST" id="formNilai" action="">
      @csrf
      @method('PUT')
      <div class="fm-grid" style="margin-top:14px">
        @foreach ($aspek as $a)
          <div class="fm-field">
            <label for="nl-{{ $a->id }}">{{ $a->nama_aspek }} <i>*</i></label>
            <input id="nl-{{ $a->id }}" name="nilai[{{ $a->id }}]" type="number" min="0" max="100" step="0.01" class="fm-input" required>
            <span class="fm-hint">Bobot {{ rtrim(rtrim(number_format((float) $a->bobot, 2, '.', ''), '0'), '.') }}%</span>
          </div>
        @endforeach
        <div class="fm-field full">
          <label for="nl-catatan">Catatan</label>
          <textarea id="nl-catatan" name="catatan" class="fm-input" maxlength="1000" placeholder="Catatan umum untuk siswa (opsional)"></textarea>
        </div>
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Nilai</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Pop up input bobot nilai (skala predikat A-E) ===== --}}
<div class="modal js-modal" id="modalSkala" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Input Bobot Nilai</h3>
    <p class="del-text">Tentukan nilai minimum tiap predikat. Perubahan berlaku untuk semua siswa dan mitra, dan predikat yang sudah ada dihitung ulang.</p>
    <form method="POST" action="{{ route('admin.penilaian.skala') }}">
      @csrf
      @method('PUT')
      <div class="skala-grid">
        <span class="hd">Predikat</span><span class="hd">Nilai minimum</span><span class="hd">Keterangan</span>
        @foreach (['A', 'B', 'C', 'D'] as $p)
          <span class="pd pd-{{ $p }}">{{ $p }}</span>
          <input type="number" name="min[{{ $p }}]" min="1" max="100" step="0.01" class="fm-input js-skala"
                 value="{{ rtrim(rtrim(number_format($skala[$p], 2, '.', ''), '0'), '.') }}" required aria-label="Nilai minimum {{ $p }}">
          <span class="skala-note">{{ \App\Support\Predikat::label($p) }}</span>
        @endforeach
        <span class="pd pd-E">E</span>
        <input type="text" class="fm-input" value="di bawah batas D" disabled aria-label="Predikat E otomatis">
        <span class="skala-note">{{ \App\Support\Predikat::label('E') }}</span>
      </div>
      <div class="skala-cek" id="skalaCek"></div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary" id="skalaSimpan">Simpan Bobot</button>
      </div>
    </form>
  </div>
</div>
@endsection