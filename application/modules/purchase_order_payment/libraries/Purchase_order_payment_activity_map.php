<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Receive Invoice PO. */
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_specs.php';

$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array(
        'save_invoice' => 'Tambah',
        'po_invoice_umum_save' => 'Tambah',
        'po_invoice_dp' => $posted('Tambah'),
    ),
    'reads' => array(
        'po_invoice', 'po_invoice_umum', 'po_invoice_file', 'index', 'checkbx', 'req_app', 'req_inc_app', 'view', 'view_inc',
        'search_inc', 'search_dp', 'search_pro', 'search_ret', 'check_list_inc', 'check_invoice', 'clear_checked_invoice',
        'checkCheckedInv', 'rec_invoice_btn',
    ),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        if (!in_array($method, array('save_invoice', 'po_invoice_dp', 'po_invoice_umum_save'), true)) { return array(); }
        $post = $ctx['post'];
        $list = function ($value) { return is_scalar($value) ? array_map('trim', explode(',', (string) $value)) : array(); };
        if (!$ctx['created'] && $method === 'po_invoice_dp') {
            $top = $labels->row('tr_top_po', 'id', (int) ($post['id_top'] ?? 0));
            return array(Po_specs::header('no_po', array((string) ($top['no_po'] ?? '')), $labels, array(
                'po_inv_create' => Audit_documents::field('Invoice diterima', 'text', array('1' => 'Ya')),
            )));
        }
        if (!$ctx['created'] && $method === 'po_invoice_umum_save') {
            $incoming_id = (int) ($post['id_incoming'] ?? 0);
            // Invoice Umum hanya membawa id incoming; PO-nya dicari supaya muncul di riwayat PO.
            $numbers = $labels->lookup('tr_po_incoming_po', 'id', 'no_po');
            $mine = array_keys(array_map('intval', $labels->lookup('tr_po_incoming_po', 'id', 'id_incoming')), $incoming_id, true);
            return array(
                array(
                    'table' => 'tr_po_incoming', 'column' => 'id', 'values' => array((string) $incoming_id),
                    'name' => 'Incoming', 'title' => 'no_incoming', 'ref' => 'no_incoming', 'fields' => array(),
                ),
                Po_specs::header('no_po', array_values(array_intersect_key($numbers, array_flip($mine))), $labels, array()),
            );
        }
        if (!$ctx['created']) {
            // DP mengirim nomor PO di nomor_po; incoming mengirim nomor PO di no_po dan nomor incoming di nomor_po.
            $numbers = array_merge($list($post['no_po'] ?? ''), $list($post['nomor_po'] ?? ''));
            $incoming = function ($table) use ($list, $post) {
                return array(
                    'table' => $table, 'column' => 'kode_trans', 'values' => $list($post['nomor_po'] ?? ''),
                    'name' => 'Incoming', 'title' => 'kode_trans', 'ref' => 'kode_trans',
                    'fields' => array('inc_inv_create' => Audit_documents::field('Invoice diterima', 'text', array('1' => 'Ya'))),
                );
            };
            return array(
                Po_specs::header('no_surat', $numbers, $labels, array(
                    'po_inv_create' => Audit_documents::field('Invoice diterima', 'text', array('1' => 'Ya')),
                    'uang_muka' => Audit_documents::field('Uang muka', 'number'),
                )),
                $incoming('tr_incoming_check'), $incoming('warehouse_adjustment'),
            );
        }
        $id = (string) ($ctx['result']['id'] ?? '');
        $invoice = array(
            'table' => 'tr_invoice_po', 'column' => 'id', 'values' => array($id),
            'name' => 'Invoice PO', 'title' => 'id', 'ref' => 'id',
            'fields' => array(
                'invoice_no' => Audit_documents::field('Nomor invoice supplier'),
                'invoice_date_real' => Audit_documents::field('Tanggal invoice'),
                'invoice_date' => Audit_documents::field('Tanggal terima'),
                'notes' => Audit_documents::field('Notes'),
                'nm_supplier' => Audit_documents::field('Supplier'),
                'no_po' => Audit_documents::field('PO / incoming'),
                'value_dp' => Audit_documents::field('Nilai DP', 'number'),
                'nilai_ppn' => Audit_documents::field('PPN', 'number'),
                'total_invoice' => Audit_documents::field('Total invoice', 'number'),
                'bank' => Audit_documents::field('Bank'),
                'no_bank' => Audit_documents::field('Nomor rekening', 'account'),
            ),
        );
        return array(
            $invoice,
            array(
                'table' => 'tr_po_invoice_detail', 'column' => 'id_invoice', 'values' => array($id), 'optional' => true,
                'name' => 'Rincian', 'title' => 'no_po', 'ref' => null,
                'fields' => array(
                    'nilai' => Audit_documents::field('DPP', 'number'),
                    'potong_dp' => Audit_documents::field('Potong DP', 'number'),
                    'ppn' => Audit_documents::field('PPN', 'number'),
                    'total' => Audit_documents::field('Total', 'number'),
                ),
            ),
            array('ref' => 'invoice_no', 'fields' => array(), 'row' => function ($row) {
                $row['id'] = $row['id'] . '#inv';
                return $row;
            }) + $invoice,
            array(
                'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => array($id),
                'name' => 'Jurnal', 'title' => 'coa', 'ref' => null,
                'fields' => array(
                    'coa' => Audit_documents::field('COA'),
                    'debit' => Audit_documents::field('Debit', 'number'),
                    'kredit' => Audit_documents::field('Kredit', 'number'),
                ),
            ),
            array(
                'table' => 'tr_expense', 'column' => 'no_doc', 'values' => array($id),
                'name' => 'Pengajuan bayar', 'title' => 'no_doc', 'ref' => null,
                'fields' => array(
                    'jumlah' => Audit_documents::field('Jumlah', 'number'),
                    'informasi' => Audit_documents::field('Informasi'),
                ),
            ),
        );
    },
);
