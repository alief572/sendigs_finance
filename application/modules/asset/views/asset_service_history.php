<style>
.asset-service .service-heading {display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:16px}
.asset-service h4 {font-size:16px;font-weight:600;margin:0}
.asset-service .service-list {border:1px solid #dbe5f2;border-radius:10px;overflow-x:auto}
.asset-service table {width:100%;color:#16365a}
.asset-service th {background:#f5f8fc;color:#526e90;text-transform:uppercase;font-size:11px;letter-spacing:.03em;white-space:nowrap;padding:14px}
.asset-service td {padding:16px 14px;border-top:1px solid #dbe5f2;vertical-align:middle}
.asset-service .service-status {display:inline-block;background:#e9f2ff;color:#1252bc;border-radius:16px;padding:5px 10px;font-size:12px;font-weight:600}
.asset-service .service-meta {color:#547096;font-size:12px;margin-top:3px}
.asset-service .service-status, .asset-service time, .asset-service .service-number, .asset-service .text-right {white-space:nowrap}
.asset-service .service-job {min-width:175px;width:28%}
.asset-service .service-pic {min-width:120px}
.asset-service .service-empty {padding:36px 12px;text-align:center;color:#526e90}
</style>
<?php foreach (['perawatan'=>$workOrders ?? [], 'perbaikan'=>$repairTickets ?? []] as $serviceTab=>$records):
    $repair = $serviceTab === 'perbaikan';
    $heading = $repair ? 'Riwayat Tiket Perbaikan' : 'Work Order Perawatan';
    $action = $repair ? 'Tiket' : 'Work Order';
    $dateKey = $repair ? 'created_date' : 'scheduled_date';
?>
<section class="tab-pane asset-service" id="<?= $serviceTab ?>" role="tabpanel">
    <div class="service-heading">
        <div>
            <h4><?= $heading ?></h4>
            <div class="service-meta" id="<?= $serviceTab ?>-note">Fitur pembuatan <?= strtolower($action) ?> belum tersedia.</div>
        </div>
        <?php if (has_permission('Assets.Manage')): ?>
            <button type="button" class="btn btn-primary" aria-describedby="<?= $serviceTab ?>-note" disabled><i class="fa fa-plus"></i> Buat <?= $action ?></button>
        <?php endif ?>
    </div>
    <div class="service-list">
        <table aria-label="<?= $heading ?>">
            <thead>
                <tr>
                    <th scope="col"><?= $repair ? 'Nomor Tiket' : 'Nomor' ?></th>
                    <th scope="col"><?= $repair ? 'Keluhan / Masalah' : 'Jenis / Pekerjaan' ?></th>
                    <th scope="col"><?= $repair ? 'Tanggal Tiket' : 'Jadwal' ?></th>
                    <th scope="col">PIC</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="<?= $repair ? 'service-pic' : 'text-right' ?>"><?= $repair ? 'Pelapor' : 'Biaya' ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($records)): ?>
                <tr><td class="service-empty" colspan="6">
                    <?= $repair ? 'Belum ada tiket perbaikan untuk aset ini.' : 'Belum ada work order perawatan untuk aset ini.' ?>
                </td></tr>
            <?php else: ?>
                <?php foreach ($records as $record): ?>
                <tr>
                    <td class="service-number"><strong><?= html_escape($record['number']) ?></strong></td>
                    <td class="service-job">
                        <strong><?= html_escape($record[$repair ? 'issue' : 'job']) ?></strong>
                        <div class="service-meta"><?= $repair ? 'Perbaikan' : 'Maintenance' ?> &middot; <?= html_escape($record['priority']) ?></div>
                    </td>
                    <td><time datetime="<?= html_escape($record[$dateKey]) ?>"><?= date('d-m-Y', strtotime($record[$dateKey])) ?></time></td>
                    <td class="service-pic"><?= html_escape($record['pic']) ?></td>
                    <td><span class="service-status"><?= html_escape($record['status']) ?></span></td>
                    <?php if ($repair): ?>
                        <td><?= html_escape($record['reporter'] ?? '-') ?></td>
                    <?php else: ?>
                        <td class="text-right">Rp <?= number_format($record['cost'], 0, ',', '.') ?></td>
                    <?php endif ?>
                </tr>
                <?php endforeach ?>
            <?php endif ?>
            </tbody>
        </table>
    </div>
</section>
<?php endforeach ?>
