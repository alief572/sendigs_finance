<link rel="stylesheet" href="https://cdn.datatables.net/2.3.2/css/dataTables.dataTables.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/chosen/1.8.7/chosen.min.css" integrity="sha512-yVvxUQV0QESBt1SyZbNJMAwyKvFTLMyXSyBHDO4BG5t7k/Lw34tyqlSDlKIrIENIzCl+RVUNjmCPG+V/GMesRw==" crossorigin="anonymous" referrerpolicy="no-referrer" />

<style>
    .form-inline { display: flex; align-items: center; gap: 10px; }
    .form-inline .form-group { margin-right: 15px; margin-bottom: 10px; }
    .form-inline .form-group label { margin-right: 8px; font-weight: 600; color: #555; }
    .form-inline .form-control { border-radius: 4px; border: 1px solid #ddd; padding: 8px 12px; font-size: 14px; }
    .btn { border-radius: 6px; font-weight: 500; margin-right: 8px; }
    .form-control-sm { height: 34px; padding: 6px 12px; font-size: 14px; }
    .unl-cards { display: flex; flex-wrap: wrap; gap: 12px; margin: 0 0 15px; }
    .unl-card { border: 1px solid #e3e8ef; border-left: 4px solid #f39c12; border-radius: 6px; padding: 10px 14px; min-width: 200px; background: #fff; }
    .unl-card .unl-card-title { font-size: 12px; color: #666; }
    .unl-card .unl-card-value { font-size: 18px; font-weight: 600; font-variant-numeric: tabular-nums; }
    .un-sec { margin-bottom: 14px; }
    .un-h { font-weight: 700; font-size: 13.5px; margin: 0 0 6px; color: #333; }
    .un-h small { font-weight: 400; color: #777; }
    #dialog-proses .modal-body { font-size: 12.5px; }
    #dialog-proses .un-trx { margin-bottom: 6px; }
    #dialog-proses .un-trx thead th { background: #3c8dbc; color: #fff; text-align: center; vertical-align: middle; }
    #dialog-proses .un-trx .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    #dialog-proses .un-data { margin: 0; }
    #dialog-proses .un-data td:first-child { width: 32%; }
    #dialog-proses .un-jv thead th, #dialog-proses .un-jv tfoot th { background: #1a78b1; color: #fff; font-weight: 600; }
    #dialog-proses .un-jv thead th { text-align: center; }
    #dialog-proses .un-jv td { vertical-align: top; }
    #dialog-proses .un-jv td:nth-child(5) { min-width: 200px; }
    #dialog-proses .un-jv td:nth-child(1), #dialog-proses .un-jv td:nth-child(3) { white-space: nowrap; }
    #dialog-proses .un-jv .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .unl-journal th, .unl-journal td { font-size: 12px; }
    .unl-journal td.num, .unl-detail td.num { text-align: right; font-variant-numeric: tabular-nums; }
    .unl-tab-actions { margin-top: 15px; }
    .unl-note { background: #f4f8fb; border: 1px solid #d6e4ef; border-radius: 3px; padding: 8px 12px; font-size: 12.5px; color: #31708f; margin-bottom: 10px; }
    .dir-in, .dir-out { font-size: 11px; font-weight: 600; }
    .dir-in { color: #00a65a; }
    .dir-out { color: #dd4b39; }
    @media (max-width: 768px) { .form-inline .form-group { display: block; margin-bottom: 15px; } }
</style>

<div class="box">
    <div class="box-header">
        <div class="col-md-2">
            <div class="form-inline">
                <div class="form-group">
                    <label for="startDate2">Start:</label>
                    <input type="date" class="form-control form-control-sm" id="startDate2" name="startDate2" style="width: auto !important;">
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="form-inline">
                <div class="form-group">
                    <label for="endDate2">End:</label>
                    <input type="date" class="form-control form-control-sm" id="endDate2" name="endDate2" style="width: auto !important;">
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <select class="form-control form-control-sm search_bank">
                <option value="">- Bank -</option>
                <?php foreach ($data_bank as $bank) : ?>
                    <option value="<?= html_escape($bank['id']) ?>"><?= html_escape($bank['nama_bank'] . ' - ' . $bank['rekening'] . ' - ' . $bank['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <button type="button" class="btn btn-sm btn-primary search_data"><i class="fa fa-search"></i> Search</button>
            <button type="button" class="btn btn-sm btn-danger clear_data"><i class="fa fa-refresh"></i> Reset</button>
        </div>
    </div>
    <div class="box-body">
        <div class="unl-note" id="unl_note" aria-live="polite"></div>
        <ul class="nav nav-tabs" role="tablist">
            <li class="active"><a href="#tab-belum" data-toggle="tab" data-tab="belum">Belum Diproses <span class="badge"><?= (int)$tab_counts['belum'] ?></span></a></li>
            <li><a href="#tab-sudah" data-toggle="tab" data-tab="sudah">Sudah Diproses <span class="badge"><?= (int)$tab_counts['sudah'] ?></span></a></li>
            <li><a href="#tab-daftar" data-toggle="tab" data-tab="daftar">Daftar UNL <span class="badge"><?= (int)$tab_counts['daftar'] ?></span></a></li>
        </ul>

        <div class="tab-content" style="padding-top:15px">
            <div class="tab-pane active" id="tab-belum">
                <table class="table table-bordered" id="table_belum" style="width:100%">
                    <thead>
                        <tr>
                            <th class="text-center">No.</th>
                            <th class="text-center">Tanggal Transaksi Bank</th>
                            <th class="text-center">Bank</th>
                            <th class="text-center">Keterangan</th>
                            <th class="text-center">Total Debit</th>
                            <th class="text-center">Total Credit</th>
                            <th class="text-center">Nominal Alokasi</th>
                            <th class="text-center">Saldo Akhir</th>
                            <th class="text-center">Status Alokasi</th>
                            <th class="text-center">Proses</th>
                            <th class="text-center"><input type="checkbox" class="check_all" data-table="belum" aria-label="Pilih semua"></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot>
                        <tr><th colspan="6" class="text-right">Total</th><th class="text-right unl-total"></th><th colspan="4"></th></tr>
                    </tfoot>
                </table>
                <?php if ($can_delete) : ?>
                <div class="unl-tab-actions">
                    <button type="button" class="btn btn-danger" id="btn_rollback_batch"><i class="fa fa-undo"></i> Rollback Data Terpilih</button>
                </div>
                <?php endif; ?>
            </div>

            <div class="tab-pane" id="tab-sudah">
                <table class="table table-bordered" id="table_sudah" style="width:100%">
                    <thead>
                        <tr>
                            <th class="text-center">No.</th>
                            <th class="text-center">Tanggal Transaksi Bank</th>
                            <th class="text-center">Bank</th>
                            <th class="text-center">Keterangan</th>
                            <th class="text-center">Total Debit</th>
                            <th class="text-center">Total Credit</th>
                            <th class="text-center">Nominal Alokasi</th>
                            <th class="text-center">Saldo Akhir</th>
                            <th class="text-center">Status Alokasi</th>
                            <th class="text-center">Proses</th>
                            <th class="text-center"><input type="checkbox" class="check_all" data-table="sudah" aria-label="Pilih semua"></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot>
                        <tr><th colspan="6" class="text-right">Total</th><th class="text-right unl-total"></th><th colspan="4"></th></tr>
                    </tfoot>
                </table>
                <?php if ($can_manage) : ?>
                <div class="unl-tab-actions">
                    <button type="button" class="btn btn-success btn_pindah" data-tujuan="invoice"><i class="fa fa-share"></i> Pindahkan ke Penerimaan Piutang Invoice</button>
                    <button type="button" class="btn btn-info btn_pindah" data-tujuan="deposit"><i class="fa fa-share"></i> Pindahkan ke Penerimaan Piutang Kwitansi Deposit</button>
                </div>
                <?php endif; ?>
            </div>

            <div class="tab-pane" id="tab-daftar">
                <div class="unl-cards">
                    <?php if (!$belum_diterima) : ?>
                        <div class="unl-card"><div class="unl-card-title">Belum diterima</div><div class="unl-card-value">0.00</div></div>
                    <?php endif; ?>
                    <?php foreach ($belum_diterima as $card) : ?>
                        <div class="unl-card">
                            <div class="unl-card-title">Belum diterima · <?= html_escape($card['nm_company']) ?> (<?= (int)$card['jumlah'] ?> UNL)</div>
                            <div class="unl-card-value"><?= number_format($card['total'], 2) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="text-muted">Cari dengan nomor UNL, bank, nominal, no penerimaan, atau no invoice. Total "Belum diterima" seharusnya sama dengan saldo akun Penerimaan Belum Teridentifikasi.</p>
                <table class="table table-bordered" id="table_daftar" style="width:100%">
                    <thead>
                        <tr>
                            <th class="text-center">No.</th>
                            <th class="text-center">No. UNL</th>
                            <th class="text-center">Tgl Jurnal</th>
                            <th class="text-center">Company</th>
                            <th class="text-center">Bank</th>
                            <th class="text-center">Keterangan</th>
                            <th class="text-center">Nominal</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Dipakai di</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="dialog-proses" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span><span class="sr-only">Close</span></button>
                <h4 class="modal-title"><span class="fa fa-book"></span>&nbsp;Proses Unlocated Penerimaan</h4>
            </div>
            <div class="modal-body">
                <input type="hidden" id="proses_id">
                <div class="un-sec">
                    <div class="un-h"><i class="fa fa-university"></i> Detail Transaksi Bank <small>(dari upload rekening koran)</small></div>
                    <div class="table-responsive">
                        <table class="table table-bordered un-trx">
                            <thead>
                                <tr><th>Tanggal Transaksi</th><th>Bank</th><th>Keterangan Rekening Koran</th><th>Total Debit</th><th>Total Credit</th><th>Saldo Akhir</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td id="p_tanggal" style="white-space:nowrap"></td>
                                    <td><span id="p_bank"></span><div class="text-muted" id="p_bank_coa" style="font-size:11px"></div></td>
                                    <td id="p_keterangan_bank"></td>
                                    <td class="num" id="p_debit"></td>
                                    <td class="num" id="p_kredit"></td>
                                    <td class="num" id="p_saldo"></td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr><th colspan="5" class="text-right">Nominal dialokasikan ke Unlocated Penerimaan</th><th class="num" id="p_nominal"></th></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="text-muted" id="p_splits" style="display:none"></div>
                </div>

                <div class="un-sec">
                    <div class="un-h"><i class="fa fa-pencil"></i> Data Unlocated</div>
                    <table class="table table-bordered un-data">
                        <tbody>
                            <tr><td>No Unlocated</td><td><input type="text" class="form-control input-sm" value="Automatic (UNL-…)" readonly></td></tr>
                            <tr><td>Tanggal Jurnal</td><td><input type="text" class="form-control input-sm" id="p_tgl_jurnal" readonly></td></tr>
                            <tr><td>Keterangan</td><td><input type="text" class="form-control input-sm" id="p_note" maxlength="255" aria-label="Keterangan"></td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="un-h" style="display:inline-block"><i class="fa fa-book"></i> Jurnal</div>
                <span style="font-size:12px">(saat disimpan masuk <b>Jurnal All · tab Penerimaan</b>, Kategori Transaksi Unlocated Penerimaan, belum posting; + Post → Posting)</span>
                <div class="alert alert-danger" id="p_error" style="display:none"></div>
                <div class="alert alert-warning" id="p_warning" style="display:none"></div>
                <div class="table-responsive">
                    <table class="table table-bordered un-jv">
                        <thead>
                            <tr><th>Tanggal</th><th>Tipe</th><th>No. COA</th><th>Nama COA</th><th>Keterangan</th><th>No. Reff</th><th>Debit</th><th>Kredit</th></tr>
                        </thead>
                        <tbody id="p_lines"></tbody>
                        <tfoot>
                            <tr><th colspan="6">GRAND TOTAL</th><th class="num" id="p_total_debit"></th><th class="num" id="p_total_kredit"></th></tr>
                        </tfoot>
                    </table>
                </div>
                <p id="p_balance" style="margin:-8px 0 8px"></p>
                <p class="text-muted" style="margin:0">Nomor Unlocated menjadi referensi saat dipindahkan ke Penerimaan Piutang.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-success" id="btn_proses_save"><i class="fa fa-save"></i> Simpan</button>
                <button type="button" class="btn btn-danger" data-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="dialog-kwitansi" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span><span class="sr-only">Close</span></button>
                <h4 class="modal-title">Pindahkan ke Penerimaan Piutang Kwitansi Deposit</h4>
            </div>
            <div class="modal-body">
                <label for="k_no_kwitansi">Kwitansi deposit (opsional, hanya untuk 1 data)</label>
                <select class="form-control" id="k_no_kwitansi"><option value="">- Tanpa kwitansi -</option></select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-success" id="btn_kwitansi_ok">Lanjut</button>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="dialog-jurnal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span><span class="sr-only">Close</span></button>
                <h4 class="modal-title" id="j_title">Jurnal</h4>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-bordered unl-journal">
                        <thead>
                            <tr><th>Tanggal</th><th>No. Jurnal</th><th>No. COA</th><th>Nama COA</th><th>Keterangan</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr>
                        </thead>
                        <tbody id="j_lines"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/chosen/1.8.7/chosen.jquery.min.js" integrity="sha512-rMGGF4wg1R73ehtnxXBt5mbUfN9JUJwbk21KMlnLZDJh7BkPmeovBuddZCENJddHYYMkCh9hPFnPmS9sspki8g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    var checkedIds = { belum: [], sudah: [] };
    var filters = { startDate: null, endDate: null, bank: null };
    var tables = {};

    function esc(value) {
        return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
    }

    function money(value) {
        var n = Number(value) || 0;
        return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function tanggal(value) {
        if (!value || value === '0000-00-00') return 'PEND';
        var d = new Date(value + 'T00:00:00');
        return isNaN(d) ? value : d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    // Format tanggal mockup: 10-November-2026 (detail bank) dan 10-Nov-2026 (baris jurnal).
    var BULAN = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    function tanggalStrip(value, pendek) {
        var p = /^(\d{4})-(\d{2})-(\d{2})/.exec(value || '');
        if (!p || p[1] === '0000') return 'PEND';
        var bulan = BULAN[Number(p[2]) - 1];
        return p[3] + '-' + (pendek ? bulan.slice(0, 3) : bulan) + '-' + p[1];
    }

    // Teks kotak penjelasan mengikuti mockup, berganti sesuai tab.
    var CATATAN = {
        belum: 'Uang masuk yang belum diketahui asalnya. Klik Proses untuk menjurnal: Debit Bank / Kredit Penerimaan Belum Teridentifikasi, dan terbentuk nomor Unlocated baru (referensi). Setelah diproses, baris pindah ke tab Sudah Diproses.',
        sudah: 'Unlocated yang sudah dijurnal. Kalau belakangan diketahui uangnya pembayaran invoice, centang lalu klik Pindahkan ke Penerimaan Piutang Invoice; kalau pembayaran kwitansi deposit, klik Pindahkan ke Penerimaan Piutang Kwitansi Deposit. Jurnal penerimaannya nanti Debit Penerimaan Belum Teridentifikasi (bukan Bank), dengan nomor Unlocated sebagai referensi.',
        daftar: 'Daftar UNL: record semua nomor Unlocated, dari dibuat (jurnal Debit Bank / Kredit Penerimaan Belum Teridentifikasi) sampai diterima di Penerimaan Piutang (jurnal Debit Penerimaan Belum Teridentifikasi / Kredit Piutang). Tidak hilang walau sudah dipindahkan.'
    };

    function columns(tab) {
        if (tab === 'daftar') {
            return ['no', 'no_unlocated', 'tanggal', 'company', 'bank', 'keterangan', 'nominal', 'status', 'dipakai'].map(function(key) {
                return { data: key, orderable: false, className: key === 'nominal' ? 'text-right' : '' };
            });
        }
        return ['no', 'tanggal_transaksi', 'bank', 'keterangan', 'debit', 'kredit', 'nominal_alokasi', 'saldo', 'status_alokasi', 'proses', 'action'].map(function(key) {
            var angka = ['debit', 'kredit', 'nominal_alokasi', 'saldo'].indexOf(key) !== -1;
            var tengah = ['status_alokasi', 'proses', 'action'].indexOf(key) !== -1;
            return { data: key, orderable: false, className: angka ? 'text-right' : (tengah ? 'text-center' : '') };
        });
    }

    function loadTable(tab) {
        var selector = '#table_' + tab;
        if (tables[tab]) {
            tables[tab].ajax.reload(null, false);
            return;
        }
        tables[tab] = new DataTable(selector, {
            serverSide: true,
            processing: true,
            paging: true,
            ordering: false,
            ajax: {
                type: 'post',
                url: siteurl + active_controller + (tab === 'daftar' ? 'get_daftar_unl' : 'get_unlocated_penerimaan'),
                dataType: 'json',
                data: function(d) {
                    d.tab = tab;
                    d.startDate = filters.startDate;
                    d.endDate = filters.endDate;
                    d.bank = filters.bank;
                }
            },
            columns: columns(tab),
            drawCallback: function() {
                if (tab === 'daftar') return;
                var json = this.api().ajax.json();
                if (json && json.totals) {
                    $(this.api().table().footer()).find('.unl-total').html('<span class="dir-in">masuk</span> ' + esc(json.totals.masuk) + '<br><span class="dir-out">keluar</span> ' + esc(json.totals.keluar));
                }
                var ids = checkedIds[tab];
                $(selector + ' .check_item').each(function() {
                    $(this).prop('checked', ids.indexOf(String($(this).data('id'))) !== -1);
                });
                var boxes = $(selector + ' .check_item');
                $('.check_all[data-table="' + tab + '"]').prop('checked', boxes.length > 0 && boxes.filter(':checked').length === boxes.length);
            }
        });
    }

    function reloadAll() {
        Object.keys(tables).forEach(function(tab) { tables[tab].ajax.reload(null, false); });
    }

    function searchDaftar(term) {
        $('a[data-tab="daftar"]').tab('show');
        loadTable('daftar');
        tables.daftar.search(term).draw();
    }

    $(document).ready(function() {
        $('.search_bank').chosen({ width: '100%' });
        $('#unl_note').text(CATATAN.belum);
        loadTable('belum');
        // Nomor UNL dari menu Alokasi (link di Status Alokasi) langsung menyaring Daftar UNL.
        var match = window.location.search.match(/[?&]unl=([A-Z0-9-]+)/);
        if (match) searchDaftar(match[1]);
    });

    $(document).on('shown.bs.tab', 'a[data-toggle="tab"]', function() {
        $('#unl_note').text(CATATAN[$(this).data('tab')]);
        loadTable($(this).data('tab'));
    });

    $(document).on('click', '.search_data', function() {
        filters = { startDate: $('#startDate2').val(), endDate: $('#endDate2').val(), bank: $('.search_bank').val() };
        reloadAll();
    });

    $(document).on('click', '.clear_data', function() {
        $('#startDate2').val('');
        $('#endDate2').val('');
        $('.search_bank').val('').trigger('chosen:updated');
        filters = { startDate: null, endDate: null, bank: null };
        reloadAll();
    });

    $(document).on('change', '.check_item', function() {
        var tab = $(this).closest('table').attr('id').replace('table_', '');
        var id = String($(this).data('id'));
        var list = checkedIds[tab];
        var index = list.indexOf(id);
        if ($(this).prop('checked') && index === -1) list.push(id);
        if (!$(this).prop('checked') && index !== -1) list.splice(index, 1);
    });

    $(document).on('change', '.check_all', function() {
        var tab = $(this).data('table');
        var checked = $(this).prop('checked');
        $('#table_' + tab + ' .check_item').prop('checked', checked).trigger('change');
    });

    $(document).on('click', '#btn_rollback_batch', function(e) {
        e.preventDefault();
        var ids = checkedIds.belum;
        if (ids.length === 0) {
            swal({ title: 'Warning', text: 'Silakan pilih minimal satu data untuk di-rollback!', type: 'warning' });
            return;
        }
        swal({
            title: 'Are you sure?',
            text: 'Anda akan me-rollback ' + ids.length + ' data Unlocated ke menu Alokasi. Alokasi lain pada transaksi yang sama tetap.',
            type: 'warning',
            showCancelButton: true,
            confirmButtonClass: 'btn-danger',
            confirmButtonText: 'Ya, rollback',
            cancelButtonText: 'Batal',
            closeOnConfirm: false
        }, function(isConfirm) {
            if (!isConfirm) return;
            $.ajax({
                type: 'POST',
                url: siteurl + active_controller + 'rollback',
                dataType: 'json',
                data: { ids: ids },
                success: function(result) {
                    swal({ title: result.status == '1' ? 'Success' : 'Error', text: result.pesan, type: result.status == '1' ? 'success' : 'error' }, function() {
                        if (result.status == '1') window.location.reload(true);
                    });
                },
                error: function() {
                    swal({ title: 'Error', text: 'Failed to process request!', type: 'error' });
                }
            });
        });
    });

    function renderProses(result) {
        $('#proses_id').val(result.id);
        $('#p_tanggal').text(tanggalStrip(result.tanggal));
        $('#p_tgl_jurnal').val(tanggalStrip(result.tanggal) + ' (tanggal transaksi bank)');
        $('#p_bank').text(result.bank);
        $('#p_bank_coa').text([result.coa_bank || '-', result.coa_bank_nama, 'buku ' + result.company].filter(Boolean).join(' · '));
        $('#p_keterangan_bank').text(result.keterangan_bank);
        $('#p_debit').text(money(result.debit));
        $('#p_kredit').text(money(result.kredit));
        $('#p_saldo').text(money(result.saldo));
        $('#p_nominal').text(money(result.nominal));

        var parts = result.splits.map(function(split) {
            var text = esc(split.jenis) + ' ' + money(split.nominal);
            return split.current ? '<b>' + text + ' (diproses di sini)</b>' : text;
        });
        $('#p_splits').html('Transaksi ini dipecah: ' + parts.join(' + ') + '.').toggle(result.splits.length > 1);

        var lines = '', debit = 0, kredit = 0;
        result.lines.forEach(function(line) {
            debit += line.debit;
            kredit += line.kredit;
            lines += '<tr><td>' + esc(tanggalStrip(line.tanggal, true)) + '</td><td>Unlocated Penerimaan</td><td>' + esc(line.coa) + '</td><td>' + esc(line.nama) + '</td><td>' + esc(line.keterangan)
                + '</td><td>UNL-… (otomatis)</td><td class="num">' + money(line.debit) + '</td><td class="num">' + money(line.kredit) + '</td></tr>';
        });
        $('#p_lines').html(lines);
        $('#p_total_debit').text(money(debit));
        $('#p_total_kredit').text(money(kredit));
        var seimbang = Math.round(debit * 100) === Math.round(kredit * 100);
        $('#p_balance').text(result.lines.length ? (seimbang ? 'Debit dan kredit seimbang.' : 'Debit dan kredit tidak seimbang.') : '')
            .attr('class', seimbang ? 'text-success' : 'text-danger');
        $('#p_error').text(result.error || '').toggle(!!result.error);
        $('#p_warning').text(result.warning || '').toggle(!!result.warning);
        $('#btn_proses_save').prop('disabled', !!result.error);
    }

    function loadProses(id, note) {
        return $.ajax({
            type: 'POST',
            url: siteurl + active_controller + 'proses_get',
            dataType: 'json',
            data: { id: id, keterangan: note || '' }
        });
    }

    $(document).on('click', '.btn_proses', function() {
        var id = $(this).data('id');
        $('#p_note').val('');
        loadProses(id).done(function(result) {
            if (result.status != '1') {
                swal({ title: 'Warning', text: result.msg, type: 'warning' });
                return;
            }
            renderProses(result);
            $('#p_note').val(String(result.keterangan_bank || '').slice(0, 255));
            $('#dialog-proses').modal('show');
        }).fail(function() {
            swal({ title: 'Error', text: 'Data Unlocated tidak dapat dimuat.', type: 'error' });
        });
    });

    var noteTimer = null;
    $(document).on('input', '#p_note', function() {
        clearTimeout(noteTimer);
        var id = $('#proses_id').val(), note = $(this).val();
        noteTimer = setTimeout(function() {
            loadProses(id, note).done(function(result) { if (result.status == '1') renderProses(result); });
        }, 400);
    });

    $(document).on('click', '#btn_proses_save', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');
        $.ajax({
            type: 'POST',
            url: siteurl + active_controller + 'proses_save',
            dataType: 'json',
            data: { id: $('#proses_id').val(), keterangan: $('#p_note').val() },
            success: function(result) {
                $btn.prop('disabled', false).html('<i class="fa fa-save"></i> Simpan');
                if (result.status == '1') {
                    $('#dialog-proses').modal('hide');
                    swal({ title: 'Success', text: result.msg, type: 'success' }, function() { window.location.reload(true); });
                } else {
                    swal({ title: 'Warning', text: result.msg, type: 'warning' });
                }
            },
            error: function() {
                $btn.prop('disabled', false).html('<i class="fa fa-save"></i> Simpan');
                swal({ title: 'Error', text: 'Status penyimpanan tidak dapat dipastikan. Muat ulang halaman sebelum mencoba kembali.', type: 'error' });
            }
        });
    });

    function pindahkan(tujuan, kwitansi) {
        var ids = checkedIds.sudah;
        var label = tujuan === 'deposit' ? 'Penerimaan Piutang Kwitansi Deposit' : 'Penerimaan Piutang Invoice';
        swal({
            title: 'Pindahkan ' + ids.length + ' data?',
            text: 'Tujuan: ' + label + (kwitansi ? ' (' + kwitansi + ')' : '') + '. Jurnal penerimaannya nanti Debit Penerimaan Belum Teridentifikasi (bukan Bank).',
            type: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, pindahkan',
            cancelButtonText: 'Batal',
            closeOnConfirm: false
        }, function(isConfirm) {
            if (!isConfirm) return;
            $.ajax({
                type: 'POST',
                url: siteurl + active_controller + 'pindahkan',
                dataType: 'json',
                data: { ids: ids, tujuan: tujuan, no_kwitansi: kwitansi || '' },
                success: function(result) {
                    swal({ title: result.status == '1' ? 'Success' : 'Warning', text: result.msg, type: result.status == '1' ? 'success' : 'warning' }, function() {
                        if (result.status == '1') window.location.reload(true);
                    });
                },
                error: function() {
                    swal({ title: 'Error', text: 'Status pemindahan tidak dapat dipastikan. Muat ulang halaman sebelum mencoba kembali.', type: 'error' });
                }
            });
        });
    }

    $(document).on('click', '.btn_pindah', function() {
        if (checkedIds.sudah.length === 0) {
            swal({ title: 'Warning', text: 'Silakan pilih minimal satu data untuk dipindahkan!', type: 'warning' });
            return;
        }
        var tujuan = $(this).data('tujuan');
        if (tujuan !== 'deposit') {
            pindahkan(tujuan, '');
            return;
        }
        $.ajax({ type: 'POST', url: siteurl + active_controller + 'get_open_kwitansi_deposit', dataType: 'json' }).done(function(result) {
            var options = '<option value="">- Tanpa kwitansi -</option>';
            (result.data || []).forEach(function(kw) {
                options += '<option value="' + esc(kw.no_kwitansi) + '">' + esc(kw.no_kwitansi + ' · ' + kw.nm_customer + ' · ' + money(kw.nilai_kwitansi)) + '</option>';
            });
            $('#k_no_kwitansi').html(options);
            $('#dialog-kwitansi').modal('show');
        });
    });

    $(document).on('click', '#btn_kwitansi_ok', function() {
        var kwitansi = $('#k_no_kwitansi').val();
        if (kwitansi && checkedIds.sudah.length !== 1) {
            swal({ title: 'Warning', text: 'Kwitansi deposit hanya bisa dipilih untuk 1 data.', type: 'warning' });
            return;
        }
        $('#dialog-kwitansi').modal('hide');
        pindahkan('deposit', kwitansi);
    });

    $(document).on('click', '.lihat_jurnal', function() {
        var no = $(this).data('no'), jenis = $(this).data('jenis');
        $.ajax({ type: 'POST', url: siteurl + active_controller + 'lihat_jurnal', dataType: 'json', data: { no: no, jenis: jenis } }).done(function(result) {
            if (result.status != '1') {
                swal({ title: 'Info', text: result.msg, type: 'info' });
                return;
            }
            var html = '', debit = 0, kredit = 0;
            result.rows.forEach(function(row) {
                debit += Number(row.debit);
                kredit += Number(row.kredit);
                html += '<tr><td>' + esc(tanggal(row.tgl_jurnal)) + '</td><td>' + esc(row.no_jurnal) + '</td><td>' + esc(row.coa) + '</td><td>' + esc(row.nm_coa) + '</td><td>' + esc(row.keterangan)
                    + '</td><td class="num">' + money(row.debit) + '</td><td class="num">' + money(row.kredit) + '</td></tr>';
            });
            html += '<tr><th colspan="5" class="text-right">GRAND TOTAL</th><th class="num">' + money(debit) + '</th><th class="num">' + money(kredit) + '</th></tr>';
            $('#j_title').text('Jurnal ' + jenis + ' · ' + no + (result.rows[0].sts == '1' ? ' (sudah posting)' : ' (belum posting)'));
            $('#j_lines').html(html);
            $('#dialog-jurnal').modal('show');
        });
    });
</script>
