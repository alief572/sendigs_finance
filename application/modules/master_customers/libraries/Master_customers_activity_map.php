<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Customer. Layar supplier lama hanya diberi nama aksi. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'saveNewcustomer' => 'Tambah', 'saveEditcustomer' => 'Edit', 'deletelokal' => 'Hapus', 'deleteinternational' => 'Hapus',
        'delDetail' => 'Hapus', 'saveNewCategory' => 'Tambah', 'saveEditCategory' => 'Edit', 'deleteCategory' => 'Hapus',
        'saveNewInternational' => 'Tambah', 'saveEditLocal' => 'Edit', 'saveEditInternational' => 'Edit', 'saveEditinventory' => 'Edit',
        'saveNewinventoryold' => 'Tambah',
    ),
    'reads' => array('index', 'viewCustomer', 'editCustomer', 'EditCategory', 'ViewCategory', 'viewInventory', 'addCustomer', 'addInternational',
        'addCategory', 'getkota'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        $post = $ctx['post'];
        $category = in_array($method, array('saveNewCategory', 'saveEditCategory', 'deleteCategory'), true);
        $customer = in_array($method, array('saveNewcustomer', 'saveEditcustomer', 'deletelokal'), true);
        if (!$category && !$customer) { return array(); }
        $new = $method === 'saveNewCategory' || $method === 'saveNewcustomer';
        // Kode baru dibuat controller; aksi lain mengirim kode di request.
        if ($ctx['created'] !== $new) { return array(); }
        $id = Master_specs::id($new ? ($ctx['result']['id'] ?? '')
            : ($post['id'] ?? $post['id_category_customer'] ?? $post['id_customer'] ?? ''));
        if ($category) {
            return array(Master_specs::record('child_customer_category', 'id_category_customer', $id, 'Kategori customer', 'name_category_customer', array(
                'name_category_customer' => Audit_documents::field('Nama'),
                'customer_code' => Audit_documents::field('Kode customer'),
                'activation' => Audit_documents::field('Status', 'text', array('active' => 'Aktif', 'inactive' => 'Nonaktif')),
            )));
        }
        $account = function ($name) { return Audit_documents::field($name, 'account'); };
        $hidden = function ($name) { return Audit_documents::field($name, 'hidden'); };
        return array(
            Master_specs::record('master_customers', 'id_customer', $id, 'Customer', 'name_customer', array(
                'name_customer' => Audit_documents::field('Nama'),
                'telephone' => $account('Telepon'), 'telephone_2' => $account('Telepon 2'), 'fax' => $account('Fax'), 'email' => $account('Email'),
                'address_office' => $hidden('Alamat kantor'),
                'name_bank' => Audit_documents::field('Bank'), 'no_rekening' => $account('Nomor rekening'),
                'nama_rekening' => Audit_documents::field('Nama rekening'), 'alamat_bank' => $hidden('Alamat bank'),
                'npwp' => $account('NPWP'), 'npwp_name' => Audit_documents::field('Nama NPWP'), 'npwp_address' => $hidden('Alamat NPWP'),
                'payment_term' => Audit_documents::field('Termin pembayaran'),
                'activation' => Audit_documents::field('Status'),
                'deleted' => Audit_documents::field('Dihapus', 'text', Master_specs::yes()),
            )),
            array(
                'table' => 'child_customer_pic', 'column' => 'id_customer', 'values' => array($id), 'name' => 'PIC', 'title' => 'name_pic', 'ref' => null,
                'fields' => array(
                    'name_pic' => Audit_documents::field('Nama'), 'phone_pic' => $account('Telepon'), 'email_pic' => $account('Email'),
                    'position_pic' => Audit_documents::field('Jabatan'),
                ),
            ),
            array(
                'table' => 'child_category_customer', 'column' => 'id_customer', 'values' => array($id), 'name' => 'Kategori', 'title' => 'name_category_customer', 'ref' => null,
                'fields' => array('name_category_customer' => Audit_documents::field('Kategori')),
            ),
        );
    },
);
