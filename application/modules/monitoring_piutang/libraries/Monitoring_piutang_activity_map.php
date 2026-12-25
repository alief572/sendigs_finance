<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Monitoring Piutang: hanya membaca data; yang dicatat ekspor dan cetak surat konfirmasi. */
return array(
    'reads' => array('index', 'data', 'list_data', 'rekap_data', 'detail', 'bukti'),
    'exports' => array('export'),
    'prints' => array('surat'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = $ctx['args'][0] ?? '';
        if ($ctx['method'] !== 'surat' || !is_scalar($id) || trim((string) $id) === '') { return array(); }
        $id = trim((string) $id);
        $invoice = $labels->row('tr_invoicing', 'id', $id);
        $number = trim((string) ($invoice['no_invoice'] ?? ''));
        if ($number === '') { return array(); }
        return array(array('table' => 'tr_invoicing', 'column' => 'id', 'values' => array($id), 'name' => 'Invoice',
            'title' => 'no_invoice', 'ref' => 'no_invoice', 'fields' => array()));
    },
);
