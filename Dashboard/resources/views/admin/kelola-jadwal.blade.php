@extends('layouts.admin', ['active' => 'jadwal'])
@section('title', 'Kelola Jadwal PKL')

@php
    $keep = request()->only(['q', 'periode', 'per']);
@endphp

@section('content')
  <div>
    <h1 class="page-title">Kelola Jadwal PKL</h1>
    <p class="page-sub">Atur jadwal masuk dan keluar, hari operasional, toleransi keterlambatan, radius, serta status lokasi PKL.</p>
  </div>

  @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
  @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

  <div class="stats stats-3 jd-stats">
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL MITRA DUDI</span><span class="stat-ico grey"><x-icon name="building" :size="18" /></span></div>
      <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Mitra</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">SUDAH TERJADWAL</span><span class="stat-ico green"><x-icon name="check-circle" :size="18" /></span></div>
      <div class="stat-val"><b class="green">{{ $stats['sudah'] }}</b><span>Mitra</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">BELUM TERJADWAL</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
      <div class="stat-val"><b class="c-amber">{{ $stats['belum'] }}</b><span>Mitra</span></div></div>
  </div>

  <section class="card panel">
    <form method="GET" action="{{ route('admin.jadwal.index') }}" class="filter-bar">
      @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter:</span>
      <select name="guru" class="sel" onchange="this.form.submit()">
        <option value="">Semua Pembimbing Sekolah</option>
        @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) $guruId === $g->id)>{{ $g->nama }}</option>@endforeach
      </select>
      <select name="status" class="sel" onchange="this.form.submit()">
        <option value="">Semua Status Jadwal</option>
        <option value="sudah" @selected($status === 'sudah')>Sudah Terjadwal</option>
        <option value="belum" @selected($status === 'belum')>Belum Terjadwal</option>
      </select>
    </form>

    <div class="table-wrap">
      <table class="tbl kj-table">
        <thead>
          <tr><th>Lokasi PKL</th><th class="c">Nama DUDI</th><th class="c">Nama Pembimbing</th><th class="c">Total Siswa</th><th class="c">Status</th><th class="aksi">Aksi</th></tr>
        </thead>
        <tbody>
          @forelse ($rows as $r)
            <tr>
              <td><b>{{ $r->nama }}</b><span class="sub">{{ $r->alamat }}</span></td>
              <td class="c">{{ $r->dudi ?? '-' }}</td>
              <td class="c">{{ $r->guru }}</td>
              <td class="c">{{ $r->jml }} Siswa</td>
              <td class="c">
                @if ($r->terjadwal)<span class="badge b-hadir">&bull; Sudah Terjadwal</span>
                @else<span class="badge b-telat">&bull; Belum Terjadwal</span>@endif
              </td>
              <td class="aksi">
                <div class="aksi-btns">
                  <button type="button" class="btn-outline sm" data-mitra-jadwal="{{ json_encode($r->detail) }}">Detail</button>
                  <a class="btn-edit-soft" href="{{ route('admin.jadwal.edit', $r->id) }}">Edit</a>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="empty">Tidak ada mitra yang cocok dengan filter ini.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
<div class="modal js-modal" id="modalMitraJadwal" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Detail Jadwal Lokasi PKL</h3>
    <div id="mitraJadwalBody"></div>
  </div>
</div>
@endsection