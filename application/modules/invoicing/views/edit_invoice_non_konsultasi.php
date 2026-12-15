<?php
// $total_nominal = (!empty($data_actual)) ? $data_actual->nominal_payment : 0;
// $dpp_nilai_lain = ($total_nominal * 11 / 12);
// $pajak = ($dpp_nilai_lain * 12 / 100);
// $total_akhir = ($total_nominal + $pajak);
// $dpp_lain_lain = ($total_nominal * 11 / 12);

// $total_nominal_jurnal = (!empty($data_actual)) ? $data_actual->nominal_payment : 0;
// $ppn = ($dpp_lain_lain * 12 / 100);
// $pph = ($total_nominal * 2 / 100);
// $total_akhir_jurnal = ($total_nominal_jurnal + $ppn - $pph);
?>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="<?= base_url('assets/css/invoicing.css?v=' . filemtime(FCPATH . 'assets/css/invoicing.css')) ?>">
<div class="box invoice-workspace consulting-invoice">
    <div class="invoice-heading">
        <div>
            <h2>Edit invoice non konsultasi</h2>
            <p><?= htmlspecialchars($data_invoicing->no_invoice, ENT_QUOTES, 'UTF-8') ?> · Penawaran <?= htmlspecialchars($data_invoicing->id_penawaran, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <div class="invoice-heading-actions"><a class="btn btn-default" href="<?= base_url('invoicing') ?>">Kembali ke daftar</a></div>
    </div>
    <div class="box-body">
        <?php if (!empty($upgrade_blocked)): ?><div class="alert alert-info" role="alert">Invoice format lama ini tidak dapat dibuka di form baru: <?= htmlspecialchars($upgrade_blocked, ENT_QUOTES, 'UTF-8') ?> Perubahan tetap bisa dilakukan di form lama ini.</div><?php endif; ?>
        <form action="" method="post" id="frm-data">
            <input type="hidden" name="id" value="<?= htmlspecialchars($data_invoicing->id, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_penawaran" value="<?= htmlspecialchars($data_invoicing->id_penawaran, ENT_QUOTES, 'UTF-8') ?>">

            <section class="invoice-section" aria-labelledby="invoice-document-title">
                <div class="invoice-section-heading">
                    <h3 id="invoice-document-title">Customer &amp; dokumen</h3>
                    <p>Lengkapi identitas customer, dokumen, dan PPN untuk invoice ini.</p>
                </div>
                <div class="invoice-document-grid">
                    <div class="invoice-fields">
                        <div class="form-group invoice-field-wide">
                            <label for="inv-customer">Kepada</label>
                            <input type="text" name="nm_customer" id="inv-customer" class="form-control" value="<?= htmlspecialchars($data_invoicing->nm_customer, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group invoice-field-wide">
                            <label for="inv-address">Alamat</label>
                            <textarea name="address" id="inv-address" class="form-control" rows="3"><?= htmlspecialchars($data_invoicing->address, ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                        <div class="form-group invoice-field-wide">
                            <label>Ditujukan</label>
                            <div class="invoice-customer"><dl><dd>Finance Dept.</dd></dl></div>
                        </div>
                    </div>
                    <div class="invoice-fields">
                        <div class="form-group">
                            <label for="inv-date">Tanggal invoice</label>
                            <input type="date" name="tanggal_invoice" id="inv-date" class="form-control" placeholder="Tanggal Invoice" onchange="hitung_all();" value="<?= htmlspecialchars($data_invoicing->tanggal_invoice, ENT_QUOTES, 'UTF-8') ?>">
                            <p class="invoice-help">Tanggal jurnal mengikuti tanggal invoice.</p>
                        </div>
                        <div class="form-group">
                            <label for="inv-number">Nomor invoice</label>
                            <input type="text" name="nomor_invoice" id="inv-number" class="form-control" placeholder="Nomor Invoice" value="<?= htmlspecialchars($data_invoicing->no_invoice, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="inv-po">Nomor PO</label>
                            <input type="text" name="nomor_po" id="inv-po" class="form-control" placeholder="Masukkan nomor PO" value="<?= htmlspecialchars($data_invoicing->no_po, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="inv-faktur">Nomor faktur</label>
                            <input type="text" name="nomor_faktur" id="inv-faktur" class="form-control" placeholder="Masukkan nomor faktur" value="<?= htmlspecialchars($data_invoicing->no_faktur, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group invoice-field-wide">
                            <label for="ppn_persen">PPN</label>
                            <select name="ppn_persen" id="ppn_persen" class="form-control" onchange="hitung_all();">
                                <option value="12" <?= (isset($data_invoicing->ppn_persen) && $data_invoicing->ppn_persen == 12) ? 'selected' : '' ?>>12%</option>
                                <option value="0" <?= (isset($data_invoicing->ppn_persen) && $data_invoicing->ppn_persen == 0) ? 'selected' : '' ?>>0%</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="invoice-section" aria-labelledby="invoice-items-title">
                <div class="invoice-section-heading">
                    <h3 id="invoice-items-title">Rincian item</h3>
                    <p>Total dihitung otomatis dari qty dan harga. Biaya kirim mengikuti penawaran.</p>
                </div>
                <button type="button" class="btn btn-default add_item"><i class="fa fa-plus"></i> Tambah item</button>
                <div class="invoice-table-scroll" role="region" aria-label="Rincian item invoice" tabindex="0">
                    <table class="table table-bordered invoice-top-table">
                        <thead>
                            <tr>
                                <th scope="col" class="text-center" width="5%">No.</th>
                                <th scope="col">Item</th>
                                <th scope="col" width="12%">Qty</th>
                                <th scope="col" width="18%">Harga (Rp)</th>
                                <th scope="col" width="18%">Total (Rp)</th>
                                <th scope="col" class="text-center" width="8%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="list_item">
                            <?php
                            $no_item = 0;
                            foreach ($data_detail_invoice as $item) {
                                $no_item++;

                                echo '
                                <tr class="tr_item_' . $no_item . '">
                                    <td class="text-center">' . $no_item . '</td>
                                    <td><textarea name="item[' . $no_item . '][nama]" class="form-control" aria-label="Deskripsi item ' . $no_item . '">' . htmlspecialchars($item->nm_item, ENT_QUOTES, 'UTF-8') . '</textarea></td>
                                    <td><input type="number" name="item[' . $no_item . '][qty]" class="form-control" min="1" value="' . htmlspecialchars(round($item->qty), ENT_QUOTES, 'UTF-8') . '" onchange="hitung_all();" aria-label="Qty item ' . $no_item . '"></td>
                                    <td><input type="text" name="item[' . $no_item . '][harga]" class="form-control text-right auto_num" value="' . htmlspecialchars($item->harga, ENT_QUOTES, 'UTF-8') . '" onchange="hitung_all();" aria-label="Harga item ' . $no_item . '"></td>
                                    <td><input type="text" name="item[' . $no_item . '][total]" class="form-control text-right auto_num" value="' . htmlspecialchars($item->total, ENT_QUOTES, 'UTF-8') . '" aria-label="Total item ' . $no_item . '"></td>
                                    <td class="text-center"><button type="button" class="btn btn-default remove_item" data-no="' . $no_item . '" aria-label="Hapus item ' . $no_item . '">Hapus</button></td>
                                </tr>
                            ';
                            }
                            ?>
                        </tbody>
                        <tfoot class="footer_item">
                            <tr>
                                <th colspan="4" class="text-right" scope="row">Biaya kirim</th>
                                <th>
                                    <input type="text" name="biaya_kirim" id="biaya_kirim" class="form-control text-right auto_num" value="<?= htmlspecialchars($data_invoicing->biaya_kirim, ENT_QUOTES, 'UTF-8') ?>" onchange="hitung_all();" readonly aria-label="Biaya kirim">
                                </th>
                                <th></th>
                            </tr>
                            <tr>
                                <th colspan="4" class="text-right" scope="row">Total</th>
                                <th>
                                    <input type="text" name="total" id="total" class="form-control text-right auto_num" value="0" readonly aria-label="Total">
                                </th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <div class="invoice-financial-grid">
                <section aria-labelledby="invoice-calc-title">
                    <div class="invoice-section-heading">
                        <h3 id="invoice-calc-title">Perhitungan format lama</h3>
                        <p>Invoice ini memakai perhitungan lama: PPh 23 sebesar 2% dari DPP dikurangkan dari piutang awal, dan jurnal memakai akun tetap.</p>
                    </div>
                </section>
                <section class="invoice-summary" aria-labelledby="invoice-summary-title">
                    <h3 id="invoice-summary-title">Ringkasan tagihan <span class="invoice-help">(Rp)</span></h3>
                    <table>
                        <tbody>
                            <tr>
                                <th scope="row">DPP</th>
                                <td><input type="text" name="dpp" id="dpp" class="form-control text-right auto_num" value="0" readonly aria-label="DPP"></td>
                            </tr>
                            <tr>
                                <th scope="row">DPP Lain-lain<small>DPP × 11/12</small></th>
                                <td><input type="text" name="dpp_lain_lain" id="dpp_lain_lain" class="form-control text-right auto_num" value="0" readonly aria-label="DPP Lain-lain"></td>
                            </tr>
                            <tr>
                                <th scope="row">PPN <span id="label_ppn_persen"><?= isset($data_invoicing->ppn_persen) ? $data_invoicing->ppn_persen : 12 ?>%</span> dari DPP lain</th>
                                <td><input type="text" name="ppn" id="ppn" class="form-control text-right auto_num" value="0" readonly aria-label="PPN"></td>
                            </tr>
                            <tr>
                                <th scope="row">Total Tagihan + PPN <span id="label_total_tagihan_ppn_persen"><?= isset($data_invoicing->ppn_persen) ? $data_invoicing->ppn_persen : 12 ?>%</span></th>
                                <td><input type="text" name="total_tagihan_ppn" id="total_tagihan_ppn" class="form-control text-right auto_num" value="0" readonly aria-label="Total tagihan plus PPN"></td>
                            </tr>
                            <tr>
                                <th scope="row">PPh 23<small>DPP × 2%</small></th>
                                <td><input type="text" name="pph" id="pph" class="form-control text-right auto_num" value="0" readonly aria-label="PPh 23"></td>
                            </tr>
                            <tr class="invoice-grand-total">
                                <th scope="row">Total Tagihan + PPN − PPh</th>
                                <td><input type="text" name="total_tagihan_all" id="total_tagihan_all" class="form-control text-right auto_num" value="0" readonly aria-label="Total tagihan plus PPN dikurangi PPh"></td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <section class="invoice-section" aria-labelledby="invoice-journal-title">
                <div class="invoice-section-heading">
                    <h3 id="invoice-journal-title">Jurnal invoice</h3>
                    <p>Periksa akun dan keseimbangan debit/kredit. Jurnal dihitung ulang otomatis saat nilai berubah.</p>
                </div>
                <div class="invoice-table-scroll" role="region" aria-label="Jurnal invoice, geser untuk melihat seluruh kolom" tabindex="0">
                    <table class="table table-striped invoice-journal-table">
                        <thead>
                            <tr>
                                <th scope="col" width="10%">Tanggal jurnal</th>
                                <th scope="col" width="35%">COA</th>
                                <th scope="col" width="15%">Nama company</th>
                                <th scope="col" width="15%">Nama account</th>
                                <th scope="col" class="text-right" width="15%">Debit (Rp)</th>
                                <th scope="col" class="text-right" width="15%">Kredit (Rp)</th>
                            </tr>
                        </thead>
                        <tbody class="list_jurnal"></tbody>
                        <tfoot>
                            <tr>
                                <th colspan="4" scope="row">Total debit / kredit</th>
                                <th class="text-right th_total_debit"><?= number_format(0) ?></th>
                                <th class="text-right th_total_kredit"><?= number_format(0) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <div class="invoice-actions consulting-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan invoice</button>
                <a href="<?= base_url('invoicing') ?>" class="btn btn-default">Kembali ke daftar</a>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= base_url('assets/js/autoNumeric.js') ?>"></script>
<script>
    var no = "<?= $no_item ?>";

    $(document).ready(function() {
        $('.auto_num').autoNumeric('init');
        $('.select2').select2({
            width: '100%'
        });
        hitung_all();
    })

    $(document).on('click', '.add_item', function() {
        no++;

        var html = '<tr class="tr_item_' + no + '">';
        html += '<td class="text-center">' + no + '</td>';
        html += '<td><textarea name="item[' + no + '][nama]" class="form-control" aria-label="Deskripsi item ' + no + '"></textarea></td>';
        html += '<td><input type="number" name="item[' + no + '][qty]" class="form-control" min="1" onchange="hitung_all();" aria-label="Qty item ' + no + '"></td>';
        html += '<td><input type="text" name="item[' + no + '][harga]" class="form-control text-right auto_num" onchange="hitung_all();" aria-label="Harga item ' + no + '"></td>';
        html += '<td><input type="text" name="item[' + no + '][total]" class="form-control text-right auto_num" aria-label="Total item ' + no + '"></td>';
        html += '<td class="text-center"><button type="button" class="btn btn-default remove_item" data-no="' + no + '" aria-label="Hapus item ' + no + '">Hapus</button></td>';
        html += '</tr>';
        $('.list_item').append(html);

        $('.auto_num').autoNumeric('init');
    });

    $(document).on('click', '.remove_item', function() {
        var no = $(this).data('no');
        $('.tr_item_' + no).remove();
        hitung_all();
    });

    $(document).on('submit', '#frm-data', function(e) {
        e.preventDefault();

        Swal.fire({
            icon: 'warning',
            title: 'Warning !',
            text: 'This data will be saved !',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
        }).then((next) => {
            if (next.isConfirmed) {
                var formData = $('#frm-data').serialize();

                $.ajax({
                    type: 'post',
                    url: siteurl + active_controller + 'update_invoice_non_konsultasi',
                    data: formData,
                    dataType: 'json',
                    cache: false,
                    success: function(result) {
                        if (result.status == 1) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Success !',
                                text: result.msg,
                                allowOutsideClick: false,
                                showConfirmButton: false,
                                timer: 3000
                            }).then((next) => {
                                window.location.href = siteurl + active_controller;
                            });
                        } else {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Failed !',
                                text: result.msg,
                                allowOutsideClick: false,
                                showConfirmButton: false,
                                timer: 3000
                            });
                        }
                    },
                    error: function(result) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error !',
                            text: 'Please try again later !',
                            allowOutsideClick: false,
                            showConfirmButton: false,
                            timer: 3000
                        });
                    }
                });
            }
        });
    });

    $(document).on('change', 'select[name="jurnal_invoice_no_coa"]', function() {
        var no = $(this).data('no');
        var no_coa = $(this).val();

        $.ajax({
            type: 'get',
            url: siteurl + active_controller + 'change_jurnal_invoice',
            data: {
                'no': no,
                'no_coa': no_coa
            },
            cache: false,
            dataType: 'json',
            success: function(result) {
                $('.colm_nm_coa').html(result.hasil);
            },
            error: function(xhr, status, error) {
                swal.fire({
                    title: 'Error !',
                    text: 'Please try again later !',
                    type: 'error',
                    allowEscapeKey: false,
                    allowOutsideClick: false
                }, function(next) {
                    location.reload(true);
                });
            }
        });
    })

    function hitung_all() {
        var id_penawaran = $('input[name="id_penawaran"]').val();

        var totall = 0;

        for (var i = 1; i <= no; i++) {
            var $qtyInput = $('input[name="item[' + i + '][qty]"]');
            var $hargaInput = $('input[name="item[' + i + '][harga]"]');

            // Pastikan input ada sebelum ambil value
            if ($qtyInput.length && $hargaInput.length) {
                var qty = parseFloat($qtyInput.val()) || 0;

                // Ambil value, ubah ke string, buang koma, lalu ubah ke float
                var hargaRaw = $hargaInput.val() || "0";
                var harga = parseFloat(String(hargaRaw).replace(/,/g, '')) || 0;

                var totals = qty * harga;

                $('input[name="item[' + i + '][total]"]').autoNumeric('set', totals);
                totall += totals;
            }
        }

        // var discount = $('input[name="discount"]').val();
        // if (discount == '') {
        //     discount = 0;
        // } else {
        //     discount = discount.split(',').join('');
        //     discount = parseFloat(discount);
        // }

        var biaya_kirim = $('input[name="biaya_kirim"]').val();
        if (biaya_kirim == '') {
            biaya_kirim = 0;
        } else {
            biaya_kirim = biaya_kirim.split(',').join('');
            biaya_kirim = parseFloat(biaya_kirim);
        }

        // var ppn_consultant = $('input[name="ppn_consultant"]').val();
        // if (ppn_consultant == '') {
        //     ppn_consultant = 0;
        // } else {
        //     ppn_consultant = ppn_consultant.split(',').join('');
        //     ppn_consultant = parseFloat(ppn_consultant);
        // }

        // totall -= discount;
        totall += biaya_kirim;
        // totall += ppn_consultant;

        $('#total').autoNumeric('set', totall);
        $('#dpp').autoNumeric('set', totall);

        var dpp_lain_lain = totall * 11 / 12;
        $('#dpp_lain_lain').autoNumeric('set', dpp_lain_lain);

        var ppn_persen = parseFloat($('#ppn_persen').val()) || 0;
        $('#label_ppn_persen').text(ppn_persen + '%');
        $('#label_total_tagihan_ppn_persen').text(ppn_persen + '%');

        var ppn = dpp_lain_lain * ppn_persen / 100;
        $('#ppn').autoNumeric('set', ppn);

        var tagihan_ppn = totall + ppn;
        $('#total_tagihan_ppn').autoNumeric('set', tagihan_ppn);

        var pph = totall * 2 / 100;
        $('#pph').autoNumeric('set', pph);

        var total_tagihan_all = totall + ppn - pph;
        $('#total_tagihan_all').autoNumeric('set', total_tagihan_all);

        var tanggal_invoice = $('input[name="tanggal_invoice"]').val();

        $.ajax({
            type: 'get',
            url: siteurl + active_controller + 'hitung_jurnal',
            data: {
                'id_penawaran': id_penawaran,
                'dpp': totall,
                'dpp_lain_lain': dpp_lain_lain,
                'ppn': ppn,
                'pph': pph,
                'total_tagihan_all': total_tagihan_all,
                'tanggal_invoice': tanggal_invoice
            },
            cache: false,
            dataType: 'json',
            success: function(result) {
                $('.list_jurnal').html(result.hasil_jurnal);
                $('.th_total_debit').html(result.total_debit);
                $('.th_total_kredit').html(result.total_kredit);

                $('.select2').select2();
            }
        });
    }
</script>