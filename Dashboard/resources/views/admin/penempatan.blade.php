@extends('layouts.admin', ['active' => 'penempatan'])
@section('title', 'Penempatan PKL')

@php
    $eP = $errors->getBag('penempatan');
    $ePE = $errors->getBag('penempatan_edit');
    $autoOpen = $eP->any() ? 'modalPlot' : ($ePE->any() ? 'modalPlotEdit' : null);
    $editAction = ($ePE->any() && old('_id')) ? route('admin.penempatan.update', old('_id')) : '';
@endphp

@section('content')
  @if ($autoOpen)<span data-auto-open="{{ $autoOpen }}" hidden></span>@endif

  <div>
    <h1 class="page-title">Penempatan PKL Siswa</h1>
    <p class="page-sub">Plotting lokasi industri (Mitra DUDI), penetapan guru pembimbing sekolah &amp; pembimbing lapangan, serta pengaturan periode pelaksanaan PKL.</p>
  </div>

  @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif
  @if (session('gagal'))<div class="alert" role="alert">{{ session('gagal') }}</div>@endif

  <div class="stats stats-3 mon-stats">
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL SISWA PKL</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
      <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">SUDAH DITEMPATKAN</span><span class="stat-ico green"><x-icon name="check-circle" :size="18" /></span></div>
      <div class="stat-val"><b class="green">{{ $stats['sudah'] }}</b><span>Siswa Aktif</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">BELUM DITEMPATKAN</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
      <div class="stat-val"><b class="c-amber">{{ $stats['belum'] }}</b><span>Menunggu Plot</span></div></div>
  </div>

  <section class="card panel">
    <form method="GET" action="{{ route('admin.penempatan.index') }}" class="filter-bar">
      @foreach (request()->only(['q', 'periode', 'per']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter:</span>
      <select name="jurusan" class="sel" onchange="this.form.submit()">
        <option value="">Semua Kelas &amp; Jurusan</option>
        @foreach ($jurusanList as $j)<option value="{{ $j }}" @selected($j === $jur)>{{ $j }}</option>@endforeach
      </select>
      <select name="mitra" class="sel" onchange="this.form.submit()">
        <option value="">Semua Mitra DUDI</option>
        @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
      </select>
      <select name="guru" class="sel" onchange="this.form.submit()">
        <option value="">Semua Pembimbing</option>
        @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) $guruId === $g->id)>{{ $g->nama }}</option>@endforeach
      </select>
      <select name="status" class="sel" onchange="this.form.submit()">
        <option value="">Semua Status Penempatan</option>
        <option value="sudah" @selected($status === 'sudah')>Sudah Ditempatkan</option>
        <option value="belum" @selected($status === 'belum')>Belum Ditempatkan</option>
      </select>
    </form>

    <div class="table-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th class="chk"><input type="checkbox" id="checkAll"></th>
            <th>Siswa &amp; Kelas</th>
            <th>Lokasi Mitra DUDI</th>
            <th>Pembimbing</th>
            <th>Status</th>
            <th class="aksi">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($rows as $x)
            <tr>
              <td class="chk"><input type="checkbox" class="rowchk"></td>
              <td>
                <b>{{ $x->nama }}</b>
                <span class="cell-sub">NISN: {{ $x->nis }} · <b>{{ $x->kelas }}</b></span>
              </td>
              @if ($x->pen_id)
                <td>
                  <span class="strong">{{ $x->mitra_nama }}</span>
                  <span class="cell-sub">DUDI: {{ $x->mitra_pembimbing }}</span>
                  <span class="cell-sub">{{ $x->mitra_alamat }}</span>
                </td>
                <td><b>Guru: {{ $x->guru_nama }}</b></td>
                <td><span class="st st-ok">Sudah Ditempatkan</span></td>
                <td class="aksi">
                  <button type="button" class="ib" title="Lihat"
                          data-view="{{ json_encode($x->view) }}" data-title="Detail Penempatan"><x-icon name="eye" :size="16" /></button>
                  <button type="button" class="ib ib-blue" title="Ubah"
                          data-edit="{{ json_encode($x->edit) }}" data-form="formPlotEdit"
                          data-action="{{ route('admin.penempatan.update', $x->pen_id) }}" data-id="{{ $x->pen_id }}"><x-icon name="pencil" :size="16" /></button>
                  <button type="button" class="ib ib-red" title="Hapus"
                          data-hapus-pen="{{ route('admin.penempatan.destroy', $x->pen_id) }}"
                          data-name="{{ $x->nama }}"><x-icon name="trash" :size="16" /></button>
                </td>
              @else
                <td><span class="muted-it">Belum ditentukan</span></td>
                <td><span class="muted-it">Belum ditentukan</span></td>
                <td><span class="st st-wait">Belum Ditempatkan</span></td>
                <td class="aksi">
                  <button type="button" class="btn-plot" data-modal-open="modalPlot"
                          data-tambah-pen="{{ $x->id }}" data-name="{{ $x->nama }} ({{ $x->nis }})">+ Penempatan</button>
                </td>
              @endif
            </tr>
          @empty
            <tr><td colspan="6" class="empty">Data tidak ditemukan.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
{{-- ===== Lihat detail ===== --}}
<div class="modal js-modal" id="modalLihat" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="lihatJudul">Detail</h3>
    <div class="dl-grid" id="lihatBody"></div>
  </div>
