<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log PR Asset. Halaman kelola asset di controller yang sama tidak ditautkan dari menu,
 * jadi aksinya hanya diberi nama tanpa rincian.
 */
$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array(
        'add_pr' => $posted('Tambah'),
        'upload_dokumen_pendukung' => 'Upload Lampiran',
        'approve_pr' => function (array $ctx) { return ($ctx['post']['action'] ?? '') === 'D' ? 'Tolak' : 'Setujui'; },
        'reset_pr_asset' => 'Hapus',
        'edit_asset' => 'Edit',
        'generate_asset_manual' => 'Sinkron',
        'add' => $posted('Tambah'), 'add_category' => $posted('Edit'), 'add_asset_coa' => $posted('Edit'),
        'edited' => 'Edit', 'move_asset' => 'Edit', 'delete_asset' => 'Hapus', 'hapus_category' => 'Hapus',
        'hapus_asset_coa' => 'Hapus', 'saved_jurnal' => 'Posting', 'saved_jurnal_erp' => 'Posting',
    ),
    'reads' => array('index', 'data_side', 'modal_view', 'edit', 'view', 'list_center', 'get_jangka_waktu', 'category', 'data_side_category',
        'pr', 'approval_head', 'approval_cost_control', 'approval_management', 'server_side_pr_asset', 'server_side_add_pr_asset',
        'modal_jurnal', 'depreciation', 'data_side_depreciation', 'asset_coa', 'data_side_asset_coa'),
    'exports' => array('download_excel', 'download_excel_all', 'download_excel_all_default'),
    'prints' => array('print_pr_asset'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        if (!in_array($method, array('add_pr', 'upload_dokumen_pendukung', 'approve_pr', 'reset_pr_asset', 'edit_asset', 'print_pr_asset'), true)) {
            return array();
        }
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };
        $post = $ctx['post'];
        if ($method === 'add_pr') {
            $number = $ctx['created'] ? $text($ctx['result']['id'] ?? '') : '';
            $plan = $text($post['code_plan'] ?? '');
        } else {
            if ($ctx['created']) { return array(); }
            $number = $method === 'print_pr_asset' ? $text($ctx['args'][0] ?? '') : $text($post['no_pr'] ?? $post['id_pr'] ?? '');
            // Dicari lewat item PR karena pembatalan mengosongkan no_pr di rencana.
            $plan = $number === '' ? '' : (string) ($labels->row('tran_pr_detail', 'no_pr', $number)['id_barang'] ?? '');
        }

        $planning = array(
            'table' => 'asset_planning', 'column' => 'code_plan', 'values' => array($plan),
            'name' => 'Rencana asset', 'title' => 'nama_asset', 'ref' => 'code_plan',
            'fields' => array(
                'no_pr' => Audit_documents::field('Nomor PR'),
                'nama_asset' => Audit_documents::field('Nama asset'),
                'coa' => Audit_documents::field('COA'),
                'tahun' => Audit_documents::field('Tahun'),
                'bulan' => Audit_documents::field('Bulan'),
                'qty' => Audit_documents::field('Qty', 'number'),
                'budget' => Audit_documents::field('Budget', 'number'),
                'keterangan' => Audit_documents::field('Keterangan'),
            ),
        );
        // Sebelum disimpan PR belum ada; rencana yang dipilih tetap tertaut.
        if ($method === 'add_pr' && !$ctx['created']) { return array($planning); }

        $header = array(
            'tgl_pr' => Audit_documents::field('Tanggal PR'),
            'nm_coa' => Audit_documents::field('COA'),
            'dokumen_pendukung' => Audit_documents::field('Dokumen pendukung'),
        );
        foreach (array('1' => 'Head', '2' => 'Cost Control', '3' => 'Management') as $level => $name) {
            $header['app_status_' . $level] = Audit_documents::field('Approval ' . $name, 'text', array('Y' => 'Disetujui', 'D' => 'Ditolak'));
            $header['app_reason_' . $level] = Audit_documents::field('Alasan ' . $name);
        }
        $specs = array(
            array(
                'table' => 'tran_pr_header', 'column' => 'no_pr', 'values' => array($number),
                'name' => 'PR Asset', 'title' => 'no_pr', 'ref' => 'no_pr', 'fields' => $header,
                'row' => function ($row) {
                    $row['dokumen_pendukung'] = (string) $row['dokumen_pendukung'] !== '' ? 'Ada' : '';
                    return $row;
                },
            ),
            array(
                'table' => 'tran_pr_detail', 'column' => 'no_pr', 'values' => array($number),
                'name' => 'Item', 'title' => 'nm_barang', 'ref' => null,
                'fields' => array(
                    'nm_barang' => Audit_documents::field('Barang'),
                    'qty' => Audit_documents::field('Qty', 'number'),
                    'nilai_pr' => Audit_documents::field('Nilai PR', 'number'),
                    'tgl_dibutuhkan' => Audit_documents::field('Tanggal dibutuhkan'),
                ),
            ),
        );
        // Rencana asset sudah difoto pada panggilan pertama untuk add_pr.
        return $method === 'add_pr' ? $specs : array_merge($specs, array($planning));
    },
);
