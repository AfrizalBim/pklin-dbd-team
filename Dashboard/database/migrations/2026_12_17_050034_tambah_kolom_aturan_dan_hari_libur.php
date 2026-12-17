<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aturan', function (Blueprint $table) {
            $table->unsignedTinyInteger('hari')->nullable()->after('id_mitra'); // 1 = Senin ... 7 = Minggu
            $table->enum('status', ['masuk', 'libur'])->default('masuk')->after('hari');
            $table->unsignedTinyInteger('batas_menit')->nullable()->after('jam_pulang');

            // Hari libur tidak punya jam maupun radius
            $table->time('jam_masuk')->nullable()->change();
            $table->time('jam_pulang')->nullable()->change();
            $table->unsignedInteger('radius_gps')->nullable()->default(50)->change();
        });

        // Aturan lama (satu per mitra, ambil yang terbaru) disalin ke Senin - Jumat
        $lama = DB::table('aturan')->orderByDesc('id')->get()->unique('id_mitra');

        foreach ($lama as $a) {
            $data = (array) $a;
            unset($data['id']);
            $data['batas_menit'] = 0;

            foreach (range(1, 5) as $hari) {
                DB::table('aturan')->insert(array_merge($data, ['hari' => $hari]));
            }
        }

        DB::table('aturan')->whereNull('hari')->delete();

        Schema::table('aturan', function (Blueprint $table) {
            $table->unique(['id_mitra', 'hari']);
        });

        Schema::table('hari_libur', function (Blueprint $table) {
            $table->enum('jenis', ['nasional', 'cuti', 'mitra'])->default('mitra')->after('keterangan');
        });
    }

    public function down(): void
    {
        Schema::table('hari_libur', function (Blueprint $table) {
            $table->dropColumn('jenis');
        });

        // Index biasa dibuat dulu karena foreign key id_mitra masih membutuhkannya
        Schema::table('aturan', function (Blueprint $table) {
            $table->index('id_mitra');
            $table->dropUnique(['id_mitra', 'hari']);
        });

        // Kolom jam dibiarkan nullable agar data hari libur tidak membuat rollback gagal
        Schema::table('aturan', function (Blueprint $table) {
            $table->dropColumn(['hari', 'status', 'batas_menit']);
        });
    }
};