</div>

{{-- ===== Konfirmasi hapus penempatan ===== --}}
<div class="modal js-modal" id="modalHapusPen" hidden>
  <div class="modal-box modal-sm">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Hapus Penempatan</h3>
    <p class="del-text" id="hapusPenTeks"></p>
    <form method="POST" id="formHapusPen" action="">
      @csrf
      @method('DELETE')
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-danger">Ya, Hapus</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Tambah penempatan ===== --}}
<div class="modal js-modal" id="modalPlot" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Penempatan PKL</h3>
    <form method="POST" action="{{ route('admin.penempatan.store') }}" id="formPlot">
      @csrf
      <input type="hidden" name="id_siswa" id="plotSiswaId" value="{{ $eP->any() ? old('id_siswa') : '' }}">
      <input type="hidden" name="id_periode" value="{{ $periodeDipilih?->id }}">
      <div class="fm-grid">
        <div class="fm-field full">
          <label for="plotSiswaNama">Siswa</label>
          <input id="plotSiswaNama" name="siswa_label" type="text" class="fm-input {{ $eP->has('id_siswa') ? 'invalid' : '' }}" value="{{ $eP->any() ? old('siswa_label') : '' }}" readonly>
          @if ($eP->has('id_siswa'))<span class="fm-err">{{ $eP->first('id_siswa') }}</span>@endif
        </div>
        <div class="fm-field full">
          <label for="plot-mitra">Mitra DUDI <i>*</i></label>
          <select id="plot-mitra" name="id_mitra" class="fm-input {{ $eP->has('id_mitra') ? 'invalid' : '' }}" required>
            <option value="">Pilih Mitra DUDI</option>
            @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected($eP->any() && (int) old('id_mitra') === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
          </select>
          @if ($eP->has('id_mitra'))<span class="fm-err">{{ $eP->first('id_mitra') }}</span>@endif
        </div>
        <div class="fm-field full">
          <label for="plot-guru">Guru Pembimbing Sekolah <i>*</i></label>
          <select id="plot-guru" name="id_guru" class="fm-input {{ $eP->has('id_guru') ? 'invalid' : '' }}" required>
            <option value="">Pilih Pembimbing</option>
            @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected($eP->any() && (int) old('id_guru') === $g->id)>{{ $g->nama }}</option>@endforeach
          </select>
          @if ($eP->has('id_guru'))<span class="fm-err">{{ $eP->first('id_guru') }}</span>@endif
        </div>
        <div class="fm-field">
          <label for="plot-mulai">Tanggal Mulai <i>*</i></label>
          <input id="plot-mulai" name="tanggal_mulai" type="date" class="fm-input {{ $eP->has('tanggal_mulai') ? 'invalid' : '' }}" value="{{ $eP->any() ? old('tanggal_mulai') : $defMulai }}" required>
          @if ($eP->has('tanggal_mulai'))<span class="fm-err">{{ $eP->first('tanggal_mulai') }}</span>@endif
        </div>
        <div class="fm-field">
          <label for="plot-selesai">Tanggal Selesai <i>*</i></label>
          <input id="plot-selesai" name="tanggal_selesai" type="date" class="fm-input {{ $eP->has('tanggal_selesai') ? 'invalid' : '' }}" value="{{ $eP->any() ? old('tanggal_selesai') : $defSelesai }}" required>
          @if ($eP->has('tanggal_selesai'))<span class="fm-err">{{ $eP->first('tanggal_selesai') }}</span>@endif
        </div>
        @if ($eP->has('id_periode'))<span class="fm-err">{{ $eP->first('id_periode') }}</span>@endif
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Penempatan</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Ubah penempatan ===== --}}
<div class="modal js-modal" id="modalPlotEdit" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Ubah Penempatan PKL</h3>
    <form method="POST" id="formPlotEdit" action="{{ $editAction }}">
      @csrf
      @method('PUT')
      <input type="hidden" name="_id" value="{{ $ePE->any() ? old('_id') : '' }}">
      <div class="fm-grid">
        <div class="fm-field full">
          <label for="plotEdit-siswa">Siswa</label>
          <input id="plotEdit-siswa" name="siswa_label" type="text" class="fm-input" value="{{ $ePE->any() ? old('siswa_label') : '' }}" readonly>
        </div>
        <div class="fm-field full">
          <label for="plotEdit-mitra">Mitra DUDI <i>*</i></label>
          <select id="plotEdit-mitra" name="id_mitra" class="fm-input {{ $ePE->has('id_mitra') ? 'invalid' : '' }}" required>
            <option value="">Pilih Mitra DUDI</option>
            @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected($ePE->any() && (int) old('id_mitra') === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
          </select>
          @if ($ePE->has('id_mitra'))<span class="fm-err">{{ $ePE->first('id_mitra') }}</span>@endif
        </div>
        <div class="fm-field full">
          <label for="plotEdit-guru">Guru Pembimbing Sekolah <i>*</i></label>
          <select id="plotEdit-guru" name="id_guru" class="fm-input {{ $ePE->has('id_guru') ? 'invalid' : '' }}" required>
            <option value="">Pilih Pembimbing</option>
            @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected($ePE->any() && (int) old('id_guru') === $g->id)>{{ $g->nama }}</option>@endforeach
          </select>
          @if ($ePE->has('id_guru'))<span class="fm-err">{{ $ePE->first('id_guru') }}</span>@endif
        </div>
        <div class="fm-field">
          <label for="plotEdit-mulai">Tanggal Mulai <i>*</i></label>
          <input id="plotEdit-mulai" name="tanggal_mulai" type="date" class="fm-input {{ $ePE->has('tanggal_mulai') ? 'invalid' : '' }}" value="{{ $ePE->any() ? old('tanggal_mulai') : '' }}" required>
          @if ($ePE->has('tanggal_mulai'))<span class="fm-err">{{ $ePE->first('tanggal_mulai') }}</span>@endif
        </div>
        <div class="fm-field">
          <label for="plotEdit-selesai">Tanggal Selesai <i>*</i></label>
          <input id="plotEdit-selesai" name="tanggal_selesai" type="date" class="fm-input {{ $ePE->has('tanggal_selesai') ? 'invalid' : '' }}" value="{{ $ePE->any() ? old('tanggal_selesai') : '' }}" required>
          @if ($ePE->has('tanggal_selesai'))<span class="fm-err">{{ $ePE->first('tanggal_selesai') }}</span>@endif
        </div>
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
  document.addEventListener('click', function (ev) {
    // Tombol "+ Penempatan": isi siswa pada form tambah
    var add = ev.target.closest('[data-tambah-pen]');
    if (add) {
      document.getElementById('plotSiswaId').value = add.dataset.tambahPen;
      document.getElementById('plotSiswaNama').value = add.dataset.name;
    }
    // Tombol hapus penempatan
    var del = ev.target.closest('[data-hapus-pen]');
    if (del) {
      document.getElementById('formHapusPen').action = del.dataset.hapusPen;
      document.getElementById('hapusPenTeks').textContent =
        'Hapus penempatan siswa "' + del.dataset.name + '"? Siswa akan kembali berstatus Belum Ditempatkan. ' +
        'Penempatan yang sudah memiliki data presensi, kegiatan, atau penilaian tidak dapat dihapus.';
      document.getElementById('modalHapusPen').hidden = false;
    }
  });
</script>
@endsection