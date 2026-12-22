(() => {
    'use strict';
    function ready() {
        const select = document.getElementById('bse-drug');
        const search = document.getElementById('bse-drug-search');
        const kfa = document.getElementById('bse-kfa');
        const unit = document.getElementById('bse-unit');
        const count = document.getElementById('bse-drug-count');
        if (select && search && select.tagName === 'SELECT') {
            const placeholder = select.options[0].cloneNode(true);
            const all = Array.from(select.options).slice(1).map(option => ({
                element: option.cloneNode(true),
                search: option.textContent.trim().toLocaleLowerCase('id'),
            }));
            function showDetails() {
                const selected = select.selectedOptions[0];
                if (kfa) kfa.value = selected?.dataset.kfa || '—';
                if (unit) unit.value = selected?.dataset.unit || '—';
            }
            search.addEventListener('input', () => {
                const query = search.value.trim().toLocaleLowerCase('id');
                const selected = select.value;
                const matches = all.filter(item => item.search.includes(query));
                const shown = all.filter(item => item.search.includes(query) || item.element.value === selected);
                select.replaceChildren(placeholder.cloneNode(true), ...shown.map(item => item.element.cloneNode(true)));
                // Filtering must not change a selected drug.
                select.value = selected;
                if (count) count.textContent = matches.length + ' obat sesuai pencarian.';
                showDetails();
            });
            select.addEventListener('change', showDetails);
            showDetails();
        }

        document.querySelectorAll('form[data-bse-confirm]').forEach(form => {
            form.addEventListener('submit', event => {
                if (!window.confirm(form.dataset.bseConfirm)) event.preventDefault();
            });
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready, { once: true });
    } else {
        ready();
    }
})();
