@extends('layouts.app')
@section('title', 'Monitoring Presensi')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'guru.dashboard'],
        ['monitoring', 'check-circle', 'Monitoring Presensi', 'guru.monitoring.index'],
        ['laporan', 'file-text', 'Laporan & Rekap', 'guru.laporan.index'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', 'guru.penilaian.index'],
    ];
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
    $opsiStatus = [
        '' => 'Semua Status', 'hadir' => 'Hadir', 'terlambat' => 'Terlambat',
        'izin' => 'Izin / Sakit', 'belum' => 'Belum Presensi', 'alpha' => 'Alpha',
    ];
    $badge = [
        'hadir' => ['b-hadir', 'HADIR'], 'terlambat' => ['b-telat', 'TERLAMBAT'], 'izin' => ['b-izin', 'IZIN SAKIT'],
        'belum' => ['b-belum', 'BELUM PRESENSI'], 'alpha' => ['b-alpha', 'ALPHA'],
    ];
    $labelHadir = $tgl === $hariIni ? 'HADIR HARI INI' : 'HADIR';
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
          <a href="{{ route($route) }}" class="{{ $key === 'monitoring' ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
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
      <form method="GET" action="{{ route('guru.monitoring.index') }}" class="search">
        <x-icon name="search" :size="16" />
        <input type="search" name="q" value="{{ $q }}" placeholder="Cari Siswa, NISN, Pembimbing, Mitra...">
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
      <section class="card pb-welcome">
        <h1>Monitoring Presensi</h1>
        <p>Pemantauan kehadiran harian, lokasi radius GPS, serta status ketepatan waktu dan izin siswa bimbingan PKL.</p>
      </section>

      <div class="stats stats-6">
        <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL BIMBINGAN</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa Terdaftar</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">MITRA DUDI</span><span class="stat-ico grey"><x-icon name="building" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['mitra'] }}</b><span>Perusahaan</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">{{ $labelHadir }}</span><span class="stat-ico green"><x-icon name="shield" :size="18" /></span></div>
          <div class="stat-val"><b class="green">{{ $stats['hadir'] }}</b><span>/ {{ $stats['total'] }} Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">IZIN / SAKIT</span><span class="stat-ico blue"><x-icon name="file-text" :size="18" /></span></div>
          <div class="stat-val"><b class="c-blue">{{ $stats['izin'] }}</b><span>Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">BELUM PRESENSI</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
          <div class="stat-val"><b class="c-amber">{{ $stats['belum'] }}</b><span>Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">ALPHA</span><span class="stat-ico red"><x-icon name="alert" :size="18" /></span></div>
          <div class="stat-val"><b class="c-red">{{ $stats['alpha'] }}</b><span>Siswa</span></div></div>
      </div>

      <section class="card panel">
        <form method="GET" action="{{ route('guru.monitoring.index') }}" class="filter-bar">
          @foreach (request()->except(['tanggal', 'kelas', 'mitra', 'status', 'page']) as $k => $v)
            @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
          @endforeach
          <span class="filter-label">Filter:</span>
          <input type="date" name="tanggal" class="sel" value="{{ $tgl }}" max="{{ $hariIni }}" onchange="this.form.submit()">
          <select name="kelas" class="sel" onchange="this.form.submit()">
            <option value="">Semua Kelas / Jurusan</option>
            @foreach ($kelasList as $k)<option value="{{ $k }}" @selected($k === $kelas)>{{ $k }}</option>@endforeach
          </select>
          <select name="mitra" class="sel" onchange="this.form.submit()">
            <option value="">Semua Mitra DUDI</option>
            @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
          </select>
          <select name="status" class="sel" onchange="this.form.submit()">
            @foreach ($opsiStatus as $k => $v)<option value="{{ $k }}" @selected($k === $status)>{{ $v }}</option>@endforeach
          </select>
        </form>

        <div class="table-wrap">
          <table class="tbl mon-table pb-table">
            <thead>
              <tr><th>Siswa</th><th>Penempatan Industri</th><th>Waktu Presensi</th><th>Radius</th><th>Status Presensi</th><th>Keterangan</th></tr>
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
                    <span class="sub">DUDI: {{ $r->dudi ?? '-' }}</span>
                    <span class="sub">{{ $r->alamat ?? '-' }}</span>
                  </td>
                  <td>
                    @if ($r->masuk)
                      <span class="wt">{{ $r->masuk }} WIB</span>
                      @if ($r->status === 'hadir')<span class="lb ok">Tepat Waktu</span>
                      @elseif ($r->status === 'terlambat')<span class="lb late">(Terlambat)</span>
                      @elseif ($r->status === 'izin' && $r->ket)<span class="lb muted">{{ $r->ket }}</span>@endif
                      @if (in_array($r->status, ['hadir', 'terlambat'], true))
                        @if ($r->pulang)
                          <span class="wt">{{ $r->pulang }} WIB</span><span class="lb info">Pulang</span>
                        @else
                          <span class="lb muted">Belum Pulang</span>
                        @endif
                      @endif
                    @elseif ($r->status === 'izin' && $r->ket)
                      <span class="lb muted">{{ $r->ket }}</span>
                    @else
                      <span class="dash">----------</span>
                    @endif
                  </td>
                  <td>
                    @if (in_array($r->status, ['hadir', 'terlambat'], true) && $r->jarak !== null)
                      <span class="wt">Radius {{ round($r->jarak) }} m</span>
                      <span class="lb {{ $r->akurat ? 'ok' : 'late' }}">{{ $r->akurat ? 'Akurat' : 'Di luar radius' }}</span>
                    @else
                      <span class="dash">----------</span>
                    @endif
                  </td>
                  <td><span class="badge {{ $badge[$r->status][0] }}">&bull; {{ $badge[$r->status][1] }}</span></td>
                  <td><button type="button" class="btn-detail" data-detail="{{ json_encode($r->detail) }}">Detail</button></td>
                </tr>
              @empty
                <tr><td colspan="6" class="empty">Tidak ada data siswa bimbingan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @include('admin._pagination')
      </section>
    </main>
  </div>
</div>

<div class="modal" id="presensiModal" hidden>
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="pmTitle">
    <button type="button" class="modal-x" data-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="pmTitle">Detail Presensi</h3>
    <div id="pmBody"></div>
  </div>
</div>
@endsection