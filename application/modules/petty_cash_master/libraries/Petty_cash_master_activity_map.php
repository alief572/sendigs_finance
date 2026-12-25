<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Petty Cash. Master tidak bernomor dokumen, jadi riwayatnya memakai nama master. */
return array(
    'writes' => array('save' => 'save', 'delete' => 'Hapus'),
    'reads' => array('index', 'create', 'edit', 'view', 'get_data'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = $ctx['method'] === 'delete' ? ($ctx['args'][0] ?? '') : ($ctx['post']['id'] ?? '');
        if ($ctx['created']) {
            // Hanya simpan master baru yang membuat baris baru.
            if ($ctx['method'] !== 'save' || !empty($ctx['post']['id'])) { return array(); }
            $id = $ctx['result']['id'] ?? '';
        }
        if (!is_scalar($id) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $id)) { return array(); }

        $coa = array();
        if (defined('DBACC')) {
            foreach ($labels->lookup(DBACC . '.coa_master', 'no_perkiraan', 'nama') as $code => $name) {
                $coa[$code] = $code . ' - ' . $name;
            }
        }
        return array(
            array(
                'table' => 'ms_petty_cash', 'column' => 'id', 'values' => array((string) $id),
                'name' => 'Master Petty Cash', 'title' => '_title', 'ref' => 'nama',
                'row' => function ($row) {
                    // Ganti nama menautkan nama lama dan baru; log_refs butuh id berbeda untuk keduanya.
                    $row['id'] = $row['id'] . '#' . substr(md5((string) $row['nama']), 0, 8);
                    return $row;
                },
                'fields' => array(
                    'nama' => Audit_documents::field('Nama'),
                    'keterangan' => Audit_documents::field('Keterangan'),
                    'coa_petty_cash' => Audit_documents::field('COA Petty Cash', 'text', $coa),
                    'total_budget' => Audit_documents::field('Total budget', 'number'),
                ),
            ),
            array(
                'table' => 'ms_petty_cash_detail', 'column' => 'petty_cash_id', 'values' => array((string) $id),
                'name' => 'Detail', 'title' => '_line', 'ref' => null,
                // Edit menghapus lalu menyisipkan ulang detail, jadi baris dipasangkan lewat COA + jenis.
                'row' => function ($row) {
                    $row['_line'] = trim($row['coa_code'] . ' ' . $row['jenis_pengeluaran']);
                    return $row;
                },
                'fields' => array(
                    'coa_code' => Audit_documents::field('COA', 'text', $coa),
                    'jenis_pengeluaran' => Audit_documents::field('Jenis pengeluaran'),
                    'nominal' => Audit_documents::field('Nominal', 'number'),
                ),
            ),
        );
    },
);
