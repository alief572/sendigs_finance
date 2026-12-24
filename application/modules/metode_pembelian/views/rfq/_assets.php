<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<style>
.rfq-step{display:inline-block;border:1px solid #d2d6de;border-radius:14px;padding:3px 10px;margin:0 4px 4px 0;font-size:12px;color:#888}
.rfq-step>span{font-weight:700;margin-right:3px}
.rfq-step.done{border-color:#c8e2b9;background:#f0f7ec;color:#3c763d}
.rfq-step.cur{border-color:#3c8dbc;background:#eaf4fb;color:#1f5f8b;font-weight:700}
.rfq-note{background:#f4f8fb;border:1px solid #d6e4ef;border-radius:3px;padding:8px 12px;font-size:12.5px;color:#31708f;margin-bottom:10px}
.rfq-warn{background:#fdf3f2;border:1px solid #f2c4bf;border-radius:3px;padding:8px 12px;font-size:12.5px;color:#a94442;margin-bottom:10px}
.t-sub{display:block;font-size:11.5px;color:#777}
.rfq-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-bottom:12px}
.rfq-grid>div{background:#f7f9fb;border:1px solid #e3e7eb;border-radius:4px;padding:6px 10px}
.rfq-grid small{display:block;color:#777;font-size:11.5px}
@media(max-width:767px){.rfq-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
.rfq-sec{border:1px solid #e3e7eb;border-radius:4px;padding:12px 14px;margin-bottom:14px;background:#fff}
.rfq-h{display:flex;align-items:center;gap:8px;margin-bottom:10px;font-size:15px}
.rfq-h small{color:#888;font-size:12px}
.rfq-n{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#3c8dbc;color:#fff;font-size:12px;font-weight:700}
.rfq-prh td{background:#f4f8fb;font-size:12.5px;color:#1f4e79}
.rfq-chip{display:inline-block;background:#f0f7ec;border:1px solid #c8e2b9;border-radius:12px;padding:1px 8px;font-size:12px;margin:0 6px 6px 0}
.rfq-chip b{color:#dd4b39;cursor:pointer;margin-left:2px}
.rfq-bar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 12px;margin:6px 0 12px;border:1px dashed #9cc9e8;border-radius:6px;background:#f8fbfe;font-size:13px}
.rfq-tbl{font-size:12.5px}
.rfq-tbl td.win{background:#eaf7ef}
.rfq-tbl tr.tot td{background:#f4f9fd;font-weight:700}
.rfq-scroll{max-height:380px;overflow-y:auto}
.table-responsive.rfq-menu{overflow:visible}
@media(max-width:991px){.table-responsive.rfq-menu{overflow:auto}}
</style>
<div class="modal fade" id="rfqModal" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"></div></div></div>
<script>
$(function() {
    // Dipindah ke body supaya tidak tertutup konteks tumpukan kartu.
    $('.rfq-pop,#rfqModal').appendTo('body');

    function kirim(url, data, tombol, isForm) {
        tombol && tombol.prop('disabled', true);
        $.ajax({url: url, type: 'POST', data: data, dataType: 'json', processData: !isForm, contentType: isForm ? false : 'application/x-www-form-urlencoded; charset=UTF-8'})
            .done(function(r) {
                swal({title: 'Sukses', text: r.msg, type: 'success'}, function() { r.url ? location.href = r.url : location.reload(); });
            })
            .fail(function(x) {
                tombol && tombol.prop('disabled', false);
                swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal; muat ulang halaman.', 'error');
            });
    }
    function konfirmasi(teks, lanjut) {
        if (!teks) return lanjut();
        swal({title: 'Konfirmasi', text: teks, type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal'}, function(ya) {
            if (ya) setTimeout(lanjut, 200);
        });
    }
    $(document).on('submit', 'form[data-ajax]', function(e) {
        e.preventDefault();
        var f = this, btn = $(f).find('[type=submit]');
        konfirmasi($(f).data('confirm'), function() { kirim(f.action, new FormData(f), btn, true); });
    });
    $(document).on('click', '[data-post]', function(e) {
        e.preventDefault();
        var el = $(this);
        konfirmasi(el.data('confirm'), function() { kirim(el.data('post'), el.data('body') || {}, el.is('button') ? el : null, false); });
    });
    $(document).on('click', '[data-load]', function(e) {
        e.preventDefault();
        $.get($(this).data('load')).done(function(html) {
            $('#rfqModal .modal-content').html(html);
            $('#rfqModal').modal('show');
        }).fail(function() { swal('Warning', 'Form tidak dapat dimuat; muat ulang halaman.', 'error'); });
    });
    $(document).on('input', '[data-cari]', function() {
        var k = $.trim(this.value).toLowerCase();
        $($(this).data('cari')).find('[data-q]').each(function() { $(this).toggle(!k || String($(this).data('q')).indexOf(k) >= 0); });
    });
});
</script>
