(function () {
    function hookTodosBtn() {
        document.querySelectorAll('.btn-group a.btn').forEach(function (a) {
            const text = (a.textContent || '').trim().toLowerCase();
            if (text === 'todos' || text === 'all') {
                a.setAttribute('href', 'CRMAjustes');
                a.removeAttribute('target');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', hookTodosBtn);
    } else {
        hookTodosBtn();
    }
})();