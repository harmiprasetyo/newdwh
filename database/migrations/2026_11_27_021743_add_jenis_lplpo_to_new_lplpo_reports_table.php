<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('new_lplpo_reports', function (Blueprint $table) {

            $table->enum('jenis_lplpo', [
                'reguler',
                'susulan',
            ])
                ->default('reguler')
                ->after('nomor_lplpo');

        });
    }

    public function down(): void
    {
        Schema::table('new_lplpo_reports', function (Blueprint $table) {

            $table->dropColumn('jenis_lplpo');

        });
    }
};
