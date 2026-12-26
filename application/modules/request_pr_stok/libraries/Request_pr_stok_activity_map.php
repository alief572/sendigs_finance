<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Pr_stock_specs.php';

/** Peta Activity Log PR Stok. */
return array(
    'writes' => array(
        'save_reorder_all' => 'Tambah', 'save_reorder_change' => 'Edit', 'save_reorder_change_date' => 'Edit',
        'clear_update_reorder' => 'Edit', 'auto_update_rutin' => 'Edit', 'process_update_all' => 'Edit',
        'edit_detail' => 'Edit', 'del_detail' => 'Edit', 'add_stok' => 'Edit', 'close_pr' => 'Tutup',
    ),
    'reads' => array('index', 'data_side_approval_pr_material', 'add', 'add_new', 'server_side_reorder_point', 'server_side_reorder_point_new',
        'detail_planning', 'edit_planning', 'refresh_pr_detail', 'check_inputed_qty_stock', 'close_pr_modal', 'hitung_budget', 'hitung_pengajuan'),
    'prints' => array('PrintH2'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        $post = $ctx['post'];
        if ($method === 'save_reorder_all') {
            return $ctx['created'] ? Pr_stock_specs::document($ctx['result']['so_number'] ?? '', $labels) : array();
        }
        if ($ctx['created']) { return array(); }
        if ($method === 'save_reorder_change') { return array(Pr_stock_specs::materials('id', $post['id_material'] ?? '')); }
        if ($method === 'save_reorder_change_date') { return array(Pr_stock_specs::materials('id_category', $post['id_category'] ?? '')); }
        if ($method === 'clear_update_reorder' || $method === 'auto_update_rutin') {
            return array(Pr_stock_specs::materials('id_category', $ctx['args'][0] ?? ''));
        }
        if ($method === 'edit_detail' || $method === 'del_detail') {
            $id = $post['id'] ?? '';
            $item = is_scalar($id) && $id !== '' ? $labels->row('material_planning_base_on_produksi_detail', 'id', $id) : array();
            return Pr_stock_specs::document($item['so_number'] ?? '', $labels);
        }
        return Pr_stock_specs::document($method === 'PrintH2' ? ($ctx['args'][0] ?? '') : ($post['so_number'] ?? ''), $labels);
    },
);
