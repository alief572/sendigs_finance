<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Supplier. Kontak, NPWP, dan rekening disamarkan; alamat hanya ditandai berubah. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'add' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'status' => 'Edit',
        'simpan_nilai' => 'Penilaian',
        'hapus' => 'Hapus',
    ),
    'reads' => array('index', 'get_json_supplier', 'edit', 'detail', 'nilai'),
    'exports' => array('excel_report_all'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['post']['id'] ?? '');
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        $account = function ($name) { return Audit_documents::field($name, 'account'); };
        $header = Master_specs::record('new_supplier', 'id', $id, 'Supplier', 'nama', array(
            'kode_supplier' => Audit_documents::field('Kode'),
            'nama' => Audit_documents::field('Nama'),
            'jenis' => Audit_documents::field('Jenis', 'text', array('vendor' => 'Vendor', 'ecom' => 'E-commerce')),
            'pkp' => Audit_documents::field('PKP', 'text', Master_specs::yes()),
            'aktif' => Audit_documents::field('Aktif', 'text', Master_specs::yes()),
            'telp' => $account('Telepon'), 'telp2' => $account('Telepon 2'), 'fax' => $account('Fax'),
            'email' => $account('Email'), 'email2' => $account('Email 2'), 'email3' => $account('Email 3'),
            'contact_person' => Audit_documents::field('Contact person'),
            'contact' => $account('Kontak'),
            'tax_number' => $account('NPWP'),
            'bank_account' => $account('Rekening'),
            'address' => Audit_documents::field('Alamat', 'hidden'),
            'tax_address' => Audit_documents::field('Alamat pajak', 'hidden'),
            'note' => Audit_documents::field('Catatan'),
            'deleted_date' => Audit_documents::field('Dihapus pada'),
        ));
        return array(
            $header,
            array(
                'table' => 'supplier_rekening', 'column' => 'id_supplier', 'values' => array($id), 'optional' => true,
                'name' => 'Rekening', 'title' => 'bank', 'ref' => null,
                'fields' => array(
                    'bank' => Audit_documents::field('Bank'), 'nomor' => $account('Nomor rekening'),
                    'atas_nama' => Audit_documents::field('Atas nama'), 'utama' => Audit_documents::field('Utama', 'text', Master_specs::yes()),
                ),
            ),
            array(
                'table' => 'supplier_penilaian', 'column' => 'id_supplier', 'values' => array($id), 'optional' => true,
                'name' => 'Penilaian', 'title' => 'created_at', 'ref' => null,
                'fields' => array('skor' => Audit_documents::field('Skor'), 'catatan' => Audit_documents::field('Catatan')),
            ),
        );
    },
);
