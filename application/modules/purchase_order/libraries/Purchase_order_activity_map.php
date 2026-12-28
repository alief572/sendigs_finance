<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Purchase Order. Pilihan centang PR hanya keadaan layar, jadi diperlakukan sebagai baca. */
require_once __DIR__ . '/Po_specs.php';

return array(
    'writes' => array(
        'SaveNew' => 'Tambah',
        'SaveEditPO' => 'Edit',
        'SaveEdit' => 'Edit',
        'close_po' => 'Tutup',
        'Approved' => 'Setujui',
        'po_input_notes' => 'Edit',
        'delDetail' => 'Hapus',
        'saveNewPenawaran' => 'Tambah',
        'SaveEditHeader' => 'Edit',
        'saveEditPenawaran' => 'Edit',
        'deletePenawaran' => 'Hapus',
        'saveEditInventory' => 'Edit',
        'saveEditInventorylama' => 'Edit',
        'saveEditInventoryOld' => 'Edit',
        'po_edit_save' => 'Edit',
        'po_create_save' => 'Tambah',
        'po_setting_save' => 'Edit',
        'po_email_kirim' => 'Kirim Email',
    ),
    'reads' => array(
        'po_lampiran', 'po_email_form', 'po_edit', 'po_create', 'po_setting', 'index', 'add', 'edit', 'Lihat', 'add_pr', 'CariKurs', 'EditHeader',
        'detail', 'editPenawaran', 'View', 'viewPenawaran', 'viewBentuk', 'addPenawaran', 'AddMaterial', 'AddMaterial_Direct',
        'LockMatrial', 'CariPrice', 'CariPPN', 'HitungHarga', 'UbahImport', 'TotalWeight', 'CariIdMaterial', 'HitungUP', 'Hitjumlah',
        'CariNamaMaterial', 'CariDescripitionMaterial', 'CariPanjangMaterial', 'CariLebarMaterial', 'FormInputKurs', 'CariQtyMaterial',
        'CariweightMaterial', 'CariTweightMaterial', 'CariWidthMaterial', 'CariIdBentuk', 'CariSupplier', 'CariTHarga', 'CariTDiskon',
        'CariTPajak', 'CariTSum', 'CariMinHarga', 'CariMinDiskon', 'CariMinPajak', 'CariMinSum', 'HitungTwight', 'getsales', 'getpic',
        'cari_thickness', 'cari_density', 'hitung_komisi', 'carimsprofit', 'cari_inven1', 'get_inven2', 'get_inven3',
        'get_compotition_new', 'get_dimensi', 'get_compotition_old', 'get_dimensi_old', 'get_compotition', 'CariLokasi', 'getDateExp',
        'getPR', 'addPurchaseOrder', 'proses', 'add_checked_pr', 'del_checked_pr', 'clear_checked_pr', 'process_do', 'view_po',
        'add_top_po', 'close_po_modal',
    ),
    'prints' => array(
        'PrintH', 'PrintH2', 'PrintH3', 'PrintHeader', 'PrintHeader1', 'po_cetak',
    ),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        if ($method === 'po_setting_save') {
            return $ctx['created'] ? array() : array(array(
                'table' => 'tr_po_coa_setting', 'column' => 'jenis_pr', 'values' => array('stok', 'departemen', 'asset'),
                'name' => 'COA Incoming', 'title' => 'jenis_pr', 'ref' => null, 'fields' => array('coa' => Audit_documents::field('COA')),
            ));
        }
        if ($method === 'po_email_kirim' || $method === 'po_edit_save') {
            if ($ctx['created']) { return array(); }
            $specs = Po_specs::document($ctx['post']['no_po'] ?? '', $labels);
            if ($method === 'po_email_kirim') {
                $specs[] = array(
                    'table' => 'tr_po_email', 'column' => 'no_po', 'values' => array((string) ($ctx['post']['no_po'] ?? '')), 'optional' => true,
                    'name' => 'Email', 'title' => 'created_at', 'ref' => null, 'fields' => array('tujuan' => Audit_documents::field('Dikirim ke')),
                );
            }
            return $specs;
        }
        if ($method === 'po_cetak') { return $ctx['created'] ? array() : Po_specs::document($ctx['args'][0] ?? '', $labels); }
        if ($method === 'SaveNew' || $method === 'po_create_save') {
            // Nomor PO baru ada setelah disimpan.
            return $ctx['created'] ? Po_specs::document($ctx['result']['id'] ?? '', $labels) : array();
        }
        if ($ctx['created'] || !in_array($method, array('SaveEditPO', 'SaveEdit', 'close_po', 'po_input_notes', 'Approved', 'PrintH'), true)) {
            return array();
        }
        $number = in_array($method, array('Approved', 'PrintH'), true) ? ($ctx['args'][0] ?? '') : ($ctx['post']['no_po'] ?? '');
        return Po_specs::document($number, $labels);
    },
);
