<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Petty Cash VUCA & Sustain. Satu-satunya aksi tulis di modul ini adalah mengirim hutang
 * ke Request Payment; record dibuat oleh Expense Petty Cash dan dilunasi oleh Pembayaran.
 */
return array(
    'writes' => array('payment_hutang' => 'Proses Payment'),
    'reads' => array('index', 'get_data', 'view', 'confirm_payment'),
    'prints' => array('print_pdf'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = $ctx['args'][0] ?? '';
        if (!is_scalar($id) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $id)) { return array(); }

        if ($ctx['created']) {
            $record = $labels->row('tr_petty_cash_vuca_sustain', 'id', (string) $id);
            if ($ctx['method'] !== 'payment_hutang' || !$record) { return array(); }
            return array(array(
                'table' => 'request_payment', 'column' => 'no_doc', 'values' => array($record['no_payment_hutang']),
                'name' => 'Request Payment', 'title' => 'no_doc', 'ref' => null,
                'fields' => array(
                    'no_doc' => Audit_documents::field('Nomor dokumen'),
                    'keperluan' => Audit_documents::field('Keperluan'),
                    'jumlah' => Audit_documents::field('Jumlah', 'number'),
                    'tanggal' => Audit_documents::field('Tanggal'),
                    'status' => Audit_documents::field('Status', 'text', array('1' => 'Menunggu pembayaran')),
                ),
            ));
        }
        return array(
            array(
                'table' => 'tr_petty_cash_vuca_sustain', 'column' => 'id', 'values' => array((string) $id),
                'name' => 'Payment Hutang', 'title' => 'no_payment_hutang', 'ref' => 'no_payment_hutang',
                'fields' => array(
                    'no_payment_hutang' => Audit_documents::field('No Payment Hutang'),
                    'company' => Audit_documents::field('Company'),
                    'grand_total' => Audit_documents::field('Grand total', 'number'),
                    'status' => Audit_documents::field('Status', 'text',
                        array('draft' => 'Draft', 'waiting payment' => 'Waiting Payment', 'done payment' => 'Paid')),
                ),
            ),
            // Tanpa field: hanya menyambung catatan ke riwayat nomor pelaporan asalnya.
            array(
                'table' => 'tr_petty_cash_vuca_sustain', 'column' => 'id', 'values' => array((string) $id),
                'name' => 'Pelaporan', 'title' => 'no_pelaporan', 'ref' => 'no_pelaporan', 'fields' => array(),
                'row' => function ($row) {
                    // log_refs unik per (tabel, id).
                    $row['id'] .= '#pelaporan';
                    return $row;
                },
            ),
        );
    },
);
