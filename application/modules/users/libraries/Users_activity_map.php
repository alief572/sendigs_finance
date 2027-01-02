<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log user, hak akses, dan 2FA. Dipakai controller Setting dan Users.
 * Password dan kunci 2FA hanya dicatat sebagai "diubah" / Aktif; isinya tidak pernah disimpan.
 */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

// Method yang baru menulis bila form dikirim.
$submitted = function ($button, $action) {
    return function (array $ctx) use ($button, $action) { return isset($ctx['post'][$button]) ? $action : null; };
};
$confirm = function (array $ctx) { return $ctx['post'] ? 'Konfirmasi password' : null; };

$changed = function (array $ctx) { return $ctx['post'] ? 'Ganti password' : null; };

return array(
    'writes' => array(
        'create' => $submitted('save', 'Tambah'),
        'edit' => $submitted('save', 'Edit'),
        'permission' => $submitted('save', 'Ubah hak akses'),
        'index' => $submitted('delete', 'Hapus'),
        'update_user_permission' => 'Salin hak akses',
        'setup_2fa' => 'Aktifkan 2FA',
        'reset_2fa' => 'Reset 2FA',
        'confirm_setup_2fa' => $confirm,
        'confirm_reset_2fa' => $confirm,
        'ganti_password' => $changed,
    ),
    'reads' => array('get_titles'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        if ($method === 'create') {
            $ids = $ctx['created'] ? array($ctx['result']['id'] ?? '') : array();
        } elseif ($ctx['created']) {
            $ids = array();
        } elseif ($method === 'index') {
            $ids = array_slice((array) ($ctx['post']['checked'] ?? array()), 0, 100);
        } else {
            $ids = array($ctx['args'][0] ?? '');
        }
        $ids = array_values(array_filter(array_map(array('Master_specs', 'id'), $ids), 'strlen'));
        if (!$ids) { return array(); }

        $hris = defined('DBHRIS') ? DBHRIS . '.' : '';
        $specs = array();
        foreach ($ids as $id) {
            $specs[] = Master_specs::record('users', 'id_user', $id, 'User', 'username', array(
                'username' => Audit_documents::field('Username'),
                'nm_lengkap' => Audit_documents::field('Nama lengkap'),
                'department_id' => Audit_documents::field('Departemen', 'text', $labels->lookup($hris . 'departments', 'id', 'name')),
                'title_id' => Audit_documents::field('Jabatan', 'text', $labels->lookup($hris . 'titles', 'id', 'name')),
                'employee_id' => Audit_documents::field('Karyawan', 'text', $labels->lookup($hris . 'employees', 'id', 'name')),
                'kdcab' => Audit_documents::field('Cabang'),
                'st_aktif' => Audit_documents::field('Aktif', 'text', Master_specs::yes()),
                'email' => Audit_documents::field('Email', 'account'),
                'hp' => Audit_documents::field('HP', 'account'),
                'alamat' => Audit_documents::field('Alamat', 'hidden'),
                'kota' => Audit_documents::field('Kota', 'hidden'),
                '_password' => Audit_documents::field('Password', 'hidden'),
                '_2fa' => Audit_documents::field('2FA'),
                'deleted' => Audit_documents::field('Dihapus', 'text', Master_specs::yes()),
            ), function ($row) {
                // Hash dipakai hanya untuk mendeteksi pergantian; nilai aslinya dibuang sebelum dibandingkan.
                $row['_password'] = empty($row['password']) ? '' : hash('sha256', $row['password']);
                $row['_2fa'] = empty($row['ga_secret']) ? 'Nonaktif' : 'Aktif';
                unset($row['password'], $row['ga_secret']);
                return $row;
            });
        }
        if ($method === 'permission') {
            $names = $labels->lookup('permissions', 'id_permission', 'nm_permission');
            $specs[] = array(
                'table' => 'user_permissions', 'column' => 'id_user', 'values' => $ids, 'name' => 'Hak akses', 'title' => '_name', 'ref' => null,
                'key' => 'id_permission', 'fields' => array('_granted' => Audit_documents::field('Diberikan')),
                'row' => function ($row) use ($names) {
                    $row['_name'] = $names[$row['id_permission']] ?? '#' . $row['id_permission'];
                    $row['_granted'] = 'Ya';
                    return $row;
                },
            );
        }
        return $specs;
    },
);
