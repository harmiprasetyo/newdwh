<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bekasi_lplpo_stok_esensial', function (Blueprint $table) {
            $table->id();
            // Use the imported Bekasi medicine identity, not KFA or Bogor's medicine code.
            $table->unsignedBigInteger('obat_id');
            $table->char('kodeFaskes', 20);
            $table->unsignedSmallInteger('tahun');
            $table->decimal('stok_minimal', 20, 4);
            $table->decimal('stok_optimum', 20, 4);
            $table->boolean('obat_esensial')->default(false);
            $table->boolean('obat_formularium_puskesmas')->default(false);
            $table->char('created_by', 36)->nullable();
            $table->char('updated_by', 36)->nullable();
            $table->timestamps();

            $table->foreign('obat_id', 'bl_esensial_obat_fk')
                ->references('id')->on('bekasi_lplpo_obat')->restrictOnDelete();
            $table->unique(['kodeFaskes', 'tahun', 'obat_id'], 'bl_esensial_identity_uq');
            $table->index(['tahun', 'kodeFaskes'], 'bl_esensial_year_faskes_idx');
            // Faskes code is validated/locked against the current Bekasi master.
            // No FK to the SHARED master_faskes: do not impose new constraints on other modules.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bekasi_lplpo_stok_esensial');
    }
};
