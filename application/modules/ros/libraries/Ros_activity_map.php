<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log ROS. */
return array(
    'writes' => array(
        'save_ros' => function (array $ctx) { return ($ctx['post']['no_ros'] ?? '') === 'new' ? 'Tambah' : 'Edit'; },
        'del_ros' => 'Hapus',
        'req_payment_ros' => 'Request Payment',
        'add_custom_pembiayaan' => 'Edit',
        'del_custom_pib' => 'Edit',
    ),
    'reads' => array(
        'index', 'add', 'edit', 'view', 'get_po_by_supplier', 'data_side_ros', 'get_no_po_detail', 'hitung_custom_pib',
        'refresh_list_pib',
    ),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };
        $post = $ctx['post'];
        $method = $ctx['method'];
        if ($ctx['created']) {
            if ($method !== 'save_ros' || ($post['no_ros'] ?? '') !== 'new') { return array(); }
            $number = $text($ctx['result']['id'] ?? '');
        } elseif ($method === 'del_custom_pib') {
            $id = $text($post['id'] ?? '');
            $number = $id === '' ? '' : (string) ($labels->row('tr_ros_custom_pib', 'id', $id)['no_ros'] ?? '');
        } else {
            $number = $text($post['no_ros'] ?? '');
            // ROS baru belum punya nomor sebelum disimpan.
            if ($number === 'new') { $number = ''; }
        }
        $header = array(
            'table' => 'tr_ros', 'column' => 'id', 'values' => array($number), 'name' => 'ROS', 'title' => 'id', 'ref' => 'id',
            'fields' => array(
                'no_po' => Audit_documents::field('PO'),
                'nm_supplier' => Audit_documents::field('Supplier'),
                'kurs_pib' => Audit_documents::field('Kurs PIB', 'number'),
                'cost_bm' => Audit_documents::field('Bea masuk', 'number'),
                'cost_ppn' => Audit_documents::field('PPN impor', 'number'),
                'cost_pph' => Audit_documents::field('PPh impor', 'number'),
                'freight_cost' => Audit_documents::field('Freight', 'number'),
                'awb_bl_number' => Audit_documents::field('Nomor AWB/BL'),
                'eta_warehouse' => Audit_documents::field('ETA gudang'),
                'sts' => Audit_documents::field('Request payment', 'text', array('0' => 'Belum', '1' => 'Sudah')),
                'keterangan' => Audit_documents::field('Keterangan'),
            ),
        );
        return array(
            $header,
            array(
                'table' => 'tr_ros_detail', 'column' => 'no_ros', 'values' => array($number), 'name' => 'Item', 'title' => 'nm_barang', 'ref' => null,
                'fields' => array(
                    'nm_barang' => Audit_documents::field('Barang'),
                    'qty_packing_list' => Audit_documents::field('Qty packing list', 'number'),
                    'price_unit' => Audit_documents::field('Harga satuan', 'number'),
                ),
            ),
            array(
                'table' => 'tr_ros_custom_pib', 'column' => 'no_ros', 'values' => array($number), 'name' => 'Biaya', 'title' => 'nm_item_pembiayaan', 'ref' => null,
                'fields' => array(
                    'nm_item_pembiayaan' => Audit_documents::field('Nama biaya'),
                    'nilai_cost' => Audit_documents::field('Nilai', 'number'),
                ),
            ),
        );
    },
);
