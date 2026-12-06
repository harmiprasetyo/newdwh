$(function () {
    const table = document.getElementById('pemberianTable');
    const cfg = document.getElementById('pemberianConfig').dataset;
    const scroll = table.parentElement;
    const filter = document.getElementById('filterProgram');
    const failures = new Set();
    let pending = 0, active = null, busy = false;
    const message = (text, error = false) => $('#pemberianMessage').text(text).toggleClass('text-danger', error);
    const controls = () => $('#btnFinal,#btnTambahObat,#btnSimpanTambahObat').prop('disabled', busy || pending > 0 || !!active || failures.size > 0);
    function freeze() {
        const headers = Array.from(table.tHead.rows[0].cells).slice(0,5);
        let left = 0;
        headers.forEach((h,i) => {
            const cells = [h, ...Array.from(table.querySelectorAll('.pemberian-item')).map(row => row.cells[i])];
            cells.forEach(cell => { cell.classList.add('freeze-cell'); cell.classList.toggle('freeze-last', i===4); cell.style.setProperty('--freeze-left', `${left}px`); });
            left += h.getBoundingClientRect().width;
        });
        const height = Math.max(...Array.from(table.tHead.rows[0].cells).filter(h=>h.rowSpan===1).map(h=>h.getBoundingClientRect().height));
        table.style.setProperty('--header-height', `${height}px`);
    }
    const applyFilter = () => {
        let count=0;
        table.querySelectorAll('tbody tr[data-program]').forEach(row => {
            row.hidden = !!filter.value && row.dataset.program !== filter.value;
            if (!row.hidden && row.classList.contains('pemberian-item')) count++;
        });
        $('#programCount').text(`Menampilkan ${count} dari ${table.querySelectorAll('.pemberian-item').length} item`);
        scroll.scrollTop=0; freeze();
    };
    filter.addEventListener('change', applyFilter);
    $('#resetProgram').on('click', () => { filter.value=''; applyFilter(); });
    applyFilter();
    if (window.ResizeObserver) new ResizeObserver(freeze).observe(table);
    window.addEventListener('resize', freeze);
    const format = v => v === '' ? '—' : Number(v).toLocaleString('en-US');
    $(table).on('click', '.pemberian-edit', function () {
        if (busy || this.disabled || active) return;
        const button=this, old=button.dataset.value;
        const input=document.createElement('input');
        input.type='number'; input.min='0'; input.max='2147483647'; input.step='1';
        input.className='form-control form-control-sm pemberian-input';
        input.setAttribute('aria-label', button.getAttribute('aria-label'));
        input.value=button.dataset.retry ?? old;
        button.hidden=true; button.after(input); active=input; controls(); input.focus(); input.select();
        let finished=false;
        function end(cancel) {
            if(finished) return; finished=true;
            const value=input.value.trim(); input.remove(); button.hidden=false; active=null;
            if(cancel) { controls(); return; }
            if(!/^\d+$/.test(value) || Number(value)>2147483647) {
                failures.add(button); button.dataset.retry=value; button.classList.add('is-failed');
                button.textContent=format(old)+' !'; message('Masukkan bilangan bulat 0–2147483647. Klik kolom untuk memperbaiki.',true); controls(); return;
            }
            const normalized=String(Number(value));
            if(normalized===old && !failures.has(button)) { controls(); return; }
            pending++; button.disabled=true; button.textContent='Menyimpan…'; controls();
            $.ajax({url:button.dataset.url,type:'POST',dataType:'json',data:{_token:cfg.token,pemberian_program_pkd:normalized}})
            .done(res=>{
                button.dataset.value=String(res.value); delete button.dataset.retry; failures.delete(button);
                button.classList.remove('is-failed'); button.classList.add('is-saved'); button.textContent=format(button.dataset.value)+' ✓';
                message('Pemberian berhasil disimpan.');
            }).fail(xhr=>{
                failures.add(button); button.dataset.retry=normalized; button.classList.remove('is-saved'); button.classList.add('is-failed');
                button.textContent=format(old)+' !'; message(xhr.responseJSON?.message || 'Penyimpanan gagal. Klik kolom untuk mencoba lagi.',true);
            }).always(()=>{pending--;button.disabled=false;controls();});
        }
        input.addEventListener('blur',()=>end(false));
        input.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key==='Escape'){e.preventDefault();end(e.key==='Escape');button.focus();}});
    });
    window.addEventListener('beforeunload',e=>{if(pending||active||failures.size){e.preventDefault();e.returnValue='';}});
    $('#btnFinal').on('click',function(){
        if(busy||pending||active||failures.size) return;
        busy=true;controls();
        $.ajax({url:cfg.finish,type:'POST',dataType:'json',data:{_token:cfg.token}})
        .done(()=>Swal.fire({icon:'success',title:'Berhasil'}).then(()=>location.href=cfg.index))
        .fail(xhr=>{busy=false;controls();Swal.fire({icon:'error',title:'Gagal',text:xhr.responseJSON?.message||'Finalisasi gagal.'});});
    });
    $('#btnTambahObat').on('click',function(){
        if(busy||pending||active||failures.size)return;
        $('#frmTambahObat')[0].reset();$('#infoObatTambah').addClass('d-none');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTambahObat')).show();
    });
    $('#tambah_kode_obat').on('change',function(){
        const opt=$(this).find(':selected'); $('#infoNamaObat').text(opt.data('nama')||''); $('#infoSatuanObat').text(opt.data('satuan')||'');
        $('#infoObatTambah').toggleClass('d-none',!opt.data('nama'));
    });
    $('#frmTambahObat').on('submit',function(e){
        e.preventDefault();if(busy||pending||active||failures.size)return;busy=true;controls();
        $.ajax({url:cfg.add,type:'POST',dataType:'json',data:$(this).serialize()})
        .done(res=>{bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTambahObat')).hide();Swal.fire({icon:'success',title:'Berhasil',text:res.message}).then(()=>location.reload());})
        .fail(xhr=>{busy=false;controls();Swal.fire({icon:'error',title:'Gagal',text:xhr.responseJSON?.message||'Data gagal disimpan.'});});
    });
});
