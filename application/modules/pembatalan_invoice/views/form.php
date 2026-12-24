<?php
$this->load->view('pembatalan_invoice/_css');
$re = !empty($header);
$state = [
    'token' => $token,
    'id' => $re ? (int) $header['id'] : 0,
    'invoice' => $re ? (string) $header['id_invoice'] : '',
    'bulan' => $re ? (string) $header['pindah_bulan'] : '',
    'files' => array_map(function ($f) { return ['id' => (int) $f['id'], 'jenis' => $f['jenis'], 'nama' => $f['nama']]; }, $files),
    'url' => ['customers' => site_url('pembatalan_invoice/customers'), 'invoices' => site_url('pembatalan_invoice/invoices'),
        'preview' => site_url('pembatalan_invoice/preview'), 'save' => site_url('pembatalan_invoice/save'), 'back' => site_url('pembatalan_invoice'),
        'file' => site_url('pembatalan_invoice/file')],
];
$boxes = ['bukti' => ['BUKTI_KOMUNIKASI', 'Bukti komunikasi client', 'Email / WA / surat dari client', 'fa-comments-o'],
    'faktur' => ['FAKTUR_PEMBATALAN', 'Faktur pajak pembatalan', 'Faktur pajak retur / pembatalan', 'fa-file-pdf-o']];
