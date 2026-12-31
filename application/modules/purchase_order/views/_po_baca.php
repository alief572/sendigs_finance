<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Isi PO baca-saja untuk View PO dan Approval PO. $po = baris tr_purchase_order, $results = data controller. Semua angka dari data tersimpan. */
$CI = &get_instance();
require_once dirname(__DIR__) . '/libraries/Po_pr.php';
$angka = function ($v) { return number_format((float)$v, 2); };
$persen = function ($v) { return (float)$v > 0 ? ' <small class="text-muted">(' . (float)$v . '%)</small>' : ''; };

$supplier = $po->id_suplier;
foreach ($results['list_supplier'] as $s) if ((string)$s->kode_supplier === (string)$po->id_suplier) $supplier = $s->nama;
$grup = array();
foreach ($results['list_group_top'] as $g) $grup[$g->id] = $g->name;
// Baris dibaca dari dt_trans_po supaya ongkos kirim dan PR Asset ikut tampil; query controller hanya melengkapi satuan dan qty PR.
$info = array();
foreach ($results['getitemso'] as $i) $info[$i->id] = $i;
$items = $CI->db->query("SELECT d.*, CASE WHEN d.tipe = 'pr depart' THEN (SELECT r.harga FROM rutin_non_planning_detail r WHERE r.id = d.idpr)
        WHEN COALESCE(d.tipe, '') = '' THEN (SELECT m.price_ref FROM material_planning_base_on_produksi_detail m WHERE m.id = d.idpr) END AS harga_pr
    FROM dt_trans_po d WHERE d.no_po = ? ORDER BY d.id", array($po->no_po))->result();
$ada_diskon = (int)($po->alur_versi ?? 1) !== 2 || (float)$po->nilai_disc > 0;
$no_pr = array_column($CI->db->query("SELECT b.no_pr FROM dt_trans_po p JOIN material_planning_base_on_produksi_detail a ON a.id = p.idpr JOIN material_planning_base_on_produksi b ON b.so_number = a.so_number WHERE p.no_po = ? AND COALESCE(p.tipe, '') = ''
	UNION SELECT b.no_pr FROM dt_trans_po p JOIN rutin_non_planning_detail a ON a.id = p.idpr JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan WHERE p.no_po = ? AND p.tipe = 'pr depart'
	UNION SELECT a.no_pr FROM dt_trans_po p JOIN asset_planning a ON a.id = p.idpr WHERE p.no_po = ? AND p.tipe = 'pr asset'
	UNION SELECT p.idpr FROM dt_trans_po p WHERE p.no_po = ? AND p.tipe = 'project consultant'", array_fill(0, 4, $po->no_po))->result_array(), 'no_pr');
$isi = array(
	'No. PO' => $po->no_surat, 'No. PR' => implode(', ', $no_pr), 'Tanggal PO' => $po->tanggal, 'Currency' => $po->matauang,
	'Supplier' => $supplier, 'Department' => $results['nm_depart'], 'Jenis PR' => Po_pr::TIPE[(string)$po->tipe] ?? $po->tipe,
	'Payment Term' => $po->term, 'Local / Import' => $po->loi,
);
$v2 = (int)($po->alur_versi ?? 1) === 2;
$diterima = $ri_dp = $ri_umum = $email = $dibayar = array();
if ($v2) {
	unset($isi['Payment Term'], $isi['Local / Import']);
	$diterima = array_column($CI->db->query('SELECT x.id_dt_po, SUM(x.nilai) AS n FROM tr_po_incoming_item x JOIN tr_po_incoming_po p ON p.id = x.id_incoming_po WHERE p.no_po = ? GROUP BY x.id_dt_po', array($po->no_po))->result_array(), 'n', 'id_dt_po');
	foreach ($CI->db->query('SELECT i.id, i.jenis, i.id_top, i.invoice_no, i.invoice_date, d.potong_dp, d.ppn, d.total, h.no_incoming FROM tr_po_invoice_detail d JOIN tr_invoice_po i ON i.id = d.id_invoice LEFT JOIN tr_po_incoming h ON h.id = i.id_incoming WHERE d.no_po = ? ORDER BY i.id', array($po->no_po))->result() as $i) {
		if ($i->jenis === 'dp') $ri_dp[$i->id_top] = $i;
		else $ri_umum[] = $i;
	}
	$dibayar = array_column($CI->db->query("SELECT a.no_doc, a.id_payment FROM payment_approve a JOIN tr_po_invoice_detail d ON d.id_invoice = a.no_doc WHERE d.no_po = ? AND a.status = 2 AND COALESCE(a.id_payment, '') <> ''", array($po->no_po))->result_array(), 'id_payment', 'no_doc');
	$email = $CI->db->query('SELECT e.tujuan, e.created_at, u.nm_lengkap FROM tr_po_email e LEFT JOIN users u ON u.id_user = e.created_by WHERE e.no_po = ? ORDER BY e.id DESC', array($po->no_po))->result();
	$isi['Pengambilan PR'] = ucfirst((string)$po->mode_pr);
	$isi['Rekening tujuan'] = trim($po->rek_bank . ' ' . $po->rek_nomor . ((string)$po->rek_nama !== '' ? ' a.n. ' . $po->rek_nama : ''));
}
?>
<style>
	.po-baca .po-isi { display: flex; flex-wrap: wrap; }
	.po-baca .po-isi > div { margin-bottom: 12px; overflow-wrap: anywhere; }
	.po-baca .po-isi small { display: block; color: #666; }
	.po-baca .angka { text-align: right; white-space: nowrap; }
	.po-baca .po-total td { padding: 6px 8px; }
</style>
<div class="po-baca">
	<?php $CI->load->view('purchase_order/_info_sumber_rfq', array('no_po' => $po->no_po)); ?>
	<?php $CI->load->view('purchase_order/_lampiran', array('no_po' => $po->no_po)); ?>

	<div class="po-sec">
		<div class="po-h"><span class="po-n">1</span><b>Data PO</b></div>
		<div class="po-b">
			<div class="row po-isi">
				<?php foreach ($isi as $label => $nilai) : ?>
					<div class="col-xs-6 col-sm-4"><small><?= $label ?></small><b><?= (string)$nilai !== '' ? html_escape($nilai) : '-' ?></b></div>
				<?php endforeach ?>
			</div>
		</div>
	</div>

	<div class="po-sec">
		<div class="po-h"><span class="po-n">2</span><b>Item</b></div>
		<div class="po-b">
			<div class="table-responsive">
				<table class="table table-bordered table-striped">
					<thead>
						<tr class="bg-blue">
							<th class="text-center" style="width:40px">#</th>
							<th style="min-width:220px">Item</th>
							<?php if ($v2) : ?><th>Jenis</th><?php endif ?>
							<th class="text-right">Qty PR</th>
							<th class="text-right">PO Qty</th>
							<th class="text-right">Unit Price<br><small>belum termasuk PPN</small></th>
							<th class="text-right">Nilai Barang</th>
							<?php if ($ada_diskon) : ?><th class="text-right">Discount</th><?php endif ?>
							<th class="text-right">PPN</th>
							<th class="text-right">Total + PPN</th>
							<th><?= $v2 ? 'Diterima' : 'Note' ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($items as $n => $it) :
							$x = isset($info[$it->id]) ? $info[$it->id] : null;
							$satuan = $x ? ($x->unit_measure ?? $x->satuan ?? '') : '';
							$pack = $x ? $x->packing_unit . $x->packing_unit2 : '';
							$konversi = $x ? (float)($x->konversi ?? 0) : 0; ?>
							<tr>
								<td class="text-center"><?= $n + 1 ?></td>
								<td><b><?= html_escape($it->namamaterial) ?></b>
									<?php foreach (array_unique(array((string)$it->kode_barang, (string)$it->description)) as $teks) : if ($teks === '' || $teks === (string)$it->namamaterial) continue; ?>
										<div class="text-muted"><small><?= html_escape($teks) ?></small></div>
									<?php endforeach ?>
								</td>
								<?php if ($v2) : ?><td><?= html_escape($it->jenis_item) ?: '-' ?></td><?php endif ?>
								<td class="angka"><?= $x && $x->propose_purchase !== null ? (float)$x->propose_purchase . ' ' . html_escape($satuan) : '-' ?>
									<?php if ($konversi > 1) : ?><div class="text-muted"><small>= <?= $angka($x->propose_purchase / $konversi) ?> <?= html_escape($pack) ?></small></div><?php endif ?>
								</td>
								<td class="angka"><?= (float)$it->qty ?> <?= html_escape($satuan) ?></td>
								<td class="angka"><?= $angka($it->hargasatuan) ?>
									<?php if ($v2 && (float)$it->harga_pr > 0 && (float)$it->harga_pr != (float)$it->hargasatuan) : $d = $it->hargasatuan - $it->harga_pr; ?>
										<div><small class="text-muted">Harga PR <?= $angka($it->harga_pr) ?></small> <small class="<?= $d > 0 ? 'text-red' : 'text-green' ?>"><?= ($d > 0 ? '+' : '') . round($d / $it->harga_pr * 100, 1) ?>%</small></div>
									<?php endif ?></td>
								<td class="angka"><?= $angka($it->jumlahharga) ?></td>
								<?php if ($ada_diskon) : ?><td class="angka"><?= $angka($it->nilai_disc) . $persen($it->persen_disc) ?></td><?php endif ?>
								<td class="angka"><?= $angka($it->ppn) . $persen($it->ppn_persen) ?></td>
								<td class="angka"><b><?= $angka($it->harga_total) ?></b></td>
								<td><?php if ($v2) : $dpp = $it->jumlahharga - $it->nilai_disc; ?><?= $dpp > 0 ? round(($diterima[$it->id] ?? 0) / $dpp * 100, 2) : 0 ?>%<?php else : ?><?= html_escape($it->note) ?><?php endif ?></td>
							</tr>
						<?php endforeach ?>
						<?php if (!$items) : ?><tr><td colspan="10" class="text-center text-muted">Tidak ada item.</td></tr><?php endif ?>
					</tbody>
				</table>
			</div>
			<div class="row">
				<div class="col-sm-6 form-group"><small class="text-muted">Keterangan</small>
					<div><?= (string)$po->note !== '' ? nl2br(html_escape($po->note)) : '-' ?></div>
				</div>
				<div class="col-sm-6">
					<table class="table po-total">
						<tr><td>Sub Total <small class="text-muted">sebelum discount &amp; PPN</small></td><td class="angka"><?= $angka($po->hargatotal) ?></td></tr>
						<?php if ($ada_diskon) : ?><tr><td>Total Discount<?= $persen($po->persen_disc) ?></td><td class="angka"><?= $angka($po->nilai_disc) ?></td></tr><?php endif ?>
						<tr><td>Total PPN<?= $persen($po->total_ppn_persen) ?></td><td class="angka"><?= $angka($po->total_ppn) ?></td></tr>
						<?php if (!$v2) : ?><tr><td>Biaya Kirim</td><td class="angka"><?= $angka($po->taxtotal) ?></td></tr><?php endif ?>
						<tr><td><b>Total Order</b></td><td class="angka"><b style="font-size:16px"><?= html_escape($po->matauang) ?> <?= $angka($po->subtotal) ?></b></td></tr>
					</table>
				</div>
			</div>
		</div>
	</div>

	<div class="po-sec">
		<div class="po-h"><span class="po-n">3</span><b>Term of Payment (TOP)</b></div>
		<div class="po-b table-responsive">
			<table class="table table-bordered">
				<thead>
					<tr class="bg-blue">
						<th style="width:25%">Group TOP</th>
						<th class="text-right" style="width:15%">Progress (%)</th>
						<th class="text-right" style="width:20%">Value</th>
						<th>Keterangan</th>
						<?php if ($v2) : ?><th>Receive Invoice / Payment</th><?php endif ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($results['list_top'] as $t) : ?>
						<tr>
							<td><?= $v2 ? ((int)$t->group_top === 75 ? 'DP' : 'PROGRESS') : html_escape(strtoupper($grup[$t->group_top] ?? $t->group_top)) ?></td>
							<td class="angka"><?= $angka($t->progress) ?></td>
							<td class="angka"><?= $angka($t->nilai) ?></td>
							<td><?= html_escape($t->keterangan) ?></td>
							<?php if ($v2) : $i = $ri_dp[$t->id] ?? null; ?>
								<td><?php if ($i) : ?><?= html_escape($i->id . ' · Inv ' . $i->invoice_no) ?><div class="text-muted"><small><?= isset($dibayar[$i->id]) ? 'Dibayar ' . html_escape($dibayar[$i->id]) : 'Belum dibayar' ?></small></div>
									<?php else : ?><span class="text-muted"><?= (int)$t->group_top === 75 ? 'Belum ditagih' : 'lewat Receive Invoice Umum' ?></span><?php endif ?></td>
							<?php endif ?>
						</tr>
					<?php endforeach ?>
					<?php if (!$results['list_top']) : ?><tr><td colspan="4" class="text-center text-muted">Belum ada TOP.</td></tr><?php endif ?>
				</tbody>
			</table>
			<?php if ($v2) : ?>
				<p><b>Receive Invoice Umum</b><?= $ri_umum ? '' : ': belum ada.' ?></p>
				<?php if ($ri_umum) : ?>
					<table class="table table-bordered">
						<thead><tr><th>No. RI</th><th>Invoice supplier</th><th>Incoming</th><th class="text-right">Potong DP</th><th class="text-right">PPN</th><th class="text-right">Total</th><th>Payment</th></tr></thead>
						<tbody>
							<?php foreach ($ri_umum as $i) : ?>
								<tr><td><?= html_escape($i->id) ?></td><td><?= html_escape($i->invoice_no) ?></td><td><?= html_escape($i->no_incoming) ?></td><td class="angka"><?= $angka($i->potong_dp) ?></td><td class="angka"><?= $angka($i->ppn) ?></td><td class="angka"><?= $angka($i->total) ?></td><td><?= html_escape($dibayar[$i->id] ?? 'Belum dibayar') ?></td></tr>
							<?php endforeach ?>
						</tbody>
					</table>
				<?php endif ?>
				<?php if ($email) : ?>
					<p><b>Riwayat email</b></p>
					<ul><?php foreach ($email as $m) : ?><li><?= html_escape(date('d-M-Y H:i', strtotime($m->created_at)) . ' · ke ' . $m->tujuan . ' · oleh ' . ($m->nm_lengkap ?: '-')) ?></li><?php endforeach ?></ul>
				<?php endif ?>
			<?php endif ?>
		</div>
	</div>
</div>
