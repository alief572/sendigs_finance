<?php
$R = 'Penghapusan_piutang_rules';
$rev = !empty($header);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/penghapusan-piutang.css?v=' . filemtime(FCPATH . 'assets/css/penghapusan-piutang.css')) ?>">

<form id="ppForm" class="pp-card" enctype="multipart/form-data" autocomplete="off">
    <input type="hidden" name="id" value="<?= $rev ? (int) $header['id'] : 0 ?>">
    <input type="hidden" name="token" value="<?= $token ?>">
    <div class="pp-head line">
        <h4 class="pp-title"><i class="fa fa-eraser text-primary"></i> <?= $rev ? 'Revisi Pengajuan ' . html_escape($header['no_doc']) : 'Pengajuan Penghapusan Piutang' ?></h4>
        <a class="btn btn-default btn-sm" href="<?= site_url('penghapusan_piutang') ?>"><i class="fa fa-reply"></i> Kembali</a>
    </div>
    <div style="padding:20px">
        <div class="steps" id="ppSteps">
            <div class="st"><b>Company &amp; customer</b>Pilih company dan customer</div>
            <div class="st"><b>Pilih invoice</b>Seluruh sisa piutang dihapus</div>
            <div class="st"><b>COA biaya</b>Keterangan &amp; lampiran opsional</div>
            <div class="st"><b>Ajukan</b>Cek preview jurnal</div>
        </div>
        <?php if ($rev && $header['status'] === 'REVISI'): ?>
            <div class="alert alert-warning"><i class="fa fa-reply"></i> <b>Dikembalikan approver:</b> <?= nl2br(html_escape($header['revision_note'])) ?></div>
        <?php endif ?>

        <div class="row">
            <div class="col-md-6"><table class="form-tbl">
                <?php if ($rev): ?>
                    <tr><th>No Pengajuan</th><td><input class="form-control input-sm" value="<?= html_escape($header['no_doc']) ?>" readonly style="font-weight:bold" aria-label="No Pengajuan"></td></tr>
                <?php endif ?>
                <tr><th><label for="ppTgl">Tanggal Pengajuan</label> <b class="text-red">*</b></th>
                    <td><input type="date" id="ppTgl" name="tanggal" class="form-control input-sm" value="<?= $rev ? $header['tgl_pengajuan'] : date('Y-m-d') ?>" <?= $rev ? 'disabled' : 'required' ?>></td></tr>
                <tr><th><label for="ppCo">Company</label> <b class="text-red">*</b></th>
                    <td><select id="ppCo" name="company" class="form-control input-sm" <?= $rev ? 'disabled' : '' ?>>
                        <option value="">- Pilih Company -</option>
                        <?php foreach ($R::NAMA_BUKU as $id => $nm): ?><option value="<?= $id ?>" <?= $rev && $header['id_company'] == $id ? 'selected' : '' ?>><?= $nm ?></option><?php endforeach ?>
                    </select></td></tr>
                <tr><th><label for="ppCu">Customer</label> <b class="text-red">*</b></th>
                    <td><select id="ppCu" name="customer" class="form-control input-sm" style="width:100%" disabled>
                        <?php if ($rev): ?><option value="<?= html_escape($customer_key) ?>" selected><?= html_escape($header['nm_customer']) ?></option><?php else: ?><option value="">Pilih company dulu</option><?php endif ?>
                    </select>
                    <?php if (!$rev): ?><small class="text-muted">Hanya customer yang punya sisa piutang di company terpilih.</small><?php endif ?></td></tr>
            </table></div>
            <div class="col-md-6"><table class="form-tbl">
                <tr><th><label for="ppCoa">COA Biaya</label> <b class="text-red">*</b></th>
                    <td><select id="ppCoa" name="coa" class="form-control input-sm" style="width:100%" <?= $rev ? '' : 'disabled' ?>>
                        <option value="">- Pilih COA Biaya -</option>
                        <?php foreach ($coa as $no => $nm): ?><option value="<?= $no ?>" <?= $rev && $header['coa_biaya'] === (string) $no ? 'selected' : '' ?>><?= html_escape($no . ' - ' . $nm) ?></option><?php endforeach ?>
                    </select></td></tr>
                <tr><th><label for="ppKet">Keterangan</label></th>
                    <td><textarea id="ppKet" name="keterangan" class="form-control input-sm" rows="2" maxlength="2000" placeholder="Opsional"><?= $rev ? html_escape($header['keterangan']) : '' ?></textarea></td></tr>
                <tr><th>Lampiran</th><td>
                    <div id="ppFiles">
                        <?php foreach ($files as $file): ?>
                            <span class="file-chip" data-old="<?= (int) $file['id'] ?>"><i class="fa fa-file-o"></i> <a href="<?= site_url('penghapusan_piutang/file/' . $file['id']) ?>"><?= html_escape($file['nama']) ?></a> <button type="button" title="Hapus" aria-label="Hapus lampiran <?= html_escape($file['nama']) ?>">&times;</button></span>
                        <?php endforeach ?>
                    </div>
                    <input type="file" id="ppFile" multiple accept=".pdf,.jpg,.jpeg,.png" class="hidden">
                    <button type="button" class="btn btn-default btn-xs" id="ppAddFile"><i class="fa fa-paperclip"></i> Tambah lampiran</button>
                    <small class="text-muted">Opsional &middot; PDF/JPG/PNG &middot; maks 5 MB per file</small>
                </td></tr>
            </table></div>
        </div>

        <div class="pp-head" style="margin:18px 0 0">
            <span class="pp-title" style="font-size:15px"><i class="fa fa-list text-primary"></i> Invoice yang dihapus</span>
            <span style="display:flex;gap:6px">
                <input type="search" id="ppCari" class="form-control input-sm" style="width:240px" placeholder="Cari no invoice (Enter)" aria-label="Cari no invoice" disabled>
                <button type="button" id="ppCariBtn" class="btn btn-primary btn-sm" disabled><i class="fa fa-search"></i> Cari</button>
            </span>
        </div>
        <div id="ppChips" style="margin:8px 0"></div>
        <div class="table-responsive" style="max-height:420px;overflow:auto">
            <table class="table table-bordered thead-blue" id="ppInv">
                <thead><tr><th width="30" class="text-center"><input type="checkbox" id="ppAll" title="Pilih semua yang tampil" aria-label="Pilih semua yang tampil" disabled></th><th>No Invoice</th><th>Tgl Invoice</th><th class="text-center">Umur</th><th class="text-right">Nilai Invoice</th><th class="text-right">Sudah Dibayar</th><th class="text-right">Sisa Piutang</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="text-muted" style="font-size:12px">Nilai yang dihapus selalu <b>seluruh sisa piutang</b> invoice terpilih.</p>

        <div class="pnl">
            <div class="pnl-h"><i class="fa fa-book text-primary"></i> Preview Jurnal <small class="text-muted">(dibentuk saat Approve, tanggal = tanggal pengajuan)</small></div>
            <div class="pnl-b table-responsive" id="ppJurnal"></div>
        </div>

        <div class="sticky-sum">
            <span class="tot">Terpilih <b class="n" id="ppN">0</b> invoice &middot; Total penghapusan <b id="ppTotal">0</b></span>
            <span>
                <span class="text-red" id="ppWarn" style="margin-right:10px;font-size:12px"></span>
                <button type="submit" class="btn btn-primary btn-sm" id="ppSubmit" disabled><i class="fa fa-save"></i>&nbsp; <?= $rev ? ($header['status'] === 'REVISI' ? 'Ajukan Ulang' : 'Simpan Revisi') : 'Ajukan' ?></button>
                <a class="btn btn-default btn-sm" href="<?= site_url('penghapusan_piutang') ?>"><i class="fa fa-reply"></i>&nbsp; Kembali</a>
            </span>
        </div>
    </div>
