<?php
// Popup cetak kwitansi deposit, dipakai daftar dan detail. Butuh MockupUI dari mk_ui_assets().
$companyJson = array();
foreach ($companies as $c) $companyJson[] = array('id' => (string)$c['id'], 'name' => (string)$c['nm_company']);
?>
<script>
(function () {
    var COMPANIES = <?= json_encode($companyJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var URL_PRINT = <?= json_encode(site_url('kwitansi_deposit/print_kwitansi/')) ?>;

    // d: {id, no, company, ket}. Form POST ke tab baru, jadi tidak terkena pemblokir pop-up.
    window.kwPrintModal = function (d) {
        var U = MockupUI, esc = U.esc;
        var options = '<option value="">- Company -</option>' + COMPANIES.map(function (c) {
            return '<option value="' + esc(c.id) + '"' + (String(d.company) === c.id ? ' selected' : '') + '>' + esc(c.name) + '</option>';
        }).join('');
        var w = U.openModal('<form method="post" target="_blank" action="' + esc(URL_PRINT + encodeURIComponent(d.id)) + '">' +
            '<div class="mk-mh"><span>Print Kwitansi ' + esc(d.no) + '</span><button type="button" data-x aria-label="Tutup">×</button></div>' +
            '<div class="mk-mb mk">' +
            '<div class="fg"><label for="kwp_company">Company <span class="req">*</span></label><select id="kwp_company" name="company" required>' + options + '</select></div>' +
            '<div class="fg"><label for="kwp_ket">Keterangan Print <span class="req">*</span></label><textarea id="kwp_ket" name="keterangan_print" rows="4" maxlength="1000" required>' + esc(d.ket) + '</textarea></div>' +
            '</div><div class="mk-mf mk"><button type="button" class="btn btn-default" data-x>Batal</button> <button type="submit" class="btn btn-success">Print</button></div></form>', 'sm');
        Array.prototype.forEach.call(w.querySelectorAll('[data-x]'), function (b) { b.onclick = function () { U.closeModal(w); }; });
        // Simpan isian di data baris supaya cetak ulang tanpa memuat ulang halaman memakai isian terakhir.
        w.querySelector('form').onsubmit = function () {
            d.company = w.querySelector('#kwp_company').value;
            d.ket = w.querySelector('#kwp_ket').value;
            setTimeout(function () { U.closeModal(w); }, 0);
        };
    };
})();
</script>
