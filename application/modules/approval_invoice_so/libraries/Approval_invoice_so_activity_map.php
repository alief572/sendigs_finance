<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Approval Invoicing SO. Dokumennya nomor invoice (tr_invoice_sales.id_invoice). */
return array(
    'writes' => array('approve_invoice' => 'Setujui', 'reject_invoice' => 'Tolak'),
    'reads' => array('index'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = $ctx['post']['id_invoice'] ?? '';
        // Approve/reject tidak membuat dokumen baru.
        if ($ctx['created'] || !is_scalar($id) || trim((string) $id) === '') { return array(); }
        return array(array(
            'table' => 'tr_invoice_sales', 'column' => 'id_invoice', 'values' => array((string) $id),
            'name' => 'Invoice', 'title' => 'id_invoice', 'ref' => 'id_invoice',
            'fields' => array(
                'id_invoice' => Audit_documents::field('No. Invoice'),
                // sts: NULL/kosong = belum diputuskan.
                'sts' => Audit_documents::field('Status approval', 'text', array('' => 'Menunggu approval', '1' => 'Disetujui', '0' => 'Ditolak')),
            ),
        ));
    },
);
