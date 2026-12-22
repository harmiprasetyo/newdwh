<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('bekasi_lplpo_faskes', function(Blueprint $t) { $t->id(); $t->string('kode_sarana')->unique(); $t->string('nama_fasyankes'); $t->string('nama_pkm'); $t->timestamps(); });
 Schema::create('bekasi_lplpo_satuan', function(Blueprint $t) { $t->id(); $t->string('nama_satuan')->unique(); $t->timestamps(); });
 Schema::create('bekasi_lplpo_obat', function(Blueprint $t) { $t->id(); $t->string('identity_hash',64)->unique(); $t->string('kode_obat_kfa')->nullable()->index(); $t->string('nama_obat'); $t->foreignId('satuan_id')->constrained('bekasi_lplpo_satuan'); $t->timestamps(); });
 Schema::create('bekasi_lplpo_sources', function(Blueprint $t) { $t->id(); $t->string('kode')->unique(); $t->string('nama'); $t->timestamps(); });
 Schema::create('bekasi_lplpo_reports', function(Blueprint $t) { $t->id(); $t->foreignId('faskes_id')->constrained('bekasi_lplpo_faskes'); $t->string('nomor_lplpo'); $t->date('tanggal')->index(); $t->unique(['faskes_id','nomor_lplpo','tanggal'],'bl_report_uq'); $t->timestamps(); });
 Schema::create('bekasi_lplpo_raw', function(Blueprint $t) { $t->id(); $t->string('payload_hash',64)->unique(); $t->json('payload'); $t->timestamp('first_seen_at'); $t->timestamp('last_seen_at'); $t->timestamps(); });
 Schema::create('bekasi_lplpo_items', function(Blueprint $t) { $t->id(); $t->foreignId('report_id')->constrained('bekasi_lplpo_reports'); $t->foreignId('obat_id')->constrained('bekasi_lplpo_obat'); $t->foreignId('raw_id')->unique()->constrained('bekasi_lplpo_raw'); $t->string('identity_hash',64)->index(); $t->date('expired_date')->nullable()->index(); $t->decimal('stok_optimum',20,4)->nullable(); $t->decimal('permintaan',20,4)->nullable(); $t->timestamps(); });
 Schema::create('bekasi_lplpo_stocks', function(Blueprint $t) { $t->id(); $t->foreignId('item_id')->constrained('bekasi_lplpo_items'); $t->foreignId('source_id')->constrained('bekasi_lplpo_sources'); $t->decimal('stok_awal',20,4)->nullable(); $t->decimal('penerimaan',20,4)->nullable(); $t->decimal('penggunaan',20,4)->nullable(); $t->unique(['item_id','source_id'],'bl_stock_uq'); $t->timestamps(); });
 Schema::create('bekasi_lplpo_sync_states', function(Blueprint $t) { $t->id(); $t->string('scope')->unique(); $t->date('start_date'); $t->date('end_date'); $t->unsignedInteger('next_page')->default(1); $t->string('last_page_hash',64)->nullable(); $t->timestamp('completed_at')->nullable(); $t->timestamps(); });
 Schema::create('bekasi_lplpo_sync_logs', function(Blueprint $t) { $t->id(); $t->string('scope'); $t->unsignedInteger('page'); $t->string('status'); $t->unsignedInteger('rows')->default(0); $t->text('message')->nullable(); $t->timestamps(); });
 }
 public function down(): void {
 Schema::dropIfExists('bekasi_lplpo_sync_logs');
 Schema::dropIfExists('bekasi_lplpo_sync_states');
 Schema::dropIfExists('bekasi_lplpo_stocks');
 Schema::dropIfExists('bekasi_lplpo_items');
 Schema::dropIfExists('bekasi_lplpo_raw');
 Schema::dropIfExists('bekasi_lplpo_reports');
 Schema::dropIfExists('bekasi_lplpo_sources');
 Schema::dropIfExists('bekasi_lplpo_obat');
 Schema::dropIfExists('bekasi_lplpo_satuan');
 Schema::dropIfExists('bekasi_lplpo_faskes');
 }
};
