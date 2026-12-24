<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lb_penerimaan', function (Blueprint $table) {
            $table->id();

            // Sebelum bongkar
            $table->date('tanggal');
            $table->time('jam_kedatangan');
            $table->string('no_po', 50); // diketik manual
            $table->string('no_rit', 50);
            $table->string('area', 20);
            $table->string('farm');
            $table->string('size')->nullable();
            $table->string('ekspedisi')->nullable();
            $table->string('no_polisi')->nullable();
            $table->string('no_dta')->nullable();
            $table->string('no_sppa')->nullable();
            $table->decimal('kg_dta', 10, 1);
            $table->unsignedInteger('ekor_dta');

            // Setelah bongkar
            $table->decimal('kg_netto', 10, 1)->default(0);
            $table->unsignedInteger('ekor_netto')->default(0);
            $table->unsignedInteger('ayam_mati')->default(0);
            $table->decimal('susut_percent', 5, 2)->default(0);
            $table->decimal('kg_undersize', 10, 2)->default(0);
            $table->unsignedInteger('ekor_undersize')->default(0);
            $table->decimal('berat_reject', 10, 2)->default(0);
            $table->decimal('kg_rphu', 10, 1)->default(0); // Kg Bruto
            $table->decimal('kg_basah', 10, 1)->default(0);
            $table->string('keterangan')->nullable();

            $table->string('status', 20)->default('Proses Bongkar');
            $table->timestamps();

            $table->unique(['tanggal', 'no_po', 'no_rit']);
            $table->index('no_po');
        });

        Schema::create('lb_hanging', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal_penerimaan');
            $table->string('no_po', 50);
            $table->string('no_rit', 50);
            $table->string('jam_bongkar', 10)->nullable();
            $table->string('jam_selesai', 10)->nullable();
            $table->unsignedInteger('total_diterima')->default(0);
            $table->unsignedInteger('total_sj')->default(0);
            $table->unsignedInteger('total_kosong')->default(0);
            $table->string('status', 20)->default('KURANG');
            $table->json('grid_json')->nullable(); // 19 blok x 4 kolom
            $table->string('nama_tally')->nullable();
            $table->string('nama_foreman')->nullable();
            $table->timestamps();

            $table->unique(['tanggal_penerimaan', 'no_po', 'no_rit']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lb_hanging');
        Schema::dropIfExists('lb_penerimaan');
    }
};
