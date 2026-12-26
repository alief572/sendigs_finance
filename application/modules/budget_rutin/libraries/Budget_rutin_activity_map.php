<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Budget Stock. */
return array(
    'writes' => array('save_data' => 'Edit'),
    'reads' => array('index', 'get_cost_center', 'get_material', 'get_satuan', 'create', 'kompilasi', 'edit', 'get_data'),
    'exports' => array('download_budget_stock'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['created']) { return array(); }
        $code = $ctx['post']['id'] ?? '';
        // Sama dengan controller: kosong berarti dokumen budget stok bawaan.
        $code = is_scalar($code) && (string) $code !== '' ? (string) $code : 'BR-00002';
        $materials = $labels->lookup('accessories', 'id', 'stock_name');
        return array(
            array(
                'table' => 'budget_rutin_header', 'column' => 'code_budget', 'values' => array($code),
                'name' => 'Budget Stock', 'title' => 'code_budget', 'ref' => 'code_budget',
                'fields' => array('rev' => Audit_documents::field('Revisi ke')),
            ),
            array(
                // Simpan menghapus lalu menyisipkan ulang semua item, jadi baris dipasangkan lewat nama barang.
                'table' => 'budget_rutin_detail', 'column' => 'code_budget', 'values' => array($code), 'name' => 'Barang', 'title' => '_item', 'ref' => null,
                'row' => function ($row) use ($materials) {
                    $row['_item'] = $materials[(string) $row['id_barang']] ?? $row['id_barang'];
                    return $row;
                },
                'fields' => array(
                    'kebutuhan_month' => Audit_documents::field('Kebutuhan per bulan', 'number'),
                    'price_reference' => Audit_documents::field('Harga referensi', 'number'),
                    'total_price' => Audit_documents::field('Total', 'number'),
                    'keterangan' => Audit_documents::field('Keterangan'),
                ),
            ),
        );
    },
);
