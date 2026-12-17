<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skala_predikat', function (Blueprint $table) {
            $table->string('predikat', 2)->primary();
            $table->decimal('nilai_min', 5, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skala_predikat');
    }
};
