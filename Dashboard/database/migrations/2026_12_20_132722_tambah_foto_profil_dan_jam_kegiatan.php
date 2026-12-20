<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siswa', function (Blueprint $table) {
            // Path file di storage/app/public (sama seperti foto_masuk di tabel presensi)
            $table->string('foto_profile')->nullable()->after('alamat');
        });

        Schema::table('kegiatan', function (Blueprint $table) {
            $table->time('jam_kegiatan')->nullable()->after('tanggal');
        });
    }

    public function down(): void
    {
        Schema::table('kegiatan', function (Blueprint $table) {
            $table->dropColumn('jam_kegiatan');
        });

        Schema::table('siswa', function (Blueprint $table) {
            $table->dropColumn('foto_profile');
        });
    }
};
