@extends('layouts.app')
@section('title', 'Kelola Jadwal PKL')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'mitra.dashboard'],
        ['monitoring', 'pin', 'Monitoring Presensi', Null /*'mitra.monitoring'*/],
        ['jadwal', 'calendar', 'Kelola Jadwal PKL', 'mitra.jadwal'],
        ['penilaian', 'star', 'Penilaian Siswa PKL', Null /*'mitra.penilaian'*/],
    ];
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
    $paramPeriode = array_filter(['periode' => request('periode')]);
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
          <a href="{{ route($route) }}" class="{{ $key === 'jadwal' ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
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
      <form method="GET" action="{{ route('mitra.jadwal') }}" class="search">
        <x-icon name="search" :size="16" />
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari Siswa, NISN, Pembimbing, Mitra...">
        @if ($tab === 'merah')<input type="hidden" name="tab" value="merah">@endif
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
                <a href="{{ request()->fullUrlWithQuery(['periode' => $p->id]) }}"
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
          <span class="w-ico"><x-icon name="calendar" :size="22" /></span>
          <div>
            <h1>Kelola Jadwal PKL &mdash; Mitra DUDI</h1>
            <small>No Telp. {{ $mitra->no_telp ?? '-' }}</small>
            <small>Kelola jadwal hari kerja (Senin&ndash;Minggu), batas radius presensi, dan daftar tanggal merah untuk siswa bimbingan PKL.</small>
          </div>
        </div>
        <div class="welcome-mid">
          <h1>{{ $mitra->nama_instansi }}</h1>
          <small>Alamat: {{ $mitra->alamat }}</small>
        </div>
      </section>

      @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
      @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

      {{-- Kartu statistik mengikuti tab --}}
      @if ($tab === 'jadwal')
        <div class="stats stats-3 jd-stats">
          <div class="card stat"><div class="stat-top"><span class="mono lbl">Jadwal mingguan</span><span class="stat-ico blue"><x-icon name="calendar" :size="18" /></span></div>
            <div class="stat-val"><b>{{ $stats['mingguan'] }} hari</b></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">Hari aktif terjadwal</span><span class="stat-ico blue"><x-icon name="clock" :size="18" /></span></div>
            <div class="stat-val"><b>{{ $stats['aktif'] }} hari aktif</b></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">Radius presensi</span><span class="stat-ico blue"><x-icon name="pin" :size="18" /></span></div>
            <div class="stat-val"><b>{{ $stats['radius'] }}</b></div></div>
        </div>
      @else
        <div class="stats stats-3 jd-stats">
          <div class="card stat"><div class="stat-top"><span class="mono lbl">Tanggal merah terdaftar</span><span class="stat-ico red"><x-icon name="calendar" :size="18" /></span></div>
            <div class="stat-val"><b>{{ $statsMerah['total'] }} tanggal</b></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">Libur nasional &amp; cuti</span><span class="stat-ico blue"><x-icon name="clock" :size="18" /></span></div>
            <div class="stat-val"><b>{{ $statsMerah['nasional'] }} hari</b></div></div>
          <div class="card stat"><div class="stat-top"><span class="mono lbl">Kebijakan libur mitra</span><span class="stat-ico blue"><x-icon name="building" :size="18" /></span></div>
            <div class="stat-val"><b>{{ $statsMerah['mitra'] }} hari</b></div></div>
        </div>
      @endif

      <section class="card panel">
        <div class="tabs-row">
          <div class="tabs">
            <a href="{{ route('mitra.jadwal', $paramPeriode) }}" class="tab {{ $tab === 'jadwal' ? 'active' : '' }}"><x-icon name="calendar" :size="14" /> Daftar Jadwal PKL <span class="count">{{ $stats['mingguan'] }} Hari</span></a>
            <a href="{{ route('mitra.jadwal', ['tab' => 'merah'] + $paramPeriode) }}" class="tab {{ $tab === 'merah' ? 'active' : '' }}"><x-icon name="alert" :size="14" /> Daftar Tanggal Merah <span class="count count-red">{{ $jumlahLibur }}</span></a>
          </div>
        </div>

        @if ($tab === 'jadwal')
          <div class="jd-head">
            <h2>Daftar Jadwal PKL (Senin &ndash; Minggu)</h2>
            <p>Setiap hari memiliki pengaturan jam masuk, jam keluar, radius, dan status masuk/libur tersendiri. Semua waktu menggunakan WIB.</p>
          </div>

          <div class="table-wrap">
            <table class="tbl jd-table">
              <thead>
                <tr><th>Hari Berlaku</th><th class="c">Jam Masuk</th><th class="c">Jam Keluar</th><th class="c">Batas Presensi</th><th class="c">Radius</th><th class="c">Status</th><th class="aksi">Aksi</th></tr>
              </thead>
              <tbody>
                @foreach ($jadwal as $j)
                  <tr>
                    <td class="strong">{{ $j->nama }}</td>
                    <td class="c strong">@if ($j->masukLabel){{ $j->masukLabel }}@else<span class="dash">----------</span>@endif</td>
                    <td class="c strong">@if ($j->keluarLabel){{ $j->keluarLabel }}@else<span class="dash">----------</span>@endif</td>
                    <td class="c strong">@if ($j->status === 'masuk' && $j->batas !== null){{ $j->batas }} Menit @else<span class="dash">------</span>@endif</td>
                    <td class="c strong">@if ($j->radius){{ $j->radius }} m @else<span class="dash">----------</span>@endif</td>
                    <td class="c">
                      @if ($j->status === 'masuk')<span class="badge b-hadir">&bull; MASUK</span>
                      @else<span class="badge b-libur">&bull; LIBUR</span>@endif
                    </td>
                    <td class="aksi">
                      <div class="aksi-btns">
                        <button type="button" class="btn-outline sm" data-jadwal-detail="{{ json_encode($j->detail) }}"><x-icon name="eye" :size="14" /> Detail</button>
                        <button type="button" class="btn-primary sm" data-jadwal-edit
                                data-action="{{ route('mitra.jadwal.update', $j->hari) }}" data-hari="{{ $j->nama }}"
                                data-status="{{ $j->status }}" data-jam-masuk="{{ $j->masuk }}" data-jam-keluar="{{ $j->keluar }}"
                                data-batas="{{ $j->batas }}" data-radius="{{ $j->radius }}"><x-icon name="edit" :size="14" /> Edit</button>
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @else
          <div class="jd-head jd-head-flex">
            <div>
              <h2>Daftar Tanggal Merah</h2>
              <p>Kelola tanggal libur nasional, cuti bersama, atau kebijakan libur khusus Mitra DUDI.</p>
            </div>
            <button type="button" class="btn-primary" data-modal-open="modalLiburTambah"><x-icon name="plus" :size="16" /> Tambah Tanggal Merah</button>
          </div>

          <div class="table-wrap">
            <table class="tbl jd-table">
              <thead>
                <tr><th>Tanggal</th><th>Keterangan Hari Libur</th><th>Jenis</th><th>Status</th><th class="aksi">Aksi</th></tr>
              </thead>
              <tbody>
                @forelse ($libur as $l)
                  <tr>
                    <td><b>{{ $l->tglLabel }}</b><span class="sub">{{ $l->hari }}</span></td>
                    <td class="strong">{{ $l->keterangan }}</td>
                    <td>{{ $l->jenisLabel }}</td>
                    <td><span class="badge b-merah">&bull; LIBUR</span></td>
                    <td class="aksi">
                      <div class="aksi-btns">
                        <button type="button" class="btn-edit-plain" data-libur-edit
                                data-action="{{ route('mitra.libur.update', $l->id) }}" data-tanggal="{{ $l->tanggal }}"
                                data-keterangan="{{ $l->keterangan }}" data-jenis="{{ $l->jenis }}">Edit</button>
                        <button type="button" class="btn-hapus" data-libur-hapus
                                data-action="{{ route('mitra.libur.destroy', $l->id) }}" data-nama="{{ $l->keterangan }}"
                                data-tanggal="{{ $l->tglLabel }}">Hapus</button>
                      </div>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="5" class="empty">Belum ada tanggal merah. Klik "Tambah Tanggal Merah" untuk menambahkan.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          @include('admin._pagination', ['rows' => $libur])
        @endif
      </section>
    </main>
  </div>
