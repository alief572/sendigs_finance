<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php $this->load->view('purchase_order/_form_css'); ?>
<div class="box box-primary">
	<div class="box-body">
		<h3 style="margin:0 0 12px">Purchase Order</h3>
		<?php $this->load->view('purchase_order/_po_baca', array('po' => $results['get_po'], 'results' => $results)); ?>
		<div class="text-right">
			<a href="<?= site_url('purchase_order') ?>" class="btn btn-default"><i class="fa fa-reply"></i> Kembali</a>
		</div>
	</div>
</div>
