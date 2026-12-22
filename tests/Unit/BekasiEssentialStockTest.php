<?php

namespace Tests\Unit;

use App\Http\Controllers\NewLplpo\BekasiEssentialStockController;
use App\Services\NewLplpo\BekasiEssentialStockRules;
use App\Services\NewLplpo\BekasiEssentialStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BekasiEssentialStockTest extends TestCase
{
    private const LEGACY = 'bekasi_lplpo_stok_esensial';
    private const CITY = 'bekasi_lplpo_stok_esensial_kota';

    private function values(string $min = '2.0001', string $opt = '5.0000'): array
    {
        return [
            'stok_minimal' => $min,
            'stok_optimum' => $opt,
            'obat_esensial' => '1',
            'obat_formularium_puskesmas' => '0',
        ];
    }

    public function test_threshold_precision_and_flags(): void
    {
        $validated = BekasiEssentialStockRules::thresholds(
            $this->values('9999999999999999.0001', '9999999999999999.0002')
        );
        self::assertSame('9999999999999999.0001', $validated['stok_minimal']);
        self::assertTrue($validated['obat_esensial']);
        self::assertFalse($validated['obat_formularium_puskesmas']);
    }

    public function test_optimum_cannot_be_less_than_minimal(): void
    {
        $this->expectException(ValidationException::class);
        BekasiEssentialStockRules::thresholds($this->values('5.0001', '5.0000'));
    }

    public function test_negative_threshold_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        BekasiEssentialStockRules::thresholds($this->values('-1', '5'));
    }

    public function test_stale_facility_write_is_rejected_before_database_access(): void
    {
        $request = Request::create('/newlplpo/bekasi/stok-esensial', 'POST',
            $this->values() + ['tahun' => 2026, 'obat_id' => 1, 'kodeFaskes' => '32750200001']);
        $request->setUserResolver(fn () => (object) ['groupid' => 1, 'userid' => 'admin']);
        $controller = new BekasiEssentialStockController(new BekasiEssentialStockService());

        try {
            $controller->store($request);
            self::fail('Form lama tidak boleh mengubah master kota.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('scope_version', $e->errors());
            self::assertArrayHasKey('kodeFaskes', $e->errors());
        }
    }

    private function inMemory(callable $test): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('PDO SQLite diperlukan. Database aplikasi tidak digunakan.');
        }

        $original = DB::getDefaultConnection();
        $name = 'bekasi_essential_city_test_memory';
        config(['database.connections.' . $name => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge($name);
        DB::setDefaultConnection($name);

        try {
            $schema = Schema::connection($name);
            $schema->create('bekasi_lplpo_satuan', function (Blueprint $t) {
                $t->id();
                $t->string('nama_satuan');
            });
            $schema->create('bekasi_lplpo_obat', function (Blueprint $t) {
                $t->id();
                $t->string('nama_obat');
                $t->string('kode_obat_kfa')->nullable();
                $t->unsignedBigInteger('satuan_id');
            });
            DB::table('bekasi_lplpo_satuan')->insert([
                ['id' => 1, 'nama_satuan' => 'Tablet'],
                ['id' => 2, 'nama_satuan' => 'Botol'],
            ]);
            DB::table('bekasi_lplpo_obat')->insert([
                ['id' => 1, 'nama_obat' => 'Obat A', 'kode_obat_kfa' => null, 'satuan_id' => 1],
                ['id' => 2, 'nama_obat' => 'Obat A', 'kode_obat_kfa' => null, 'satuan_id' => 2],
            ]);
            $test($schema);
        } finally {
            DB::setDefaultConnection($original);
            DB::purge($name);
        }
    }

    private function migrateCity(): void
    {
        $migration = require database_path(
            'migrations/2026_12_22_100000_create_bekasi_lplpo_stok_esensial_kota_table.php'
        );
        $migration->up();
    }

    private function legacyFixture($schema, bool $conflict): void
    {
        // Only the explicitly selected in-memory connection is used.
        $schema->create(self::LEGACY, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('obat_id');
            $t->char('kodeFaskes', 20);
            $t->unsignedSmallInteger('tahun');
            $t->decimal('stok_minimal', 20, 4);
            $t->decimal('stok_optimum', 20, 4);
            $t->boolean('obat_esensial');
            $t->boolean('obat_formularium_puskesmas');
            $t->char('created_by', 36)->nullable();
            $t->char('updated_by', 36)->nullable();
            $t->timestamps();
        });

        DB::table(self::LEGACY)->insert([
            $this->values() + ['id' => 11, 'obat_id' => 1, 'tahun' => 2026, 'kodeFaskes' => '32750200001'],
            $this->values($conflict ? '3' : '2.0001', '5.0000') + [
                'id' => 22, 'obat_id' => 1, 'tahun' => 2026, 'kodeFaskes' => '32750200002',
            ],
            $this->values() + ['id' => 33, 'obat_id' => 2, 'tahun' => 2026, 'kodeFaskes' => '32750200001'],
        ]);
    }

    public function test_city_crud_copy_unique_and_master_untouched(): void
    {
        $this->inMemory(function ($schema) {
            $this->migrateCity(); // No legacy table required for a fresh install.
            self::assertFalse($schema->hasColumn(self::CITY, 'kodeFaskes'));
            $service = new BekasiEssentialStockService();
            $actor = 'test-user';

            $first = $this->values() + ['obat_id' => 1, 'tahun' => 2026];
            $service->create($first, $actor);
            $service->create($this->values() + ['obat_id' => 2, 'tahun' => 2026], $actor);

            self::assertSame(2, $service->page(2026, '', null)->total());
            self::assertSame(2, $service->drugs()->count());
            $row = DB::table(self::CITY)->where('obat_id', 1)->first();

            try {
                $service->create($first, $actor);
                self::fail('Obat yang sama tidak boleh diduplikasi pada satu tahun.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('obat_id', $e->errors());
            }

            // Existing target row must remain unchanged.
            $service->create($this->values('7','9') + ['obat_id' => 1, 'tahun' => 2027], $actor);
            self::assertSame(['added' => 1, 'skipped' => 1], $service->copyYear(2026, 2027, $actor));
            self::assertSame(['added' => 0, 'skipped' => 2], $service->copyYear(2026, 2027, $actor));
            self::assertEquals(7, DB::table(self::CITY)->where('tahun', 2027)->where('obat_id', 1)->value('stok_minimal'));

            $service->update((string) $row->id, $this->values('6','7'), $actor);
            self::assertEquals(6, $service->find((string) $row->id)->stok_minimal);

            $service->delete((string) $row->id);
            self::assertSame(1, $service->page(2026, '', null)->total());
            self::assertSame(2, DB::table('bekasi_lplpo_obat')->count());
        });
    }

    public function test_migration_merges_identical_rows_and_preserves_legacy(): void
    {
        $this->inMemory(function ($schema) {
            $this->legacyFixture($schema, false);
            $before = DB::table(self::LEGACY)->orderBy('id')->get()->toArray();
            $this->migrateCity();

            self::assertSame(2, DB::table(self::CITY)->count());
            self::assertEquals($before, DB::table(self::LEGACY)->orderBy('id')->get()->toArray());
            $row = DB::table(self::CITY)->where('obat_id', 1)->first();
            self::assertEquals(11, $row->id);
            self::assertEquals(2.0001, $row->stok_minimal);
        });
    }

    public function test_migration_stops_before_creating_city_table_on_conflict(): void
    {
        $this->inMemory(function ($schema) {
            $this->legacyFixture($schema, true);
            $before = DB::table(self::LEGACY)->orderBy('id')->get()->toArray();

            try {
                $this->migrateCity();
                self::fail('Nilai lama yang berbeda tidak boleh digabung otomatis.');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('2026:1', $e->getMessage());
                self::assertFalse($schema->hasTable(self::CITY));
                self::assertEquals($before, DB::table(self::LEGACY)->orderBy('id')->get()->toArray());
            }
        });
    }
}
