(() => {
    'use strict';
    function init() {
        const table = document.getElementById('kohortBayiTable');
        if (!table) return;
        const headers = ['main', 'sub', 'detail'].map(key => table.querySelector('.kb-header-' + key));
        if (headers.some(header => !header)) {
            console.warn('[Kohort Bayi] Header 3 tingkat tidak ditemukan; sticky dinonaktifkan.');
            return;
        }
        function update() {
            const [main, sub] = headers;
            const first = main.getBoundingClientRect().height;
            table.style.setProperty('--kb-top2', first + 'px');
            table.style.setProperty('--kb-top3', first + sub.getBoundingClientRect().height + 'px');
            let left = 0;
            for (const key of ['no', 'nik', 'name']) {
                const cells = table.querySelectorAll('[data-column="' + key + '"]');
                if (!cells.length) continue;
                cells.forEach(cell => cell.style.setProperty('--kb-left', left + 'px'));
                left += cells[0].getBoundingClientRect().width;
            }
            table.classList.add('kb-ready');
        }
        update();
        window.addEventListener('resize', update);
        if (typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(update);
            headers.forEach(header => observer.observe(header));
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
