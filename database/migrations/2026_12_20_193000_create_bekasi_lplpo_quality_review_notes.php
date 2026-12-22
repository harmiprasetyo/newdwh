<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bekasi_lplpo_quality_review_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('effective_run_id')->constrained('bekasi_lplpo_effective_runs', 'id', 'bl_review_run_fk');
            $table->foreignId('issue_id')->constrained('bekasi_lplpo_quality_issues', 'id', 'bl_review_issue_fk');
            // Authentication identifier may be a numeric ID or string username.
            $table->string('reviewer_key', 191);
            $table->string('note_type', 40);
            $table->text('note');
            $table->string('request_token', 36);
            $table->dateTime('created_at');
            $table->unique(['issue_id', 'request_token'], 'bl_review_token_uq');
            $table->index(['effective_run_id', 'issue_id'], 'bl_review_run_issue_idx');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback otomatis ditolak: catatan pemeriksaan adalah histori audit.');
    }
};
