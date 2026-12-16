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
    var selectAllInput = document.getElementById('bulkSelectAll');
    var bulkCount = document.getElementById('bulkCount');
    var bulkHint = document.getElementById('bulkHint');
    var bulkSubmit = document.getElementById('bulkSubmit');
    var bulkCycle = document.getElementById('bulkCycle');
    var bulkRequirement = document.getElementById('bulkRequirement');
    var bulkTag = document.getElementById('bulkTag');
    var bulkCopy = document.getElementById('bulkCopy');
    var bulkDelete = document.getElementById('bulkDelete');
    var totalMatching = checkAll ? parseInt(checkAll.getAttribute('data-total'), 10) || 0 : 0;

    function formatNumber(value) {
        return String(value).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function selectAllActive() {
        return !!selectAllInput && selectAllInput.value === '1';
    }

    function syncBulkSelection() {
        var checked = caseCheckboxes.filter(function (box) { return box.checked; }).length;
        var total = selectAllActive() ? totalMatching : checked;

        if (bulkCount) {
            bulkCount.textContent = formatNumber(total);
        }

        if (bulkHint) {
            bulkHint.textContent = selectAllActive()
                ? 'Seluruh ' + formatNumber(totalMatching) + ' test case sesuai filter akan diproses (lintas halaman).'
                : 'Hanya ' + formatNumber(checked) + ' test case yang dicentang akan diproses.';
        }

        if (bulkSubmit) {
            bulkSubmit.disabled = total === 0;
        }

        if (bulkCopy) {
            bulkCopy.disabled = total === 0;
        }

        if (bulkCycle) {
            bulkCycle.disabled = total === 0;
        }

        if (bulkRequirement) {
            bulkRequirement.disabled = total === 0;
        }

        if (bulkTag) {
            bulkTag.disabled = total === 0;
        }

        if (bulkDelete) {
            bulkDelete.disabled = total === 0;
            bulkDelete.setAttribute('data-confirm', selectAllActive()
                ? 'Hapus seluruh ' + formatNumber(totalMatching) + ' test case sesuai filter? Tindakan ini tidak dapat dibatalkan.'
                : 'Hapus ' + formatNumber(checked) + ' test case yang dipilih? Tindakan ini tidak dapat dibatalkan.');
        }

        if (checkAll) {
            checkAll.checked = selectAllActive()
                ? totalMatching > 0
                : caseCheckboxes.length > 0 && checked === caseCheckboxes.length;
            checkAll.indeterminate = ! selectAllActive()
                && checked > 0 && checked < caseCheckboxes.length;
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            if (selectAllInput) {
                selectAllInput.value = checkAll.checked ? '1' : '0';
            }

            caseCheckboxes.forEach(function (box) { box.checked = checkAll.checked; });
            syncBulkSelection();

    var themeBtn = document.getElementById('themeToggle');
    function syncThemeIcon() {
        if (!themeBtn) return;
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        themeBtn.textContent = dark ? '☀' : '☾';
    }
    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var dark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (dark) {
                document.documentElement.removeAttribute('data-theme');
                try { localStorage.setItem('theme', 'light'); } catch (e) {}
            } else {
                document.documentElement.setAttribute('data-theme', 'dark');
                try { localStorage.setItem('theme', 'dark'); } catch (e) {}
            }
            syncThemeIcon();
        });
    }
    syncThemeIcon();

    document.querySelectorAll('[title]:not([aria-label])').forEach(function (el) {
        el.setAttribute('aria-label', el.getAttribute('title'));
    });
        });
    }

    caseCheckboxes.forEach(function (box) {
        box.addEventListener('change', function () {
            if (! box.checked && selectAllActive() && selectAllInput) {
                selectAllInput.value = '0';
            }

            syncBulkSelection();
        });
    });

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
