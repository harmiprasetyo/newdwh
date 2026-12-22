(() => {
    'use strict';
    // Measure rendered cells, not guessed widths. Recalculate after a sidebar
    // resize, viewport resize or webfont load. No third-party grid dependency.
    function freezeTable(table) {
        const scroll = table.closest('.bph-table-scroll');
        const header = table.tHead?.rows[0];
        if (!scroll || !header) return;

        function measure() {
            const cells = header.querySelectorAll('[data-freeze-key]');
            let left = 0;
            cells.forEach((cell) => {
                table.style.setProperty('--bph-left-' + cell.dataset.freezeKey, left + 'px');
                left += cell.getBoundingClientRect().width;
            });
            table.style.setProperty('--bph-head-height', header.getBoundingClientRect().height + 'px');

            // Keep some scrollable data visible on smaller viewports.
            table.classList.toggle('bph-freeze-ready', scroll.clientWidth > left + 120);
        }

        let pending = false;
        function schedule() {
            if (pending) return;
            pending = true;
            window.requestAnimationFrame(() => {
                pending = false;
                measure();
            });
        }
        measure();
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(schedule);
            observer.observe(scroll);
            observer.observe(table);
            observer.observe(header);
            header.querySelectorAll('[data-freeze-key]').forEach((cell) => observer.observe(cell));
        }
        window.addEventListener('resize', schedule, { passive: true });
        if (document.fonts?.ready) document.fonts.ready.then(schedule);
    }

    function ready() {
        document.querySelectorAll('[data-bph-freeze-table]').forEach(freezeTable);
        document.querySelectorAll('.bph-bar[data-width]').forEach((bar) => {
            const value = Number(bar.dataset.width);
            bar.style.width = Number.isFinite(value) ? Math.max(0, Math.min(100, value)) + '%' : '0%';
        });
        document.querySelectorAll('[data-bph-print]').forEach((button) => {
            button.addEventListener('click', () => window.print());
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready, { once: true });
    } else {
        ready();
    }
})();
