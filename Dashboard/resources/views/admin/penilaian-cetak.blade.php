<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Penilaian Siswa PKL - {{ $taLabel }}</title>
<style>
  @page { size: A4 landscape; margin: 12mm; }
  * { box-sizing: border-box; }
  body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 0; padding: 16px; }
  h1 { font-size: 16px; margin: 0 0 6px; }
  .meta { border-collapse: collapse; margin: 6px 0 10px; }
  .meta td { padding: 1px 14px 1px 0; }
  .sum { display: flex; gap: 10px; margin: 10px 0 12px; }
  .sum div { border: 1px solid #999; padding: 6px 10px; min-width: 130px; }
  .sum b { display: block; font-size: 14px; }
  table.rekap { width: 100%; border-collapse: collapse; }
  .rekap th, .rekap td { border: 1px solid #777; padding: 4px 6px; text-align: left; vertical-align: top; }
  .rekap th { background: #e8eefc; text-align: center; }
  .rekap td.c { text-align: center; white-space: nowrap; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  .bar { margin-bottom: 12px; }
  .bar button { padding: 8px 14px; font-size: 13px; cursor: pointer; }
  @media print { .no-print { display: none; } body { padding: 0; } }
</style>
</head>
<body>
  <div class="bar no-print"><button onclick="window.print()">Cetak / Simpan sebagai PDF</button></div>

  <h1>Rekapitulasi Penilaian Siswa PKL</h1>
  <table class="meta">
    <tr><td>Tahun Ajaran</td><td>: {{ $taLabel }}</td><td>Kelas</td><td>: {{ $namaKelas }}</td></tr>
    <tr><td>Mitra DUDI</td><td>: {{ $namaMitra }}</td><td>Pembimbing</td><td>: {{ $namaGuru }}</td></tr>
    <tr><td>Dicetak</td><td>: {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td><td></td><td></td></tr>
  </table>

  <div class="sum">
    <div>Siswa Dinilai<b>{{ $stats['dinilai'] }} siswa</b></div>
    <div>Nilai Belum Diinput<b>{{ $stats['belum'] }} siswa</b></div>
    <div>Rata-rata Nilai PKL<b>{{ $stats['rata'] }}</b></div>
    <div>Predikat Sangat Baik (A)<b>{{ $stats['sangatBaik'] }} siswa</b></div>
  </div>

  <table class="rekap">
    <thead>
      <tr>
        <th>No</th><th>NISN</th><th>Nama Siswa</th><th>Kelas</th><th>Mitra DUDI &amp; Pembimbing</th>
        @foreach ($aspek as $a)<th>{{ $a->nama_aspek }}</th>@endforeach
        <th>Nilai Akhir</th><th>Predikat</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($baris as $i => $r)
        <tr>
          <td class="c">{{ $i + 1 }}</td>
          <td>{{ $r->nis }}</td>
          <td>{{ $r->nama }}</td>
          <td>{{ $r->kelas }}</td>
          <td><b>{{ $r->mitra ?? '-' }}</b><br>Pembimbing DUDI: {{ $r->dudi ?? '-' }}<br>Pembimbing Sekolah: {{ $r->guru ?? '-' }}</td>
          @foreach ($aspek as $a)
            @php $n = $r->nilaiAngka[$a->id]; @endphp
            <td class="c">{{ $n !== null ? (floor($n) == $n ? (int) $n : number_format($n, 1, ',', '.')) : '-' }}</td>
          @endforeach
          <td class="c">{{ $r->akhir ?? '-' }}</td>
          <td class="c">{{ $r->sudah ? $r->predikat . ' (' . $r->predikatLabel . ')' : 'Belum diinput' }}</td>
        </tr>
      @empty
        <tr><td colspan="{{ $aspek->count() + 7 }}" style="text-align:center">Tidak ada data.</td></tr>
      @endforelse
    </tbody>
  </table>

  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script>
</body>
</html>