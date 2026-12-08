/* Family Notebook settings page: "Select All" for the backup export list. */
(function () {
    var all = document.getElementById('famnb_export_all');
    if (!all) return;
    document.getElementById('famnb_export_all').addEventListener('change', function(e) {
        const checkboxes = document.querySelectorAll('.fn-ws-checkbox');
        checkboxes.forEach(cb => cb.checked = e.target.checked);
    });
    document.querySelectorAll('.fn-ws-checkbox').forEach(cb => {
        cb.addEventListener('change', function() {
            const allChecked = document.querySelectorAll('.fn-ws-checkbox:checked').length === document.querySelectorAll('.fn-ws-checkbox').length;
            document.getElementById('famnb_export_all').checked = allChecked;
        });
    });
})();
