<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bekasi_lplpo_effective_runs')) {
            Schema::create('bekasi_lplpo_effective_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('snapshot_run_id')->constrained('bekasi_lplpo_sync_runs', 'id', 'bl_eff_snapshot_fk');
                $table->foreignId('compare_run_id')->constrained('bekasi_lplpo_sync_runs', 'id', 'bl_eff_compare_fk');
                $table->string('scope');
                $table->string('rule_version', 32);
                $table->string('build_hash', 64)->unique('bl_eff_build_uq');
                $table->string('status', 24)->default('CANDIDATE');
                $table->string('reporting_status', 24)->default('NOT_APPROVED');
                $table->unsignedBigInteger('occurrences');
                $table->unsignedBigInteger('candidate_count');
                $table->unsignedBigInteger('review_count');
                $table->json('summary');
                $table->dateTime('built_at');
                $table->timestamps();
                $table->index(['scope', 'status'], 'bl_eff_scope_idx');
            });
        }

        if (!Schema::hasTable('bekasi_lplpo_effective_items')) {
            Schema::create('bekasi_lplpo_effective_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('effective_run_id')->constrained('bekasi_lplpo_effective_runs', 'id', 'bl_eff_item_run_fk');
                $table->string('canonical_item_hash', 64);
                $table->string('transaction_hash', 64);
                $table->string('facility_key', 255);
                $table->string('kodeMasterFaskes', 20)->nullable()->index('bl_eff_item_master_idx');
                $table->string('nama_pkm');
                $table->string('nomor_lplpo');
                $table->date('tanggal')->index('bl_eff_item_date_idx');
                $table->foreignId('obat_id')->constrained('bekasi_lplpo_obat', 'id', 'bl_eff_obat_fk');
                $table->string('kode_obat_kfa')->nullable();
                $table->string('nama_obat');
                $table->string('satuan');
                $table->date('expired_date')->nullable();
                $table->foreignId('representative_raw_id')->constrained('bekasi_lplpo_raw', 'id', 'bl_eff_rep_raw_fk');
                foreach ([
                    'stok_optimum', 'permintaan', 'stok_awal_rutin', 'penerimaan_rutin_pkd', 'penggunaan_rutin',
                    'stok_awal_program', 'penerimaan_program', 'penggunaan_program',
                    'stok_awal_jkn', 'penerimaan_jkn', 'penggunaan_jkn',
                ] as $column) {
                    $table->decimal($column, 20, 4)->nullable();
                }
                $table->unsignedInteger('occurrence_count');
                $table->unsignedInteger('compare_occurrence_count');
                $table->unsignedInteger('distinct_raw_count');
                $table->unsignedInteger('source_identity_count');
                $table->unsignedInteger('variant_count');
                $table->string('status', 32);
                $table->boolean('review_required');
                $table->json('flags');
                $table->timestamps();
                $table->unique(['effective_run_id', 'canonical_item_hash', 'transaction_hash'], 'bl_eff_item_hash_uq');
                $table->index(['effective_run_id', 'status'], 'bl_eff_item_status_idx');
            });
        }

        if (!Schema::hasTable('bekasi_lplpo_effective_item_members')) {
            Schema::create('bekasi_lplpo_effective_item_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('effective_run_id')->constrained('bekasi_lplpo_effective_runs', 'id', 'bl_eff_mem_run_fk');
                $table->foreignId('effective_item_id')->constrained('bekasi_lplpo_effective_items', 'id', 'bl_eff_mem_item_fk');
                $table->foreignId('observation_id')->constrained('bekasi_lplpo_sync_observations', 'id', 'bl_eff_mem_obs_fk');
                $table->foreignId('raw_id')->constrained('bekasi_lplpo_raw', 'id', 'bl_eff_mem_raw_fk');
                $table->foreignId('item_id')->constrained('bekasi_lplpo_items', 'id', 'bl_eff_mem_norm_fk');
                $table->foreignId('faskes_id')->constrained('bekasi_lplpo_faskes', 'id', 'bl_eff_mem_faskes_fk');
                $table->foreignId('report_id')->constrained('bekasi_lplpo_reports', 'id', 'bl_eff_mem_report_fk');
                $table->string('kode_sarana');
                $table->string('nama_pkm');
                $table->string('kodeMasterFaskes', 20)->nullable();
                $table->string('mapping_status', 24);
                $table->timestamps();
                // Every observation has exactly one candidate within this build.
                $table->unique(['effective_run_id', 'observation_id'], 'bl_eff_mem_obs_uq');
            });
        }

        if (!Schema::hasTable('bekasi_lplpo_quality_issues')) {
            Schema::create('bekasi_lplpo_quality_issues', function (Blueprint $table) {
                $table->id();
                $table->foreignId('effective_run_id')->constrained('bekasi_lplpo_effective_runs', 'id', 'bl_eff_q_run_fk');
                $table->foreignId('effective_item_id')->nullable()->constrained('bekasi_lplpo_effective_items', 'id', 'bl_eff_q_item_fk');
                $table->string('issue_code', 40);
                $table->string('severity', 16);
                $table->string('status', 16)->default('OPEN');
                $table->string('canonical_item_hash', 64)->nullable();
                $table->string('transaction_hash', 64)->nullable();
                $table->json('details');
                $table->timestamps();
                $table->index(['effective_run_id', 'issue_code'], 'bl_eff_q_code_idx');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback otomatis akan menghapus histori kandidat. Gunakan backup terkontrol.');
    }
};
