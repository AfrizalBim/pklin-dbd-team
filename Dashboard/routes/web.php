<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\KelolaDataController;
use App\Http\Controllers\Admin\PenempatanController;
use App\Http\Controllers\Admin\MonitoringPresensiController;
use App\Http\Controllers\Admin\LaporanRekapController;
use App\Http\Controllers\Admin\JadwalController;
use App\Http\Controllers\Admin\PenilaianController as AdminPenilaianController;

use App\Http\Controllers\Guru\GuruDashboardController;
use App\Http\Controllers\Guru\MonitoringController;
use App\Http\Controllers\Guru\LaporanController;
use App\Http\Controllers\Guru\PenilaianController;


use App\Http\Controllers\Mitra\MitraDashboardController;
use App\Http\Controllers\Mitra\JadwalController as MitraJadwalController;
use App\Http\Controllers\Mitra\MonitoringController as MitraMonitoringController;
use App\Http\Controllers\Mitra\PenilaianController as MitraPenilaianController;

use App\Http\Middleware\CheckRole;

Route::get('/', fn()=>redirect()->route('dashboard'));

Route::middleware('guest')->group(function(){
    Route::get('/login', [AuthController::class,'halLogin'])->name('login');
    Route::post('/login', [AuthController::class,'login'])->middleware('throttle:5,1')->name('login.process');
});

Route::middleware('auth')->group(function(){
    Route::post('/logout',[AuthController::class,'logout'])->name('logout');

    Route::get('/dashboard',fn()=>redirect()->route(request()->user()->role.'.dashboard'))->middleware(CheckRole::class.':admin,guru,mitra')->name('dashboard');
    
    Route::get('/admin/dashboard',AdminDashboardController::class)->middleware(CheckRole::class.':admin')->name('admin.dashboard');

    Route::get('/guru/dashboard', GuruDashboardController::class)->middleware(CheckRole::class.':guru')->name('guru.dashboard');

    Route::get('/mitra/dashboard', MitraDashboardController::class)->middleware(CheckRole::class.':mitra')->name('mitra.dashboard');
});

Route::middleware(['auth', CheckRole::class.':admin'])->prefix('admin/kelola-data')->name('admin.kelola.')->group(function(){
        Route::get('/',[KelolaDataController::class,'index'])->name('index');
        Route::post('/siswa',[KelolaDataController::class,'storeSiswa'])->name('siswa.store');
        Route::post('/pembimbing',[KelolaDataController::class,'storeGuru'])->name('guru.store');
        Route::post('/mitra',[KelolaDataController::class,'storeMitra'])->name('mitra.store');
        Route::put('/siswa/{siswa}',[KelolaDataController::class,'updateSiswa'])->name('siswa.update');
        Route::delete('/siswa/{siswa}',[KelolaDataController::class,'destroySiswa'])->name('siswa.destroy');
        Route::put('/pembimbing/{guru}',[KelolaDataController::class,'updateGuru'])->name('guru.update');
        Route::delete('/pembimbing/{guru}',[KelolaDataController::class,'destroyGuru'])->name('guru.destroy');
        Route::put('/mitra/{mitra}',[KelolaDataController::class,'updateMitra'])->name('mitra.update');
        Route::delete('/mitra/{mitra}',[KelolaDataController::class,'destroyMitra'])->name('mitra.destroy');
    });

Route::middleware(['auth', CheckRole::class.':admin'])->prefix('admin/penempatan')->name('admin.penempatan.')->group(function(){
    Route::get('/',[PenempatanController::class,'index'])->name('index');
    Route::post('/',[PenempatanController::class,'store'])->name('store');
    Route::post('/massal',[PenempatanController::class,'bulk'])->name('bulk');
    Route::put('/{penempatan}',[PenempatanController::class,'update'])->name('update');
    Route::delete('/{penempatan}',[PenempatanController::class,'destroy'])->name('destroy');
});

Route::middleware(['auth', CheckRole::class.':admin'])->get('/admin/monitoring-presensi', [MonitoringPresensiController::class, 'index'])->name('admin.monitoring.index');

Route::middleware(['auth', CheckRole::class.':admin'])->prefix('admin/laporan-rekap')->name('admin.laporan.')->group(function(){
    Route::get('/',[LaporanRekapController::class,'index'])->name('index');
    Route::get('/excel',[LaporanRekapController::class,'excel'])->name('excel');
    Route::get('/cetak',[LaporanRekapController::class,'cetak'])->name('cetak');
});

