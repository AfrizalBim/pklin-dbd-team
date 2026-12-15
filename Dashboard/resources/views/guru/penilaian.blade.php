@extends('layouts.app')
@section('title', 'Penilaian Siswa PKL')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'guru.dashboard'],
        ['monitoring', 'check-circle', 'Monitoring Presensi', 'guru.monitoring.index'],
        ['laporan', 'file-text', 'Laporan & Rekap', 'guru.laporan.index'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', 'guru.penilaian.index'],
    ];
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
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
      <form method="GET" action="{{ route('guru.penilaian.index') }}" class="search">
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
      <div class="page-head">
        <div>
          <h1 class="page-title">Penilaian Siswa PKL</h1>
          <p class="page-sub">Rekapitulasi nilai kompetensi teknis, kedisiplinan, dan laporan akhir siswa bimbingan PKL dari pembimbing DUDI dan sekolah.</p>
        </div>
        <div class="head-actions">
          <a class="btn-outline" href="{{ route('guru.penilaian.excel', $paramExport) }}"><x-icon name="file-text" :size="16" class="ico-green" /> Ekspor Excel</a>
          <a class="btn-primary" href="{{ route('guru.penilaian.cetak', $paramExport) }}" target="_blank" rel="noopener"><x-icon name="printer" :size="16" /> Cetak PDF</a>
        </div>
      </div>

      @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
      @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

      <div class="stats stats-4 mon-stats">
        <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL SISWA DINILAI</span><span class="stat-ico blue"><x-icon name="star" :size="18" /></span></div>
          <div class="stat-val"><b class="c-blue">{{ $stats['dinilai'] }}</b><span>Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">NILAI BELUM DIINPUT</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
          <div class="stat-val"><b class="c-amber">{{ $stats['belum'] }}</b><span>Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">RATA-RATA NILAI PKL</span><span class="stat-ico green"><x-icon name="check" :size="18" /></span></div>
          <div class="stat-val"><b class="green">{{ $stats['rata'] }}</b><span>Skala 100</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">PREDIKAT SANGAT BAIK (A)</span><span class="stat-ico red"><x-icon name="star" :size="18" /></span></div>
          <div class="stat-val"><b class="c-red">{{ $stats['sangatBaik'] }}</b><span>Siswa</span></div></div>
      </div>

      <section class="card panel">
        <form method="GET" action="{{ route('guru.penilaian.index') }}" class="filter-bar">
          @foreach (request()->except(['mitra', 'predikat', 'page']) as $k => $v)
            @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
          @endforeach
          <span class="filter-label">Filter:</span>
          <select name="mitra" class="sel" onchange="this.form.submit()">
            <option value="">Semua Mitra DUDI</option>
            @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
          </select>
          <select name="predikat" class="sel" onchange="this.form.submit()">
            <option value="">Semua Predikat</option>
            @foreach ($predikatList as $k => $v)<option value="{{ $k }}" @selected($predikat === $k)>{{ $k }} ({{ $v }})</option>@endforeach
            <option value="belum" @selected($predikat === 'belum')>Nilai Belum Diinput</option>
          </select>
          <button type="button" class="btn-primary" data-modal-open="modalBobot"><x-icon name="plus" :size="16" /> Input Bobot Nilai</button>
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
                    <span class="sub">NISN: {{ $r->nis }} &middot; {{ $r->kelas }}</span>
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
                    <button type="button" class="btn-primary sm" data-nilai-detail="{{ json_encode($r->detail) }}">Detail</button>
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

{{-- ===== Pop up detail nilai (memakai kode yang sama dengan halaman mitra) ===== --}}
<div class="modal js-modal" id="modalNilaiDetail" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Detail Penilaian Siswa</h3>
    <div id="nilaiDetailBody"></div>
  </div>
</div>

{{-- ===== Pop up input bobot nilai ===== --}}
<div class="modal js-modal" id="modalBobot" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Input Bobot Nilai</h3>
    <p class="del-text">Atur bobot tiap aspek penilaian. Total bobot harus tepat 100%. Perubahan berlaku untuk semua siswa dan mitra, dan nilai akhir yang sudah ada akan dihitung ulang.</p>
    <form method="POST" action="{{ route('guru.penilaian.bobot') }}">
      @csrf
      @method('PUT')
      <div class="fm-grid" style="margin-top:14px">
        @foreach ($aspek as $a)
          <div class="fm-field">
            <label for="bb-{{ $a->id }}">{{ $a->nama_aspek }} (%) <i>*</i></label>
            <input id="bb-{{ $a->id }}" name="bobot[{{ $a->id }}]" type="number" min="0" max="100" step="0.01"
                   value="{{ rtrim(rtrim(number_format((float) $a->bobot, 2, '.', ''), '0'), '.') }}" class="fm-input js-bobot" required>
          </div>
        @endforeach
        <div class="fm-field full"><div class="bobot-total" id="bobotTotal">Total bobot: <b>100</b>%</div></div>
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary" id="bobotSimpan">Simpan Bobot</button>
      </div>
    </form>
  </div>
</div>
@endsection