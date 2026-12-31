<?php defined('BASEPATH') or exit('No direct script access allowed');
$po = $results['get_po']; ?>
<?php $this->load->view('purchase_order/_form_css'); ?>
<div class="box box-primary">
	<div class="box-body">
		<h3 style="margin:0 0 12px">Purchase Order <span class="badge bg-red">Closed</span></h3>
		<div class="callout callout-danger" style="margin-bottom:12px"><b>Alasan closing:</b> <?= (string)$po->close_po_desc !== '' ? nl2br(html_escape($po->close_po_desc)) : '-' ?></div>
		<?php $this->load->view('purchase_order/_po_baca', array('po' => $po, 'results' => $results)); ?>
		<div class="text-right">
			<a href="<?= site_url('closed_po') ?>" class="btn btn-default"><i class="fa fa-reply"></i> Kembali</a>
		</div>
	</div>
</div>
