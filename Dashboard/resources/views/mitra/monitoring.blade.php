@extends('layouts.app')
@section('title', 'Monitoring Presensi')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'mitra.dashboard'],
        ['monitoring', 'pin', 'Monitoring Presensi', Null /*'mitra.monitoring'*/],
        ['jadwal', 'calendar', 'Kelola Jadwal PKL', Null/*'mitra.jadwal'*/],
        ['penilaian', 'star', 'Penilaian Siswa PKL', Null/*'mitra.penilaian'*/],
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
      <form method="GET" action="{{ route('mitra.monitoring') }}" class="search">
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
      <section class="card welcome mt-welcome">
        <div class="welcome-left">
          <span class="w-ico"><x-icon name="building" :size="22" /></span>
          <div>
            <h1>Monitoring Presensi &mdash; Mitra DUDI</h1>
            <small>No Telp. {{ $mitra->no_telp ?? '-' }}</small>
            <small>Pantau riwayat kehadiran harian, lokasi presensi, dan kelola status absensi siswa PKL secara real-time.</small>
          </div>
        </div>
        <div class="welcome-mid">
          <h1>{{ $mitra->nama_instansi }}</h1>
          <small>Alamat: {{ $mitra->alamat }}</small>
        </div>
      </section>

      @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
      @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

      <div class="stats stats-5">
        <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL BIMBINGAN</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa Terdaftar</span></div></div>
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
        <form method="GET" action="{{ route('mitra.monitoring') }}" class="filter-bar">
          @foreach (request()->except(['tanggal', 'status', 'page']) as $k => $v)
            @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
          @endforeach
          <span class="filter-label">Filter:</span>
          <input type="date" name="tanggal" class="sel" value="{{ $tgl }}" max="{{ $hariIni }}" onchange="this.form.submit()">
          <select name="status" class="sel" onchange="this.form.submit()">
            @foreach ($opsiStatus as $k => $v)<option value="{{ $k }}" @selected($k === $status)>Filter: {{ $v }}</option>@endforeach
          </select>
        </form>

        <div class="table-wrap">
          <table class="tbl mon-table">
            <thead>
              <tr><th>Siswa</th><th>Waktu Presensi</th><th>Radius</th><th>Status Presensi</th><th style="text-align:right">Aksi</th></tr>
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
                    @if ($r->masuk)
                      <span class="wk">{{ $r->masuk }} WIB
                        @if ($r->status === 'hadir')<span class="tag ok">(Masuk)</span>@elseif ($r->status === 'terlambat')<span class="tag late">(Terlambat)</span>@endif
                      </span>
                      @if ($r->status === 'izin')
                        @if ($r->ket)<span class="sub">{{ $r->ket }}</span>@endif
                      @elseif ($r->pulang)
                        <span class="wk">{{ $r->pulang }} WIB <span class="tag ok">(Pulang)</span></span>
                      @else
                        <span class="sub">Belum Pulang</span>
                      @endif
                    @elseif ($r->status === 'izin' && $r->ket)
                      <span class="sub">{{ $r->ket }}</span>
                    @else
                      <span class="dash">----------</span>
                    @endif
                  </td>
                  <td>
                    @if (in_array($r->status, ['hadir', 'terlambat'], true) && $r->jarak !== null)
                      <span class="wk">{{ round($r->jarak) }} m</span>
                      <span class="note {{ $r->akurat ? 'ok' : 'late' }}">{{ $r->akurat ? 'Dalam Radius' : 'Luar Radius' }}</span>
                    @else
                      <span class="dash">----------</span>
                    @endif
                  </td>
                  <td><span class="badge {{ $badge[$r->status][0] }}">&bull; {{ $badge[$r->status][1] }}</span></td>
                  <td class="aksi">
                    <div class="aksi-btns">
                      <button type="button" class="btn-detail" data-detail="{{ json_encode($r->detail) }}">Detail</button>
                      <button type="button" class="btn-edit-status" data-status-edit
                              data-action="{{ route('mitra.presensi.status', $r->id) }}"
                              data-nama="{{ $r->nama }}" data-status="{{ $r->raw }}" data-catatan="{{ $r->catatanAsli }}">
                        <x-icon name="pencil" :size="13" /> Edit Status
                      </button>
                    </div>
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="empty">Tidak ada data siswa bimbingan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @include('admin._pagination')
      </section>
    </main>
  </div>
</div>

{{-- Pop up detail presensi (foto, radius, surat dokter) --}}
<div class="modal" id="presensiModal" hidden>
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="pmTitle">
    <button type="button" class="modal-x" data-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="pmTitle">Detail Presensi</h3>
    <div id="pmBody"></div>
  </div>
</div>

{{-- Pop up edit status --}}
<div class="modal js-modal" id="modalStatus" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Edit Status Presensi</h3>
    <p class="del-text">Ubah status presensi <b id="statusNama"></b> pada {{ \Carbon\Carbon::parse($tgl)->format('d/m/Y') }}.</p>
    <form method="POST" id="formStatus" action="">
      @csrf
      @method('PUT')
      <input type="hidden" name="tanggal" value="{{ $tgl }}">
      <div class="fm-grid" style="grid-template-columns:1fr;margin-top:14px">
        <div class="fm-field">
          <label for="st-status">Status Presensi <i>*</i></label>
          <select id="st-status" name="status_kehadiran" class="fm-input" required>
            <option value="">Pilih status...</option>
            <option value="hadir">Hadir</option>
            <option value="izin">Izin</option>
            <option value="sakit">Sakit</option>
            <option value="alpha">Alpha</option>
          </select>
          <span class="fm-hint">Status "Terlambat" dihitung otomatis dari jam masuk siswa.</span>
        </div>
        <div class="fm-field">
          <label for="st-catatan">Alasan / Catatan</label>
          <textarea id="st-catatan" name="catatan" class="fm-input" maxlength="500"></textarea>
          <span class="fm-hint">Wajib diisi untuk izin, sakit, atau alpha.</span>
        </div>
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Status</button>
      </div>
    </form>
  </div>
</div>
@endsection