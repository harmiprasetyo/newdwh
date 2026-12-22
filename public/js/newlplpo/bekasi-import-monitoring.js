(() => {
    'use strict';
    const root = document.getElementById('bekasi-monitor');
    if (!root) return;
    const el = id => document.getElementById('bm-' + id);
    const fmt = n => n == null ? '—' : Number(n).toLocaleString('id-ID');
    const node = (tag, text, cls) => { const e = document.createElement(tag); if (text != null) e.textContent = text; if (cls) e.className = cls; return e; };
    const pairs = (id, rows) => { const target = el(id); target.replaceChildren(); rows.forEach(([k,v]) => { const r = node('div',null,'bm-pair'); r.append(node('span',k,'text-muted'),node('span',v ?? '—','fw-semibold')); target.append(r); }); };
    const table = (id, headers, rows) => { const t = node('table',null,'table table-sm table-striped align-middle'); const head = t.createTHead().insertRow(); headers.forEach(h => head.append(node('th',h))); const body = t.createTBody(); rows.forEach(row => { const r = body.insertRow(); row.forEach(v => { const cell=node('td'); if(v instanceof Node)cell.append(v);else cell.textContent=v ?? '—';r.append(cell); }); }); if (!rows.length) { const c = body.insertRow().insertCell(); c.colSpan=headers.length; c.textContent='Tidak ada data'; } el(id).replaceChildren(t); };
    const get = async (url, params={}) => { const u = new URL(url,location.href); Object.entries(params).forEach(([k,v]) => { if(v !== '') u.searchParams.set(k,v); }); const r = await fetch(u,{headers:{Accept:'application/json'},cache:'no-store',credentials:'same-origin'}); if(!r.ok) throw Error('Request gagal (HTTP '+r.status+')'); return r.json(); };
    let statesPage=1, logsPage=1, filters={}, busy=false;
    const nav = (id,data,set) => { const prev=node('button','Previous','btn btn-sm btn-outline-secondary'), next=node('button','Next','btn btn-sm btn-outline-primary'); prev.disabled=data.current_page<=1; next.disabled=data.current_page>=data.last_page; prev.onclick=()=>{set(data.current_page-1); refresh();}; next.onclick=()=>{set(data.current_page+1); refresh();}; el(id+'-nav').replaceChildren(prev,node('span',`Halaman ${data.current_page} / ${data.last_page} · ${fmt(data.total)} record`,'small'),next); };
    let mappingId=null, saving=false;
    const select=el('map-select');
    function closeMapping(){ if(saving)return; mappingId=null; el('map-form').classList.add('d-none'); }
    el('map-cancel').onclick=closeMapping;
    async function openMapping(r){
        if(saving)return; mappingId=r.id; el('map-name').textContent=r.nama_pkm+' · '+r.kode_sarana;
        el('map-error').textContent=''; el('map-form').classList.remove('d-none');
        select.replaceChildren(new Option('Memuat...', '')); select.disabled=true;
        try { const options=await get(root.dataset.options); if(mappingId!==r.id)return;
            select.replaceChildren(new Option('Pilih Puskesmas',''));
            options.forEach(m=>select.add(new Option(m.namaFaskes+' — '+m.kodeFaskes,m.kodeFaskes)));
            select.value=r.kodeMasterFaskes||''; select.disabled=false;
            if(window.jQuery && jQuery.fn.select2){const q=jQuery(select);if(q.hasClass('select2-hidden-accessible'))q.select2('destroy');q.select2({width:'100%'});}
        }catch(e){el('map-error').textContent=e.message;}
    }
    function mapButton(r){const b=node('button','Mapping','btn btn-sm btn-outline-primary');b.type='button';b.onclick=()=>openMapping(r);return b;}
    el('map-form').onsubmit=async e=>{e.preventDefault();if(saving||!mappingId||!select.value||select.disabled)return;
        if(!confirm('Simpan mapping ke Puskesmas yang dipilih?'))return;
        saving=true; const submit=e.target.querySelector('[type=submit]');submit.disabled=true;
        try {const url=root.dataset.save.replace(/\/0$/,'/'+mappingId);const res=await fetch(url,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':root.dataset.csrf},body:JSON.stringify({kodeFaskes:select.value})});if(!res.ok)throw Error('Gagal menyimpan (HTTP '+res.status+')');saving=false;closeMapping();refresh();}catch(err){el('map-error').textContent=err.message;}finally{saving=false;submit.disabled=false;}
    };
    const dateWib=(v,tz)=>{if(!v)return '—';if(tz==='UTC')return new Intl.DateTimeFormat('id-ID',{dateStyle:'medium',timeStyle:'medium',timeZone:'Asia/Jakarta'}).format(new Date(v.replace(' ','T')+'Z'))+' WIB';return v+' ('+tz+')';};
    function render(d) {
        const labels={raw:'Raw Data',items:'Detail Item',stocks:'Detail Stok',reports:'Laporan LPLPO',faskes:'Fasyankes',obat:'Master Obat',satuan:'Satuan',sources:'Sumber Persediaan'};
        el('counts').replaceChildren(); Object.entries(labels).forEach(([k,v])=>{const col=node('div',null,'col-6 col-lg-3');const card=node('div',null,'card shadow-sm h-100');const b=node('div',null,'card-body');b.append(node('i',null,'bi bi-'+({raw:'database',items:'list-ul',stocks:'layers',reports:'file-text',faskes:'hospital',obat:'capsule',satuan:'box',sources:'boxes'}[k])+' text-primary fs-4'),node('div',v,'text-muted small'),node('div',fmt(d.counts[k]),'bm-number'));card.append(b);col.append(card);el('counts').append(col);});
        const s=d.state; pairs('state',s?[['Periode',s.start_date+' – '+s.end_date],['Status',s.completed_at?'COMPLETED':'BELUM SELESAI'],['Halaman diproses',fmt(s.next_page-1)],['Next page',s.next_page],['Completed at',dateWib(s.completed_at,d.timezone)],['Updated at',dateWib(s.updated_at,d.timezone)]]:[['Status','Belum ada sinkronisasi']]);
        const c=d.config; pairs('config',[['Scheduler (konfigurasi)',c.enabled?'Enabled':'Disabled'],['Mode',c.mode],['Interval terkonfigurasi',c.mode==='production'?'Harian 01:00 WIB':'Setiap menit'],['Limit',c.limit],['Pages per run (dev)',c.pages_per_run],['Start date',c.start_date],['Lookback',c.lookback_days+' hari'],['HTTP timeout',c.timeout+' detik']]);
        const m=d.mapping; pairs('mapping',[['Coverage',m.coverage==null?'—':fmt(m.coverage)+'%'],['Mapped',fmt(m.mapped)],['Unmapped',fmt(m.unmapped)],['Invalid reference',fmt(m.invalid)],['Master unik',fmt(m.distinct_master)]]); el('bar').style.width=(m.coverage??0)+'%'; el('bar').setAttribute('aria-valuenow',m.coverage??0);
        table('review',['Kode sarana','Nama PKM','Kode master','Status','Aksi'],m.review.map(r=>[r.kode_sarana,r.nama_pkm,r.kodeMasterFaskes,r.kodeMasterFaskes==null?'UNMAPPED':'INVALID',mapButton(r)]));
        table('manual',['Kode sarana','Nama PKM','Kode master','Aksi'],m.manual.map(r=>[r.kode_sarana,r.nama_pkm,r.kodeMasterFaskes,mapButton(r)]));
        const i=d.integrity; pairs('integrity',[['Raw tanpa item',fmt(i.raw_without_item)],['Item tanpa 3 sumber',fmt(i.items_without_three_sources)],['Relasi orphan',fmt(i.orphan_relations)],['Master sumber RUTIN/PROGRAM/JKN',i.expected_sources?'PASS':'REVIEW'],['Jumlah raw = item',d.counts.raw===d.counts.items?'PASS':'REVIEW'],['Jumlah stok = item × 3',d.counts.stocks===d.counts.items*3?'PASS':'REVIEW']]);
        const a=d.stats; pairs('stats',[['Percobaan halaman',fmt(a.attempts)],['Success',fmt(a.success_pages)],['Failed',fmt(a.failed_pages)],['Record diterima (kumulatif)',fmt(a.received)],['Success rate',Number(a.attempts)?fmt(100*Number(a.success_pages)/Number(a.attempts))+'%':'—']]);
        el('time').textContent='Data diperbarui: '+dateWib(d.checked_at,d.timezone);
    }
    async function refresh(){ if(busy)return; busy=true; el('refresh').disabled=true; try { const [d,s,l]=await Promise.all([get(root.dataset.summary),get(root.dataset.states,{page:statesPage}),get(root.dataset.logs,{...filters,page:logsPage})]); render(d); table('states',['Scope','Halaman','Next','Status','Completed','Updated'],s.data.map(r=>[r.scope,r.next_page-1,r.next_page,r.completed_at?'COMPLETED':'BELUM SELESAI',dateWib(r.completed_at,d.timezone),dateWib(r.updated_at,d.timezone)])); nav('states',s,p=>statesPage=p); table('logs',['Waktu','Scope','Page','Status','Rows'],l.data.map(r=>[dateWib(r.created_at,d.timezone),r.scope,r.page,r.status,r.rows])); nav('logs',l,p=>logsPage=p); el('error').classList.add('d-none'); } catch(e){el('error').textContent=e.message+' — data terakhir mungkin tidak mutakhir.';el('error').classList.remove('d-none');} finally {busy=false;el('refresh').disabled=false;} }
    el('refresh').onclick=refresh; el('filter').onsubmit=e=>{e.preventDefault();if(busy)return;filters=Object.fromEntries(new FormData(e.target));logsPage=1;refresh();}; refresh(); setInterval(()=>{if(!document.hidden)refresh();},30000);
})();
