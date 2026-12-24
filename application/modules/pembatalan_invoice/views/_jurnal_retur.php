<?php $posted = $jurnal && (string) $jurnal[0]['sts'] === '1'; ?>
<dl class="pp-meta">
    <div><dt>No Pengajuan</dt><dd><?= html_escape($h['no_doc']) ?></dd></div>
    <div><dt>No Invoice</dt><dd><?= html_escape($h['no_invoice']) ?></dd></div>
    <div><dt>No Jurnal</dt><dd><?= html_escape($h['no_jurnal']) ?></dd></div>
    <div><dt>Status</dt><dd class="<?= $posted ? 'text-green' : '' ?>"><?= $posted ? 'Sudah diposting' : 'Pending di Jurnal All' ?></dd></div>
    <div class="span2"><dt>Customer</dt><dd><?= html_escape($h['nm_customer']) ?></dd></div>
    <div><dt>Company</dt><dd><?= html_escape($h['nm_company']) ?></dd></div>
    <div><dt>Tgl Jurnal</dt><dd><?= date('d-m-Y', strtotime($h['tgl_jurnal_retur'])) ?></dd></div>
</dl>
<?php $this->load->view('pembatalan_invoice/_jurnal', ['lines' => $jurnal, 'tanggal' => $h['tgl_jurnal_retur'], 'company' => $h['nm_company']]) ?>