$sec = function ($n, $title, $sub) {
    return '<div class="sec-h"><span class="n" data-n="' . $n . '">' . $n . '</span> ' . $title . ' <small>' . $sub . '</small></div>';
};
?>
<div class="pp-card">
    <div class="pp-head line">
        <h4 class="pp-title"><i class="fa fa-ban text-primary"></i> <?= $re ? 'Ajukan Ulang ' . html_escape($header['no_doc']) : 'Ajukan Pembatalan Invoice' ?></h4>
        <a class="btn btn-default btn-sm" href="<?= site_url('pembatalan_invoice') ?>"><i class="fa fa-reply"></i> Kembali</a>
    </div>
    <div class="pp-pad">
        <div class="steps" id="fSteps">
            <?php foreach ([['Customer & invoice', 'Hanya yang belum dibayar'], ['Alasan & lampiran', 'Lampiran wajib, bisa banyak'], ['Penagihan ulang & jurnal', 'Bulan & tanggal jurnal'], ['Ajukan', 'Cek preview, lalu kirim']] as $s): ?>
                <div class="st"><b><?= html_escape($s[0]) ?></b><?= html_escape($s[1]) ?></div>
            <?php endforeach ?>
        </div>
        <?php if ($re): ?>
            <div class="alert alert-warning"><i class="fa fa-times-circle"></i> <b>Ditolak Direktur:</b> <?= html_escape($header['reject_note']) ?><br><small>Perbaiki lalu klik <b>Ajukan Ulang</b>. Customer dan invoice tidak bisa diganti.</small></div>
        <?php endif ?>

        <div class="sec">
            <?= $sec(1, 'Pilih customer &amp; invoice', 'Invoice yang sudah ada penerimaan (walau sebagian) tidak tampil') ?>
            <div class="sec-b">
                <?php if (!$re): ?>
                    <div class="row"><div class="col-md-6"><div class="form-group" style="margin-bottom:6px">
                        <label for="fCu">Customer <span class="text-red">*</span></label>
                        <select class="form-control" id="fCu"><option value="">- Memuat customer... -</option></select>
                        <small class="text-muted">Hanya customer yang punya invoice belum dibayar. Pilih customer dulu, baru daftar invoicenya tampil.</small>
                    </div></div></div>
                    <div class="empty-st" id="cuEmpty"><i class="fa fa-user-o"></i>Pilih customer untuk melihat invoicenya.</div>
                    <div id="invWrap" style="display:none">
                        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-top:6px">
                            <div class="jchips" id="jnChips"><button type="button" data-jn="" class="on">Semua</button><button type="button" data-jn="K">Konsultasi</button><button type="button" data-jn="N">Non Konsultasi</button></div>
                            <span style="display:flex;gap:6px"><input class="form-control input-sm" id="fQi" style="width:240px" placeholder="Cari no invoice (Enter)"><button class="btn btn-primary btn-sm" type="button" id="fCari"><i class="fa fa-search"></i> Cari</button></span>
                        </div>
                        <div class="table-responsive" style="margin-top:10px">
                            <table class="table table-bordered thead-blue inv-pick" style="margin-bottom:6px">
                                <thead><tr><th width="34"></th><th>No Invoice</th><th>Jenis</th><th>Company</th><th>Tgl Invoice</th><th>Pajak</th><th class="text-right">Nilai Piutang</th></tr></thead>
                                <tbody id="invRows"></tbody>
                            </table>
                        </div>
                        <small class="text-muted" id="paidNote"></small>
                    </div>
                <?php endif ?>
                <dl class="inv-card" id="invCard" style="display:none"></dl>
            </div>
        </div>

        <div class="sec">
            <?= $sec(2, 'Alasan &amp; lampiran', 'Semua wajib diisi; setiap lampiran bisa lebih dari 1 file') ?>
            <div class="sec-b">
                <div class="form-group"><label for="fAls">Alasan pembatalan <span class="text-red">*</span></label>
                    <textarea class="form-control" id="fAls" rows="3" maxlength="2000" placeholder="Contoh: client minta termin digeser ke bulan depan karena pekerjaan belum diterima."><?= $re ? html_escape($header['alasan']) : '' ?></textarea></div>
                <div class="up-grid">
                    <?php foreach ($boxes as $key => $b): ?>
                        <div class="up" id="up_<?= $key ?>" data-key="<?= $key ?>" data-jenis="<?= $b[0] ?>">
                            <i class="ui-ic fa <?= $b[3] ?>"></i><b><?= $b[1] ?> <span class="text-red">*</span></b>
                            <small><?= $b[2] ?> &middot; PDF/JPG/PNG maks 5 MB per file &middot; bisa lebih dari 1 file</small>
                            <div class="fl"></div>
                            <button class="btn btn-default btn-xs" type="button" data-add><i class="fa fa-paperclip"></i> Pilih file</button>
                            <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" style="display:none">
                        </div>
                    <?php endforeach ?>
                </div>
            </div>
        </div>

        <div class="sec">
            <?= $sec(3, 'Penagihan ulang &amp; jurnal retur', 'Actual Plan Tagih pindah ke bulan yang dipilih') ?>
            <div class="sec-b"><div class="row">
                <div class="col-md-6"><div class="form-group">
                    <label for="fBulan">Pindah ke bulan</label>
                    <input type="month" class="form-control" id="fBulan" value="<?= $re ? html_escape((string) $header['pindah_bulan']) : '' ?>" disabled>
                    <div class="ro-box" id="fBulanNa" style="display:none"></div>
                    <small class="text-muted" id="fBulanInfo">Pilih invoice dulu</small>
                </div></div>
                <div class="col-md-6"><div class="form-group">
                    <label for="fTglJ">Tanggal dijurnal <span class="text-red">*</span></label>
                    <input type="date" class="form-control" id="fTglJ" value="<?= $re ? html_escape($header['tgl_jurnal_retur']) : date('Y-m-d') ?>">
                    <small class="text-muted">Pilih <b>kapan jurnal retur dicatat</b>. Jurnal dibentuk saat Direktur approve, bertanggal ini (bukan tanggal diajukan).</small>
                </div></div>
            </div></div>
        </div>

        <div class="sec">
            <?= $sec(4, 'Preview', 'Belum ada yang tersimpan sebelum klik Ajukan') ?>
            <div class="sec-b">
                <div class="text-muted" id="pvEmpty" style="font-size:13px">Pilih invoice untuk melihat jurnal dan dampaknya.</div>
                <div id="pvWrap" style="display:none">
                    <div class="jgrid">
                        <div><h5><i class="fa fa-file-text-o"></i> Jurnal invoice asal</h5><div class="table-responsive" id="jAsal"></div></div>
                        <div><h5><i class="fa fa-undo"></i> Jurnal retur (dibentuk saat disetujui)</h5><div class="table-responsive" id="jRetur"></div></div>
                    </div>
                    <h5 style="margin:14px 0 6px;font-weight:700">Setelah disetujui</h5>
                    <ul class="impact" id="impact"></ul>
                </div>
            </div>
        </div>

        <div class="sticky-sum">
            <span class="tot"><span id="fTot">Belum ada invoice dipilih</span><div class="miss" id="fMiss"></div></span>
            <span><button class="btn btn-primary" type="button" id="fSave"><i class="fa fa-paper-plane"></i>&nbsp; <?= $re ? 'Ajukan Ulang' : 'Ajukan' ?></button>
                <a class="btn btn-default" href="<?= site_url('pembatalan_invoice') ?>">Batal</a></span>
        </div>
    </div>
