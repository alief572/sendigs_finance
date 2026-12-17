(function ($) {
    'use strict';
    $(function () {
        var root = $('#audit-trail');
        if (!root.length) { return; }
        var base = root.attr('data-url'), table, searchTimer, detailRequest, detailTrigger;
        var defaults = { date_from: root.attr('data-from'), date_to: root.attr('data-to'), module: '', status: '' };
        var applied = $.extend({}, defaults);
        var exportLabel = $('#audit-export').html();
        var eyeIcon = '<svg class="audit-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
        function dateLabel(value) {
            var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            return parts ? parts[3] + '/' + parts[2] + '/' + parts[1] : value;
        }
        function updateResultSummary(result) {
            $('#audit-result-count').text(result.recordsFiltered);
            var period = applied.date_from || applied.date_to ? (dateLabel(applied.date_from) || 'Awal riwayat') + ' – ' + (dateLabel(applied.date_to) || 'Terbaru') : 'Seluruh periode';
            var status = { '1': 'Sukses', '0': 'Gagal', unknown: 'Tidak diketahui' };
            var parts = [period, applied.module || 'Semua modul', status[applied.status] || 'Semua status'];
            if (table.search()) { parts.push('Pencarian: ' + table.search()); }
            $('#audit-active-filters').text(parts.join(' · '));
        }
        function error(message) { $('#audit-error').text(message || '').prop('hidden', !message); }
        function responseError(xhr, fallback) { return xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : fallback; }
        function escape(value) { return $('<span>').text(value == null || value === '' ? '—' : String(value)).html(); }
        function text(value) { return escape(value); }
        function badge(value, kind) { return '<span class="audit-badge audit-' + kind + '">' + escape(value) + '</span>'; }
        function filterValues() { return { date_from: $('#audit-from').val(), date_to: $('#audit-to').val(), module: $('#audit-module').val(), status: $('#audit-status').val() }; }
        if ($.fn.select2) { $('#audit-module').select2({ width: '100%', placeholder: 'Cari & pilih modul' }); }
        table = $('#audit-table').DataTable({
            serverSide: true, processing: true, scrollX: true, pageLength: 25,
            lengthMenu: [10, 25, 50, 100], order: [[1, 'desc']], orderMulti: false, searchDelay: 300,
            dom: 'rt<"row"<"col-sm-4"l><"col-sm-8"p>><"row"<"col-sm-12"i>>',
            ajax: function (request, callback) {
                $.ajax({ url: base + '/data', data: $.extend({}, request, applied), dataType: 'json', cache: false })
                    .done(function (result) { error(''); updateResultSummary(result); callback(result); })
                    .fail(function (xhr) {
                        error(responseError(xhr, 'Data Audit Trail gagal dimuat. Silakan terapkan filter kembali.'));
                        $('#audit-result-count').text('—'); $('#audit-active-filters').text('Riwayat belum dapat dimuat.');
                        callback({ draw: request.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
                    });
            },
            columns: [
                { data: null, orderable: false, render: function (data, type, row, meta) { return meta.row + meta.settings._iDisplayStart + 1; } },
                { data: 'created_at', className: 'audit-time', render: function (value) {
                    var parts = /^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})$/.exec(value || '');
                    return parts ? escape(dateLabel(parts[1])) + '<small>' + escape(parts[2]) + ' WIB</small>' : text(value);
                } },
                { data: 'username', render: function (value) {
                    var initials = value ? String(value).slice(0, 2).toUpperCase() : '—';
                    return '<span class="audit-user"><span class="audit-avatar" aria-hidden="true">' + escape(initials) + '</span>' + escape(value) + '</span>';
                } },
                { data: 'module', render: function (v) { return badge(v, 'module'); } },
                { data: 'methode', render: function (v) { return badge(v, 'method'); } },
                { data: 'status', render: function (v) { return String(v) === '1' ? badge('Sukses', 'success') : (String(v) === '0' ? badge('Gagal', 'failed') : badge('Tidak diketahui', 'unknown')); } },
                { data: 'message', render: function (v) { return '<span class="audit-summary">' + escape(v) + '</span>'; } },
                { data: 'id', orderable: false, searchable: false, render: function () { return '<button type="button" class="btn audit-detail-button" aria-label="Lihat detail aktivitas">' + eyeIcon + ' Detail</button>'; } }
            ],
            language: { emptyTable: 'Belum ada aktivitas yang tercatat.', zeroRecords: 'Tidak ada aktivitas sesuai filter.', processing: 'Memuat aktivitas...', lengthMenu: 'Tampilkan _MENU_ aktivitas', info: 'Menampilkan _START_–_END_ dari _TOTAL_ aktivitas', infoEmpty: '0 aktivitas', infoFiltered: '(dari _MAX_ aktivitas)', paginate: { previous: 'Sebelumnya', next: 'Berikutnya' } }
        });
        $('#audit-filters').on('submit', function (event) {
            event.preventDefault();
            var values = filterValues();
            if (values.date_from && values.date_to && values.date_from > values.date_to) { error('Tanggal Dari tidak boleh melewati Sampai.'); return; }
            applied = values; table.ajax.reload();
        });
        $('#audit-reset').on('click', function () {
            $('#audit-from').val(defaults.date_from); $('#audit-to').val(defaults.date_to);
            $('#audit-module').val('').trigger('change'); $('#audit-status').val(''); $('#audit-search').val('');
            clearTimeout(searchTimer); applied = $.extend({}, defaults);
            table.search('').order([[1, 'desc']]).draw();
        });
        $('#audit-search').on('input', function () {
            var value = this.value;
            clearTimeout(searchTimer); searchTimer = setTimeout(function () { table.search(value).draw(); }, 300);
        });
        $('#audit-table').on('click', '.audit-detail-button', function () {
            detailTrigger = this;
            if (detailRequest) { detailRequest.abort(); }
            var row = table.row($(this).closest('tr')).data();
            $('#audit-detail-content').prop('hidden', true);
            $('#audit-detail-state').text('Memuat detail...').prop('hidden', false);
            $('#audit-detail').modal('show');
            detailRequest = $.getJSON(base + '/detail/' + encodeURIComponent(row.id))
                .done(function (result) {
                    $('#audit-detail-content [data-field]').each(function () {
                        var field = $(this).attr('data-field'), value = result.data[field];
                        if ((field === 'data' || field === 'sql') && value) { try { value = JSON.stringify(JSON.parse(value), null, 2); } catch (ignore) {} }
                        $(this).text(value == null || value === '' ? '—' : String(value));
                    });
                    $('#audit-detail-state').prop('hidden', true); $('#audit-detail-content').prop('hidden', false);
                }).fail(function (xhr, status) {
                    if (status !== 'abort') { $('#audit-detail-state').text(responseError(xhr, 'Detail aktivitas gagal dimuat.')); }
                });
        });
        $('#audit-detail').on('hidden.bs.modal', function () {
            if (detailRequest) { detailRequest.abort(); detailRequest = null; }
            if (detailTrigger) { detailTrigger.focus(); }
        });
        $('#audit-export').on('click', function () {
            var button = $(this), order = table.order();
            var params = $.extend({}, applied, { search: table.search(), order: [{ column: order[0][0], dir: order[0][1] }] });
            var xhr = new XMLHttpRequest();
            xhr.open('GET', base + '/export_csv?' + $.param(params), true); xhr.responseType = 'blob';
            button.prop('disabled', true).text('Menyiapkan CSV...'); error('');
            function finish() { button.prop('disabled', false).html(exportLabel); }
            xhr.onload = function () {
                finish();
                if (xhr.status !== 200 || (xhr.getResponseHeader('Content-Type') || '').indexOf('text/csv') === -1) {
                    var reader = new FileReader();
                    reader.onload = function () { var message = 'Export gagal. Silakan coba kembali.'; try { message = JSON.parse(reader.result).error || message; } catch (ignore) {} error(message); };
                    reader.readAsText(xhr.response); return;
                }
                var url = URL.createObjectURL(xhr.response), link = document.createElement('a');
                var name = /filename="([^"]+)"/.exec(xhr.getResponseHeader('Content-Disposition') || '');
                link.href = url; link.download = name ? name[1] : 'audit-trail.csv'; document.body.appendChild(link); link.click(); link.remove();
                setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
            };
            xhr.onerror = function () { finish(); error('Koneksi terputus saat export. Silakan coba kembali.'); };
            xhr.send();
        });
    });
}(jQuery));
