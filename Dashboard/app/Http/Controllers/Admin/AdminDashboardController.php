<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Siswa,Guru,Mitra,Presensi,Periode};
use Illuminate\Http\Request;
class AdminDashboardController extends Controller {
    public function __invoke(Request $request) {
        $input = $request->validate(['q'=>'nullable|string|max:100','jurusan'=>'nullable|string|max:100','tab'=>'nullable|in:siswa,pembimbing,dudi','per'=>'nullable|in:5,10,25,50','urut'=>'nullable|in:az,za','periode'=>'nullable|integer', 'mitra'=>'nullable|integer','guru'=>'nullable|integer']);
        $q=$input['q']??''; $jur=$input['jurusan']??''; $tab=$input['tab']??'siswa'; $per=(int)($input['per']??10); $urut=$input['urut']??'az'; $dir=$urut==='za'?'desc':'asc'; $mitraId=(int) ($input['mitra']??0); $guruId=(int) ($input['guru']??0);
        $periodeList=Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id','tahun_ajaran','semester','status']);
        $periodeAktif=$periodeList->firstWhere('status','aktif')??$periodeList->first();
        $periodeDipilih=$periodeList->firstWhere('id',(int)($input['periode']??0))??$periodeAktif;
        $pid=$periodeDipilih?->id;
        $today=Presensi::whereDate('tanggal',now('Asia/Jakarta')->toDateString());
        $stats=['totalSiswa'=>Siswa::count(),'totalPb'=>Guru::whereHas('user',fn($x)=>$x->where('status','aktif'))->count(),'totalDudi'=>Mitra::count(),'hadir'=>(clone $today)->where('status_kehadiran','hadir')->count(),'izin'=>(clone $today)->where('status_kehadiran','izin')->count(),'alpha'=>(clone $today)->whereIn('status_kehadiran',['alpha','libur'])->count()];
        $jurusanList=Siswa::distinct()->orderBy('kelas')->pluck('kelas');
        $mitraList=Mitra::distinct()->orderBy('nama_instansi')->get(['id', 'nama_instansi']);
        $guruList=Guru::distinct()->orderBy('nama')->get(['id', 'nama']);
        if($tab==='siswa') {
            $query=Siswa::with(['penempatan'=>fn($x)=>$x->where('status','aktif')->when($pid,fn($y)=>$y->where('id_periode',$pid))->latest('id'),'penempatan.guru','penempatan.mitra'])->when($jur,fn($x)=>$x->where('kelas',$jur))->when($mitraId||$guruId,fn($x)=>$x->whereHas('penempatan', fn($y)=>$y->where('status','aktif')->when($pid,fn($z)=>$z->where('id_periode',$pid))->when($mitraId,fn($z)=>$z->where('id_mitra',$mitraId))->when($guruId,fn($z)=>$z->where('id_guru',$guruId))))->when($q,fn($x)=>$x->where(fn($y)=>$y->where('nama','like','%'.$q.'%')->orWhere('nis','like','%'.$q.'%')->orWhereHas('penempatan.guru',fn($z)=>$z->where('nama','like','%'.$q.'%'))->orWhereHas('penempatan.mitra',fn($z)=>$z->where('nama_instansi','like','%'.$q.'%'))));
            $rows=$query->orderBy('id')->paginate($per)->withQueryString()->through(function($x){$p=$x->penempatan->first(); $x->nisn=$x->nis; $x->nama_perusahaan=$p?->mitra?->nama_instansi; $x->pembimbing=$p?->guru?->nama; return $x;});
        } elseif($tab==='pembimbing') {
            $rows=Guru::withCount(['penempatan as jml'=>fn($x)=>$x->where('status','aktif')->when($pid,fn($y)=>$y->where('id_periode',$pid))])->when($q,fn($x)=>$x->where(fn($y)=>$y->where('nama','like','%'.$q.'%')->orWhere('nip','like','%'.$q.'%')))->orderBy('nama',$dir)->paginate($per)->withQueryString()->through(function($x){$x->telp=$x->no_telp;return $x;});
        } else {
            $rows=Mitra::withCount(['penempatan as jml'=>fn($x)=>$x->where('status','aktif')->when($pid,fn($y)=>$y->where('id_periode',$pid))])->when($q,fn($x)=>$x->where('nama_instansi','like','%'.$q.'%'))->orderBy('nama_instansi',$dir)->paginate($per)->withQueryString()->through(function($x){$x->nama_perusahaan=$x->nama_instansi;$x->telp=$x->no_telp;return $x;});
        }
        return view('admin.dashboard',compact('stats','q','tab','jur','urut','jurusanList', 'mitraList', 'guruList','mitraId', 'guruId', 'rows','periodeList','periodeDipilih'));
    }
}
