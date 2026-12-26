<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Rencana Pembelian Asset. Budget rutin di controller ini hanya diberi nama aksi. */
$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

$save = function (array $ctx) {
    $post = $ctx['post'];
    if (!$post) { return null; }
    if (!empty($post['approve'])) { return ($post['status'] ?? '') === 'Y' ? 'Setujui' : 'Tolak'; }
    return empty($post['id']) ? 'Tambah' : 'Edit';
};

return array(
    'writes' => array('add_asset' => $save, 'add_asset_manage' => $save, 'hapus_asset' => 'Hapus', 'add_rutin' => $posted('Edit'), 'delete' => 'Hapus'),
    'reads' => array('index_rutin', 'server_side_rutin', 'detail_rutin', 'get_add', 'get_spec', 'kompilasi', 'index_asset',
        'index_asset_management', 'server_side_asset', 'server_side_asset_app_manage', 'get_coa'),
    'exports' => array('excel_kompilasi'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        if (!in_array($method, array('add_asset', 'add_asset_manage', 'hapus_asset'), true)) { return array(); }
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };
        $post = $ctx['post'];
        if ($ctx['created']) {
            if (!empty($post['id']) || $method === 'hapus_asset') { return array(); }
            $code = $text($ctx['result']['id'] ?? '');
        } else {
            $code = $text($post['id'] ?? $ctx['args'][0] ?? '');
        }
        $yes = array('1' => 'Disetujui', '0' => 'Belum', 'Y' => 'Disetujui', 'D' => 'Ditolak', 'N' => 'Belum');
        $plan = array(
            'table' => 'asset_planning', 'column' => 'code_plan', 'values' => array($code), 'name' => 'Rencana asset', 'title' => 'code_plan', 'ref' => 'code_plan',
            'fields' => array(
                'nama_asset' => Audit_documents::field('Nama asset'),
                'id_dept' => Audit_documents::field('Departemen', 'text', $labels->departments()),
                'tahun' => Audit_documents::field('Tahun'),
                'bulan' => Audit_documents::field('Bulan'),
                'qty' => Audit_documents::field('Qty', 'number'),
                'budget' => Audit_documents::field('Budget', 'number'),
                'nm_coa' => Audit_documents::field('COA'),
                'keterangan' => Audit_documents::field('Keterangan'),
                'sts_finance' => Audit_documents::field('Approval Finance', 'text', $yes),
                'reject_reason_finance' => Audit_documents::field('Alasan penolakan Finance'),
                'status' => Audit_documents::field('Status', 'text', $yes),
                'reason' => Audit_documents::field('Alasan'),
                'deleted' => Audit_documents::field('Dihapus', 'text', array('Y' => 'Ya', 'N' => 'Tidak')),
            ),
        );
        // Nomor PR Asset dari rencana ini ikut tersambung.
        return array($plan, array('ref' => 'no_pr', 'fields' => array(), 'row' => function ($row) {
            $row['id'] = $row['id'] . '#pr';
            return $row;
        }) + $plan);
    },
);
