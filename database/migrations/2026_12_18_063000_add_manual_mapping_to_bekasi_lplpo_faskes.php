<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('bekasi_lplpo_faskes', function (Blueprint $table) {
            $table->boolean('mapping_manual')->default(false);
            $table->dateTime('mapping_manual_at')->nullable();
            $table->string('mapping_manual_by',255)->nullable();
        });
    }
    public function down(): void {
        Schema::table('bekasi_lplpo_faskes', function (Blueprint $table) {
            $table->dropColumn(['mapping_manual','mapping_manual_at','mapping_manual_by']);
        });
    }
};
