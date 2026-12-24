<?php $totD = $totK = 0; ?>
<div class="table-responsive">
    <table class="table table-bordered table-striped jr-tbl">
        <thead><tr><th>Tanggal</th><th>COA</th><th>Nama Akun</th><th>Keterangan</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
        <tbody>
            <?php foreach ($lines as $l): $totD += (float) $l['debit']; $totK += (float) $l['kredit']; ?>
                <tr>
                    <td style="white-space:nowrap"><?= date('d-m-Y', strtotime($l['tgl_jurnal'] ?? $tanggal)) ?></td>
                    <td><?= $l['coa'] === '' ? '<span class="coa-na">(COA belum ada)</span>' : html_escape($l['coa']) ?></td>
                    <td><?= html_escape($l['nm_coa']) ?></td>
                    <td><?= html_escape($l['keterangan']) ?></td>
                    <td class="text-right"><?= (float) $l['debit'] ? Pembatalan_invoice_rules::angka($l['debit']) : '-' ?></td>
                    <td class="text-right"><?= (float) $l['kredit'] ? Pembatalan_invoice_rules::angka($l['kredit']) : '-' ?></td>
                </tr>
            <?php endforeach ?>
        </tbody>
        <tfoot><tr><td colspan="4" class="text-right">TOTAL <?= html_escape($company) ?></td><td class="text-right"><?= Pembatalan_invoice_rules::angka($totD) ?></td><td class="text-right"><?= Pembatalan_invoice_rules::angka($totK) ?></td></tr></tfoot>
    </table>
</div>
