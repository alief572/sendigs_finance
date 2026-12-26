<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Asset. Jurnal penyusutan dan import hanya diberi nama aksi. */
$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array(
        'saved' => 'Tambah', 'edit' => 'Edit', 'save_import' => 'Import', 'saved_jurnal' => 'Posting', 'InsertJurnal' => 'Posting',
        'add_category' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'hapus_category' => 'Hapus',
    ),
    'reads' => array('index', 'preview_import', 'type', 'data_side', 'data_side_category', 'modal_edit', 'modal_jurnal', 'modal_view', 'modal'),
    'exports' => array('download_import_template'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };
        $method = $ctx['method'];
        $post = $ctx['post'];
        if ($method === 'add_category' || $method === 'hapus_category') {
            // Kategori baru dicari lewat namanya karena id baru ada setelah disimpan.
            $id = $method === 'hapus_category' ? $text($ctx['args'][0] ?? '') : $text($post['id'] ?? '');
            if ($ctx['created'] && ($method !== 'add_category' || $id !== '')) { return array(); }
            return array(array(
                'table' => 'asset_category', 'column' => $ctx['created'] ? 'nm_category' : 'id',
                // Nama disimpan huruf besar oleh controller.
                'values' => array($ctx['created'] ? strtoupper($text($post['nm_category'] ?? '')) : $id),
                'name' => 'Kategori asset', 'title' => 'nm_category', 'ref' => null,
                'fields' => array(
                    'nm_category' => Audit_documents::field('Nama'),
                    'status' => Audit_documents::field('Status', 'text', array('Y' => 'Aktif', 'N' => 'Nonaktif', '1' => 'Aktif', '0' => 'Nonaktif')),
                    'deleted' => Audit_documents::field('Dihapus', 'text', array('Y' => 'Ya', '1' => 'Ya', 'N' => 'Tidak', '0' => 'Tidak')),
                ),
            ));
        }
        if ($method !== 'saved' && $method !== 'edit') { return array(); }
        $asset = function ($column, array $values) use ($labels) {
            return array(
                'table' => 'asset', 'column' => $column, 'values' => $values, 'name' => 'Asset', 'title' => 'kd_asset', 'ref' => 'kd_asset',
                'fields' => array(
                    'nm_asset' => Audit_documents::field('Nama asset'),
                    'nm_category' => Audit_documents::field('Kategori'),
                    'tgl_perolehan' => Audit_documents::field('Tanggal perolehan'),
                    'nilai_asset' => Audit_documents::field('Nilai', 'number'),
                    'depresiasi' => Audit_documents::field('Masa susut (tahun)', 'number'),
                    'value' => Audit_documents::field('Susut per bulan', 'number'),
                    'lokasi_asset' => Audit_documents::field('Departemen', 'text', $labels->departments()),
                    'id_company' => Audit_documents::field('Perusahaan', 'text', defined('DBCNL') ? $labels->lookup(DBCNL . '.kons_tr_company', 'id', 'nm_company') : array()),
                    'deleted' => Audit_documents::field('Dihapus', 'text', array('Y' => 'Ya', 'N' => 'Tidak')),
                ),
            );
        };
        // Kode asset yang ditulis dikirim controller setelah disusun.
        if ($ctx['created']) { return array($asset('kd_asset', (array) ($ctx['result']['kd_asset'] ?? array()))); }
        if ($method === 'saved') { return array(); }
        if (($post['helpa'] ?? '') === 'N') { return array($asset('id', array($text($post['id'] ?? '')))); }
        $prefix = substr($text($post['kd_asset'] ?? ''), 0, 18);
        $codes = array();
        if ($prefix !== '') {
            foreach ($labels->lookup('asset', 'id', 'kd_asset') as $code) {
                if (strpos((string) $code, $prefix) === 0) { $codes[] = (string) $code; }
            }
        }
        return array($asset('kd_asset', $codes));
    },
);
