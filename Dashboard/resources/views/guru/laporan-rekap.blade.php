@extends('layouts.app')
@section('title', 'Laporan & Rekap')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'guru.dashboard'],
        ['monitoring', 'check-circle', 'Monitoring Presensi', 'guru.monitoring.index'],
        ['laporan', 'file-text', 'Laporan & Rekap', 'guru.laporan.index'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', Null /*'guru.penilaian'*/],
    ];
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
    $keep = request()->only(['q', 'periode', 'per']);
    $paramExport = request()->except(['page', 'per']);
@endphp

@section('body')
<div class="app">
  <aside class="sidebar">
    <div class="brand">
    <img src="{{ asset('images/Logo_PKLin.png') }}" alt="Logo Sekolah" class="brand-logo">
    <span>Presensi<br>PKLin</span>
    </div>
    <div class="side-label">ADMINISTRASI</div>
    <nav class="side-nav">
      @foreach ($menu as [$key, $ico, $label, $route])
        @if ($route)
          <a href="{{ route($route) }}" class="{{ $key === 'laporan' ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
        @else
          <a href="#" data-soon><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
        @endif
      @endforeach
    </nav>
    <div class="side-bottom">
      <a href="#" data-soon><x-icon name="settings" :size="17" /><span>Pengaturan Sistem</span></a>
      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="linklike"><x-icon name="logout" :size="20" /><span>Logout</span></button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <form method="GET" action="{{ route('guru.laporan.index') }}" class="search">
        <x-icon name="search" :size="16" />
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari Siswa, NISN, Pembimbing, Mitra...">
        @foreach (request()->except(['q', 'page']) as $k => $v)
          @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
      </form>

      <div class="topbar-right">
        <div class="ta-dropdown" id="taDropdown">
          <button type="button" class="ta-chip" data-ta-toggle aria-haspopup="listbox" aria-expanded="false">
            <x-icon name="graduation" :size="16" />
            <span>{{ $periodeDipilih ? $taLabel($periodeDipilih) : 'Belum ada periode' }}</span>
            <x-icon name="chevron-down" :size="14" />
          </button>
          <ul class="ta-menu" role="listbox" hidden>
            @forelse ($periodeList as $p)
              <li>
                <a href="{{ request()->fullUrlWithQuery(['periode' => $p->id, 'page' => null]) }}"
                   class="{{ $periodeDipilih && $p->id === $periodeDipilih->id ? 'active' : '' }}" role="option">
                  <span>{{ $taLabel($p) }}</span>
                  @if ($periodeDipilih && $p->id === $periodeDipilih->id)<x-icon name="check" :size="14" />@endif
                </a>
              </li>
            @empty
              <li class="ta-empty">Belum ada periode</li>
            @endforelse
          </ul>
        </div>
        <div class="clock-chip"><x-icon name="clock" :size="16" /><span>Hari ini, <b id="clock">--:--:--</b> WIB</span>
          <button type="button" class="refresh" data-refresh aria-label="Muat ulang"><x-icon name="refresh" :size="15" /></button></div>
      </div>
    </header>

    <main class="content">
      <div class="page-head">
        <div>
          <h1 class="page-title">Laporan &amp; Rekap</h1>
          <p class="page-sub">Rekapitulasi kumulatif kehadiran, keterlambatan, izin, dan ketidakhadiran siswa bimbingan PKL untuk evaluasi berkala dan laporan administrasi.</p>
        </div>
        <div class="head-actions">
          <a class="btn-outline" href="{{ route('guru.laporan.excel', $paramExport) }}"><x-icon name="file-text" :size="16" class="ico-green" /> Ekspor Excel</a>
          <a class="btn-primary" href="{{ route('guru.laporan.cetak', $paramExport) }}" target="_blank" rel="noopener"><x-icon name="printer" :size="16" /> Cetak PDF</a>
        </div>
      </div>

      <div class="stats stats-5">
        <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL BIMBINGAN</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa Terdaftar</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">MITRA DUDI</span><span class="stat-ico grey"><x-icon name="building" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['mitra'] }}</b><span>Perusahaan</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">RATA-RATA KEHADIRAN</span><span class="stat-ico green"><x-icon name="chart" :size="18" /></span></div>
          <div class="stat-val"><b class="green">{{ $stats['rata'] !== null ? number_format($stats['rata'], 1, ',', '.') . '%' : '-' }}</b><span>Periode Aktif</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">IZIN / SAKIT</span><span class="stat-ico amber"><x-icon name="file-text" :size="18" /></span></div>
          <div class="stat-val"><b class="c-amber">{{ $stats['izin'] }}</b><span>Hari Tercatat</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">ALPHA</span><span class="stat-ico red"><x-icon name="alert" :size="18" /></span></div>
          <div class="stat-val"><b class="c-red">{{ $stats['alpha'] }}</b><span>Tanpa Keterangan</span></div></div>
      </div>

      <section class="card panel">
        <form method="GET" action="{{ route('guru.laporan.index') }}" class="filter-bar">
          @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
          <span class="filter-label">Filter Rekap:</span>
          <input type="month" name="bulan" class="sel" value="{{ $bulan }}" max="{{ $hariIni->format('Y-m') }}" onchange="this.form.submit()">
          <select name="mitra" class="sel" onchange="this.form.submit()">
            <option value="">Semua Mitra DUDI</option>
            @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
          </select>
        </form>

        <div class="table-wrap">
          <table class="tbl rk-table">
            <thead>
              <tr><th>Siswa</th><th>Mitra DUDI &amp; Pembimbing</th><th class="num">Hadir</th><th class="num">Terlambat</th><th class="num">Izin/Sakit</th><th class="num">Alpha</th><th class="num">Kehadiran</th><th class="aksi">Aksi</th></tr>
            </thead>
            <tbody>
              @forelse ($rows as $r)
                <tr>
                  <td>
                    <b>{{ $r->nama }}</b>
                    <span class="sub">NISN: {{ $r->nis }}</span>
                    <span class="sub">{{ $r->kelas }}</span>
                  </td>
                  <td>
                    <b>{{ $r->mitra ?? '-' }}</b>
                    <span class="sub">Dudi: {{ $r->dudi ?? '-' }}</span>
                    <span class="sub">{{ $r->alamat ?? '-' }}</span>
                  </td>
                  <td class="num n-green">{{ $r->hadir }} Hari</td>
                  <td class="num n-amber">{{ $r->terlambat }} Kali</td>
                  <td class="num n-blue">{{ $r->izin }} Hari</td>
                  <td class="num {{ $r->alpha > 0 ? 'n-red' : 'n-grey' }}">{{ $r->alpha }} Hari</td>
                  <td class="num"><span class="pct pct-{{ $r->kelasPct }}">{{ $r->persenLabel }}</span></td>
                  <td class="aksi"><button type="button" class="btn-detail" data-rekap="{{ json_encode($r->detail) }}">Detail</button></td>
                </tr>
              @empty
                <tr><td colspan="8" class="empty">Tidak ada siswa yang cocok dengan filter ini.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @include('admin._pagination')
      </section>
    </main>
  </div>
</div>

<div class="modal" id="rekapModal" hidden>
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="rkTitle">
    <button type="button" class="modal-x" data-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="rkTitle">Detail Rekap Presensi</h3>
    <div id="rkBody"></div>
  </div>
</div>
@endsection