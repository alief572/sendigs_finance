<?php
// Bukti Potong PPh: data dikirim sekali, tab / filter / paging dikerjakan di browser.
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR;
// Tombol Lihat Riwayat per baris (kosong tanpa izin Activity Log).
// Izin diperiksa sekali: has_permission() membaca database, daftar tidak berhalaman di server.
if (function_exists('activity_history_link') && function_exists('has_permission') && has_permission('Activity_Log.View')) {
    foreach ($rows as $i => $r) {
        $rows[$i]['riwayat'] = activity_history_link(($r['no_invoice'] ?? '') ?: ($r['penerimaan'] ?? ''), 'btn btn-default btn-xs');
    }
}
?>
<style>
    .bp-cards { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; }
    .bp-card { flex: 1; min-width: 200px; border: 1px solid #d8e0eb; border-radius: 4px; padding: 10px 12px; background: #f8fafc; }
    .bp-card span { display: block; color: #526176; font-size: 12px; margin-bottom: 3px; }
    .bp-card strong { font-size: 17px; }
    .bp-card strong.bp-telat { color: #dd4b39; font-weight: 600; }
    .bp-filters { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0 4px; }
    .bp-filters select, .bp-filters input.form-control { width: auto; min-width: 150px; }
    .bp-company { flex: 0 1 300px; min-width: 220px; }
    .bp-late { color: #b42318; font-weight: 600; }
    /* Tab bergaya Follow Up Piutang: aktif terisi biru, jumlah sebagai pil. */
    #bp-tabs { display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 2px solid #1d5f93; margin-bottom: 4px; }
    #bp-tabs:before, #bp-tabs:after { display: none; }
    #bp-tabs > li { float: none; margin: 0; }
    #bp-tabs > li > a { margin: 0; padding: 10px 20px; border: 0; border-radius: 4px 4px 0 0; background: #f2f5f8; color: #5b6670; font-size: 15px; font-weight: 700; transition: background-color .15s; }
    #bp-tabs > li > a:hover, #bp-tabs > li > a:focus { background: #e3ebf3; color: #1d5f93; }
    #bp-tabs > li > a:focus { outline: 2px solid #1d5f93; outline-offset: -2px; }
    #bp-tabs > li.active > a, #bp-tabs > li.active > a:hover, #bp-tabs > li.active > a:focus { border: 0; background: #1d5f93; color: #fff; }
    #bp-tabs > li.active > a:focus { outline-color: #fff; outline-offset: -4px; }
    #bp-tabs .badge { margin-left: 6px; background: #dfe3e8; color: #333a40; font-size: 12px; }
    #bp-tabs > li.active .badge { background: #fff; color: #1d5f93; }
    @media (max-width: 600px) { #bp-tabs > li, #bp-tabs > li > a { width: 100%; } #bp-tabs > li > a { border-radius: 4px; } }
    .bp-note { color: #777; font-size: 12px; margin-bottom: 8px; }
    .bp-ringkas th { width: 170px; text-align: center; }
    .bp-drop { border: 2px dashed #3c8dbc; border-radius: 6px; background: #f9fbfd; padding: 16px 12px; text-align: center; }
    .bp-drop.over { background: #e3ebf3; border-color: #1d5f93; }
    .bp-drop .fa-cloud-upload { display: block; margin-bottom: 4px; font-size: 30px; color: #3c8dbc; }
    .bp-files { list-style: none; margin: 8px 0 0; padding: 0; }
    .bp-files li { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 4px; padding: 5px 10px; border: 1px solid #d8e0eb; border-radius: 3px; }
    .bp-files li span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    /* Preview jurnal format tabel jurnal sendigs (mockup): kepala biru, baris baru berlatar kuning. */
    .bp-jv { width: 100%; font-size: 12.5px; border-collapse: collapse; margin-bottom: 4px; }
    .bp-jv thead th, .bp-jv tfoot th { padding: 7px 9px; background: #1a78b1; color: #fff; font-weight: 600; }
    .bp-jv td { padding: 7px 9px; border: 1px solid #d8e0eb; vertical-align: top; background: #fff7e6; }
    .bp-jv td:nth-child(-n+3) { white-space: nowrap; }
    .bp-jv td:nth-child(5) { min-width: 220px; }
    .bp-jv .bp-money { text-align: right; white-space: nowrap; }
    .bp-jv-title { margin: 14px 0 6px; }
    #rf-banner { padding: 10px 14px; margin-bottom: 12px; color: #fff; }
    #rf-banner.alert-warning { background: #f39c12; border-color: #e08e0b; }
    #rf-banner.alert-success { background: #00a65a; border-color: #008d4c; }
    #bp-modal-refund .modal-body { max-height: calc(100vh - 200px); overflow-y: auto; }
    /* Modal Detail: ringkasan di atas, lalu bagian berlabel dengan pasangan label-nilai. */
    .bp-dhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 14px; border-bottom: 1px solid #d8e0eb; }
    .bp-dhead-id { font-size: 18px; font-weight: 700; color: #1d5f93; word-break: break-word; }
    .bp-dhead-sub { color: #526176; margin-top: 2px; }
    .bp-dnilai { text-align: right; flex: 0 0 auto; }
    .bp-dnilai small { display: block; color: #526176; font-size: 12px; }
    .bp-dnilai strong { font-size: 20px; white-space: nowrap; }
    .bp-dsec { margin-top: 16px; }
    .bp-dsec h5 { margin: 0 0 8px; padding-bottom: 5px; border-bottom: 1px solid #e6ebf1; font-size: 14px; font-weight: 700; color: #333a40; }
    .bp-dsec h5 small { margin-left: 6px; font-weight: 400; color: #526176; }
    .bp-dl { display: grid; grid-template-columns: 150px 1fr; gap: 6px 14px; margin: 0; }
    .bp-dl dt { font-weight: 400; color: #526176; }
    .bp-dl dd { margin: 0; word-break: break-word; }
    .bp-dnote { margin: 8px 0 0; color: #526176; font-size: 12px; }
    .bp-dfiles { display: flex; flex-wrap: wrap; gap: 6px; }
    .bp-dfiles a.btn { text-decoration: none; }
    .bp-dsec.bp-dclosed h5 { color: #b42318; }
    @media (max-width: 600px) { .bp-dhead { flex-direction: column; } .bp-dnilai { text-align: left; } .bp-dl { grid-template-columns: 1fr; gap: 0; } .bp-dl dd { margin-bottom: 8px; } }
    .bp-gear { display: inline-block; }
    .bp-gear-btn { min-width: 32px; min-height: 28px; }
    .bp-gear-menu { display: none; position: fixed; z-index: 1040; min-width: 160px; margin: 0; padding: 4px 0; list-style: none; text-align: left; background: #fff; border: 1px solid #d2d6de; border-radius: 3px; box-shadow: 0 4px 12px rgba(0, 0, 0, .15); }
    .bp-gear.open .bp-gear-menu { display: block; }
    .bp-gear-menu button, .bp-gear-menu a { display: block; width: 100%; padding: 7px 12px; border: 0; background: none; text-align: left; color: #333; font-size: 13px; white-space: nowrap; cursor: pointer; }
    .bp-gear-menu button:hover, .bp-gear-menu a:hover, .bp-gear-menu button:focus, .bp-gear-menu a:focus { background: #f4f6f8; color: #1d5f93; text-decoration: none; }
    .bp-gear-menu .fa { width: 18px; }
</style>

<?php if (!$installed) : ?>
    <div class="alert alert-warning">Tabel Bukti Potong PPh belum ada. Jalankan migrasi <code>penerimaan_pph_23/migrations/001_bukti_potong.sql</code>.</div>
<?php else : ?>
<div class="box"><div class="box-body">
    <div class="bp-cards" id="bp-cards"></div>
    <ul class="nav nav-tabs" id="bp-tabs">
        <li class="active"><a href="#" data-tab="dipotong">PPh Dipotong <span class="badge"></span></a></li>
        <li><a href="#" data-tab="tidak">PPh Tidak Dipotong <span class="badge"></span></a></li>
        <li><a href="#" data-tab="diterima">Bukti Potong Diterima <span class="badge"></span></a></li>
        <li><a href="#" data-tab="history">History Lama <span class="badge"></span></a></li>
    </ul>
    <div class="bp-filters">
        <div class="bp-company"><select class="form-control" id="bp-company" multiple aria-label="Company"><option>STM</option><option>VUCA</option><option>SUSTAIN</option></select></div>
        <select class="form-control" id="bp-bulan" aria-label="Bulan"><option value="">Semua Bulan</option></select>
        <select class="form-control" id="bp-tahun" aria-label="Tahun"><option value="">Semua Tahun</option></select>
        <select class="form-control" id="bp-status" aria-label="Status">
            <option value="belum">Belum Selesai</option><option value="selesai">Selesai</option><option value="closed">Closed</option><option value="">Semua Status</option>
        </select>
        <input type="search" class="form-control" id="bp-cari" placeholder="Cari invoice, customer, nomor" aria-label="Cari">
        <button type="button" class="btn btn-success" id="bp-export" title="Unduh keempat tab dalam satu file, sesuai filter yang dipasang"><i class="fa fa-file-excel-o" aria-hidden="true"></i> Export Excel</button>
    </div>
    <form id="bp-form-export" method="post" action="<?= site_url('penerimaan_pph_23/export_excel') ?>" hidden>
        <?php foreach (array('dipotong', 'tidak', 'diterima', 'history', 'filter', 'status') as $name) : ?><input type="hidden" name="<?= $name ?>"><?php endforeach; ?>
    </form>
    <div class="bp-note" id="bp-note"></div>
    <div class="table-responsive"><table class="table table-bordered table-striped"><thead id="bp-head"></thead><tbody id="bp-body"></tbody><tfoot id="bp-foot"></tfoot></table></div>
    <div><button type="button" class="btn btn-default btn-sm" id="bp-prev">Sebelumnya</button> <span id="bp-page"></span> <button type="button" class="btn btn-default btn-sm" id="bp-next">Berikutnya</button></div>
</div></div>

<div class="modal" id="bp-modal-input" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Input Bukti Potong <span class="bp-pph"></span></h4></div>
        <form id="bp-form-input" enctype="multipart/form-data" novalidate>
            <div class="modal-body">
                <input type="hidden" name="id">
                <table class="table table-bordered bp-ringkas"><tbody></tbody></table>
                <div class="alert alert-info" id="bp-draft-info" style="display:none"></div>
                <div class="row">
                    <div class="col-sm-6 form-group"><label for="bp-nomor">No Bukti Potong <span class="text-danger">*</span></label><input class="form-control" id="bp-nomor" name="no_bukti_potong" maxlength="60" required></div>
                    <div class="col-sm-6 form-group"><label for="bp-tgl">Tanggal Bukti Potong <span class="text-danger">*</span></label><input type="date" class="form-control" id="bp-tgl" name="tanggal" required></div>
                    <div class="clearfix"></div>
                    <div class="col-sm-6 form-group"><label for="bp-npwp">NPWP / NITKU Pemotong <small class="text-muted">(opsional)</small></label><input class="form-control" id="bp-npwp" name="npwp" maxlength="60"><small class="text-muted">Terisi dari master customer, bisa diubah.</small></div>
                    <div class="col-sm-6 form-group"><label for="bp-nilai"><span class="bp-pph"></span> di Bukti Potong untuk invoice ini <span class="text-danger">*</span></label><input class="form-control text-right" id="bp-nilai" name="nilai" inputmode="decimal" placeholder="0.00" required></div>
                    <div class="clearfix"></div>
                    <div class="col-sm-12 form-group"><label for="bp-pick">File Bukti Potong (PDF/JPG/PNG) <span class="text-danger">*</span></label>
                        <div class="bp-drop" id="bp-drop"><i class="fa fa-cloud-upload" aria-hidden="true"></i> Seret file ke sini, tekan <b>Ctrl+V</b> untuk paste, atau <button type="button" class="btn btn-default btn-sm" id="bp-pick">Pilih file</button><input type="file" id="bp-file" accept=".pdf,.jpg,.jpeg,.png" multiple style="display:none"></div>
                        <small class="text-muted">Bisa lebih dari satu file: maksimal 10 file, 10 MB per file, total 40 MB.</small>
                        <ul class="bp-files" id="bp-files"></ul>
                        <ul class="bp-files" id="bp-files-draft"></ul>
                    </div>
                </div>
                <div class="alert" id="bp-banner" role="status"></div>
                <p class="bp-note">Tanpa jurnal: bukti potong hanya dicatat sebagai dokumen.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-warning" id="bp-draft">Save as Draft</button><button type="submit" class="btn btn-primary">Proses</button><button type="button" class="btn btn-danger" data-dismiss="modal">Batal</button></div>
        </form>
    </div></div>
</div>

<div class="modal" id="bp-modal-refund" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Process to Request Payment · Pengembalian <span class="bp-pph"></span></h4></div>
        <form id="bp-form-refund" enctype="multipart/form-data" novalidate>
            <div class="modal-body">
                <input type="hidden" name="id">
                <table class="table table-bordered bp-ringkas"><tbody></tbody></table>
                <div class="row">
                    <div class="col-sm-6 form-group"><label for="rf-tgl">Tanggal Request <span class="text-danger">*</span></label><input type="date" class="form-control" id="rf-tgl" name="tanggal" required></div>
                    <div class="col-sm-6 form-group"><label for="rf-nominal">Nominal Pengembalian</label><input class="form-control text-right" id="rf-nominal" readonly tabindex="-1"></div>
                    <div class="clearfix"></div>
                    <div class="col-sm-6 form-group"><label for="rf-bank">Bank Tujuan (client) <span class="text-danger">*</span></label><input class="form-control" id="rf-bank" name="bank" maxlength="100" placeholder="mis. BCA" required></div>
                    <div class="col-sm-6 form-group"><label for="rf-rek">No. Rekening <span class="text-danger">*</span></label><input class="form-control" id="rf-rek" name="no_rekening" maxlength="50" inputmode="numeric" pattern="[0-9]+" placeholder="angka saja" required></div>
                    <div class="clearfix"></div>
                    <div class="col-sm-6 form-group"><label for="rf-nama">Nama Rekening <span class="text-danger">*</span></label><input class="form-control" id="rf-nama" name="nama_rekening" maxlength="150" required></div>
                    <div class="col-sm-6 form-group"><label for="rf-surat">Surat Permintaan dari Client <span class="text-danger">*</span></label><input type="file" class="form-control" id="rf-surat" name="surat" accept=".pdf,.jpg,.jpeg,.png" required><small class="text-muted">Surat request client agar PPh ditransfer balik (PDF/JPG/PNG).</small></div>
                    <div class="clearfix"></div>
                    <div class="col-sm-12 form-group"><label for="rf-ket">Keterangan <span class="text-danger">*</span></label><input class="form-control" id="rf-ket" name="keterangan" maxlength="150" required></div>
                </div>
                <div class="alert" id="rf-banner" role="status"></div>
                <h5 class="bp-jv-title"><b>Preview Jurnal</b> <small>(terbentuk saat Payment di modul Request Payment)</small></h5>
                <div class="table-responsive"><table class="bp-jv"><thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th><th class="bp-money">Debit</th><th class="bp-money">Credit</th></tr></thead><tbody class="bp-jurnal"></tbody><tfoot class="bp-jurnal-total"></tfoot></table></div>
                <p class="bp-note">Tanggal jurnal = tanggal Payment. Bank perusahaan yang mentransfer dipilih di menu Payment.</p>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-success">Process to Request Payment</button><button type="button" class="btn btn-danger" data-dismiss="modal">Batal</button></div>
        </form>
    </div></div>
</div>

<div class="modal" id="bp-modal-close" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Close tanpa bukti potong</h4></div>
        <form id="bp-form-close">
            <div class="modal-body">
                <input type="hidden" name="id"><p class="bp-info"></p>
                <div class="form-group"><label for="bp-alasan">Alasan Close *</label><textarea class="form-control" id="bp-alasan" name="alasan" maxlength="500" rows="3" required></textarea></div>
                <p class="bp-note">Setelah di-Close, baris ini tidak bisa diproses lagi.</p>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-danger">Close</button><button type="button" class="btn btn-default" data-dismiss="modal">Batal</button></div>
        </form>
    </div></div>
</div>

<div class="modal" id="bp-modal-detail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button><h4 class="modal-title">Detail Invoice</h4></div>
        <div class="modal-body" id="bp-detail"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button></div>
    </div></div>
</div>

<script src="<?= base_url('assets/js/company-multi.js') ?>"></script>
<script>
(function ($) {
    'use strict';
    var ROWS = <?= json_encode($rows, $flags) ?>;
    var HISTORY = <?= json_encode($history, $flags) ?>;
    var CAN_ADD = <?= $can_add ? 'true' : 'false' ?>, CAN_MANAGE = <?= $can_manage ? 'true' : 'false' ?>;
    var REFUND = <?= !empty($refund_installed) ? 'true' : 'false' ?>;
    var FILE_SURAT = <?= json_encode(site_url('penerimaan_pph_23/berkas/surat') . '/', $flags) ?>;
    var COA = {'23': '1106-01-02 PPh 23 Disetor', 'final': '1106-01-05 PPh Final Disetor'};
    var BASE = <?= json_encode(site_url('penerimaan_pph_23') . '/', $flags) ?>;
    var URL_RP = <?= json_encode(site_url('request_payment'), $flags) ?>;
    var FILE_BUPOT = <?= json_encode(site_url('penerimaan_pph_23/berkas/bupot') . '/', $flags) ?>;
    var FILE_DRAFT = <?= json_encode(site_url('penerimaan_pph_23/berkas/draft') . '/', $flags) ?>;
    var FILE_LAMA = <?= json_encode(site_url('penerimaan_pph_23/berkas/lama') . '/', $flags) ?>;
    var BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var PER = 25, tab = 'dipotong', page = 1;

    function esc(v) { return String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function money(c) { return c === null || c === undefined ? '-' : (c / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dmy(d) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? m[3] + '/' + m[2] + '/' + m[1] : '-'; }
    function jenis(x) { return x.jenis === 'final' ? 'PPh Final 0,5%' : 'PPh 23'; }
    // Tanggal acuan filter: penerimaan, tanggal bukti potong, atau tanggal setor.
    function tanggalAcuan(x, tab) { return tab === 'diterima' ? x.bupot.tanggal : x.tanggal; }
    function source(tab) { return tab === 'history' ? HISTORY : tab === 'diterima' ? ROWS.filter(function (x) { return x.bupot; }) : ROWS.filter(function (x) { return x.tab === tab; }); }
    function periode(x, tanggal) {
        // Tidak ada yang dipilih = semua company; beberapa pilihan digabung ATAU.
        var c = CompanyMulti.toList($('#bp-company').val()), b = $('#bp-bulan').val(), t = $('#bp-tahun').val();
        return (!c.length || c.indexOf(x.grup) !== -1) &&(!b || (tanggal || '').slice(5, 7) === b) && (!t || (tanggal || '').slice(0, 4) === t);
    }
    function filtered(tab) {
        var q = $.trim($('#bp-cari').val()).toLowerCase(), st = $('#bp-status').val();
        return source(tab).filter(function (x) {
            if (!periode(x, tanggalAcuan(x, tab))) return false;
            if ((tab === 'dipotong' || tab === 'tidak') && st) {
                if (st === 'belum' ? (x.status === 'selesai' || x.status === 'closed') : x.status !== st) return false;
            }
            return !q || [x.no_invoice, x.customer, x.company, x.penerimaan, x.project, x.keterangan, x.bupot ? x.bupot.nomor + ' ' + x.bupot.no_record : '', x.draft ? x.draft.nomor : ''].join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }

    function cards() {
        var base = ROWS.filter(function (x) { return periode(x, x.tanggal); });
        function sum(list) { return list.reduce(function (s, x) { return s + (x.nilai || 0); }, 0); }
        var belum = base.filter(function (x) { return x.tab === 'tidak' && x.status === 'belum'; });
        var tunggu = base.filter(function (x) { return x.status === 'menunggu'; });
        var telat = tunggu.filter(function (x) { return x.umur > <?= (int) Pph_bukti_potong::UMUR_MERAH ?>; });
        var proses = base.filter(function (x) { return x.status === 'proses'; });
        function card(label, value, cls) { return '<div class="bp-card"><span>' + label + '</span><strong' + (cls ? ' class="' + cls + '"' : '') + '>' + value + '</strong></div>'; }
        $('#bp-cards').html(card('Tidak dipotong, belum diproses', money(sum(belum)))
            + card('Proses Request Payment (pengembalian)', money(sum(proses)))
            + card('Menunggu bukti potong', money(sum(tunggu)))
            + card('Lebih dari 30 hari sejak penerimaan', telat.length + ' invoice', 'bp-telat'));
    }

    function dikembalikan(x) { return x.refund && x.tab === 'dipotong' ? '<br><small>Dikembalikan ' + esc(x.refund.no) + '</small>' : ''; }
    function statusCell(x) {
        if (x.status === 'selesai') return '<span class="label label-success">Selesai</span>' + dikembalikan(x);
        if (x.status === 'proses') return '<span class="label label-info">Proses Request Payment</span><br><small>' + esc(x.refund.no) + '<br>' + esc(x.refund.tahap) + '</small>';
        if (x.status === 'closed') return '<span class="label label-default">Closed</span><br><small>' + esc(x.close.alasan) + '</small>';
        var umur = x.umur === null ? '' : '<br><small class="' + (x.umur > 30 ? 'bp-late' : '') + '">' + x.umur + ' hari</small>';
        var draft = x.draft && x.status === 'menunggu' ? '<br><span class="label label-default">Draft</span>' : '';
        return '<span class="label label-warning">' + (x.status === 'menunggu' ? 'Menunggu Bukti Potong' : 'Belum Diproses') + '</span>' + draft + umur + dikembalikan(x);
    }
    // Kolom Aksi seperti mockup: tombol gear berisi menu.
    function item(act, id, icon, label) { return '<li><button type="button" data-act="' + act + '" data-id="' + id + '"><i class="fa ' + icon + '" aria-hidden="true"></i> ' + label + '</button></li>'; }
    function link(url, icon, label) { return '<li><a target="_blank" href="' + url + '"><i class="fa ' + icon + '" aria-hidden="true"></i> ' + label + '</a></li>'; }
    function gear(items) {
        return '<div class="bp-gear"><button type="button" class="btn btn-default btn-xs bp-gear-btn" aria-haspopup="true" aria-expanded="false" aria-label="Aksi"><i class="fa fa-cog" aria-hidden="true"></i></button>'
            + '<ul class="bp-gear-menu">' + items.join('') + '</ul></div>';
    }
    function aksi(x) {
        if (tab === 'diterima') return gear([item('detail', x.id, 'fa-eye', 'View'), link(BASE + 'cetak/' + x.id, 'fa-print', 'Print')]);
        var items = [item('detail', x.id, 'fa-eye', 'Detail')];
        if (CAN_ADD && REFUND && x.bisa_refund) items.push(item('refund', x.id, 'fa-share', 'Process to Request Payment'));
        if (CAN_MANAGE && x.bisa_close) items.push(item('close', x.id, 'fa-times-circle', 'Close'));
        if (x.status === 'proses') items.push(link(URL_RP, 'fa-external-link', 'Buka Request Payment'));
        if (CAN_ADD && x.bisa_bukti) items.push(item('input', x.id, 'fa-file-text-o', x.draft ? 'Lanjutkan Draft' : 'Input Bukti Potong'));
        return gear(items);
    }
    function closeGear(refocus) {
        var open = $('.bp-gear.open');
        if (!open.length) return;
        open.removeClass('open').find('.bp-gear-btn').attr('aria-expanded', 'false');
        if (refocus) open.find('.bp-gear-btn').focus();
    }
    var BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    // Format mockup tabel: 13-Nov-2026.
    function dMy(d) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m && BULAN[m[2] - 1] ? m[3] + '-' + BULAN[m[2] - 1] + '-' + m[1] : '-'; }
    function invoiceCell(x) {
        return esc(x.no_invoice) + (x.riwayat || '') + '<br><small>' + dMy(x.tgl_invoice) + '</small>'
            + (x.jenis === 'final' ? ' <span class="label label-info">' + jenis(x) + '</span>' : '');
    }

    var COLS = {
        pph: [['No. Invoice', invoiceCell], ['Customer', function (x) { return esc(x.customer); }], ['Company', function (x) { return esc(x.company); }],
            ['Penerimaan', function (x) { return esc(x.penerimaan) + '<br><small>' + dMy(x.tanggal) + '</small>'; }], ['Nominal PPh', function (x) { return money(x.nilai); }],
            ['Status', statusCell], ['Bukti Potong', function (x) { return x.bupot ? esc(x.bupot.nomor) : '-'; }], ['Aksi', aksi]],
        diterima: [['No. Bukti Potong', function (x) { return esc(x.bupot.nomor) + '<br><small>' + esc(x.bupot.no_record) + '</small>'; }], ['Tanggal', function (x) { return dmy(x.bupot.tanggal); }],
            ['Pemotong', function (x) { return esc(x.customer); }], ['NPWP / NITKU', function (x) { return esc(x.bupot.npwp || '-'); }], ['No. Invoice', function (x) { return esc(x.no_invoice) + (x.riwayat || ''); }],
            ['Company', function (x) { return esc(x.company); }], ['Jenis', jenis], ['Nilai PPh', function (x) { return money(x.bupot.nilai); }], ['Aksi', aksi]],
        history: [['No. Invoice', function (x) { return esc(x.no_invoice); }], ['Customer', function (x) { return esc(x.customer); }], ['Company', function (x) { return esc(x.company); }],
            ['Project', function (x) { return esc(x.project); }], ['Keterangan', function (x) { return esc(x.keterangan); }], ['Nilai PPh', function (x) { return money(x.nilai_pph); }],
            ['Nilai Setor', function (x) { return money(x.nilai_setor); }], ['Tanggal Setor', function (x) { return dmy(x.tanggal); }],
            ['Bukti Setor', function (x) { return x.file ? '<a class="btn btn-xs btn-info" target="_blank" href="' + FILE_LAMA + encodeURIComponent(String(x.id).replace(/\//g, '~')) + '">Lihat</a>' : '-'; }]]
    };

    function draw() {
        var cols = COLS[tab] || COLS.pph, list = filtered(tab), pages = Math.max(1, Math.ceil(list.length / PER));
        page = Math.min(page, pages);
        var from = (page - 1) * PER;
        $('#bp-status').toggle(tab === 'dipotong' || tab === 'tidak');
        $('#bp-note').text('Filter Bulan dan Tahun berdasarkan ' + (tab === 'diterima' ? 'Tanggal Bukti Potong' : tab === 'history' ? 'Tanggal Setor' : 'Tanggal Penerimaan') + '.');
        $('#bp-head').html('<tr><th>No.</th>' + cols.map(function (c) { return '<th>' + c[0] + '</th>'; }).join('') + '</tr>');
        $('#bp-body').html(list.length ? list.slice(from, from + PER).map(function (x, i) {
            return '<tr><td>' + (from + i + 1) + '</td>' + cols.map(function (c) { return '<td>' + c[1](x) + '</td>'; }).join('') + '</tr>';
        }).join('') : '<tr><td colspan="' + (cols.length + 1) + '" class="text-center">Tidak ada data.</td></tr>');
        $('#bp-foot').html(tab === 'diterima' ? '<tr><th colspan="8" class="text-right">Total</th><th>' + money(list.reduce(function (s, x) { return s + x.bupot.nilai; }, 0)) + '</th><th></th></tr>' : '');
        $('#bp-page').text(list.length + ' data, halaman ' + page + ' dari ' + pages);
        $('#bp-prev').prop('disabled', page <= 1);
        $('#bp-next').prop('disabled', page >= pages);
        cards();
    }

    function find(id) { return ROWS.filter(function (x) { return String(x.id) === String(id); })[0]; }
    function info(x) { return '<b>' + esc(x.no_invoice) + '</b> · ' + esc(x.customer) + '<br>Penerimaan ' + esc(x.penerimaan) + ' (' + dmy(x.tanggal) + ') · ' + jenis(x) + ' ' + money(x.nilai); }
    // Satu baris label-nilai; nilai sudah berupa HTML aman (di-escape oleh pemanggil).
    function dRow(label, html) { return '<dt>' + label + '</dt><dd>' + html + '</dd>'; }
    function dSec(title, rows, cls, extra) { return '<section class="bp-dsec' + (cls ? ' ' + cls : '') + '"><h5>' + title + '</h5><dl class="bp-dl">' + rows + '</dl>' + (extra || '') + '</section>'; }
    function detail(x) {
        var h = '<div class="bp-dhead"><div><div class="bp-dhead-id">' + esc(x.no_invoice) + '</div><div class="bp-dhead-sub">' + esc(x.customer) + '</div></div>'
            + '<div class="bp-dnilai"><small>' + jenis(x) + '</small><strong>' + money(x.nilai) + '</strong></div></div>';
        h += dSec('Penerimaan Piutang',
            dRow('No. Penerimaan', esc(x.penerimaan)) + dRow('Tanggal', dmy(x.tanggal)) + dRow('Company', esc(x.company))
            + dRow('Pilihan PPh', x.dipotong ? '<span class="label label-primary">Dipotong PPh</span>' : '<span class="label label-default">Tidak Dipotong PPh</span>'),
            '', '<p class="bp-dnote">Jurnal PPh mengikuti Penerimaan Piutang; menu ini tidak membuat jurnal.</p>');
        if (x.bupot) h += dSec('Bukti Potong <small>' + esc(x.bupot.no_record) + '</small>',
            dRow('Nomor', esc(x.bupot.nomor)) + dRow('Tanggal', dmy(x.bupot.tanggal)) + dRow('NPWP / NITKU', esc(x.bupot.npwp || '-'))
            + dRow('Nilai', '<b>' + money(x.bupot.nilai) + '</b>') + dRow('Berkas', berkasBupot(x)));
        if (x.refund) h += dSec('Pengembalian ke Client <small>' + esc(x.refund.no) + '</small>',
            dRow('Tanggal request', dmy(x.refund.tanggal)) + dRow('Rekening', esc(x.refund.bank) + ' ' + esc(x.refund.no_rekening) + '<br><span class="text-muted">a/n ' + esc(x.refund.nama_rekening) + '</span>')
            + dRow('Tahap', esc(x.refund.tahap)) + (x.refund.no_payment ? dRow('Payment', esc(x.refund.no_payment) + ' (' + dmy(x.refund.tanggal_bayar) + ')') : '')
            + dRow('Surat permintaan', '<div class="bp-dfiles"><a class="btn btn-default btn-xs" target="_blank" href="' + FILE_SURAT + encodeURIComponent(x.id) + '"><i class="fa fa-file-o" aria-hidden="true"></i> Lihat surat</a></div>'));
        if (x.close) h += dSec('Closed', dRow('Tanggal', dmy(x.close.tanggal)) + dRow('Oleh', esc(x.close.user)) + dRow('Alasan', esc(x.close.alasan)), 'bp-dclosed');
        return h;
    }

    function berkasBupot(x) {
        var files = x.bupot.files || [x.bupot.file];
        return '<div class="bp-dfiles">' + files.map(function (name, i) {
            return '<a class="btn btn-default btn-xs" target="_blank" href="' + FILE_BUPOT + encodeURIComponent(x.id) + (i ? '/' + i : '') + '"><i class="fa fa-file-o" aria-hidden="true"></i> File' + (files.length > 1 ? ' ' + (i + 1) : '') + '</a>';
        }).join('') + '</div>';
    }

    // Modal Input Bukti Potong: ringkasan invoice dan pemeriksaan isian. Server tetap memeriksa ulang.
    var BP = null;
    // File yang dipilih, diseret, atau di-paste dikumpulkan di sini; input file hanya pintu masuk.
    var PICKED = [], KEPT = [], PASTE_NO = 0, MAX_FILE = 10, MAX_SIZE = 10 * 1048576, MAX_TOTAL = 40 * 1048576;
    function ukuran(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
    function renderFiles() {
        $('#bp-files').html(PICKED.map(function (f, i) {
            return '<li><span><i class="fa fa-file-o" aria-hidden="true"></i> ' + esc(f.name) + ' <small class="text-muted">' + ukuran(f.size) + '</small></span>'
                + '<button type="button" class="btn btn-danger btn-xs" data-i="' + i + '" aria-label="Hapus ' + esc(f.name) + '">&times;</button></li>';
        }).join(''));
    }
    // File draft yang sudah tersimpan di server; hanya yang masih ada di KEPT dikirim sebagai keep_files[].
    function renderDraftFiles() {
        $('#bp-files-draft').html(KEPT.map(function (f, i) {
            return '<li><span><i class="fa fa-file-o" aria-hidden="true"></i> <a target="_blank" href="' + FILE_DRAFT + encodeURIComponent(BP.id) + '/' + f.urut + '">' + esc(f.name) + '</a> <small class="text-muted">draft</small></span>'
                + '<button type="button" class="btn btn-danger btn-xs" data-k="' + i + '" aria-label="Hapus ' + esc(f.name) + '">&times;</button></li>';
        }).join(''));
    }
    function addFiles(list) {
        Array.prototype.forEach.call(list || [], function (f) {
            if (!PICKED.some(function (p) { return p.name === f.name && p.size === f.size; })) PICKED.push(f);
        });
        renderFiles();
        banner();
    }
    function cekFile() {
        if (!PICKED.length && !KEPT.length) return 'Upload file bukti potong.';
        if (PICKED.length + KEPT.length > MAX_FILE) return 'Maksimal ' + MAX_FILE + ' file bukti potong.';
        var total = 0, i;
        for (i = 0; i < PICKED.length; i++) {
            if (!/\.(pdf|jpe?g|png)$/i.test(PICKED[i].name)) return 'File "' + PICKED[i].name + '" harus PDF/JPG/PNG.';
            if (PICKED[i].size > MAX_SIZE) return 'File "' + PICKED[i].name + '" melebihi 10 MB.';
            total += PICKED[i].size;
        }
        return total > MAX_TOTAL ? 'Total ukuran file melebihi 40 MB.' : '';
    }
    // Screenshot dari clipboard selalu bernama "image.png": diberi nomor supaya tidak dianggap file yang sama.
    function namaPaste(f) {
        if (f.name && !/^image\.\w+$/i.test(f.name)) return f;
        var ext = f.type === 'image/jpeg' ? 'jpg' : f.type === 'application/pdf' ? 'pdf' : 'png';
        return new File([f], 'paste-' + (++PASTE_NO) + '.' + ext, {type: f.type});
    }
    function seretFile(e) {
        var dt = e.originalEvent.dataTransfer;
        return dt && Array.prototype.indexOf.call(dt.types || [], 'Files') !== -1;
    }
    $('#bp-pick').on('click', function () { $('#bp-file')[0].click(); });
    $('#bp-file').on('change', function () { addFiles(this.files); this.value = ''; });
    $('#bp-files-draft').on('click', '[data-k]', function () { KEPT.splice($(this).data('k'), 1); renderDraftFiles(); banner(); });
    $('#bp-files').on('click', '[data-i]', function () { PICKED.splice($(this).data('i'), 1); renderFiles(); banner(); });
    // Seluruh modal menerima drop, supaya file yang meleset dari kotak tidak dibuka browser.
    $('#bp-modal-input').on('dragenter dragover', function (e) { if (!seretFile(e)) return; e.preventDefault(); $('#bp-drop').addClass('over'); });
    $('#bp-modal-input').on('dragleave', function (e) { if (!e.originalEvent.relatedTarget || !this.contains(e.originalEvent.relatedTarget)) $('#bp-drop').removeClass('over'); });
    $('#bp-modal-input').on('drop', function (e) { if (!seretFile(e)) return; e.preventDefault(); $('#bp-drop').removeClass('over'); addFiles(e.originalEvent.dataTransfer.files); });
    $('#bp-modal-input').on('paste', function (e) {
        var cd = e.originalEvent.clipboardData;
        if (!cd) return;
        var files = Array.prototype.filter.call(cd.items || [], function (it) { return it.kind === 'file'; }).map(function (it) { return it.getAsFile(); }).filter(Boolean);
        if (!files.length) files = Array.prototype.slice.call(cd.files || []);
        // Teks (mis. salinan sel Excel yang juga membawa gambar) tetap masuk ke kotak isian.
        if (!files.length || ($(e.target).is('input, textarea') && cd.getData('text/plain'))) return;
        e.preventDefault();
        addFiles(files.map(namaPaste));
    });
    function ringkas(x) {
        var pph = jenis(x);
        function row(k, v) { return '<tr><th>' + k + '</th><td>' + v + '</td></tr>'; }
        return row('No. Invoice', [x.no_invoice, dmy(x.tgl_invoice), x.ket_invoice].filter(function (v) { return v && v !== '-'; }).map(esc).join(' · '))
            + row('Customer', esc(x.customer) + ' (' + esc(x.grup || x.company) + ')')
            + row('Penerimaan', esc(x.penerimaan) + ' · ' + dmy(x.tanggal) + ' · ' + (x.dipotong ? 'Potong ' : 'Tidak Potong ') + pph)
            + row(pph, '<b>' + money(x.nilai) + '</b>');
    }
    function cekBukti() {
        var f = $('#bp-form-input'), nomor = $.trim(f.find('[name="no_bukti_potong"]').val());
        var raw = $.trim(f.find('[name="nilai"]').val()).replace(/,/g, ''), nilai = Math.round(Number(raw) * 100);
        var salahFile = cekFile();
        var sama = ROWS.filter(function (x) { return x.bupot && x.bupot.nomor === nomor; });
        if (!nomor) return {err: 'Isi nomor bukti potong.'};
        if (sama.some(function (x) { return x.id_customer !== BP.id_customer; })) return {err: 'Nomor bukti potong ini sudah dipakai untuk customer lain.'};
        if (!f.find('[name="tanggal"]').val()) return {err: 'Isi tanggal bukti potong.'};
        if (!raw || !isFinite(nilai) || !nilai) return {err: 'Isi nilai ' + jenis(BP) + ' untuk invoice ini sesuai bukti potong.'};
        if (nilai !== BP.nilai) return {beda: true, err: 'Nilai di bukti potong (' + money(nilai) + ') berbeda ' + money(Math.abs(nilai - BP.nilai)) + ' dari ' + jenis(BP) + ' di sistem (' + money(BP.nilai) + '). Konfirmasi ke customer dulu.'};
        if (salahFile) return {err: salahFile};
        return {err: '', info: sama.length ? ' Nomor ini juga dipakai untuk ' + sama.map(function (x) { return x.no_invoice; }).join(', ') + ' (satu bukti potong untuk beberapa invoice).' : ''};
    }
    function banner() {
        var c = cekBukti();
        $('#bp-banner').attr('class', 'alert ' + (c.err ? (c.beda ? 'alert-danger' : 'alert-warning') : 'alert-success'))
            .text(c.err || 'Siap diproses. Setelah disimpan, status menjadi Selesai dan tercatat di tab Bukti Potong Diterima.' + c.info);
        return !c.err;
    }

    function submit(form, url, data) {
        var button = form.find('[type="submit"], #bp-draft').prop('disabled', true);
        $.ajax({url: BASE + url, type: 'POST', dataType: 'json', data: data || new FormData(form[0]), processData: false, contentType: false})
            .done(function (r) { swal(r.msg); if (r.status === 1) setTimeout(function () { window.location.reload(); }, 900); else button.prop('disabled', false); })
            .fail(function () { swal('Gagal menyimpan. Muat ulang halaman dan periksa datanya sebelum mencoba lagi.'); button.prop('disabled', false); });
    }

    BULAN.forEach(function (n, i) { $('#bp-bulan').append($('<option>').val(('0' + (i + 1)).slice(-2)).text(n)); });
    var years = {};
    ROWS.concat(HISTORY).forEach(function (x) { if (x.tanggal) years[x.tanggal.slice(0, 4)] = 1; if (x.bupot) years[x.bupot.tanggal.slice(0, 4)] = 1; });
    Object.keys(years).sort().reverse().forEach(function (y) { $('#bp-tahun').append($('<option>').text(y)); });
    $('#bp-tabs a').each(function () {
        var t = $(this).data('tab');
        $(this).find('.badge').text(t === 'history' ? HISTORY.length : ROWS.filter(function (x) { return t === 'diterima' ? x.bupot : x.tab === t; }).length);
    });

    $('#bp-tabs a').on('click', function (e) {
        e.preventDefault();
        tab = $(this).data('tab'); page = 1;
        $(this).parent().addClass('active').siblings().removeClass('active');
        draw();
    });
    $('#bp-company, #bp-bulan, #bp-tahun, #bp-status').on('change', function () { page = 1; draw(); });
    $('#bp-cari').on('input', function () { page = 1; draw(); });
    // Filter hanya ada di browser: yang dikirim id baris hasil filter tiap tab; isinya dibaca ulang server dari database.
    $('#bp-export').on('click', function () {
        var form = $('#bp-form-export'), cari = $.trim($('#bp-cari').val());
        ['dipotong', 'tidak', 'diterima', 'history'].forEach(function (t) {
            form.find('[name="' + t + '"]').val(filtered(t).map(function (x) { return x.id; }).join(','));
        });
        form.find('[name="filter"]').val('Company: ' + (CompanyMulti.toList($('#bp-company').val()).join(', ') || 'Semua')
            + ' | Bulan: ' + $('#bp-bulan option:selected').text() + ' | Tahun: ' + $('#bp-tahun option:selected').text() + (cari ? ' | Cari: ' + cari : ''));
        form.find('[name="status"]').val($('#bp-status option:selected').text());
        form[0].submit();
    });
    $('#bp-prev').on('click', function () { page--; draw(); });
    $('#bp-next').on('click', function () { page++; draw(); });
    // Menu memakai position:fixed supaya tidak terpotong area scroll tabel; dibuka ke atas bila ruang bawah tidak cukup.
    $('#bp-body').on('click', '.bp-gear-btn', function (e) {
        e.stopPropagation();
        var box = $(this).parent(), wasOpen = box.hasClass('open');
        closeGear(false);
        if (wasOpen) return;
        box.addClass('open');
        $(this).attr('aria-expanded', 'true');
        var rect = this.getBoundingClientRect(), menu = box.find('.bp-gear-menu');
        var height = menu.outerHeight(), top = rect.bottom + 2;
        if (top + height > window.innerHeight) top = Math.max(4, rect.top - height - 2);
        menu.css({top: top, left: Math.max(4, rect.right - menu.outerWidth())});
    });
    $(document).on('click', function () { closeGear(false); });
    $(document).on('keydown', function (e) { if (e.key === 'Escape') closeGear(true); });
    $(window).on('scroll resize', function () { closeGear(false); });
    $('.table-responsive').on('scroll', function () { closeGear(false); });
    $('#bp-body').on('click', '[data-act]', function () {
        var x = find($(this).data('id')), act = $(this).data('act');
        if (!x) return;
        if (act === 'detail') { $('#bp-detail').html(detail(x)); $('#bp-modal-detail').modal('show'); return; }
        var modal = $('#bp-modal-' + act), form = modal.find('form');
        form[0].reset();
        form.find('[type="submit"], #bp-draft').prop('disabled', false);
        form.find('[name="id"]').val(x.id);
        form.find('.bp-info').html(info(x));
        form.find('[name="npwp"]').val(x.npwp);
        if (act === 'input') {
            BP = x;
            PICKED = []; PASTE_NO = 0; renderFiles();
            modal.find('.bp-pph').text(jenis(x));
            form.find('.bp-ringkas tbody').html(ringkas(x));
            form.find('[name="tanggal"]').val(<?= json_encode(date('Y-m-d')) ?>);
            KEPT = [];
            var dr = x.draft;
            if (dr) {
                form.find('[name="no_bukti_potong"]').val(dr.nomor);
                if (dr.tanggal) form.find('[name="tanggal"]').val(dr.tanggal);
                form.find('[name="npwp"]').val(dr.npwp);
                form.find('[name="nilai"]').val(dr.nilai);
                KEPT = dr.files.map(function (n, i) { return {name: n, urut: i}; });
            }
            $('#bp-draft-info').toggle(!!dr).text(dr ? 'Draft disimpan oleh ' + dr.oleh + ' pada ' + dr.diubah + '. Lengkapi lalu tekan Proses, atau simpan lagi sebagai draft.' : '');
            renderDraftFiles();
            banner();
        }
        if (act === 'refund') {
            RF = x;
            modal.find('.bp-pph').text(jenis(x));
            form.find('.bp-ringkas tbody').html(ringkas(x));
            form.find('[name="nama_rekening"]').val(x.customer);
            form.find('[name="keterangan"]').val(('Pengembalian PPh ' + x.no_invoice + ' - ' + x.customer).slice(0, 150));
            form.find('[name="tanggal"]').val(<?= json_encode(date('Y-m-d')) ?>);
            form.find('#rf-nominal').val(money(x.nilai));
            refundPreview();
        }
        modal.modal('show');
    });
    // Separator ribuan otomatis (100,000.50), sama dengan format tabel; koma dibuang lagi oleh cekBukti() dan server.
    function formatNominal(v) {
        v = String(v).replace(/[^\d.]/g, '');
        var i = v.indexOf('.'), bulat = i < 0 ? v : v.slice(0, i), sen = i < 0 ? null : v.slice(i + 1).replace(/\./g, '').slice(0, 2);
        bulat = bulat.replace(/^0+(?=\d)/, '').slice(0, 13);
        if (sen !== null && !bulat) bulat = '0';
        return bulat.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (sen === null ? '' : '.' + sen);
    }
    $('#bp-nilai').on('input', function () {
        var el = this, pos = el.selectionStart, nyata = el.value.slice(0, pos).replace(/[^\d.]/g, '').length;
        var baru = formatNominal(el.value);
        if (baru === el.value) return;
        el.value = baru;
        // Kursor tetap setelah digit yang sama, bukan loncat ke akhir.
        for (pos = 0; nyata > 0 && pos < baru.length; pos++) if (/[\d.]/.test(baru[pos])) nyata--;
        el.setSelectionRange(pos, pos);
    });
    $('#bp-form-input').on('input change', banner);
    function dataBukti(form) {
        var data = new FormData(form[0]);
        PICKED.forEach(function (f) { data.append('file[]', f, f.name); });
        KEPT.forEach(function (f) { data.append('keep_files[]', f.name); });
        return data;
    }
    $('#bp-form-input').on('submit', function (e) {
        e.preventDefault();
        if (!banner()) return;
        submit($(this), 'save_bukti', dataBukti($(this)));
    });
    // Draft tidak melewati cekBukti(): semua isian boleh kosong; ukuran/tipe file tetap diperiksa server.
    $('#bp-draft').on('click', function () {
        var f = $('#bp-form-input'), salah = PICKED.length ? cekFile() : '';
        if (salah) { swal(salah); return; }
        submit(f, 'save_draft', dataBukti(f));
    });
    // Modal Process to Request Payment: ringkasan, banner isian, dan preview jurnal ikut isian. Server tetap memeriksa ulang.
    var RF = null;
    function cekRefund() {
        var f = $('#bp-form-refund');
        if (!f.find('[name="tanggal"]').val()) return 'Isi tanggal request.';
        if (!$.trim(f.find('[name="bank"]').val())) return 'Isi bank tujuan client.';
        if (!/^\d+$/.test($.trim(f.find('[name="no_rekening"]').val()))) return 'No. rekening harus angka.';
        if (!$.trim(f.find('[name="nama_rekening"]').val())) return 'Isi nama rekening.';
        if (!f.find('[name="surat"]')[0].files.length) return 'Upload surat permintaan dari client.';
        if (!$.trim(f.find('[name="keterangan"]').val())) return 'Isi keterangan.';
        return '';
    }
    function refundPreview() {
        var f = $('#bp-form-refund'), err = cekRefund(), nm = jenis(RF), co = RF.grup || RF.company;
        var bank = $.trim(f.find('[name="bank"]').val()) || '-', rek = $.trim(f.find('[name="no_rekening"]').val());
        var an = $.trim(f.find('[name="nama_rekening"]').val()) || '-', nilai = money(RF.nilai);
        $('#rf-banner').attr('class', 'alert ' + (err ? 'alert-warning' : 'alert-success'))
            .text(err || 'Siap diproses. Dokumen pengembalian masuk Request Payment; status menjadi Proses Request Payment.');
        function line(coa, acc, desc, d, k) { return '<tr><td>(tanggal Payment)</td><td>' + coa + '</td><td>' + esc(co) + '</td><td>' + acc + '</td><td>' + desc + '</td><td class="bp-money">' + d + '</td><td class="bp-money">' + k + '</td></tr>'; }
        f.find('.bp-jurnal').html(
            line(esc(COA[RF.jenis].split(' ')[0]), esc(COA[RF.jenis].replace(/^\S+\s/, '')), 'Pengembalian ' + esc(nm) + ' tidak dipotong ' + esc(RF.no_invoice) + ' ke ' + esc(RF.customer), nilai, '0.00')
            + line('<i class="text-muted">(dipilih saat Payment)</i>', 'Bank pembayar', 'Transfer pengembalian ' + esc(nm) + ' ke ' + esc(RF.customer) + ' (' + esc(bank) + ' ' + esc(rek) + ' a.n. ' + esc(an) + ')', '0.00', nilai));
        f.find('.bp-jurnal-total').html('<tr><th colspan="5" class="bp-money">Total</th><th class="bp-money">' + nilai + '</th><th class="bp-money">' + nilai + '</th></tr>');
        return !err;
    }
    $('#bp-form-refund').on('input change', refundPreview);
    $('#bp-form-refund').on('submit', function (e) { e.preventDefault(); if (refundPreview()) submit($(this), 'process_refund'); });
    $('#bp-form-close').on('submit', function (e) { e.preventDefault(); submit($(this), 'close_pph'); });
    // Select2 dimuat tema admin; diinisialisasi setelah halaman siap.
    $(function () { CompanyMulti.init('#bp-company'); });
    draw();
}(jQuery));
</script>
<?php endif; ?>
