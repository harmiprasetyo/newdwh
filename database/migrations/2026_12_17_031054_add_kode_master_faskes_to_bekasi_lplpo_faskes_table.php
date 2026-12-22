<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'bekasi_lplpo_faskes',
            function (Blueprint $table) {

                $table->char('kodeMasterFaskes', 20)
                    ->nullable()
                    ->after('kode_sarana')
                    ->comment('Referensi kodeFaskes dari master_faskes');

                $table->index(
                    'kodeMasterFaskes',
                    'bekasi_lplpo_faskes_master_idx'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'bekasi_lplpo_faskes',
            function (Blueprint $table) {

                $table->dropIndex(
                    'bekasi_lplpo_faskes_master_idx'
                );

                $table->dropColumn('kodeMasterFaskes');
            }
        );
    }
};
