@extends('layouts.app')
@section('title', 'Dashboard Admin')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'admin.dashboard'],
        ['kelola', 'edit', 'Kelola Data', 'admin.kelola.index'],
        ['penempatan', 'building', 'Penempatan PKL', 'admin.penempatan.index'],
        ['monitoring', 'pin', 'Monitoring Presensi Global', 'admin.monitoring.index'],
        ['laporan', 'chart', 'Laporan & Rekap', 'admin.laporan.index'],
        ['jadwal', 'tag', 'Kelola Jadwal PKL', 'admin.jadwal.index'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', 'admin.penilaian.index'],
    ];
    $tabs = [
        'siswa'      => ['Data Siswa (NIS)', $stats['totalSiswa'], 'graduation'],
        'pembimbing' => ['Data Pembimbing', $stats['totalPb'], 'user-check'],
        'dudi'       => ['Mitra DUDI', $stats['totalDudi'], 'building'],
    ];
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
          <a href="{{ route($route) }}" class="{{ $key === 'dashboard' ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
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
      <form method="GET" action="{{ route('admin.dashboard') }}" class="search">
        <x-icon name="search" :size="16" />
        <input type="search" name="q" value="{{ $q }}" placeholder="Cari Siswa, NIS, Pembimbing, Mitra...">
        @foreach (request()->except(['q', 'page']) as $k => $v)
          @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
      </form>
      @php $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester); @endphp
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
      <section class="welcome-admin">
        <div class="welcome-row">
          <h1>Selamat Datang, {{ auth()->user()->name }}</h1>
          <p class="welcome-sub">Manajemen terpusat identitas siswa Praktik Kerja Lapangan (PKL), kuota guru pembimbing sekolah, data mitra DUDI, serta kontrol kredensial presensi mandiri.</p>
        </div>
        <div class="stats stats-4">
          <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL SISWA</span><span class="ico-sm blue"><x-icon name="users" :size="15" /></span></div>
            <div class="stat-val"><b>{{ $stats['totalSiswa'] }}</b><span class="mono">Siswa Terdaftar</span></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">PEMBIMBING AKTIF</span><span class="ico-sm"><x-icon name="user-check" :size="15" /></span></div>
            <div class="stat-val"><b>{{ $stats['totalPb'] }}</b><span class="mono">Guru Sekolah</span></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">MITRA DUDI</span><span class="ico-sm"><x-icon name="building" :size="15" /></span></div>
            <div class="stat-val"><b>{{ $stats['totalDudi'] }}</b><span class="mono">Perusahaan</span></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">PRESENSI HARI INI</span><span class="ico-sm green"><x-icon name="user-check" :size="15" /></span></div>
            <div class="stat-val"><b class="green">{{ $stats['hadir'] }}</b><span class="mono">/ {{ $stats['totalSiswa'] }} Hadir</span></div>
            <div class="mono mini"><span class="c-blue">{{ $stats['izin'] }} Izin</span> &bull; <span class="c-red">{{ $stats['alpha'] }} Alpha/Libur</span></div></div>
        </div>
      </section>

      <section class="card panel">
        <div class="tabs-row">
          <div class="tabs">
            @foreach ($tabs as $key => [$label, $count, $ico])
              <a href="{{ request()->fullUrlWithQuery(['tab' => $key, 'page' => null]) }}" class="tab {{ $key === $tab ? 'active' : '' }}">
                <x-icon :name="$ico" :size="14" /> {{ $label }} <span class="count">{{ $count }}</span>
              </a>
            @endforeach
          </div>
          @if ($tab !== 'siswa')
            <form method="GET" action="{{ route('admin.dashboard') }}" class="pill-select filter">
              <x-icon name="filter" :size="14" />
              @foreach (request()->except(['urut', 'page']) as $k => $v)
                @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
              @endforeach
              <select name="urut" onchange="this.form.submit()">
                <option value="az" @selected($urut === 'az')>Filter: Urutkan Nama (A - Z)</option>
                <option value="za" @selected($urut === 'za')>Filter: Urutkan Nama (Z - A)</option>
              </select>
            </form>
          @endif
        </div>
                @if ($tab === 'siswa')
          <form method="GET" action="{{ route('admin.dashboard') }}" class="filter-bar">
            @foreach (request()->except(['jurusan', 'mitra', 'guru', 'page']) as $k => $v)
              @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <span class="filter-label">Filter:</span>
            <select name="jurusan" class="sel" onchange="this.form.submit()">
              <option value="">Semua Kelas</option>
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
          </form>
        @endif

        <div class="table-wrap">
          <table class="tbl center">
            <thead>
              @if ($tab === 'siswa')
                <tr><th>NIS &amp; Siswa</th><th>Kelas / Jurusan</th><th>Lokasi Mitra PKL</th><th>Pembimbing Sekolah</th></tr>
              @elseif ($tab === 'pembimbing')
                <tr><th>Nama &amp; NIP</th><th>Email</th><th>No. Telp</th><th>Siswa Bimbingan</th></tr>
              @else
                <tr><th>Nama Perusahaan</th><th>Nama Pembimbing</th><th>Alamat</th><th>No. Telp</th><th>Siswa Magang</th></tr>
              @endif
            </thead>
            <tbody>
              @forelse ($rows as $x)
                <tr>
                  @if ($tab === 'siswa')
                    <td><div class="person"><div><b>{{ $x->nama }}</b><small>NIS: {{ $x->nisn }}</small></div></div></td>
                    <td class="strong">{{ $x->kelas }}</td>
                    <td class="strong">{{ $x->nama_perusahaan ?? '-' }}</td>
                    <td>{{ $x->pembimbing ?? '-' }}</td>
                  @elseif ($tab === 'pembimbing')
                    <td><div class="person"><div><b>{{ $x->nama }}</b><small>NIP: {{ $x->nip }}</small></div></div></td>                    <td>{{ $x->email }}</td>
                    <td class="mono">{{ $x->telp }}</td>
                    <td class="strong">{{ $x->jml }} siswa</td>
                  @else
                    <td class="strong">{{ $x->nama_perusahaan }}</td>
                    <td class="strong">{{ $x->nama_pembimbing ?? '-' }}</td>
                    <td>{{ $x->alamat }}</td>
                    <td class="mono">{{ $x->telp }}</td>
                    <td class="strong">{{ $x->jml }} siswa</td>
                  @endif
                </tr>
              @empty
                <tr><td colspan="4" class="empty">Data tidak ditemukan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @include('admin._pagination')
      </section>
    </main>
  </div>
</div>
@endsection
