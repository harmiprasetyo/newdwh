(() => {
    'use strict';
    const ready = () => {
        const print = document.getElementById('beh-print');
        if (print) print.addEventListener('click', () => window.print());

        const from = document.getElementById('beh-from');
        const to = document.getElementById('beh-to');
        if (from && to) {
            const validate = () => {
                to.setCustomValidity(from.value <= to.value ? '' : 'Bulan akhir harus sama atau setelah bulan mulai.');
            };
            from.addEventListener('change', validate);
            to.addEventListener('change', validate);
            validate();
        }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, { once: true });
    else ready();
})();