</form>

<script>
$(function() {
    var base = '<?= site_url('penghapusan_piutang') ?>/';
    var rev = <?= $rev ? 'true' : 'false' ?>, headerId = <?= $rev ? (int) $header['id'] : 0 ?>;
    var invoices = [], selected = {}, awal = <?= json_encode(array_values($selected)) ?>, cari = '', baru = [];
    var bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var nf = function(n) { var d = Math.round(n * 100) % 100 ? 2 : 0; return Number(n).toLocaleString('en-US', {minimumFractionDigits: d, maximumFractionDigits: d}); };
    var esc = function(s) { return $('<i>').text(s == null ? '' : s).html().replace(/"/g, '&quot;'); };
    var tgl = function(s) { return s ? s.slice(8, 10) + '-' + s.slice(5, 7) + '-' + s.slice(0, 4) : '-'; };
    var tglPanjang = function(s) { return s ? s.slice(8, 10) + ' ' + bulan[+s.slice(5, 7) - 1] + ' ' + s.slice(0, 4) : '-'; };
    var kosong = function(t) { return '<tr><td colspan="7" class="empty-st">' + t + '</td></tr>'; };

    $('#ppCoa, #ppCu').select2();

    function shown() {
        return invoices.filter(function(i) { return !i.blok && (!cari || i.no.toLowerCase().indexOf(cari) >= 0); });
    }
    function picked() {
        return invoices.filter(function(i) { return selected[i.id] && !i.blok; });
    }
    function row(i) {
        var umur = i.tgl ? Math.floor((Date.now() - Date.parse(i.tgl)) / 864e5) : 0;
        var tr = '<tr data-id="' + esc(i.id) + '" class="' + (i.blok ? 'row-lock' : (selected[i.id] ? 'row-sel' : '')) + '"' + (i.blok ? '' : ' style="cursor:pointer"') + '>' +
            '<td class="text-center"><input type="checkbox" ' + (selected[i.id] && !i.blok ? 'checked' : '') + (i.blok ? ' disabled' : '') + ' aria-label="Pilih ' + esc(i.no) + '"></td>' +
            '<td><b>' + esc(i.no) + '</b></td><td>' + tgl(i.tgl) + '</td>' +
            '<td class="text-center"><span class="umur ' + (umur > 365 ? 'u3' : (umur > 180 ? 'u2' : '')) + '">' + umur + ' hari</span></td>' +
            '<td class="text-right">' + nf(i.nilai) + '</td><td class="text-right">' + nf(i.nilai - i.sisa) + '</td><td class="text-right"><b>' + nf(i.sisa) + '</b></td></tr>';
        if (i.blok) {
            tr += '<tr class="row-lock"><td></td><td colspan="6" style="font-size:12px;color:#a94442"><i class="fa fa-lock"></i> Tidak bisa dipilih: ' + esc(i.blok) + '</td></tr>';
        }
        return tr;
    }
    function renderTable() {
        var list = shown(), siap = !!$('#ppCu').val();
        var html = list.concat(invoices.filter(function(i) { return i.blok; })).map(row).join('');
        $('#ppInv tbody').html(!siap ? kosong('Pilih company dan customer dulu&hellip;') : (html || kosong('Tidak ada invoice dengan sisa piutang.')));
        $('#ppAll').prop('disabled', !list.length).prop('checked', list.length > 0 && list.every(function(i) { return selected[i.id]; }));
        $('#ppCari, #ppCariBtn').prop('disabled', !siap);
    }
    function renderSum() {
        var list = picked(), total = list.reduce(function(a, i) { return a + Math.round(i.sisa * 100); }, 0) / 100;
        var coa = $('#ppCoa').val(), cu = $('#ppCu').val(), ready = list.length && coa && $('#ppCo').val() && cu;
        $('#ppN').text(list.length);
        $('#ppTotal').text(nf(total));
        $('#ppSubmit').prop('disabled', !ready);
        $('#ppWarn').text(!cu ? '' : (!list.length ? 'Pilih minimal 1 invoice' : (!coa ? 'Pilih COA biaya' : '')));
        $('#ppChips').html(list.map(function(i) {
            return '<span class="file-chip inv-chip">' + esc(i.no) + ' &middot; ' + nf(i.sisa) +
                ' <button type="button" data-id="' + esc(i.id) + '" aria-label="Keluarkan ' + esc(i.no) + '">&times;</button></span>';
        }).join(''));
        var step = !cu ? 0 : (!list.length ? 1 : (!coa ? 2 : 3));
        $('#ppSteps .st').each(function(k) { $(this).toggleClass('done', k < step).toggleClass('cur', k === step); });
        if (!ready) {
            $('#ppJurnal').html('<div class="text-muted">Pilih invoice dan COA biaya untuk melihat preview jurnal.</div>');
            return;
        }
        var coaTeks = $('#ppCoa option:selected').text(), pisah = coaTeks.indexOf(' - '), hari = tglPanjang($('#ppTgl').val()), co = $('#ppCo option:selected').text();
        var noDoc = <?= json_encode($rev ? $header['no_doc'] : '(baru)') ?>, cust = $('#ppCu option:selected').text();
        var line = function(kode, nama, ket, d, k) {
            return '<tr><td class="text-center">' + hari + '</td><td class="text-center">' + esc(kode) + '</td><td class="text-center">' + esc(co) + '</td><td>' + esc(nama) + '</td><td>' + esc(ket) +
                '</td><td class="text-right">' + nf(d) + '</td><td class="text-right">' + nf(k) + '</td></tr>';
        };
        $('#ppJurnal').html('<table class="table table-bordered table-striped jr-tbl"><thead><tr><th class="text-center">Tanggal Jurnal</th><th class="text-center">COA</th><th class="text-center">Company</th><th>Nama Account</th><th>Keterangan</th><th class="text-right">Debit (Rp)</th><th class="text-right">Kredit (Rp)</th></tr></thead><tbody>' +
            line(coaTeks.slice(0, pisah), coaTeks.slice(pisah + 3), 'Penghapusan piutang ' + noDoc + ' - ' + cust, total, 0) +
            list.map(function(i) { return line('<?= $R::COA_PIUTANG ?>', '<?= $R::NM_COA_PIUTANG ?>', 'Penghapusan piutang ' + i.no + ' - ' + cust, 0, i.sisa); }).join('') +
            '</tbody><tfoot><tr><td colspan="5" class="text-center">TOTAL BALANCING</td><td class="text-right">' + nf(total) + '</td><td class="text-right">' + nf(total) + '</td></tr></tfoot></table>' +
            '<p class="text-green" style="margin:6px 0 0;font-size:12px">Balance.</p>');
    }
    function render() { renderTable(); renderSum(); }

    function loadInvoices() {
        invoices = [];
        selected = {};
        cari = '';
        $('#ppCari').val('');
        var co = $('#ppCo').val(), cu = $('#ppCu').val();
        render();
        if (!co || !cu) return;
        $.getJSON(base + 'invoices', {company: co, customer: cu, id: headerId}).done(function(list) {
            invoices = list;
            list.forEach(function(i) { if (awal.indexOf(i.id) >= 0) selected[i.id] = true; });
            render();
        }).fail(function() { swal('Gagal', 'Daftar invoice tidak dapat dimuat.', 'error'); });
    }

    $('#ppCo').on('change', function() {
        var co = this.value;
        $('#ppCoa').prop('disabled', !co).val('').trigger('change');
        $('#ppCu').prop('disabled', true).html('<option value="">' + (co ? 'Memuat...' : 'Pilih company dulu') + '</option>').trigger('change');
        if (!co) return;
        $.getJSON(base + 'customers', {company: co}).done(function(list) {
            $('#ppCu').html('<option value="">- Pilih Customer -</option>' + list.map(function(c) {
                return '<option value="' + esc(c.key) + '">' + esc(c.name) + '</option>';
            }).join('')).prop('disabled', false).trigger('change');
        });
    });
    $('#ppCu').on('change', loadInvoices);
    $('#ppCoa, #ppTgl').on('change', renderSum);
    function doCari() { cari = $('#ppCari').val().trim().toLowerCase(); renderTable(); }
    $('#ppCariBtn').on('click', doCari);
    $('#ppCari').on('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); doCari(); } });
    $('#ppInv').on('click', 'tbody tr[data-id]', function() {
        if ($(this).hasClass('row-lock')) return;
        var id = String($(this).attr('data-id'));
        selected[id] = !selected[id];
        render();
    });
    $('#ppAll').on('click', function() {
        var list = shown(), all = list.every(function(i) { return selected[i.id]; });
        list.forEach(function(i) { selected[i.id] = !all; });
        render();
    });
    $('#ppChips').on('click', 'button', function() { selected[String($(this).attr('data-id'))] = false; render(); });

    // Lampiran: file baru ditampung di "baru"; lampiran lama yang dibuang dikirim sebagai hapus_file[].
    $('#ppAddFile').on('click', function() { $('#ppFile').click(); });
    $('#ppFile').on('change', function() {
        $.each(this.files, function(_, f) {
            baru.push(f);
            var chip = $('<span class="file-chip"><i class="fa fa-file-o"></i> <span></span> <button type="button" title="Hapus">&times;</button></span>');
            chip.find('span').text(f.name);
            chip.data('file', f).appendTo('#ppFiles');
        });
        this.value = '';
    });
    $('#ppFiles').on('click', 'button', function() {
        var chip = $(this).parent(), old = chip.data('old');
        if (old) {
            $('#ppForm').append('<input type="hidden" name="hapus_file[]" value="' + Number(old) + '">');
        } else {
            baru.splice(baru.indexOf(chip.data('file')), 1);
        }
        chip.remove();
    });

    $('#ppForm').on('submit', function(e) {
        e.preventDefault();
        if ($('#ppSubmit').prop('disabled')) return;
        var data = new FormData(this);
        baru.forEach(function(f) { data.append('lampiran[]', f); });
        picked().forEach(function(i) { data.append('invoice[]', i.id); });
        $('#ppSubmit').prop('disabled', true);
        $.ajax({url: base + 'save', type: 'post', data: data, processData: false, contentType: false, dataType: 'json'}).done(function(res) {
            if (!res.status) { swal('Gagal', res.msg, 'error'); renderSum(); return; }
            swal({title: 'Tersimpan', text: res.msg, type: 'success'}, function() { window.location = base + 'view/' + res.id; });
        }).fail(function(xhr) {
            swal('Gagal', (xhr.responseJSON && xhr.responseJSON.msg) || 'Pengajuan tidak dapat disimpan.', 'error');
            renderSum();
        });
    });

    if (rev) { loadInvoices(); } else { render(); }
});
</script>