</div>

<script>
$(function() {
    var S = <?= json_encode($state) ?>;
    var BLN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    var U = {inv: S.invoice, data: null, rows: [], jn: '', q: '', baru: {bukti: [], faktur: []}, hapus: [], busy: false, tried: false};
    var re = S.id > 0;

    function esc(s) { return $('<i>').text(s == null ? '' : s).html(); }
    function nf(n) { n = +n || 0; return n.toLocaleString('en-US', {maximumFractionDigits: 2, minimumFractionDigits: Math.round(n * 100) % 100 ? 2 : 0}); }
    function tgl(s) { return s ? s.substr(8, 2) + '-' + s.substr(5, 2) + '-' + s.substr(0, 4) : '-'; }
    function bln(s) { return s ? BLN[+s.substr(5, 2) - 1] + ' ' + s.substr(0, 4) : '-'; }
    function badge(j) { return '<span class="jbdg jbdg-' + j + '">' + (j === 'N' ? 'Non Konsultasi' : 'Konsultasi') + '</span>'; }
    function perluBulan() { var d = U.data; return !!(d && d.sumber.jenis === 'K' && d.sumber.plan_id); }
    function jmlFile(key) {
        var jenis = $('#up_' + key).data('jenis');
        return U.baru[key].length + S.files.filter(function(f) { return f.jenis === jenis && U.hapus.indexOf(f.id) < 0; }).length;
    }
    function kurang() {
        var m = [];
        if (!U.data) m.push(['Pilih invoice', '#fCu']);
        if (!$.trim($('#fAls').val())) m.push(['Alasan pembatalan', '#fAls']);
        if (!jmlFile('bukti')) m.push(['Bukti komunikasi client', '#up_bukti']);
        if (!jmlFile('faktur')) m.push(['Faktur pajak pembatalan', '#up_faktur']);
        if (perluBulan() && !$('#fBulan').val()) m.push(['Pindah ke bulan', '#fBulan']);
        if (!$('#fTglJ').val()) m.push(['Tanggal dijurnal', '#fTglJ']);
        return m;
    }

    function status() {
        var m = kurang();
        var s1 = !!U.data, s2 = !!($.trim($('#fAls').val()) && jmlFile('bukti') && jmlFile('faktur'));
        var s3 = s1 && !!$('#fTglJ').val() && (!perluBulan() || !!$('#fBulan').val());
        var step = !s1 ? 1 : !s2 ? 2 : !s3 ? 3 : 4;
        $('#fSteps .st').each(function(i) { $(this).toggleClass('done', i + 1 < step).toggleClass('cur', i + 1 === step); });
        [s1, s2, s3].forEach(function(ok, i) { $('.n[data-n=' + (i + 1) + ']').toggleClass('ok', ok).html(ok ? '<i class="fa fa-check"></i>' : i + 1); });
        $('#fMiss').html(m.length ? 'Belum lengkap: ' + m.map(function(x) { return '<span>' + x[0] + '</span>'; }).join('') : '<span class="siap">Siap diajukan</span>');
        $('#fCu,#fAls,#fBulan,#fTglJ').removeClass('err');
        $('.up').removeClass('err');
        if (U.tried) m.forEach(function(x) { $(x[1]).addClass('err'); });
        $('#fTot').html(U.data ? esc(U.data.invoice.no) + ' &middot; Nilai dibatalkan <b>Rp ' + nf(U.data.invoice.piutang) + '</b>' : 'Belum ada invoice dipilih');
    }

    function files() {
        $('.up').each(function() {
            var key = $(this).data('key'), jenis = $(this).data('jenis'), html = '';
            S.files.forEach(function(f) {
                if (f.jenis === jenis && U.hapus.indexOf(f.id) < 0)
                    html += '<span class="file-chip"><a href="#" data-pratinjau="' + S.url.file + '/' + f.id + '" data-nama="' + esc(f.nama).replace(/"/g, '&quot;') + '">' + esc(f.nama) + '</a><button type="button" data-old="' + f.id + '" title="Hapus">&times;</button></span>';
            });
            U.baru[key].forEach(function(f, i) {
                html += '<span class="file-chip"><i class="fa fa-file-o"></i> ' + esc(f.name) + '<button type="button" data-new="' + i + '" title="Hapus">&times;</button></span>';
            });
            var n = jmlFile(key);
            $(this).toggleClass('done', n > 0).find('.fl').html(html);
            $(this).find('[data-add]').html('<i class="fa fa-paperclip"></i> ' + (n ? 'Tambah file' : 'Pilih file'));
        });
        status();
    }

    function jurnal(lines, tanggal) {
        var d = 0, k = 0;
        var body = lines.map(function(l) {
            d += +l.debit; k += +l.kredit;
            return '<tr><td style="white-space:nowrap">' + tgl(l.tgl_jurnal || tanggal) + '</td><td>' + (l.coa ? esc(l.coa) : '<span class="coa-na">(COA belum ada)</span>') + '</td><td>' + esc(l.nm_coa) + '</td><td>' + esc(l.keterangan) + '</td><td class="text-right">' + (+l.debit ? nf(l.debit) : '-') + '</td><td class="text-right">' + (+l.kredit ? nf(l.kredit) : '-') + '</td></tr>';
        }).join('');
        return '<table class="table table-bordered table-striped jr-tbl"><thead><tr><th>Tanggal</th><th>COA</th><th>Nama Akun</th><th>Keterangan</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead><tbody>' + body +
            '</tbody><tfoot><tr><td colspan="4" class="text-right">TOTAL ' + esc(U.data.invoice.company) + '</td><td class="text-right">' + nf(d) + '</td><td class="text-right">' + nf(k) + '</td></tr></tfoot></table>';
    }

    function penagihan() {
        var d = U.data, i = d && d.invoice, s = d && d.sumber;
        var bulan = $('#fBulan').val();
        $('#fBulan').prop('disabled', !perluBulan()).toggle(!d || s.jenis === 'K');
        $('#fBulanNa').toggle(!!d && s.jenis === 'N');
        if (!d) { $('#fBulanInfo').text('Pilih invoice dulu'); return; }
        if (s.jenis === 'N') {
            $('#fBulanNa').html('<i class="fa fa-info-circle"></i> Tidak berlaku untuk Non Konsultasi (tanpa plan tagih). Invoice bisa dibuat lagi dari penawaran <b>' + esc(s.no) + '</b>.');
            $('#fBulanInfo').text('');
        } else if (s.plan_id) {
            $('#fBulanInfo').html('Actual Plan Tagih ' + esc(s.spk + ' ' + s.termin) + ' sekarang <b>' + tgl(s.tgl) + '</b>' + (bulan ? ' &rarr; bulan <b>' + bln(bulan) + '</b> (cukup bulan, tanpa tanggal)' : ''));
        } else {
            $('#fBulanInfo').text('Invoice ini tidak tertaut ke plan tagih, jadi tidak ada tanggal yang dipindah.');
        }
        var li = function(ic, html) { return '<li><i class="fa ' + ic + '"></i><span>' + html + '</span></li>'; };
        $('#impact').html(
            li('fa-ban', 'Invoice <b>' + esc(i.no) + '</b> berstatus <b>Dibatalkan</b>, sisa piutang menjadi 0.') +
            li('fa-lock', 'Selama <b>Menunggu Approval</b>, invoice <b>terkunci</b>: tidak bisa dipilih di Penerimaan Piutang / Alokasi Penerimaan.') +
            li('fa-hashtag', 'Nomor invoice <b>' + esc(i.no) + '</b> <b>hangus</b>; penagihan ulang memakai <b>nomor invoice baru</b>.') +
            li('fa-undo', 'Jurnal retur Rp ' + nf(i.piutang) + ' masuk <b>Jurnal All</b> tab Invoicing (Kategori: Pembatalan Invoice) untuk diposting Accounting.') +
            li('fa-calendar', s.jenis === 'N'
                ? 'Penawaran <b>' + esc(s.no) + '</b> bisa dibuatkan invoice lagi' + (s.close ? '; penawaran ini sudah <b>Close</b> dan akan <b>dibuka lagi otomatis</b> saat disetujui' : '') + '.'
                : (s.plan_id ? 'TOP <b>' + esc(s.spk + ' ' + s.termin) + '</b> kembali <b>Uninvoiced</b>; Actual Plan Tagih pindah ke bulan <b>' + (bulan ? bln(bulan) : '(pilih bulan)') + '</b>.' : 'Tidak ada plan tagih yang diubah.'))
        );
    }

    function pilih(id) {
        U.inv = id; U.data = null;
        tabel(); detail();
        if (!id) return;
        $.getJSON(S.url.preview, {invoice: id}).done(function(d) {
            if (U.inv !== id) return;
            U.data = d; detail();
        }).fail(function(x) {
            swal('Invoice tidak bisa dipilih', (x.responseJSON && x.responseJSON.msg) || 'Gagal memuat invoice.', 'error');
            U.inv = ''; tabel();
        });
    }

    function detail() {
        var d = U.data;
        $('#invCard,#pvWrap').toggle(!!d);
        $('#pvEmpty').toggle(!d);
        if (d) {
            var i = d.invoice, s = d.sumber, dt = function(k, v, span) { return '<div' + (span ? ' style="grid-column:span 2"' : '') + '><dt>' + k + '</dt><dd>' + v + '</dd></div>'; };
            $('#invCard').html(dt('No Invoice', esc(i.no)) + dt('Jenis', badge(i.jenis)) + dt('Customer', esc(i.customer)) + dt('Company', esc(i.company)) +
                dt('Tgl Invoice', tgl(i.tgl)) + dt('Pajak', esc(i.pajak || '-')) + dt('DPP / PPN', nf(i.dpp) + ' / ' + nf(i.ppn)) + dt('Nilai Piutang (dibatalkan penuh)', 'Rp ' + nf(i.piutang)) +
                dt(s.jenis === 'K' ? 'SPK · Termin (Actual Plan Tagih)' : 'Penawaran Non Konsultasi', s.jenis === 'K' ? esc(s.spk + ' · ' + s.termin) + ' · ' + tgl(s.tgl) : esc(s.no + (s.ket ? ' · ' + s.ket : '')), true) +
                dt('Sudah dibayar', '<span class="text-green">Rp 0 (belum ada penerimaan)</span>', true));
            $('#jAsal').html(jurnal(d.asal));
            $('#jRetur').html(jurnal(d.retur, $('#fTglJ').val()));
        }
        penagihan();
        status();
    }

    function tabel() {
        if (re) return;
        var q = U.q.toLowerCase();
        var rows = U.rows.filter(function(r) { return (!U.jn || r.jenis === U.jn) && (!q || r.no.toLowerCase().indexOf(q) >= 0); });
        $('#invRows').html(rows.map(function(r) {
            var tr = '<tr data-inv="' + esc(r.id) + '" class="' + (r.kunci ? 'row-lock' : (U.inv === r.id ? 'row-sel' : '')) + '"><td class="text-center"><span class="rd"></span></td><td><b>' + esc(r.no) + '</b></td><td>' + badge(r.jenis) +
                '</td><td>' + esc(r.company) + '</td><td>' + tgl(r.tgl) + '</td><td>' + esc(r.pajak || '-') + '</td><td class="text-right"><b>' + nf(r.piutang) + '</b></td></tr>';
            return tr + (r.kunci ? '<tr class="row-lock"><td></td><td colspan="6" class="text-danger" style="font-size:12px"><i class="fa fa-lock"></i> ' + esc(r.kunci) + '</td></tr>' : '');
        }).join('') || '<tr><td colspan="7" class="empty-st"><i class="fa fa-search"></i>Tidak ada invoice belum dibayar sesuai pencarian.</td></tr>');
    }

    if (!re) {
        $.getJSON(S.url.customers).done(function(list) {
            $('#fCu').html('<option value="">- Pilih customer -</option>' + list.map(function(c) {
                return '<option value="' + esc(c.key).replace(/"/g, '&quot;') + '">' + esc(c.name) + ' (' + c.bisa + ' invoice' + (c.kunci ? ', ' + c.kunci + ' terkunci' : '') + ')</option>';
            }).join(''));
            if ($.fn.select2) $('#fCu').select2({width: '100%'});
        }).fail(function() { swal('Gagal', 'Daftar customer tidak dapat dimuat.', 'error'); });
        $('#fCu').on('change', function() {
            var key = $(this).val();
            U.rows = []; U.jn = ''; U.q = ''; $('#fQi').val(''); $('#jnChips button').removeClass('on').first().addClass('on');
            $('#fBulan').val('');
            pilih('');
            $('#cuEmpty').toggle(!key); $('#invWrap').toggle(!!key);
            $('#paidNote').text('');
            if (!key) return;
            $('#invRows').html('<tr><td colspan="7" class="empty-st">Memuat...</td></tr>');
            $.getJSON(S.url.invoices, {customer: key}).done(function(r) {
                if ($('#fCu').val() !== key) return;
                U.rows = r.rows; tabel();
                $('#paidNote').text(r.dibayar ? r.dibayar + ' invoice customer ini tidak tampil karena sudah ada penerimaan atau jurnalnya tidak sesuai.' : '');
            }).fail(function() { swal('Gagal', 'Daftar invoice tidak dapat dimuat.', 'error'); });
        });
        $('#jnChips').on('click', 'button', function() { U.jn = $(this).data('jn'); $(this).addClass('on').siblings().removeClass('on'); tabel(); });
        $('#fCari').on('click', function() { U.q = $('#fQi').val(); tabel(); });
        $('#fQi').on('keydown', function(e) { if (e.which === 13) { U.q = $(this).val(); tabel(); } });
        $('#invRows').on('click', 'tr[data-inv]', function() {
            var id = String($(this).attr('data-inv'));
            if ($(this).hasClass('row-lock') || U.inv === id) return;
            $('#fBulan').val('');
            pilih(id);
        });
    }

    $('.up').on('click', '[data-add]', function() { $(this).siblings('input[type=file]').click(); })
        .on('change', 'input[type=file]', function() {
            var key = $(this).closest('.up').data('key'), ditolak = [];
            $.each(this.files, function(_, f) {
                if (!/\.(pdf|jpe?g|png)$/i.test(f.name) || f.size > 5 * 1024 * 1024) ditolak.push(f.name);
                else U.baru[key].push(f);
            });
            this.value = '';
            files();
            if (ditolak.length) swal('File ditolak', ditolak.join(', ') + ' (hanya PDF/JPG/PNG, maksimal 5 MB per file).', 'error');
        })
        .on('click', '[data-new]', function() { U.baru[$(this).closest('.up').data('key')].splice(+$(this).data('new'), 1); files(); })
        .on('click', '[data-old]', function() { U.hapus.push(+$(this).data('old')); files(); });

    $('#fAls').on('input', status);
    $('#fTglJ').on('change', function() { if (U.data) $('#jRetur').html(jurnal(U.data.retur, $(this).val())); status(); });
    $('#fBulan').on('change', function() { penagihan(); status(); });

    function gagal(msg) {
        U.busy = false;
        $('#fSave').prop('disabled', false);
        swal('Gagal', msg || 'Proses gagal; muat ulang halaman.', 'error');
    }
    function kirim() {
        U.busy = true;
        $('#fSave').prop('disabled', true);
        var fd = new FormData();
        fd.append('token', S.token);
        fd.append('id', S.id);
        fd.append('invoice', U.inv);
        fd.append('alasan', $('#fAls').val());
        fd.append('bulan', perluBulan() ? $('#fBulan').val() : '');
        fd.append('tgl_jurnal', $('#fTglJ').val());
        U.hapus.forEach(function(id) { fd.append('hapus_file[]', id); });
        ['bukti', 'faktur'].forEach(function(k) { U.baru[k].forEach(function(f) { fd.append(k + '[]', f); }); });
        $.ajax({url: S.url.save, type: 'post', data: fd, processData: false, contentType: false, dataType: 'json'}).done(function(r) {
            if (r.status !== 1) return gagal(r.msg);
            swal({title: 'Berhasil', text: r.msg, type: 'success'}, function() { location.href = S.url.back; });
        }).fail(function(x) { gagal(x.responseJSON && x.responseJSON.msg); });
    }

    $('#fSave').on('click', function() {
        if (U.busy) return;
        var m = kurang();
        if (m.length) {
            U.tried = true; status();
            return swal('Belum lengkap', 'Lengkapi dulu: ' + m.map(function(x) { return x[0]; }).join(', ') + '.', 'error');
        }
        swal({title: re ? 'Ajukan ulang pembatalan?' : 'Ajukan pembatalan invoice?', type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal',
            text: 'Invoice ' + U.data.invoice.no + ' (Rp ' + nf(U.data.invoice.piutang) + ') akan dikirim untuk approval. Jurnal dan status invoice baru berubah setelah disetujui.'},
            function(ok) { if (ok) setTimeout(kirim, 200); });
    });

    files();
    if (re) pilih(S.invoice); else detail();
});
</script>
<?php $this->load->view('pembatalan_invoice/_modal') ?>
