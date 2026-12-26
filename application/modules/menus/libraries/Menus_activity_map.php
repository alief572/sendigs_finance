<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Menu, beserta permission yang ikut terbentuk atau terhapus. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'save_data_Menus' => function (array $ctx) { return ($ctx['post']['type'] ?? '') === 'edit' ? 'Edit' : 'Tambah'; },
        'hapus_Menus' => 'Hapus',
    ),
    'reads' => array('index', 'create', 'edit', 'modalAdd_Permission'),
    'exports' => array('downloadExcel'),
    'prints' => array('print_request'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $edit = ($ctx['post']['type'] ?? '') === 'edit';
        $delete = $ctx['method'] === 'hapus_Menus';
        $add = $ctx['method'] === 'save_data_Menus' && !$edit;
        // Menu baru belum ada sebelum disimpan; aksi lain hanya perlu dibaca lewat id yang dikirim.
        if ($ctx['created'] !== $add) { return array(); }
        $id = Master_specs::id($add ? ($ctx['result']['id'] ?? '') : ($delete ? ($ctx['args'][0] ?? '') : ($ctx['post']['id'] ?? '')));
        if ($id === '') { return array(); }

        $titles = $labels->lookup('menus', 'id', 'title');
        $specs = array(Master_specs::record('menus', 'id', $id, 'Menu', 'title', array(
            'title' => Audit_documents::field('Judul'),
            'link' => Audit_documents::field('Link'),
            'icon' => Audit_documents::field('Ikon'),
            'target' => Audit_documents::field('Target'),
            'group_menu' => Audit_documents::field('Grup'),
            'parent_id' => Audit_documents::field('Menu induk', 'text', array('0' => '-') + $titles),
            'permission_id' => Audit_documents::field('Permission', 'text', $labels->lookup('permissions', 'id_permission', 'nm_permission')),
            'status' => Audit_documents::field('Aktif', 'text', Master_specs::yes()),
            'order' => Audit_documents::field('Urutan'),
        )));
        if ($add || $delete) {
            $title = (string) ($add ? ($ctx['post']['title'] ?? '') : ($titles[$id] ?? ''));
            // Menu lain berjudul sama sudah punya permission bernama sama; hanya milik menu baru yang ditampilkan.
            $first = $add ? (int) ($labels->lookup('menus', 'id', 'permission_id')[$id] ?? 0) : 0;
            $specs[] = array(
                'table' => 'permissions', 'column' => $add ? 'id_permission' : 'nm_menu',
                'values' => $add ? ($first ? range($first, $first + 3) : array()) : array($title),
                'name' => 'Permission', 'title' => 'nm_permission', 'ref' => null, 'key' => 'id_permission',
                'fields' => array('nm_permission' => Audit_documents::field('Nama')),
            );
        }
        return $specs;
    },
);
