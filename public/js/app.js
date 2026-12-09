document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('sidebar');

    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });

        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 900 && sidebar.classList.contains('open')
                && !sidebar.contains(event.target) && !toggle.contains(event.target)) {
                sidebar.classList.remove('open');
            }
        });
    }

    document.querySelectorAll('.period-pill input[type="radio"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.period-pill').forEach(function (pill) {
                pill.classList.toggle('active', pill.contains(radio) && radio.checked);
            });
        });
    });

    var checkAll = document.getElementById('checkAll');
    var caseCheckboxes = Array.prototype.slice.call(document.querySelectorAll('.case-checkbox'));
    var bulkCount = document.getElementById('bulkCount');
    var bulkSubmit = document.getElementById('bulkSubmit');
    var bulkCopy = document.getElementById('bulkCopy');
    var bulkDelete = document.getElementById('bulkDelete');

    function syncBulkSelection() {
        var checked = caseCheckboxes.filter(function (box) { return box.checked; }).length;

        if (bulkCount) {
            bulkCount.textContent = checked;
        }

        if (bulkSubmit) {
            bulkSubmit.disabled = checked === 0;
        }

        if (bulkCopy) {
            bulkCopy.disabled = checked === 0;
        }

        if (bulkDelete) {
            bulkDelete.disabled = checked === 0;
        }

        if (checkAll) {
            checkAll.checked = caseCheckboxes.length > 0 && checked === caseCheckboxes.length;
            checkAll.indeterminate = checked > 0 && checked < caseCheckboxes.length;
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            caseCheckboxes.forEach(function (box) { box.checked = checkAll.checked; });
            syncBulkSelection();
        });
    }

    caseCheckboxes.forEach(function (box) { box.addEventListener('change', syncBulkSelection); });
    syncBulkSelection();

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('button[data-confirm]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!window.confirm(button.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });
});
