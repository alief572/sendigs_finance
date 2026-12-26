<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Employee. Data pribadi disamarkan atau hanya ditandai berubah. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'add' => function (array $ctx) { return $ctx['post'] ? 'Tambah' : null; },
        'edit' => function (array $ctx) { return $ctx['post'] ? 'Edit' : null; },
        'delete' => 'Hapus',
        'addHisfamily' => function (array $ctx) { return $ctx['post'] ? 'Tambah' : null; },
        'family' => function (array $ctx) { return $ctx['post'] ? 'Tambah' : null; },
        'listfamily' => function (array $ctx) { return $ctx['post'] ? 'Tambah' : null; },
    ),
    'reads' => array('index', 'addfamily', 'view', 'getDetail', 'getDept', 'getTitle', 'get_data_employees'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['method'] === 'add' ? '' : ($ctx['args'][0] ?? ''));
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        if (!in_array($ctx['method'], array('add', 'edit', 'delete'), true)) { return array(); }
        $hidden = function ($name) { return Audit_documents::field($name, 'hidden'); };
        return array(Master_specs::record('employees', 'id', $id, 'Employee', 'name', array(
            'name' => Audit_documents::field('Nama'),
            'nik' => Audit_documents::field('NIK', 'account'),
            'company_id' => Audit_documents::field('Company'),
            'department_id' => Audit_documents::field('Departemen', 'text', $labels->departments()),
            'address' => $hidden('Alamat'),
            'email' => Audit_documents::field('Email', 'account'),
            'phone' => Audit_documents::field('Telepon', 'account'),
            'hp' => Audit_documents::field('HP', 'account'),
            'ktp' => Audit_documents::field('KTP', 'account'),
            'npwp' => Audit_documents::field('NPWP', 'account'),
            'no_rekening' => Audit_documents::field('Rekening', 'account'),
            'salary' => $hidden('Gaji'),
            'basic_salary' => $hidden('Gaji pokok'),
        )));
    },
);