</div>

{{-- ===== Pop up jadwal harian ===== --}}
<div class="modal js-modal" id="modalJadwalDetail" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Detail Jadwal PKL</h3>
    <div class="dl-grid" id="jadwalDetailBody"></div>
  </div>
</div>

<div class="modal js-modal" id="modalJadwalEdit" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Edit Jadwal PKL</h3>
    <p class="del-text">Hari berlaku: <b id="jadwalHari"></b> <span class="fm-hint">(tidak dapat diubah)</span></p>
    <form method="POST" id="formJadwal" action="">
      @csrf
      @method('PUT')
      <div class="fm-grid" style="grid-template-columns:1fr;margin-top:14px">
        <div class="fm-field">
          <label for="jd-status">Status Hari <i>*</i></label>
          <select id="jd-status" name="status" class="fm-input" required>
            <option value="masuk">Masuk</option>
            <option value="libur">Libur</option>
          </select>
        </div>
      </div>

      <p class="fm-hint" id="jadwalLiburNote" hidden style="margin-top:12px">Hari libur tidak memerlukan pengaturan jam, batas presensi, maupun radius.</p>

      <div id="jadwalFields">
        <div class="fm-grid" style="margin-top:14px">
          <div class="fm-field">
            <label for="jd-masuk">Jam Masuk <i>*</i></label>
            <input id="jd-masuk" name="jam_masuk" type="time" class="fm-input">
          </div>
          <div class="fm-field">
            <label for="jd-keluar">Jam Keluar <i>*</i></label>
            <input id="jd-keluar" name="jam_keluar" type="time" class="fm-input">
          </div>
          <div class="fm-field">
            <label for="jd-batas">Batas Presensi (menit) <i>*</i></label>
            <input id="jd-batas" name="batas_menit" type="number" min="0" max="60" step="1" class="fm-input">
            <span class="fm-hint">Toleransi setelah jam masuk, maksimal 60 menit.</span>
          </div>
          <div class="fm-field">
            <label for="jd-radius">Radius Presensi (m) <i>*</i></label>
            <input id="jd-radius" name="radius_gps" type="number" min="1" max="100" step="1" class="fm-input">
            <span class="fm-hint">Jarak dari lokasi mitra, maksimal 100 m.</span>
          </div>
        </div>
      </div>

      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Jadwal</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Pop up tanggal merah ===== --}}
