<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Print PO versi 2 (mockup specs/docs/po: poDocHtml). Dirender mPDF, jadi tata letaknya memakai tabel. */
$nama_co = !empty($co['nama']) ? $co['nama'] : '';
$dpp = (float)$po['subtotal'] - (float)$po['total_ppn'];
$ppn = (float)$po['total_ppn'];
$pkp = $ppn > 0;
?>
<style>
body{font-family:sans-serif;font-size:10pt;color:#222}
table{width:100%;border-collapse:collapse}
td,th{vertical-align:top}
.kop{border-bottom:2px solid #1f5f8b}
.kop td{padding-bottom:8px}
.ttl{font-size:16pt;font-weight:bold;color:#1f5f8b;text-align:right}
.info{margin:10px 0}
.info>tbody>tr>td{border:1px solid #ccc;padding:7px}
.kv td{padding:1px 3px;border:0}
.items th{background:#1f5f8b;color:#fff;padding:5px;border:1px solid #1f5f8b}
.items td{border:1px solid #ccc;padding:5px}
.r{text-align:right}.c{text-align:center}
.tot td{background:#eef4fa;font-weight:bold}
ol{margin:3px 0;padding-left:16px}
</style>

<table class="kop"><tr>
    <td><b style="font-size:12pt"><?= html_escape($nama_co) ?></b><br>
        <?= html_escape(isset($co['alamat']) ? $co['alamat'] : '') ?>
        <?php if (!empty($co['npwp'])) : ?><br>NPWP <?= html_escape($co['npwp']) ?><?php endif ?>
        <?php if (!empty($co['telp'])) : ?> · Telp <?= html_escape($co['telp']) ?><?php endif ?>
        <?php if (!empty($co['email'])) : ?> · <?= html_escape($co['email']) ?><?php endif ?>
    </td>
    <td class="ttl">PURCHASE ORDER<br><span style="font-size:10pt;color:#333"><?= html_escape($po['no_surat']) ?></span></td>
</tr></table>

<table class="info"><tr>
    <td width="50%"><b>Kepada</b><br><?= html_escape(isset($sp['nama']) ? $sp['nama'] : '-') ?><br>
        <?= html_escape(!empty($sp['address']) ? $sp['address'] : '-') ?><br>Email: <?= html_escape(!empty($sp['email']) ? $sp['email'] : '-') ?><br>
        <?= $pkp ? 'Supplier PKP' : 'Supplier non-PKP' ?></td>
    <td width="50%"><table class="kv">
        <tr><td width="35%">No. PO</td><td>: <?= html_escape($po['no_surat']) ?></td></tr>
        <tr><td>Tanggal PO</td><td>: <?= date('d M Y', strtotime($po['tanggal'])) ?></td></tr>
        <tr><td>No. PR</td><td>: <?= html_escape($no_pr) ?></td></tr>
        <tr><td>Departemen</td><td>: <?= html_escape($dept) ?></td></tr>
        <tr><td>Mata uang</td><td>: <?= html_escape($po['matauang'] ?: 'IDR') ?></td></tr>
    </table></td>
</tr></table>

<table class="items">
    <thead><tr><th width="5%">No</th><th>Deskripsi</th><th width="9%">Qty</th><th width="10%">Satuan</th><th width="17%">Harga Satuan</th><th width="17%">Jumlah</th></tr></thead>
    <tbody>
        <?php foreach ($items as $i => $it) : ?>
            <tr>
                <td class="c"><?= $i + 1 ?></td>
                <td><b><?= html_escape($it['namamaterial']) ?></b><?php if ((string)$it['description'] !== '' && $it['description'] !== $it['namamaterial']) : ?><br><small><?= html_escape($it['description']) ?></small><?php endif ?></td>
                <td class="c"><?= (float)$it['qty'] == round((float)$it['qty']) ? number_format($it['qty']) : number_format($it['qty'], 2) ?></td>
                <td class="c"><?= html_escape($it['satuan']) ?></td>
                <td class="r"><?= number_format($it['hargasatuan']) ?></td>
                <td class="r"><?= number_format($it['jumlahharga']) ?></td>
            </tr>
        <?php endforeach ?>
        <tr><td colspan="5" class="r">Subtotal</td><td class="r"><?= number_format($dpp) ?></td></tr>
        <tr><td colspan="5" class="r"><?= $pkp ? 'PPN' : 'PPN (supplier non-PKP)' ?></td><td class="r"><?= number_format($ppn) ?></td></tr>
        <tr class="tot"><td colspan="5" class="r">TOTAL</td><td class="r"><?= number_format($po['subtotal']) ?></td></tr>
    </tbody>
</table>

<table style="margin-top:12px"><tr>
    <td width="50%"><b>Termin pembayaran (TOP)</b>
        <ol>
            <?php foreach ($top as $t) : ?>
                <li><?= (int)$t['group_top'] === 75 ? 'DP' : 'Progress' ?> <?= (float)$t['progress'] ?>% (<?= number_format($dpp * $t['progress'] / 100) ?><?= $pkp ? ' + PPN' : '' ?>)<?= !empty($t['keterangan']) ? ' · ' . html_escape($t['keterangan']) : '' ?></li>
            <?php endforeach ?>
        </ol>
    </td>
    <td width="50%"><b>Ketentuan</b>
        <ol>
            <li>Invoice wajib mencantumkan No. PO ini.</li>
            <li><?= $pkp ? 'Lampirkan Faktur Pajak untuk setiap invoice.' : 'Supplier non-PKP: invoice tanpa PPN.' ?></li>
            <li>Tagihan dikirim setelah pekerjaan / barang diterima sesuai BAST, kecuali termin DP.</li>
        </ol>
    </td>
</tr></table>

<table style="margin-top:18px;text-align:center"><tr>
    <td width="33%" class="c">Dibuat oleh<br><br><br><br><br><b><?= html_escape($pembuat) ?></b><br>Purchasing</td>
    <td width="33%" class="c">Disetujui oleh<br><br><br><br><br><b>Dept Head Finance</b><br>Approved</td>
    <td width="34%" class="c">Diterima supplier<br><br><br><br><br><b>(nama &amp; cap)</b><br><?= html_escape(isset($sp['nama']) ? $sp['nama'] : '') ?></td>
</tr></table>
