<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bekasi_lplpo_sync_runs')) {
            Schema::create('bekasi_lplpo_sync_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sync_state_id')
                    ->constrained('bekasi_lplpo_sync_states', 'id', 'bl_run_state_fk');
                $table->string('scope');
                $table->date('start_date');
                $table->date('end_date');
                $table->unsignedInteger('page_limit');
                // CAPTURING, CAPTURED, ABANDONED; never synonymous with validated reporting.
                $table->string('status', 20)->default('CAPTURING');
                $table->unsignedInteger('next_page')->default(1);
                $table->unsignedBigInteger('rows_received')->default(0);
                $table->dateTime('started_at');
                $table->dateTime('finished_at')->nullable();
                $table->timestamps();
                $table->index(['sync_state_id', 'status'], 'bl_run_state_status_idx');
                $table->index(['scope', 'status'], 'bl_run_scope_status_idx');
            });
        }

        if (!Schema::hasTable('bekasi_lplpo_sync_run_pages')) {
            Schema::create('bekasi_lplpo_sync_run_pages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('run_id')
                    ->constrained('bekasi_lplpo_sync_runs', 'id', 'bl_page_run_fk');
                $table->unsignedInteger('page');
                $table->unsignedInteger('rows_received');
                $table->string('page_hash', 64);
                $table->dateTime('fetched_at');
                $table->timestamps();
                $table->unique(['run_id', 'page'], 'bl_run_page_uq');
                $table->index(['run_id', 'page_hash'], 'bl_run_page_hash_idx');
            });
        }

        if (!Schema::hasTable('bekasi_lplpo_sync_observations')) {
            Schema::create('bekasi_lplpo_sync_observations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('run_page_id')
                    ->constrained('bekasi_lplpo_sync_run_pages', 'id', 'bl_obs_page_fk');
                $table->unsignedInteger('row_position'); // 1-based, from API response
                $table->foreignId('raw_id')
                    ->constrained('bekasi_lplpo_raw', 'id', 'bl_obs_raw_fk');
                $table->dateTime('observed_at');
                $table->timestamps();
                // NOT unique on raw_id: record each occurrence even if raw already exists.
                $table->unique(['run_page_id', 'row_position'], 'bl_obs_position_uq');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Rollback otomatis akan menghapus riwayat snapshot. Restore backup dengan prosedur terkontrol.'
        );
    }
};
