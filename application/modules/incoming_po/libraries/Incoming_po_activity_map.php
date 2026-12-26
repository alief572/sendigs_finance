<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Incoming PO alur versi 2. */
return array(
    'writes' => array('save' => 'Tambah'),
    'reads' => array('index', 'add', 'file'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if (!$ctx['created']) { return array(); }
        $id = (string) (int) ($ctx['result']['id'] ?? 0);
        $number = (string) ($ctx['result']['no'] ?? '');
        $lines = array(
            'table' => 'tr_po_incoming_po', 'column' => 'id_incoming', 'values' => array($id), 'name' => 'PO', 'title' => '_po', 'ref' => '_po',
            'row' => function ($row) use ($labels) {
                $row['_po'] = $labels->row('tr_purchase_order', 'no_po', $row['no_po'])['no_surat'] ?? $row['no_po'];
                return $row;
            },
            'fields' => array(
                'mode' => Audit_documents::field('Penerimaan', 'text', array('penuh' => 'Penuh', 'partial' => 'Partial')),
                'nilai' => Audit_documents::field('Nilai diterima', 'number'),
                'potong_dp' => Audit_documents::field('Potong DP', 'number'),
                'coa_debit' => Audit_documents::field('COA'),
            ),
        );
        return array(
            array(
                'table' => 'tr_po_incoming', 'column' => 'id', 'values' => array($id), 'name' => 'Incoming', 'title' => 'no_incoming', 'ref' => 'no_incoming',
                'fields' => array(
                    'tanggal' => Audit_documents::field('Tanggal'),
                    'pic' => Audit_documents::field('PIC penerima'),
                    'dokumen_nama' => Audit_documents::field('Dokumen'),
                    'catatan' => Audit_documents::field('Catatan'),
                ),
            ),
            $lines,
            array(
                // Jurnal Incoming disimpan per PO dengan nomor "<incoming>#<no_po>".
                'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'name' => 'Jurnal', 'title' => 'coa', 'ref' => null,
                'values' => array_map(function ($no_po) use ($number) { return $number . '#' . $no_po; }, array_keys((array) ($ctx['post']['po'] ?? array()))),
                'fields' => array(
                    'coa' => Audit_documents::field('COA'),
                    'debit' => Audit_documents::field('Debit', 'number'),
                    'kredit' => Audit_documents::field('Kredit', 'number'),
                ),
            ),
        );
    },
);
