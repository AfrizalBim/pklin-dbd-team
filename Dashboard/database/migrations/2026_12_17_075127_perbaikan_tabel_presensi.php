<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->string('foto_masuk')->nullable()->change();
            $table->decimal('jarak_pulang_meter', 8, 2)->nullable()->change();
        });
    }

    public function down(): void
    {

    }
};