<div class="modal js-modal" id="modalLiburTambah" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Tanggal Merah</h3>
    <form method="POST" action="{{ route('mitra.libur.store') }}">
      @csrf
      <div class="fm-grid" style="grid-template-columns:1fr;margin-top:14px">
        <div class="fm-field">
          <label for="lb-tanggal">Tanggal <i>*</i></label>
          <input id="lb-tanggal" name="tanggal" type="date" class="fm-input" required>
        </div>
        <div class="fm-field">
          <label for="lb-ket">Keterangan Hari Libur <i>*</i></label>
          <input id="lb-ket" name="keterangan" type="text" maxlength="200" class="fm-input" placeholder="Contoh: Hari Raya Natal" required>
        </div>
        <div class="fm-field">
          <label for="lb-jenis">Jenis <i>*</i></label>
          <select id="lb-jenis" name="jenis" class="fm-input" required>
            @foreach ($jenisList as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
          </select>
        </div>
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<div class="modal js-modal" id="modalLiburEdit" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Edit Tanggal Merah</h3>
    <form method="POST" id="formLiburEdit" action="">
      @csrf
      @method('PUT')
      <div class="fm-grid" style="grid-template-columns:1fr;margin-top:14px">
        <div class="fm-field">
          <label for="le-tanggal">Tanggal <i>*</i></label>
          <input id="le-tanggal" name="tanggal" type="date" class="fm-input" required>
        </div>
        <div class="fm-field">
          <label for="le-ket">Keterangan Hari Libur <i>*</i></label>
          <input id="le-ket" name="keterangan" type="text" maxlength="200" class="fm-input" required>
        </div>
        <div class="fm-field">
          <label for="le-jenis">Jenis <i>*</i></label>
          <select id="le-jenis" name="jenis" class="fm-input" required>
            @foreach ($jenisList as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
          </select>
        </div>
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<div class="modal js-modal" id="modalLiburHapus" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Hapus Tanggal Merah</h3>
    <p class="del-text" id="liburHapusTeks"></p>
    <form method="POST" id="formLiburHapus" action="">
      @csrf
      @method('DELETE')
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-danger">Ya, Hapus</button>
      </div>
    </form>
  </div>
</div>
@endsection