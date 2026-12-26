<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log List Outstanding PO. Aksi tulis warisan hanya diberi nama, tanpa rincian. */
return array(
    'writes' => array(
        'update_dtpr' => 'Edit',
        'request_approval' => 'Ajukan',
        'approval' => 'Setujui',
        'delDetail' => 'Hapus',
        'Approved' => 'Setujui',
        'saveNewPenawaran' => 'Tambah',
        'SaveNew' => 'Tambah',
        'SaveEdit' => 'Edit',
        'SaveEditHeader' => 'Edit',
        'saveEditPenawaran' => 'Edit',
        'deletePenawaran' => 'Hapus',
        'saveEditInventory' => 'Edit',
        'saveEditInventorylama' => 'Edit',
        'saveEditInventoryOld' => 'Edit',
    ),
    'reads' => array(
        'index', 'add', 'edit', 'add_pr', 'EditHeader', 'detail', 'editPenawaran', 'View', 'view_asset', 'View_depart', 'viewPenawaran',
        'viewBentuk', 'addPenawaran', 'index_approval', 'AddMaterial', 'CariBentuk', 'CariIdBentuk', 'CariSupplier', 'getemail',
        'HitungTwight', 'getsales', 'getpic', 'cari_thickness', 'cari_density', 'hitung_komisi', 'CariKodeproduk', 'carimsprofit',
        'cari_inven1', 'get_inven2', 'get_inven3', 'get_compotition_new', 'get_compotition', 'get_compotition_old', 'get_dimensi',
        'get_dimensi_old',
    ),
    'prints' => array(
        'PrintH2', 'PrintHeader', 'PrintHeader1',
    ),
    'specs' => function () { return array(); },
);
