<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title"><?= html_escape($asset['kd_asset'].' / '.$asset['nm_asset']) ?> &middot; <?= html_escape($period) ?></h3>
    </div>
    <div class="box-body">
        <div class="row">
            <?php foreach (['Nilai buku terjurnal'=>'nilai_buku','Nilai buku terjadwal'=>'scheduled_book',
                'Akumulasi terjurnal'=>'posted','Belum dijurnal'=>'pending'] as $title=>$field): ?>
                <div class="col-sm-3"><p><?= $title ?><br><strong><?= $money($report[$field]) ?></strong></p></div>
            <?php endforeach ?>
        </div>
        <p class="text-muted">Status penyusutan <b><?= html_escape($report['life_status']) ?></b>
            &middot; Status jurnal <b><?= html_escape($report['journal_status']) ?></b>
            &middot; <?= (int)$report['elapsed'] ?> dari <?= (int)$report['months'] ?> bulan</p>
        <?php if ($report['scheduled_book'] != $report['nilai_buku'] - $report['pending']): ?>
            <p class="text-warning">Nilai buku terjadwal dibatasi nilai residu. Jadwal lama memiliki selisih pembulatan.</p>
        <?php endif ?>
    </div>
</div>
<p>Riwayat sampai <?= html_escape($period) ?>. Nominal pada kolom terjurnal mengikuti posting lokal per bulan.</p>
<div class="table-responsive" style="max-height:50vh">
    <table class="table table-striped">
        <thead style="position:sticky;top:0;background:#edf4f8"><tr>
            <th>Periode</th><th>Status</th><th class="text-right">Jadwal (Rp)</th>
            <th class="text-right">Terjurnal (Rp)</th><th class="text-right">Nilai buku terjurnal (Rp)</th>
        </tr></thead>
        <tbody>
        <?php
        $book = $asset['nilai_asset'];
        $shown = 0;
        foreach ($schedule as $entry):
            $month = sprintf('%04d-%02d', $entry['tahun'], $entry['bulan']);
            if ($month > $period) break;
            $shown++;
            $posted = $entry['flag'] === 'Y' ? $entry['nilai_susut'] : 0;
            $book -= $posted;
            $label = ['N'=>'Belum Dijurnal','Y'=>'Sudah Dijurnal','L'=>'Dikunci'][$entry['flag']] ?? '-';
            if ($entry['flag'] === 'N' && !$entry['nilai_susut']) $label = 'Tidak Ada Beban';
        ?>
            <tr><td><?= $month ?></td><td><?= $label ?></td>
                <td class="text-right"><?= $entry['flag'] === 'L' ? '-' : number_format($entry['nilai_susut'],0,',','.') ?></td>
                <td class="text-right"><?= number_format($posted,0,',','.') ?></td>
                <td class="text-right"><?= number_format($book,0,',','.') ?></td></tr>
        <?php endforeach ?>
        <?php if (!$shown): ?><tr><td colspan="5">Belum ada jadwal hingga akhir periode ini.</td></tr><?php endif ?>
        </tbody>
    </table>
</div>
