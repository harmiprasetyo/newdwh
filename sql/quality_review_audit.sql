-- READ-ONLY. Set Effective Run ID to the chosen run.
SET @run = 1;

-- Identify overlapping flags on actual candidate IDs.
SELECT
  SUM(t.multivariant) AS multivariant_candidates,
  SUM(t.shared_stock) AS shared_stock_candidates,
  SUM(t.multivariant AND t.shared_stock) AS intersection_candidates,
  COUNT(*) AS union_candidates
FROM (
  SELECT effective_item_id,
    MAX(issue_code = 'MULTIVARIANT') AS multivariant,
    MAX(issue_code = 'SHARED_STOCK_VECTOR') AS shared_stock
  FROM bekasi_lplpo_quality_issues
  WHERE effective_run_id = @run
    AND effective_item_id IS NOT NULL
    AND issue_code IN ('MULTIVARIANT','SHARED_STOCK_VECTOR')
  GROUP BY effective_item_id
) t;

-- Full group values (including other expiry dates); never SUM stock.
SELECT ei.id, ei.canonical_item_hash, ei.facility_key, ei.nama_pkm,
       ei.nomor_lplpo, ei.tanggal, ei.nama_obat, ei.satuan, ei.expired_date,
       ei.stok_optimum, ei.permintaan,
       ei.stok_awal_rutin, ei.penerimaan_rutin_pkd, ei.penggunaan_rutin,
       ei.stok_awal_program, ei.penerimaan_program, ei.penggunaan_program,
       ei.stok_awal_jkn, ei.penerimaan_jkn, ei.penggunaan_jkn, ei.flags
FROM bekasi_lplpo_effective_items ei
WHERE ei.effective_run_id = @run
AND EXISTS (
    SELECT 1
    FROM bekasi_lplpo_effective_items flagged
    JOIN bekasi_lplpo_quality_issues q ON q.effective_item_id = flagged.id
        AND q.effective_run_id = flagged.effective_run_id
    WHERE flagged.effective_run_id = ei.effective_run_id
        AND flagged.facility_key = ei.facility_key
        AND flagged.nomor_lplpo = ei.nomor_lplpo
        AND flagged.tanggal = ei.tanggal
        AND flagged.obat_id = ei.obat_id
        AND q.issue_code IN ('MULTIVARIANT', 'SHARED_STOCK_VECTOR')
)
ORDER BY ei.nama_pkm, ei.nomor_lplpo, ei.obat_id, ei.expired_date, ei.id;

-- After saving one test note, the original issue remains OPEN.
SELECT n.id, n.issue_id, n.reviewer_key, n.note_type, n.created_at,
       q.status AS issue_status, r.reporting_status
FROM bekasi_lplpo_quality_review_notes n
JOIN bekasi_lplpo_quality_issues q ON q.id = n.issue_id AND q.effective_run_id = n.effective_run_id
JOIN bekasi_lplpo_effective_runs r ON r.id = n.effective_run_id
WHERE n.effective_run_id = @run
ORDER BY n.id DESC;
