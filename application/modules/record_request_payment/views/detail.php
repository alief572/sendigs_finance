<?php
$return_url = $this->input->get_post('from') === 'items'
	? site_url('record_request_payment/index?tab=items') : site_url('record_request_payment');
$total_dibayarkan = 0;
foreach ($records as $r) {
	$total_dibayarkan += (float) $r->dibayarkan;
}
?>

<style>
	.detail-head {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		margin-bottom: 16px;
		padding-bottom: 16px;
		border-bottom: 1px solid #E1E5EA;
		flex-wrap: wrap;
		gap: 12px;
	}

	.detail-head .summary {
		display: flex;
		gap: 26px;
	}

	.detail-head .summary .lbl {
		font-size: 11px;
		color: #7C8A99;
	}

	.detail-head .summary .val {
		font-weight: 700;
		font-size: 16px;
	}

	.rec-table thead th {
		background: #3c8dbc;
		color: #fff;
		font-size: 11.5px;
		white-space: nowrap;
	}

	.rec-table tbody td {
		font-size: 12.5px;
		vertical-align: middle;
	}

	.rp-kategori-badge {
		display: inline-block;
		background: #3A4656;
		color: #fff;
		font-size: 10.5px;
		font-weight: 600;
		padding: 3px 9px;
		border-radius: 10px;
	}

	.text-right-imp {
		text-align: right;
	}
</style>

