(function ($) {
    'use strict';
    const form = document.getElementById('asset-form');
    const fields = form.elements;
    const group = form.querySelector('#af-group');
    const plan = fields.rencana_operasional;
    const sections = form.querySelectorAll('[data-section]');
    const format = value => value.toLocaleString('en-US');
    const amount = input => Number(input.value.replace(/,/g, '')) || 0;
    const output = (id, value) => {
        document.getElementById('af-' + id).value = value === null ? '—' : format(value);
    };

    function calculate() {
        const cost = amount(fields.nilai_asset);
        const residual = Math.round(cost * Math.round(fields.disposal_persen.value * 100) / 10000);
        const base = cost - residual;
        const months = fields.depresiasi.value * 12 - form.dataset.months;
        const remaining = base - form.dataset.posted;
        const target = fields.utilitas_per_hari.value * fields.hari_per_tahun.value * fields.depresiasi.value;
        let services = 0;
        form.querySelectorAll('[data-key="biaya"]').forEach(input => services += amount(input));
        output('residual', residual);
        output('base', base);
        output('monthly', months > 0 && remaining >= 0 ? Math.round(remaining / months) : 0);
        output('target', target);
        output('estimate', target && cost ? Math.round((base + services) / target) : null);
    }

    function money(input) {
        const digits = input.value.replace(/,/g, '');
        const valid = /^\d{0,12}$/.test(digits);
        input.setCustomValidity(valid ? '' : 'Masukkan rupiah bulat, maksimal 12 digit.');
        if (valid && digits) input.value = format(Number(digits));
    }

    if (group) {
        const original = new Map();
        form.querySelectorAll('[data-group]').forEach(input => original.set(input, input.value));
        function toggleGroup() {
            fields.helpa.value = group.checked ? 'Y' : 'N';
            original.forEach((value, input) => {
                input.disabled = !group.checked;
                if (!group.checked) input.value = value;
            });
            money(fields.nilai_asset);
            calculate();
        }
        group.addEventListener('change', toggleGroup);
        toggleGroup();
    }

    function addRow(section, data = {tahun: new Date().getFullYear()}) {
        const row = section.querySelector('template').content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-key]').forEach(input => {
            input.value = data[input.dataset.key] || '';
            if (input.hasAttribute('data-money')) money(input);
        });
        row.querySelector('.af-remove').onclick = () => {
            row.remove();
            calculate();
        };
        section.querySelector('tbody').appendChild(row);
        return row;
    }

    if (plan) {
        const saved = JSON.parse(plan.value || '{}');
        sections.forEach(section => {
            const rows = saved[section.dataset.section] || [];
            rows.forEach(row => addRow(section, row));
            if (!rows.length) {
                // An untouched starter row is optional. Once used it validates like any other row.
                const starter = addRow(section);
                const required = starter.querySelectorAll('[required]');
                starter.dataset.empty = 'true';
                required.forEach(input => input.required = false);
                starter.addEventListener('input', () => {
                    delete starter.dataset.empty;
                    required.forEach(input => input.required = true);
                }, {once:true});
            }
            section.querySelector('.af-add').onclick = () => addRow(section).querySelector('input,select').focus();
        });
    }
    money(fields.nilai_asset);
    calculate();
    form.addEventListener('input', event => {
        const input = event.target;
        if (input.hasAttribute('data-money')) money(input);
        if (input.dataset.key === 'tanggal' && input.value) {
            input.closest('tr').querySelector('[data-key="tahun"]').value = input.value.slice(0, 4);
        }
        calculate();
    });
    form.addEventListener('change', calculate);
    form.addEventListener('invalid', event => {
        const section = event.target.closest('details');
        if (section) section.open = true;
    }, true);

    form.addEventListener('submit', event => {
        event.preventDefault();
        const buttons = $(form).find(':submit');
        if (buttons.prop('disabled')) return;
        if (group && group.checked && !window.confirm('Terapkan seluruh isi form ke semua unit dalam grup?')) return;
        if (plan) {
            const data = {};
            sections.forEach(section => {
                data[section.dataset.section] = Array.from(section.querySelectorAll('tbody tr:not([data-empty])'), row => {
                    const item = {};
                    row.querySelectorAll('[data-key]').forEach(input => {
                        item[input.dataset.key] = input.hasAttribute('data-money') ? String(amount(input)) : input.value.trim();
                    });
                    return item;
                });
            });
            plan.value = JSON.stringify(data);
        }
        const again = event.submitter && event.submitter.id === 'af-again';
        const error = document.getElementById('af-error');
        error.textContent = '';
        buttons.prop('disabled', true);
        $.post(form.action, $(form).serialize(), null, 'json').done(result => {
            if (result.status === 1) {
                if (again) window.location.reload();
                else window.location.assign(form.dataset.back);
                return;
            }
            error.textContent = result.pesan || 'Aset gagal disimpan.';
            buttons.prop('disabled', false);
        }).fail(() => {
            error.textContent = 'Tidak ada konfirmasi dari server. Periksa daftar aset sebelum mencoba lagi.';
            buttons.prop('disabled', false);
        });
    });
})(jQuery);
