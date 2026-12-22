<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bekasi_lplpo_request_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('effective_run_id')->constrained('bekasi_lplpo_effective_runs', 'id', 'bl_rdec_run_fk');
            $table->string('canonical_item_hash', 64);
            $table->string('action', 16);
            $table->foreignId('chosen_item_id')->nullable()->constrained('bekasi_lplpo_effective_items', 'id', 'bl_rdec_item_fk');
            $table->decimal('chosen_request', 20, 4)->nullable();
            $table->unsignedBigInteger('previous_decision_id')->nullable();
            $table->string('group_fingerprint', 64);
            $table->string('rule_version', 32);
            $table->json('candidate_snapshot');
            $table->string('reviewer_key', 191);
            $table->string('evidence_ref', 255);
            $table->text('reason');
            $table->string('request_token', 36);
            $table->dateTime('created_at');
            $table->unique(['effective_run_id', 'canonical_item_hash', 'request_token'], 'bl_rdec_token_uq');
            $table->index(['effective_run_id', 'canonical_item_hash', 'id'], 'bl_rdec_group_idx');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback otomatis ditolak: keputusan reviewer adalah histori audit.');
    }
};
