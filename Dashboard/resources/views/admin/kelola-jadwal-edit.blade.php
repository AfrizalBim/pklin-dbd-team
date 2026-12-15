@extends('layouts.admin', ['active' => 'jadwal'])
@section('title', 'Edit Jadwal PKL')

@section('content')
  <div class="page-head">
    <div>
      <h1 class="page-title">Edit Jadwal PKL</h1>
      <p class="page-sub">Mengatur jadwal hari kerja, radius presensi, dan tanggal merah untuk <b>{{ $mitra->nama_instansi }}</b> ({{ $mitra->alamat }}).</p>
    </div>
    <div class="head-actions">
      <a class="btn-outline" href="{{ route('admin.jadwal.index') }}"><x-icon name="left" :size="14" /> Kembali ke Daftar</a>
    </div>
  </div>

  @include('jadwal._kelola')
@endsection