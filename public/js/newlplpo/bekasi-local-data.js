(() => {
    'use strict';
    const init = () => {
        const root = document.getElementById('bekasi-local');
        if (!root) return;
        const el = id => document.getElementById(id);
        const form = el('formFilter');
        let page = 1, hasNext = false, pending = null, applied = new URLSearchParams(new FormData(form));
        const fields = ['smiley_kode_sarana','smiley_nama_fasyankes','nama_pkm','master_name','mapping_status','tanggal','nomor_lplpo','kode_obat_kfa','nama_obat','satuan','stok_awal_rutin','stok_awal_program','stok_awal_jkn','penerimaan_rutin_pkd','penerimaan_program','penerimaan_jkn','penggunaan_rutin','penggunaan_program','penggunaan_jkn','expired_date','stok_optimum','permintaan'];
        const numeric = new Set(fields.slice(10,19).concat(fields.slice(20)));
        function cell(tr, value, cls) {
            const td = document.createElement('td');
            td.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
            if (cls) td.className = cls;
            tr.append(td);
        }
        function render(rows, limit) {
            const body = el('tableBody'); body.replaceChildren();
            if (!rows.length) {
                const tr = body.insertRow(); const td = tr.insertCell(); td.colSpan = fields.length + 1;
                td.className = 'text-center text-muted empty-row'; td.textContent = 'Tidak ada data lokal untuk filter ini.'; return;
            }
            rows.forEach((row, index) => {
                const tr = body.insertRow(); cell(tr, (page-1)*limit+index+1, 'text-center');
                fields.forEach(key => cell(tr, key === 'master_name' ? [row.master_name,row.kodeMasterFaskes].filter(Boolean).join(' — ') : row[key], numeric.has(key) ? 'number-cell' : ''));
            });
        }
        async function load(target) {
            if (pending) pending.abort();
            const request = new AbortController(); pending = request;
            const params = new URLSearchParams(applied); params.set('page', target); params.set('limit', el('limit').value);
            el('loadingIndicator').classList.remove('d-none'); el('errorContainer').classList.add('d-none');
            el('btnPrevious').disabled = el('btnNext').disabled = true;
            try {
                const url = new URL(root.dataset.url, location.href); url.search = params.toString();
                const res = await fetch(url, {headers:{Accept:'application/json'}, signal:request.signal});
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal membaca data lokal.');
                if (pending !== request) return;
                page = data.page; hasNext = data.hasNext; render(data.data,data.limit);
                el('periodeLabel').textContent = data.start_date + ' – ' + data.end_date;
                el('pageInfo').textContent = `Halaman ${page} / ${data.last_page} · ${data.total.toLocaleString('id-ID')} record historis`;
                const s = data.last_completed_sync;
                el('syncInfo').textContent = s ? `Sinkronisasi selesai terakhir: ${s.completed_at} (waktu database), cakupan ${s.start_date} – ${s.end_date}. Tidak menjamin seluruh periode filter lengkap.` : 'Belum ada sinkronisasi selesai.';
            } catch (error) {
                if (error.name === 'AbortError' || pending !== request) return;
                el('errorMessage').textContent = error.message + ' Data sebelumnya mungkin tidak sesuai filter.';
                el('errorContainer').classList.remove('d-none');
                render([], Number(el('limit').value)); el('pageInfo').textContent = 'Data gagal dimuat'; el('periodeLabel').textContent = '—'; el('syncInfo').textContent = ''; page = 1; hasNext = false;
            } finally {
                if (pending === request) { pending = null; el('loadingIndicator').classList.add('d-none'); el('btnPrevious').disabled = page <= 1; el('btnNext').disabled = !hasNext; }
            }
        }
        form.addEventListener('submit', event => { event.preventDefault(); applied = new URLSearchParams(new FormData(form)); load(1); });
        el('btnReset').addEventListener('click', () => { form.reset(); el('limit').value = '50'; applied = new URLSearchParams(new FormData(form)); load(1); });
        el('limit').addEventListener('change', () => load(1));
        el('btnPrevious').addEventListener('click', () => { if (page > 1) load(page-1); });
        el('btnNext').addEventListener('click', () => { if (hasNext) load(page+1); });
        load(1);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init); else init();
})();