Route::middleware(['auth', CheckRole::class.':admin'])->prefix('admin/kelola-jadwal')->name('admin.jadwal.')->group(function () {
    Route::get('/', [JadwalController::class,'index'])->name('index');
    Route::get('/{mitra}/edit', [JadwalController::class,'edit'])->name('edit');
    Route::put('/{mitra}/hari/{hari}', [JadwalController::class,'update'])->name('update');

    Route::post('/{mitra}/libur', [JadwalController::class,'liburStore'])->name('libur.store');
    Route::put('/{mitra}/libur/{libur}', [JadwalController::class,'liburUpdate'])->name('libur.update');
    Route::delete('/{mitra}/libur/{libur}', [JadwalController::class,'liburDestroy'])->name('libur.destroy');
});


Route::middleware(['auth', CheckRole::class.':admin'])->prefix('admin/penilaian')->name('admin.penilaian.')->group(function () {
    Route::get('/', [AdminPenilaianController::class, 'index'])->name('index');
    Route::get('/excel', [AdminPenilaianController::class, 'excel'])->name('excel');
    Route::get('/cetak', [AdminPenilaianController::class, 'cetak'])->name('cetak');
    Route::put('/skala', [AdminPenilaianController::class, 'skala'])->name('skala');
    Route::put('/{penempatan}', [AdminPenilaianController::class, 'simpan'])->name('simpan');
});

Route::middleware(['auth', CheckRole::class.':guru'])->get('/guru/monitoring', [MonitoringController::class, 'index'])->name('guru.monitoring.index');

Route::middleware(['auth', CheckRole::class. ':guru'])->prefix('/guru/laporan')->name('guru.laporan.')->group(function () {
        Route::get('/',      [LaporanController::class, 'index'])->name('index');   
        Route::get('/excel', [LaporanController::class, 'excel'])->name('excel');   
        Route::get('/cetak', [LaporanController::class, 'cetak'])->name('cetak');   
    });

Route::middleware(['auth', CheckRole::class. ':guru'])->prefix('/guru/penilaian')->name('guru.penilaian.')->group(function () {
    Route::get('/',       [PenilaianController::class, 'index'])->name('index');                 // guru.penilaian
    Route::get('/excel',  [PenilaianController::class, 'excel'])->name('excel'); // guru.penilaian.excel
    Route::get('/cetak',  [PenilaianController::class, 'cetak'])->name('cetak'); // guru.penilaian.cetak
    Route::put('/bobot',  [PenilaianController::class, 'bobot'])->name('bobot'); // guru.penilaian.bobot
});

Route::middleware(['auth', CheckRole::class.':mitra'])->prefix('mitra/jadwal')->group(function () {
    Route::get('/', [MitraJadwalController::class, 'index'])->name('mitra.jadwal');
    Route::put('/hari/{hari}', [MitraJadwalController::class, 'update'])->whereNumber('hari')->name('mitra.jadwal.update');

    Route::post('/libur', [MitraJadwalController::class, 'liburStore'])->name('mitra.libur.store');
    Route::put('/libur/{libur}', [MitraJadwalController::class, 'liburUpdate'])->whereNumber('libur')->name('mitra.libur.update');
    Route::delete('/libur/{libur}', [MitraJadwalController::class, 'liburDestroy'])->whereNumber('libur')->name('mitra.libur.destroy');
});

Route::middleware(['auth', CheckRole::class.':mitra'])->prefix('mitra/monitoring')->group(function () {
    Route::get('/', [MitraMonitoringController::class, 'index'])->name('mitra.monitoring');
    Route::put('/presensi/{penempatan}', [MitraMonitoringController::class, 'ubahStatus'])->whereNumber('penempatan')->name('mitra.presensi.status');
});

Route::middleware(['auth', CheckRole::class.':mitra'])->prefix('mitra/penilaian')->group(function () {
    Route::get('/', [MitraPenilaianController::class, 'index'])->name('mitra.penilaian');
    Route::put('/{penempatan}', [MitraPenilaianController::class, 'simpan'])->whereNumber('penempatan')->name('mitra.penilaian.simpan');
});
