-- Read-only diagnostics for local development. Change effective run ID.
SET @effective = 1;

SELECT id, snapshot_run_id, compare_run_id, scope, occurrences,
       candidate_count, review_count, status, reporting_status, built_at
FROM bekasi_lplpo_effective_runs
ORDER BY id DESC;

SELECT issue_code, severity, COUNT(*) AS total_issues
FROM bekasi_lplpo_quality_issues
WHERE effective_run_id = @effective
GROUP BY issue_code, severity
ORDER BY total_issues DESC;

-- Source observations for the six raw IDs in the supplied comparison.
SELECT ei.id AS candidate_id, ei.nama_pkm, ei.nama_obat, ei.expired_date,
       ei.occurrence_count, ei.compare_occurrence_count, ei.flags,
       em.raw_id, em.kode_sarana, em.kodeMasterFaskes, sp.page, so.row_position
FROM bekasi_lplpo_effective_item_members em
JOIN bekasi_lplpo_effective_items ei ON ei.id = em.effective_item_id
JOIN bekasi_lplpo_sync_observations so ON so.id = em.observation_id
JOIN bekasi_lplpo_sync_run_pages sp ON sp.id = so.run_page_id
WHERE em.effective_run_id = @effective
  AND em.raw_id IN (5907,5908,6562,6563,6662,6663)
ORDER BY ei.id, sp.page, so.row_position;

-- Variants remain separate; do not sum quantities.
SELECT id, nama_pkm, nomor_lplpo, tanggal, nama_obat, satuan, expired_date,
       occurrence_count, compare_occurrence_count, variant_count,
       stok_optimum, permintaan, stok_awal_program, penerimaan_program, penggunaan_program, flags
FROM bekasi_lplpo_effective_items
WHERE effective_run_id = @effective AND variant_count > 1
ORDER BY nama_pkm, nomor_lplpo, canonical_item_hash, id;

-- Source mapping frozen at build.
SELECT kode_sarana, nama_pkm, kodeMasterFaskes, mapping_status,
       COUNT(*) AS occurrence_count
FROM bekasi_lplpo_effective_item_members
WHERE effective_run_id = @effective AND mapping_status <> 'MAPPED'
GROUP BY kode_sarana, nama_pkm, kodeMasterFaskes, mapping_status;
