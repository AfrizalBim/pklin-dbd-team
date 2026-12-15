@extends('layouts.app')
@section('title', 'Penilaian Siswa PKL')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'mitra.dashboard'],
        ['monitoring', 'pin', 'Monitoring Presensi', 'mitra.monitoring'],
        ['jadwal', 'calendar', 'Kelola Jadwal PKL', 'mitra.jadwal'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', 'mitra.penilaian'],
    ];
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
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
          <a href="{{ route($route) }}" class="{{ $key === 'penilaian' ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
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
      <form method="GET" action="{{ route('mitra.penilaian') }}" class="search">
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
            <h1>Penilaian Siswa PKL &mdash; Mitra DUDI</h1>
            <small>No Telp. {{ $mitra->no_telp ?? '-' }}</small>
            <small>Kelola dan pantau rekapitulasi penilaian aspek kedisiplinan, keterampilan, dan etika kerja siswa PKL.</small>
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
        <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL SISWA BIMBINGAN</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa Terdaftar</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">SUDAH DINILAI</span><span class="stat-ico green"><x-icon name="check-circle" :size="18" /></span></div>
          <div class="stat-val"><b class="green">{{ $stats['sudah'] }}</b><span>/ {{ $stats['total'] }} Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">BELUM DINILAI</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
          <div class="stat-val"><b class="c-amber">{{ $stats['belum'] }}</b><span>Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">RATA-RATA NILAI PKL</span><span class="stat-ico blue"><x-icon name="star" :size="18" /></span></div>
          <div class="stat-val"><b class="c-blue">{{ $stats['rata'] }}</b><span>Skala 100</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">PREDIKAT SANGAT BAIK (A)</span><span class="stat-ico red"><x-icon name="sparkles" :size="18" /></span></div>
          <div class="stat-val"><b class="c-red">{{ $stats['sangatBaik'] }}</b><span>Siswa</span></div></div>
      </div>

      <section class="card panel">
        <form method="GET" action="{{ route('mitra.penilaian') }}" class="filter-bar">
          @foreach (request()->except(['status', 'predikat', 'page']) as $k => $v)
            @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
          @endforeach
          <span class="filter-label">Filter:</span>
          <select name="status" class="sel" onchange="this.form.submit()">
            <option value="">Semua Status</option>
            <option value="sudah" @selected($status === 'sudah')>Sudah Dinilai</option>
            <option value="belum" @selected($status === 'belum')>Belum Dinilai</option>
          </select>
          <select name="predikat" class="sel" onchange="this.form.submit()">
            <option value="">Semua Predikat</option>
            @foreach ($predikatList as $k => $v)<option value="{{ $k }}" @selected($predikat === $k)>{{ $k }} ({{ $v }})</option>@endforeach
          </select>
        </form>

        <div class="table-wrap pn-wrap">
          <table class="tbl pn-table">
            <thead>
              <tr>
                <th>Siswa</th>
                @foreach ($aspek as $a)<th class="c">{{ $a->nama_aspek }}</th>@endforeach
                <th class="c">Nilai Dudi</th>
                <th class="c">Status Penilaian</th>
                <th class="c">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($rows as $r)
                <tr>
                  <td>
                    <b>{{ $r->nama }}</b>
                    <span class="sub">NISN: {{ $r->nis }}</span>
                    <span class="sub">{{ $r->kelas }}</span>
                  </td>
                  @foreach ($aspek as $a)
                    <td class="c strong">@if ($r->nilai[$a->id] !== null){{ $r->nilai[$a->id] }}@else<span class="dash">----</span>@endif</td>
                  @endforeach
                  <td class="c">
                    @if ($r->sudah)
                      <b>{{ $r->akhir }}</b><span class="sub">Predikat: {{ $r->predikat }}</span>
                    @else
                      <span class="dash">----------</span>
                    @endif
                  </td>
                  <td class="c">
                    @if ($r->sudah)<span class="badge b-hadir">&bull; SUDAH DINILAI</span>
                    @else<span class="badge b-telat">&bull; BELUM DINILAI</span>@endif
                  </td>
                  <td class="c">
                    <div class="aksi-btns aksi-center">
                      @if ($r->sudah)
                        <button type="button" class="btn-outline sm" data-nilai-detail="{{ json_encode($r->detail) }}"><x-icon name="eye" :size="14" /> Detail</button>
                        <button type="button" class="btn-primary sm" data-nilai-edit data-judul="Edit Nilai"
                                data-action="{{ route('mitra.penilaian.simpan', $r->id) }}" data-nama="{{ $r->nama }}"
                                data-nilai="{{ json_encode($r->edit) }}"><x-icon name="edit" :size="14" /> Edit</button>
                      @else
                        <button type="button" class="btn-primary sm" data-nilai-edit data-judul="Input Nilai"
                                data-action="{{ route('mitra.penilaian.simpan', $r->id) }}" data-nama="{{ $r->nama }}"
                                data-nilai="{{ json_encode($r->edit) }}"><x-icon name="plus" :size="14" /> Input Nilai</button>
                      @endif
                    </div>
                  </td>
                </tr>
              @empty
                <tr><td colspan="{{ $aspek->count() + 4 }}" class="empty">Tidak ada data siswa bimbingan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @include('admin._pagination')
      </section>
    </main>
  </div>
</div>

{{-- ===== Pop up detail nilai ===== --}}
<div class="modal js-modal" id="modalNilaiDetail" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Detail Penilaian Siswa</h3>
    <div id="nilaiDetailBody"></div>
  </div>
</div>

{{-- ===== Pop up input / edit nilai ===== --}}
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
@endsection