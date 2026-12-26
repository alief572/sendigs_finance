<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log PR Departemen. Simpan dan semua tingkat approval lewat add()/add_finance(). */
$save = function (array $ctx) {
    $post = $ctx['post'];
    if (!$post) { return null; }
    if (!empty($post['approve'])) { return ($post['sts_app'] ?? '') === 'D' ? 'Tolak' : 'Setujui'; }
    return empty($post['id']) ? 'Tambah' : 'Edit';
};

return array(
    'writes' => array('add' => $save, 'add_finance' => $save, 'edit_detail' => 'Edit', 'close_pr' => 'Tutup'),
    'reads' => array('index', 'server_side_non_rutin_approval_head', 'server_side_non_rutin_approval_cost_control',
        'server_side_non_rutin_approval_management', 'server_side_non_rutin_approval_finance', 'get_add', 'approval_head',
        'approval_cost_control', 'approval_management', 'app_pr_dept_finance', 'close_pr_modal', 'get_data_non_rutin'),
    'prints' => array('print_pengajuan_non_rutin'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };
        $post = $ctx['post'];
        $method = $ctx['method'];
        if ($ctx['created']) {
            // Hanya PR baru yang nomornya belum ada sebelum disimpan.
            if ($method !== 'add' || !empty($post['id']) || !empty($post['approve'])) { return array(); }
            $number = $text($ctx['result']['id'] ?? '');
        } elseif ($method === 'edit_detail') {
            $id = $text($post['id'] ?? '');
            $number = $id === '' ? '' : ($labels->row('rutin_non_planning_detail', 'id', $id)['no_pengajuan'] ?? '');
        } elseif ($method === 'print_pengajuan_non_rutin') {
            $number = $text($ctx['args'][0] ?? '');
        } else {
            $number = $text($post[$method === 'close_pr' ? 'no_pengajuan' : 'id'] ?? '');
        }

        $coa = array();
        if (defined('DBACC')) {
            foreach ($labels->lookup(DBACC . '.coa_master', 'no_perkiraan', 'nama') as $code => $name) {
                $coa[$code] = $code . ' - ' . $name;
            }
        }
        $fields = array(
            'project_name' => Audit_documents::field('Project'),
            'id_dept' => Audit_documents::field('Departemen', 'text', $labels->departments()),
            'tingkat_pr' => Audit_documents::field('Tingkat PR', 'text', array('1' => 'Normal', '2' => 'Urgent')),
            'qty' => Audit_documents::field('Total qty', 'number'),
            'harga' => Audit_documents::field('Total estimasi', 'number'),
            'no_pr' => Audit_documents::field('Nomor PR'),
            'document' => Audit_documents::field('Lampiran'),
            'bank_name' => Audit_documents::field('Bank'),
            'bank_account_no' => Audit_documents::field('Nomor rekening', 'account'),
            'bank_account_name' => Audit_documents::field('Nama rekening'),
            'rejected' => Audit_documents::field('Ditolak', 'text', array('1' => 'Ya')),
            'close_pr' => Audit_documents::field('PR ditutup', 'text', array('1' => 'Ya')),
            'close_pr_desc' => Audit_documents::field('Alasan penutupan'),
        );
        foreach (array('1' => 'Head', '2' => 'Cost Control', '3' => 'Management') as $level => $name) {
            $fields['app_' . $level] = Audit_documents::field('Approval ' . $name, 'text', array('1' => 'Disetujui'));
            $fields['sts_reject' . $level] = Audit_documents::field('Penolakan ' . $name, 'text', array('1' => 'Ditolak'));
            $fields['reject_reason' . $level] = Audit_documents::field('Alasan penolakan ' . $name);
            $fields['keterangan_' . $level] = Audit_documents::field('Keterangan ' . $name);
        }
        $header = array(
            'table' => 'rutin_non_planning_header', 'column' => 'no_pengajuan', 'values' => array($number),
            'name' => 'PR Departemen', 'title' => 'no_pengajuan', 'ref' => 'no_pengajuan', 'fields' => $fields,
            'row' => function ($row) {
                // Nama file terenkripsi tidak bermakna; cukup jumlahnya.
                $files = json_decode((string) $row['document'], true);
                $count = is_array($files) ? count($files) : ((string) $row['document'] !== '' ? 1 : 0);
                $row['document'] = $count ? $count . ' berkas' : '';
                return $row;
            },
        );
        return array(
            $header,
            array('ref' => 'no_pr', 'fields' => array(), 'row' => function ($row) {
                $row['id'] = $row['id'] . '#pr';
                return $row;
            }) + $header,
            array(
                // Edit menghapus lalu menyisipkan ulang item, jadi baris dipasangkan lewat nama barang.
                'table' => 'rutin_non_planning_detail', 'column' => 'no_pengajuan', 'values' => array($number),
                'name' => 'Item', 'title' => 'nm_barang', 'ref' => null,
                'fields' => array(
                    'nm_barang' => Audit_documents::field('Barang/jasa'),
                    'spec' => Audit_documents::field('Spesifikasi'),
                    'qty' => Audit_documents::field('Qty', 'number'),
                    'satuan' => Audit_documents::field('Satuan', 'text', $labels->lookup('ms_satuan', 'id', 'code')),
                    'coa' => Audit_documents::field('COA', 'text', $coa),
                    'harga' => Audit_documents::field('Estimasi harga', 'number'),
                    'tanggal' => Audit_documents::field('Tanggal dibutuhkan'),
                    'keterangan' => Audit_documents::field('Keterangan'),
                ),
            ),
        );
    },
);
