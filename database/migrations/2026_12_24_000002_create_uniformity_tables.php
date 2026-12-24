<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uniformity_rits', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->string('no_po', 50);
            $table->string('no_rit', 50);
            $table->string('asal_kandang');
            $table->decimal('size_min', 6, 2);
            $table->decimal('size_max', 6, 2);
            $table->decimal('kg_dta', 10, 1);
            $table->unsignedInteger('ekor_dta');
            $table->decimal('rerata_abw', 8, 3)->default(0);
            $table->unsignedSmallInteger('jumlah_sample')->default(0);
            $table->decimal('undersize_percent', 5, 1)->default(0);
            $table->decimal('size_masuk_percent', 5, 1)->default(0);
            $table->decimal('oversize_percent', 5, 1)->default(0);
            $table->timestamps();

            $table->unique(['tanggal', 'no_po', 'no_rit']);
        });

        Schema::create('uniformity_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uniformity_rit_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sample_index'); // 1-200
            $table->decimal('berat', 6, 2);
            $table->timestamps();

            $table->unique(['uniformity_rit_id', 'sample_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uniformity_samples');
        Schema::dropIfExists('uniformity_rits');
    }
};
