<div class="modal fade" id="pbPratinjau" tabindex="-1" role="dialog" aria-labelledby="pbPratinjauJudul">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
            <h4 class="modal-title" id="pbPratinjauJudul">Lampiran</h4></div>
        <div class="modal-body pb-pratinjau"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button>
            <a class="btn btn-primary" id="pbUnduh" href="#"><i class="fa fa-download"></i> Unduh</a></div>
    </div></div>
</div>
<div class="modal fade" id="pbJurnal" tabindex="-1" role="dialog" aria-labelledby="pbJurnalJudul">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
            <h4 class="modal-title" id="pbJurnalJudul">Jurnal Retur</h4></div>
        <div class="modal-body"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button></div>
    </div></div>
</div>
<script>
    $(function() {
        // Dipindah ke body supaya tidak tertutup konteks tumpukan kartu / tabel.
        $('#pbPratinjau,#pbJurnal').appendTo('body');
        $(document).on('click', '[data-pratinjau]', function(e) {
            e.preventDefault();
            var url = $(this).data('pratinjau'), nama = String($(this).data('nama'));
            var isi = /\.pdf$/i.test(nama) ? $('<iframe>', {title: nama}) : $('<img>', {alt: nama});
            isi.attr('src', url + '?pratinjau=1');
            $('#pbPratinjauJudul').text(nama);
            $('.pb-pratinjau').empty().append(isi);
            $('#pbUnduh').attr('href', url);
            $('#pbPratinjau').modal('show');
        });
        $('#pbPratinjau').on('hidden.bs.modal', function() { $('.pb-pratinjau').empty(); });
        $(document).on('click', '[data-jurnal]', function(e) {
            e.preventDefault();
            var $isi = $('#pbJurnal .modal-body').html('<div class="text-center text-muted">Memuat...</div>');
            $('#pbJurnal').modal('show');
            $isi.load($(this).data('jurnal'), function(_, status) {
                if (status === 'error') $isi.html('<div class="alert alert-danger">Jurnal tidak dapat dimuat.</div>');
            });
        });
    });
</script>
