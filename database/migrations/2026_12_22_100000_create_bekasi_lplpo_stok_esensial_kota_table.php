<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY = 'bekasi_lplpo_stok_esensial';
    private const CITY = 'bekasi_lplpo_stok_esensial_kota';

    public function up(): void
    {
        // This migration must run while application writes are stopped.
        // Never overwrite a table created by a previous attempt or by a user.
        if (Schema::hasTable(self::CITY)) {
            throw new RuntimeException(
                'Tabel stok esensial kota sudah ada. Periksa status migration sebelum melanjutkan.'
            );
        }

        $hasLegacy = Schema::hasTable(self::LEGACY);
        if ($hasLegacy) {
            $this->assertLegacyCompatible();
        }

        Schema::create(self::CITY, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('obat_id');
            $table->unsignedSmallInteger('tahun');
            $table->decimal('stok_minimal', 20, 4);
            $table->decimal('stok_optimum', 20, 4);
            $table->boolean('obat_esensial')->default(false);
            $table->boolean('obat_formularium_puskesmas')->default(false);
            $table->char('created_by', 36)->nullable();
            $table->char('updated_by', 36)->nullable();
            $table->timestamps();

            $table->unique(['tahun', 'obat_id'], 'bl_esensial_kota_identity_uq');
            $table->foreign('obat_id', 'bl_esensial_kota_obat_fk')
                ->references('id')->on('bekasi_lplpo_obat')->restrictOnDelete();
        });

        if (!$hasLegacy) {
            return;
        }

        try {
            DB::transaction(function () {
                // Same year/drug with identical four settings becomes one city row.
                // Keep old rows intact; preserve the earliest row's audit fields.
                $this->assertLegacyCompatible();
                $representatives = DB::table(self::LEGACY)
                    ->selectRaw('MIN(id) as representative_id')
                    ->groupBy('tahun', 'obat_id');

                $columns = [
                    'id', 'obat_id', 'tahun', 'stok_minimal', 'stok_optimum',
                    'obat_esensial', 'obat_formularium_puskesmas',
                    'created_by', 'updated_by', 'created_at', 'updated_at',
                ];

                $query = DB::table(self::LEGACY . ' as legacy')
                    ->joinSub($representatives, 'r', function ($join) {
                        $join->on('legacy.id', '=', 'r.representative_id');
                    })
                    ->select(array_map(fn ($column) => 'legacy.' . $column, $columns));

                DB::table(self::CITY)->insertUsing($columns, $query);

                $expected = DB::query()->fromSub($representatives, 'r')->count();
                if (DB::table(self::CITY)->count() !== $expected) {
                    throw new RuntimeException('Jumlah master kota hasil migrasi tidak sesuai.');
                }
            });
        } catch (Throwable $e) {
            // Target was created by this invocation and the data copy failed.
            // No legacy data is changed. With maintenance mode, no new city writes exist.
            Schema::dropIfExists(self::CITY);
            throw $e;
        }
    }

    private function assertLegacyCompatible(): void
    {
        // Compare numeric DECIMAL columns directly, not converted to PHP float.
        $conflicts = DB::table(self::LEGACY)
            ->select('tahun', 'obat_id')
            ->groupBy('tahun', 'obat_id')
            ->havingRaw(
                'MIN(stok_minimal) <> MAX(stok_minimal) OR ' .
                'MIN(stok_optimum) <> MAX(stok_optimum) OR ' .
                'MIN(obat_esensial) <> MAX(obat_esensial) OR ' .
                'MIN(obat_formularium_puskesmas) <> MAX(obat_formularium_puskesmas)'
            )
            ->orderBy('tahun')->orderBy('obat_id')->limit(20)->get();

        if ($conflicts->isNotEmpty()) {
            $keys = $conflicts->map(fn ($row) => $row->tahun . ':' . $row->obat_id)->implode(', ');
            throw new RuntimeException(
                'Ada nilai pengaturan lama yang berbeda antar-Puskesmas. ' .
                'Tahun:obat_id (maks 20): ' . $keys .
                '. Migrasi dihentikan; data lama tidak diubah. Tinjau nilai kota agar tidak salah pilih.'
            );
        }

        $invalid = DB::table(self::LEGACY)
            ->where(function ($query) {
                $query->where('stok_minimal', '<', 0)
                    ->orWhereColumn('stok_optimum', '<', 'stok_minimal')
                    ->orWhereNotBetween('tahun', [2000, 2100])
                    ->orWhereNotIn('obat_esensial', [0, 1])
                    ->orWhereNotIn('obat_formularium_puskesmas', [0, 1]);
            })->exists();

        if ($invalid) {
            throw new RuntimeException('Pengaturan lama tidak valid. Periksa nilai stok, tahun, dan flag sebelum migrasi.');
        }
    }

    public function down(): void
    {
        // Rolling back after operators have entered city settings could lose those settings.
        throw new RuntimeException(
            'Rollback otomatis dinonaktifkan untuk melindungi pengaturan kota. Backup dan susun rollback manual.'
        );
    }
};
