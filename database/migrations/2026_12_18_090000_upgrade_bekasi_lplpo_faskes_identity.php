<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL/MariaDB: one ALTER statement; DDL is not a transactional data repair.
        // Nullable during transition so legacy records can be adopted, not deleted.
        DB::statement(<<<'SQL'
            ALTER TABLE bekasi_lplpo_faskes
                ADD COLUMN identity_hash VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER kode_sarana,
                ADD COLUMN nama_pkm_normalized VARCHAR(255) NULL AFTER nama_pkm,
                ADD UNIQUE INDEX bl_faskes_identity_uq (identity_hash),
                ADD INDEX bl_faskes_sarana_idx (kode_sarana),
                DROP INDEX bekasi_lplpo_faskes_kode_sarana_unique
            SQL);
    }

    public function down(): void
    {
        // Restoring the old uniqueness would collapse distinct puskesmas.
        throw new RuntimeException(
            'Migration identitas tidak boleh di-rollback otomatis. Restore backup sebelum upgrade.'
        );
    }
};
