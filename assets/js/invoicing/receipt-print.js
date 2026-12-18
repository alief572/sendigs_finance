/* Modal Cetak tanda terima dan Cetak alamat amplop (INV-R-27..29). Isian tidak disimpan, kecuali alamat amplop: tersimpan ke tr_invoicing.address saat dicetak. */
(function ($) {
    'use strict';

    var rowNo = 0, AMPLOP_BUTTON = null;

    function addRow(name, qty) {
        var i = rowNo++;
        var row = $('<tr><td class="text-center tt-no"></td>'
            + '<td><input type="text" class="form-control form-control-sm" name="lampiran_ket[' + i + ']" maxlength="200" required aria-label="Keterangan lampiran"></td>'
            + '<td><input type="number" class="form-control form-control-sm text-right" name="lampiran_qty[' + i + ']" min="1" max="9999" step="1" required aria-label="Jumlah lampiran"></td>'
            + '<td><button type="button" class="btn btn-sm btn-default tt-del">Hapus</button></td></tr>');
        row.find('input[type="text"]').val(name);
        row.find('input[type="number"]').val(qty);
        $('#tt_items').append(row);
        renumber();
    }

    function renumber() {
        var rows = $('#tt_items tr');
        rows.each(function (i) { $(this).find('.tt-no').text((i + 1) + '.'); });
        rows.find('.tt-del').prop('disabled', rows.length <= 1);
        $('#tt_add').prop('disabled', rows.length >= 20);
    }

    function open(modal, endpoint, button) {
        var form = $(modal).find('form');
        form[0].reset();
        form.data('url', siteurl + active_controller + endpoint + '/' + encodeURIComponent(button.attr('data-id_inv')));
        form.find('[name="company"]').val(button.attr('data-company'));
        form.find('.rc-customer').text(String(button.attr('data-customer') || '-').toUpperCase());
        $(modal).modal('show');
        return form;
    }

    $(document).on('click', '.pilih_print_tt', function () {
        var button = $(this);
        var form = open('#modal_print_tt', 'print_tanda_terima', button);
        form.find('.rc-date').text(button.attr('data-date'));
        // Default tanggal invoice; batas maksimal hari ini (tanggal browser, server tetap memvalidasi).
        var d = new Date(), today = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
        var iso = button.attr('data-date-iso') || today;
        form.find('[name="tanggal"]').attr('max', today).val(iso > today ? today : iso);
        rowNo = 0;
        $('#tt_items').empty();
        addRow('Invoice : ' + button.attr('data-no'), 1);
        addRow('Faktur Pajak', 2);
        addRow('Form PPh 23', 1);
    });

    $(document).on('click', '.pilih_print_amplop', function () {
        var button = $(this);
        // Free text: terisi alamat invoice/customer; yang diketik user disimpan server saat Cetak.
        AMPLOP_BUTTON = button;
        open('#modal_print_amplop', 'print_alamat_amplop', button).find('[name="alamat"]').val(button.attr('data-address') || '');
    });
    // Cetakan terbuka di tab baru, jadi daftar tidak dimuat ulang: data tombol disamakan dengan alamat yang baru dikirim.
    $(document).on('submit', '#modal_print_amplop form', function () {
        var alamat = $.trim($(this).find('[name="alamat"]').val());
        if (AMPLOP_BUTTON && alamat) AMPLOP_BUTTON.attr('data-address', alamat);
    });

    $(document).on('click', '#tt_add', function () { addRow('', 1); });
    $(document).on('click', '.tt-del', function () { $(this).closest('tr').remove(); renumber(); });

    // Company menjadi bagian URL; validasi isian memakai atribut required bawaan browser.
    $(document).on('submit', '.receipt-print-form', function () {
        var form = $(this);
        form.attr('action', form.data('url') + '/' + encodeURIComponent(form.find('[name="company"]').val()));
    });
}(jQuery));
