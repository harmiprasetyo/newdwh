(() => {
    function init() {
        const form = document.getElementById('ki-filters');
        if (!form) return;
        const selects = Array.from(form.querySelectorAll('[data-region]'));
        selects.forEach((select, index) => {
            select.addEventListener('change', () => {
                selects.slice(index + 1).forEach(child => {
                    child.value = '';
                    child.disabled = true;
                });
                form.requestSubmit();
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