<div class="box">
	<div class="box-body">

		<a href="<?= html_escape($return_url); ?>" class="btn btn-link" style="padding-left:0;">
			&larr; Kembali ke daftar record
		</a>

		<div class="detail-head">
			<div>
				<h3 style="margin:0 0 6px;">Pengajuan <?= html_escape($header->no_pengajuan); ?></h3>
				<div class="text-muted">
					Company: <?= html_escape($header->company_nama ? $header->company_nama : '-'); ?>
					&mdash; diajukan <?= !empty($header->submitted_at) ? date('d-M-Y H:i', strtotime($header->submitted_at)) : '-'; ?>,
					diputuskan <?= !empty($header->decided_at) ? date('d-M-Y H:i', strtotime($header->decided_at)) : '-'; ?>
				</div>
			</div>
			<div class="summary">
				<div class="text-right">
					<div class="lbl">JUMLAH ITEM</div>
					<div class="val"><?= count($records); ?></div>
				</div>
				<?php if (!empty($rp_transfers)): ?>
				<div class="text-right">
					<div class="lbl">JUMLAH TRANSFER</div>
					<div class="val"><?= count($rp_transfers); ?></div>
				</div>
				<?php endif; ?>
				<div class="text-right">
					<div class="lbl">TOTAL DIBAYARKAN</div>
					<div class="val">Rp <?= number_format($total_dibayarkan, 0, ',', '.'); ?></div>
				</div>
			</div>
		</div>

		<?php if (!empty($rp_transfers)): ?>
			<h4>Rincian Transfer <small>&mdash; 1 baris = 1 kali transfer, sama dengan isi Excel Print (Nama, Bank, No. Rek, Jumlah Transfer)</small></h4>
			<div class="table-responsive"><table class="table table-bordered rec-table">
				<thead><tr><th>TRANSFER</th><th>PENERIMA / REKENING TUJUAN</th><th>DOKUMEN</th><th class="text-right-imp">TOTAL DIBAYARKAN</th><th class="text-center">ADMIN</th><th class="text-right-imp">JUMLAH TRANSFER</th><th class="text-right-imp">TOTAL KELUAR BANK</th><th>STATUS BAYAR</th></tr></thead>
				<tbody><?php foreach ($rp_transfers as $group): ?>
					<?php $planned = Rp_transfer_payment::planned($group); ?>
					<tr><td><b>Transfer <?= (int) $group['urutan'] ?></b></td>
						<td><b><?= html_escape($group['nama']) ?></b><br><small><?= html_escape($group['bank'] . ' ' . $group['no_rek']) ?></small></td>
						<td><?= implode('<br>', array_map('html_escape', array_column($group['docs'], 'no_dokumen'))) ?></td>
						<td class="text-right-imp">Rp <?= number_format($planned['net'] / 100, 2, ',', '.') ?></td>
						<td class="text-center"><?= (float) $group['admin'] ? 'Rp ' . number_format($group['admin'], 2, ',', '.') . '<br><small>Ditanggung ' . html_escape(strtolower(Rp_transfer_record::bearer($group['bearer']))) . '</small>' : '-' ?></td>
						<td class="text-right-imp">Rp <?= number_format($planned['transfer'] / 100, 2, ',', '.') ?></td><td class="text-right-imp">Rp <?= number_format($planned['bank'] / 100, 2, ',', '.') ?></td>
						<td><?= $group['status'] === 'paid' ? 'Sudah dibayar<br>' . html_escape($group['id_payment']) : 'Belum dibayar' ?></td>
					</tr>
				<?php endforeach; ?></tbody>
			</table></div>
		<?php endif; ?>
		<div style="overflow-x:auto;">
			<table class="table table-bordered rec-table" style="width:100%;">
				<thead>
					<tr>
						<th>NO. DOKUMEN / KATEGORI</th>
						<?php if (!empty($rp_transfers)): ?><th class="text-center">TRANSFER</th><?php endif; ?>
						<th>REQUEST BY</th>
						<th>KEPERLUAN</th>
						<th class="text-right-imp">DPP</th>
						<th class="text-center">PPN</th>
						<th class="text-center">PPH23</th>
						<th class="text-center">PPH21</th>
						<?php if (empty($rp_transfers)): ?><th class="text-center">ADMIN</th><?php endif; ?>
						<th class="text-right-imp">DIBAYARKAN</th>
						<th class="text-center" style="width:60px;">AKSI</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($records as $r): ?>
						<?php $rpDoc = $rp_doc_transfers[$r->no_dokumen] ?? null; ?>
						<tr>
							<td>
								<span class="rp-kategori-badge"><?= html_escape(strpos((string)$r->no_dokumen, 'RI-') === 0 ? 'PO' : $r->kategori); ?></span><br>
								<b><?= html_escape($r->no_dokumen); ?></b>
							</td>
							<?php if (!empty($rp_transfers)): ?><td class="text-center"><?= $rpDoc ? 'Transfer ' . (int) $rpDoc['group']['urutan'] : '-' ?></td><?php endif; ?>
							<td><?= html_escape($r->request_by); ?><?= $r->company_nama ? ' - ' . html_escape($r->company_nama) : ''; ?></td>
							<td><?= html_escape($rpDoc['keterangan_finance'] ?? $r->keperluan); ?>
								<?php if (!empty($rpDoc['keterangan_finance'])): ?><div class="text-muted">Keterangan asli: <?= html_escape($r->keperluan) ?></div><?php endif; ?>
							</td>
							<td class="text-right-imp"><?= number_format($r->dpp, 0, ',', '.'); ?></td>
							<td class="text-center"><?= ((int) $r->flag_ppn) ? number_format($r->nilai_ppn, 0, ',', '.') : '-'; ?></td>
							<td class="text-center"><?= ((int) $r->flag_pph23) ? number_format($r->nilai_pph, 0, ',', '.') : '-'; ?></td>
							<td class="text-center"><?= ((int) $r->flag_pph21) ? number_format($r->nilai_pph, 0, ',', '.') : '-'; ?></td>
							<?php if (empty($rp_transfers)): ?><td class="text-center"><?= ((int) $r->admin) ? number_format($r->admin, 0, ',', '.') : '-'; ?></td><?php endif; ?>
							<td class="text-right-imp"><?= number_format($r->dibayarkan, 0, ',', '.'); ?></td>
							<td class="text-center">
								<?php if (!empty($rpDoc['has_files']) || !empty($r->print_url)): ?>
									<button type="button" class="btn btn-sm btn-info" title="Print Dokumen" aria-label="Cetak dokumen <?= html_escape($r->no_dokumen) ?>" data-pengajuan="<?= (int) $header->id ?>" data-pdoc="<?= html_escape($r->no_dokumen) ?>"><i class="fa fa-print"></i></button>
									<?php if (!empty($rpDoc['has_files'])): ?><i class="fa fa-paperclip" title="Lampiran tambahan"></i><?php endif; ?>
								<?php else: ?>
									<span class="text-muted" title="Tidak ada dokumen print untuk tipe ini">-</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div style="display:flex;justify-content:space-between;align-items:center;margin-top:18px;padding-top:16px;border-top:1px solid #E1E5EA;">
			<div class="text-muted">Data ini adalah catatan final (snapshot), tidak bisa diubah lagi.</div>
			<div>
				<?php if (!empty($rp_transfers) || !empty($rp_transfer_available)): ?>
				<button type="button" class="btn btn-default" id="rec-detail-pdf" data-id="<?= (int) $header->id ?>" data-no="<?= html_escape($header->no_pengajuan) ?>">
					<i class="fa fa-file-pdf-o"></i> Download Dokumen Pengajuan (PDF)
				</button>
				<?php endif; ?>
				<a href="<?= site_url('record_request_payment/export_excel/' . $header->id); ?>" class="btn btn-primary">
					<i class="fa fa-file-excel-o"></i> Cetak ke Excel
				</a>
			</div>
		</div>

	</div>
</div>
<?php $this->load->view('document_modal'); $this->load->view('pdf_progress'); ?>
<script>
$(function () {
	$('#rec-detail-pdf').on('click', function () {
		var no = String($(this).data('no'));
		window.recDownloadPdf({batches: [String($(this).data('id'))]}, {
			title: 'Dokumen Pengajuan ' + no,
			filename: 'Dokumen_Pengajuan_' + no + '.pdf'
		});
	});
});
</script>
