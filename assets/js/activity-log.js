(function ($) {
    'use strict';
    $(function () {
        var root = $('#activity-log');
        if (!root.length) { return; }
        var base = root.attr('data-url'), table, detailRequest, ref = root.attr('data-ref') || '', search = '';
        var classes = { 'Tambah': 'add', 'Edit': 'edit', 'Hapus': 'del', 'Tolak': 'del', 'Batalkan': 'del', 'Login gagal': 'del', 'Akses ditolak': 'del', 'Setujui': 'ok', 'Ajukan': 'ok', 'Bayar': 'ok' };

        function escape(value) { return $('<span>').text(value == null ? '' : String(value)).html(); }
        function shown(value) { return value === '' || value == null ? '(kosong)' : String(value); }
        function dateTime(value) {
            var p = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})/.exec(value || '');
            return p ? p[3] + '-' + p[2] + '-' + p[1] + ' ' + p[4] : (value || '');
        }
        function moduleLabel(value) { return String(value || '').replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); }); }
        function error(message) { $('#al-error').text(message || '').prop('hidden', !message); }
        function responseError(xhr, fallback) { return xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : fallback; }
        function filters() {
            return { module: $('#al-module').val(), action: $('#al-action').val(), user: $('#al-user').val(),
                date_from: $('#al-from').val(), date_to: $('#al-to').val(), search: search, ref: ref,
                login: $('#al-login').prop('checked') ? 1 : 0, failed: $('#al-failed').prop('checked') ? 1 : 0, legacy: $('#al-legacy').prop('checked') ? 1 : 0 };
        }
        function reload() { $('#al-ref').prop('hidden', !ref); $('#al-ref-no').text(ref); if (table) { table.ajax.reload(); } }
        function showAll() {
            ref = ''; search = '';
            $('#al-module, #al-action, #al-user, #al-search').val('');
            $('#al-login, #al-failed, #al-legacy').prop('checked', false);
            $('#al-from').val(root.attr('data-from')); $('#al-to').val(root.attr('data-to'));
            // Halaman yang dibuka lewat Lihat Riwayat tidak membawa tanggal default.
            if (!$('#al-from').val()) { window.location = base; return; }
            reload();
        }
        function history(no) {
            ref = no; search = '';
            $('#al-module, #al-action, #al-user, #al-search, #al-from, #al-to').val('');
            $('#al-login, #al-failed, #al-legacy').prop('checked', false);
            $('#al-detail').modal('hide');
            reload();
        }
        if (ref) { $('#al-from, #al-to').val(''); root.attr('data-from', ''); }
        $('#al-ref').prop('hidden', !ref); $('#al-ref-no').text(ref);

        table = $('#al-table').DataTable({
            serverSide: true, processing: true, ordering: false, searching: false, lengthChange: false, pageLength: 10, autoWidth: false,
            dom: 'rtip',
            ajax: function (request, callback) {
                $.ajax({ url: base + '/data', data: $.extend({ draw: request.draw, start: request.start, length: request.length }, filters()), dataType: 'json', cache: false })
                    .done(function (result) { error(''); callback(result); })
                    .fail(function (xhr) {
                        error(responseError(xhr, 'Data gagal dimuat.'));
                        callback({ draw: request.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
                    });
            },
            columns: [
                { data: null, render: function (d, t, row, meta) { return meta.row + meta.settings._iDisplayStart + 1; } },
                { data: 'created_at', className: 'al-time', render: function (v) { return escape(dateTime(v)); } },
                { data: 'username', render: escape },
                { data: 'module', render: function (v) { return escape(moduleLabel(v)); } },
                { data: 'action', render: function (v, t, row) {
                    var html = v ? '<span class="al-act al-' + (classes[v] || 'other') + '">' + escape(v) + '</span>' : '<small>Log lama</small>';
                    return String(row.status) === '0' ? html + '<span class="al-fail">Gagal</span>' : html;
                } },
                { data: 'ref_no', render: function (v, t, row) { return (v ? '<b>' + escape(v) + '</b>' : '') + '<small>' + escape(row.message) + '</small>'; } },
                { data: 'preview', render: function (lines, t, row) {
                    var html = $.map(lines || [], function (l) {
                        return '<span class="al-change">' + escape((l.group ? l.group + ' · ' : '') + l.field) + ': ' + escape(shown(l.old)) + ' &rarr; ' + escape(shown(l.new)) + '</span>';
                    }).join('');
                    return row.more ? html + '<small>+' + Number(row.more) + ' perubahan lain</small>' : html;
                } },
                { data: null, render: function (d, t, row) {
                    return '<div class="dropdown"><button type="button" class="btn btn-default btn-sm" data-toggle="dropdown" aria-label="Aksi"><i class="fa fa-cog"></i></button>'
                        + '<ul class="dropdown-menu dropdown-menu-right"><li><a href="#" class="al-open">Detail</a></li>'
                        + (row.ref_no ? '<li><a href="#" class="al-history">Lihat Riwayat</a></li>' : '') + '</ul></div>';
                } }
            ],
            language: { emptyTable: 'Tidak ada aktivitas yang cocok. Ubah filter atau rentang tanggal.', zeroRecords: 'Tidak ada aktivitas yang cocok. Ubah filter atau rentang tanggal.', processing: 'Memuat...', info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ aktivitas', infoEmpty: '0 aktivitas', paginate: { previous: 'Sebelumnya', next: 'Berikutnya' } }
        });

        $('#al-module, #al-action, #al-user, #al-from, #al-to, #al-login, #al-failed, #al-legacy').on('change', reload);
        $('#al-search').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search = this.value; reload(); } });
        $('#al-reset, #al-ref-all').on('click', showAll);
        $('#al-table').on('click', '.al-history', function (e) { e.preventDefault(); history(table.row($(this).closest('tr')).data().ref_no); });
        $('#al-docs').on('click', 'button', function () { history($(this).text()); });

        function fill(data) {
            $('#al-detail-content [data-field]').each(function () {
                var field = $(this).attr('data-field'), value = data[field];
                if (field === 'created_at') { value = dateTime(value); }
                if (field === 'action' && !value) { value = 'Log lama'; }
                if ((field === 'data' || field === 'sql') && value) { try { value = JSON.stringify(JSON.parse(value), null, 2); } catch (ignore) {} }
                $(this).text(value == null || value === '' ? '—' : String(value));
            });
            var docs = $('#al-docs').find('button').remove().end();
            $.each(data.documents || [], function (i, no) { $('<button type="button" class="btn btn-default btn-xs">').text(no).appendTo(docs); });
            docs.prop('hidden', !(data.documents || []).length);
            var body = $('#al-diff tbody').empty(), group = '';
            $.each(data.lines || [], function (i, l) {
                if (l.group && l.group !== group) { group = l.group; $('<tr class="al-group">').append($('<td colspan="3">').text(group)).appendTo(body); }
                $('<tr>').append($('<td>').text(l.field), $('<td class="al-before">').text(shown(l.old)), $('<td class="al-after">').text(shown(l.new))).appendTo(body);
            });
            if (data.omitted) { $('<tr>').append($('<td colspan="3">').text(data.omitted + ' perubahan lain tidak ditampilkan karena terlalu besar.')).appendTo(body); }
            $('#al-diff').prop('hidden', !body.children().length);
            $('#al-nochange').text(data.action ? 'Aksi ini tidak menyimpan perubahan nilai.' : 'Log lama tidak menyimpan nilai sebelum dan sesudah.').prop('hidden', !!body.children().length);
        }

        $('#al-table').on('click', '.al-open', function (e) {
            e.preventDefault();
            var row = table.row($(this).closest('tr')).data();
            if (detailRequest) { detailRequest.abort(); }
            $('#al-detail-content').prop('hidden', true);
            $('#al-detail-state').text('Memuat detail...').prop('hidden', false);
            $('#al-detail').modal('show');
            detailRequest = $.getJSON(base + '/detail/' + encodeURIComponent(row.id))
                .done(function (result) { fill(result.data); $('#al-detail-state').prop('hidden', true); $('#al-detail-content').prop('hidden', false); })
                .fail(function (xhr, status) { if (status !== 'abort') { $('#al-detail-state').text(responseError(xhr, 'Detail gagal dimuat.')); } });
        });

        $('#al-export').on('click', function () {
            var button = $(this), label = button.html(), xhr = new XMLHttpRequest();
            function finish() { button.prop('disabled', false).html(label); }
            function failed(response) {
                var reader = new FileReader();
                reader.onload = function () { var m = 'Export gagal. Silakan coba kembali.'; try { m = JSON.parse(reader.result).error || m; } catch (ignore) {} error(m); };
                reader.readAsText(response);
            }
            xhr.open('GET', base + '/export_csv?' + $.param(filters()), true); xhr.responseType = 'blob';
            button.prop('disabled', true).text('Menyiapkan CSV...'); error('');
            xhr.onload = function () {
                finish();
                if (xhr.status !== 200 || (xhr.getResponseHeader('Content-Type') || '').indexOf('text/csv') === -1) { failed(xhr.response); return; }
                var url = URL.createObjectURL(xhr.response), link = document.createElement('a');
                var name = /filename="([^"]+)"/.exec(xhr.getResponseHeader('Content-Disposition') || '');
                link.href = url; link.download = name ? name[1] : 'activity-log.csv'; document.body.appendChild(link); link.click(); link.remove();
                setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
            };
            xhr.onerror = function () { finish(); error('Koneksi terputus saat export.'); };
            xhr.send();
        });
    });
}(jQuery));
