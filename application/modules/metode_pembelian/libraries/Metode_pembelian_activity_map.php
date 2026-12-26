<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Metode Pembelian. Rincian hanya untuk Pengelompokan PR, satu-satunya aksi tulis layar lama
 * yang ditautkan dari halaman aktif. Centang PR hanya keadaan layar.
 */
$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

require_once __DIR__ . '/Rfq_specs.php';

return array(
    'writes' => array(
        'rfq_save' => 'Tambah', 'rfq_save_spec' => 'Edit', 'rfq_add_supplier' => 'Edit', 'rfq_save_quote' => 'Catat Harga',
        'rfq_no_quote' => 'Edit', 'rfq_close' => 'Tutup Penawaran', 'rfq_reopen' => 'Buka Kembali', 'rfq_submit' => 'Ajukan',
        'rfq_decide' => function (array $ctx) { return ($ctx['post']['aksi'] ?? '') === 'tolak' ? 'Tolak' : 'Setujui'; },
        'save_rfq' => 'Pengelompokan PR',
        'update_rfq' => 'Edit',
        'cancel_sebagian_rfq' => 'Batalkan',
        'hapus_rfq' => 'Hapus',
        'changeSpec' => 'Edit',
        'add_perbandingan' => $posted('Tambah'),
        'modal_pemilihan' => $posted('Edit'),
        'modal_approve' => $posted('Approval'),
        'edit_po_qty' => $posted('Edit'),
        'modal_edit_purchase_order' => $posted('Edit'),
        'modal_approval_po' => $posted('Approval'),
        'expense_non_po' => $posted('Edit'),
        'delete_sebagian_po' => 'Hapus',
        'delete_sebagian_po_new' => 'Hapus',
        'delete_sebagian_po_new_repeat' => 'Hapus',
        'delete_semua_po' => 'Hapus',
        'save_po_top' => 'Edit',
        'receive_invoice_save' => 'Tambah',
        'receive_invoice_top_save' => 'Tambah',
        'request_payment_save' => 'Request Payment',
        'save_close_po' => 'Tutup',
        'repeat_po_process' => 'Repeat PO',
    ),
    'reads' => array(
        'rfq_index', 'rfq_add', 'rfq_view', 'rfq_form_harga', 'rfq_file', 'rfq_banding_index', 'rfq_banding_view', 'rfq_banding_file',
        'rfq_approval_index', 'rfq_approval_view', 'rfq_approval_file',
        'pr', 'server_side_progress_pr', 'modal_detail_pr', 'rfq', 'server_side_rfq', 'add_rfq', 'server_side_list_pr',
        'modal_detail_rfq', 'modal_edit_rfq', 'modal_edit_rfq_print', 'save_checked_rfq', 'perbandingan', 'server_side_perbandingan',
        'modal_detail_perbandingan', 'pengajuan_rfq', 'pengajuan', 'server_side_pengajuan', 'modal_detail_pengajuan',
        'modal_hasil_pengajuan', 'approval', 'server_side_approval', 'modal_detail_approve', 'purchase_order',
        'server_side_purchase_order', 'modal_detail_purchase_order', 'get_add', 'get_kurs', 'modal_po', 'server_side_list_rfq', 'po_top',
        'invoice_receive', 'invoice_receive_top', 'request_payment', 'close_po', 'approval_non_po', 'server_side_app_non_po',
        'app_non_po', 'get_add_non_po', 'approval_po', 'server_side_purchase_order_approve', 'repeat_po', 'server_side_repeat_po',
        'query_data_json_repeat_po', 'view_tracking_pr',
    ),
    'prints' => array(
        'print_rfq', 'print_hasil_pemilihan', 'print_po', 'print_po2xxx', 'print_po2', 'print_request', 'rfq_cetak',
    ),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if (strpos($ctx['method'], 'rfq_') === 0) {
            // rfq_save membuat dokumen baru; aksi lain memakai id di URL.
            if ($ctx['method'] === 'rfq_save') { return $ctx['created'] ? Rfq_specs::document($ctx['result']['id'] ?? '', $labels) : array(); }
            return $ctx['created'] ? array() : Rfq_specs::document($ctx['args'][0] ?? '', $labels);
        }
        if ($ctx['method'] !== 'save_rfq') { return array(); }
        $numbers = array_values((array) ($ctx['post']['check'] ?? array()));
        $method = Audit_documents::field('Metode pembelian', 'text', array('1' => 'PO', '2' => 'Non PO', '3' => 'Direct payment'));
        $source = function ($table, $title, $name) use ($numbers, $method) {
            return array(
                'table' => $table, 'column' => 'no_pr', 'values' => $numbers, 'name' => $name, 'title' => $title, 'ref' => 'no_pr',
                'fields' => array('metode_pembelian' => $method),
            );
        };
        $specs = array(
            $source('rutin_non_planning_header', 'no_pr', 'PR Departemen'),
            $source('tran_pr_header', 'no_pr', 'PR Asset'),
            $source('material_planning_base_on_produksi', 'no_pr', 'PR Stok'),
            array(
                'table' => 'tr_pr_non_po', 'column' => 'no_pr', 'values' => $numbers, 'name' => 'Non PO', 'title' => 'no_non_po', 'ref' => 'no_non_po',
                'fields' => array(
                    'no_pr' => Audit_documents::field('Nomor PR'),
                    'total_pr' => Audit_documents::field('Total PR', 'number'),
                    'nm_pic' => Audit_documents::field('PIC'),
                ),
            ),
        );
        return $ctx['created'] ? array() : $specs;
    },
);
