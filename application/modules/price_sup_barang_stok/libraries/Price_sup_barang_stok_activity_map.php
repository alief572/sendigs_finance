<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log harga supplier barang stok: pengajuan dan hapus. Dipakai juga oleh peta approval-nya. */
require_once dirname(__DIR__, 3) . '/libraries/Audit_documents.php';

return array(
    'writes' => array(
        'save_data' => function (array $ctx) { return ($ctx['post']['type'] ?? '') === 'edit' ? 'Edit' : 'Tambah'; },
        'delete_data' => 'Hapus',
    ),
    'reads' => array('index', 'get_data', 'add', 'edit', 'view', 'history', 'get_history_data', 'get_evidence_modal'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $no_doc = $ctx['post']['no_doc'] ?? '';
        // Nomor dokumen sudah ada di request, jadi tidak ada spec tambahan sesudah simpan.
        if ($ctx['created'] || !is_string($no_doc) || $no_doc === '') { return array(); }
        $items = $labels->lookup('accessories', 'id', 'stock_name');
        $table = 'tr_price_sup_barang_stok_';
        $number = function ($label) { return Audit_documents::field($label, 'number'); };
        $spec = function ($suffix, $name, $title, $ref, $key, array $fields) use ($table, $no_doc) {
            return array('table' => $table . $suffix, 'column' => 'no_doc', 'values' => array($no_doc), 'name' => $name,
                'title' => $title, 'ref' => $ref, 'key' => $key, 'fields' => $fields);
        };
        $specs = array(
            $spec('header', 'Price supplier', 'no_doc', 'no_doc', 'id', array(
                'no_doc' => Audit_documents::field('Nomor'),
                'tanggal_doc' => Audit_documents::field('Tanggal'),
                'id_category' => Audit_documents::field('Kategori', 'text', $labels->lookup('accessories_category', 'id', 'nm_category')),
                'status' => Audit_documents::field('Status', 'text', array('0' => 'Waiting Approval', '1' => 'Disetujui', '2' => 'Ditolak')),
                'note' => Audit_documents::field('Catatan'),
                'rejected_reason' => Audit_documents::field('Alasan penolakan'),
            )),
            // Simpan ulang membuat baris baru, jadi pasangannya memakai id barang.
            $spec('detail', 'Barang', 'id_barang', null, 'id_barang', array(
                'id_barang' => Audit_documents::field('Barang', 'text', $items),
                'price_ref_new' => $number('Harga baru'),
                'price_ref_high_new' => $number('Harga tertinggi baru'),
                'expired' => Audit_documents::field('Berlaku (bulan)'),
                'note' => Audit_documents::field('Catatan'),
                'price_ref_use_after' => $number('Harga dipakai'),
                'price_ref_expired_use_after' => Audit_documents::field('Berlaku dipakai (bulan)'),
            )),
            $spec('files', 'Lampiran', 'file_name', null, 'id', array('file_name' => Audit_documents::field('Nama file'))),
        );
        if ($ctx['method'] === 'process_approval') {
            // Approval juga mengubah harga di master barang.
            $numbers = $labels->lookup($table . 'detail', 'id', 'no_doc');
            $ids = array_intersect_key($labels->lookup($table . 'detail', 'id', 'id_barang'), array_flip(array_keys($numbers, $no_doc)));
            $specs[] = array('table' => 'accessories', 'column' => 'id', 'values' => array_values($ids), 'name' => 'Master barang',
                'title' => 'id', 'ref' => null, 'fields' => array(
                    'id' => Audit_documents::field('Barang', 'text', $items),
                    'price_ref' => $number('Harga referensi'),
                    'price_ref_high' => $number('Harga referensi tertinggi'),
                    'price_ref_use' => $number('Harga dipakai'),
                    'price_ref_expired_use' => Audit_documents::field('Berlaku (bulan)'),
                ));
        }
        return $specs;
    },
);
