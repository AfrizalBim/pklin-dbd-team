@extends('layouts.app')

@php
    $active = $active ?? 'dashboard';
    $periodeList = $periodeList ?? collect();
    $periodeDipilih = $periodeDipilih ?? null;
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'admin.dashboard'],
        ['kelola', 'user-plus', 'Kelola Data', 'admin.kelola.index'],
        ['penempatan', 'building', 'Penempatan PKL', 'admin.penempatan.index'],
        ['monitoring', 'pin', 'Monitoring Presensi Global', 'admin.monitoring.index'],
        ['laporan', 'chart', 'Laporan & Rekap', 'admin.laporan.index'],
        ['jadwal', 'tag', 'Kelola Jadwal PKL', 'admin.jadwal.index'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', Null/*'admin.penilaian.index'*/],
    ];
@endphp

@section('body')
<div class="app">
  <aside class="sidebar">
    <x-brand />
    <div class="side-label">ADMINISTRASI</div>
    <nav class="side-nav">
      @foreach ($menu as [$key, $ico, $label, $route])
        @if ($route)
          <a href="{{ route($route) }}" class="{{ $key === $active ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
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
      <form method="GET" action="{{ url()->current() }}" class="search">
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
      @yield('content')
    </main>
  </div>
</div>
@yield('modals')
@endsection