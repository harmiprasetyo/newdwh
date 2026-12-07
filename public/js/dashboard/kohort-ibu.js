document.addEventListener('DOMContentLoaded', function () {

    const DEBUG = true;

    const table = document.getElementById('kohortTable');

    // Validasi tabel.
    if (!table) {
        console.warn('[Kohort Ibu] Tabel tidak ditemukan.');
        return;
    }

    const mainHeader = table.querySelector('.kohort-header-main');
    const subHeader = table.querySelector('.kohort-header-sub');

    // Debug struktur header.
    if (DEBUG) {
        console.log('[Kohort Ibu] JavaScript v0.2.2');

        console.table({
            table: !!table,
            mainHeader: !!mainHeader,
            subHeader: !!subHeader,
            headerRows: table.querySelectorAll('thead tr').length
        });
    }

    // Validasi header.
    if (!mainHeader || !subHeader) {
        console.error(
            '[Kohort Ibu] Struktur header bertingkat tidak ditemukan.'
        );

        console.log(
            '[Kohort Ibu] Header aktual:',
            table.querySelector('thead')?.outerHTML
        );

        return;
    }

    const frozenColumns = [
        'no',
        'nama',
        'nik',
        'alamat'
    ];

    function updateStickyOffsets() {

        // Hitung tinggi header utama.
        const headerHeight =
            mainHeader.getBoundingClientRect().height;

        table.style.setProperty(
            '--header-height',
            `${headerHeight}px`
        );

        let left = 0;

        // Hitung posisi masing-masing frozen column.
        frozenColumns.forEach(function (key) {

            const header = mainHeader.querySelector(
                `[data-column="${key}"]`
            );

            if (!header) {
                console.warn(
                    `[Kohort Ibu] Kolom ${key} tidak ditemukan.`
                );
                return;
            }

            const cells = table.querySelectorAll(
                `[data-column="${key}"]`
            );

            cells.forEach(function (cell) {
                cell.style.setProperty(
                    '--freeze-left',
                    `${left}px`
                );
            });

            left += header.getBoundingClientRect().width;

        });

        table.classList.add('kohort-ready');
    }

    // Inisialisasi sticky header.
    updateStickyOffsets();

    // Penyesuaian ketika ukuran browser berubah.
    window.addEventListener(
        'resize',
        updateStickyOffsets
    );

    // Pantau perubahan ukuran elemen.
    if (typeof ResizeObserver !== 'undefined') {

        const observer = new ResizeObserver(
            updateStickyOffsets
        );

        observer.observe(mainHeader);

        if (table.parentElement) {
            observer.observe(table.parentElement);
        }

        frozenColumns.forEach(function (key) {

            const header = mainHeader.querySelector(
                `[data-column="${key}"]`
            );

            if (header) {
                observer.observe(header);
            }

        });
    }

    if (DEBUG) {
        console.info(
            '[Kohort Ibu] Inisialisasi berhasil.'
        );
    }

});