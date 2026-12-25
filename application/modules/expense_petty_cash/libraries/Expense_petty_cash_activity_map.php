<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Expense Petty Cash: pencatatan (PCP) dan pelaporan (RPC). */
return array(
    'writes' => array(
        'save' => 'save', 'delete' => 'Hapus', 'retry_journal' => 'Sinkron Jurnal',
        'upload_evidence' => 'Upload Lampiran', 'delete_evidence' => 'Hapus Lampiran',
        'create_pelaporan' => 'Tambah', 'submit_pelaporan' => 'Ajukan', 'approve' => 'Setujui', 'reject' => 'Tolak',
    ),
    'reads' => array(
        'index', 'get_data_pencatatan', 'create', 'edit', 'view', 'pelaporan', 'get_data_pelaporan', 'view_pelaporan',
        'confirm_pelaporan', 'approval', 'get_data_approval', 'view_approval', 'get_budget_info', 'get_coa_list',
        'get_petty_cash_list',
    ),
    'prints' => array('print_pelaporan'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        $post = $ctx['post'];
        $int = function ($value) {
            return is_scalar($value) && preg_match('/^[1-9]\d{0,9}$/D', (string) $value) ? (int) $value : 0;
        };
        $money = function ($label) { return Audit_documents::field($label, 'number'); };

        $pencatatan = function (array $ids) use ($labels, $money) {
            return array(
                'table' => 'tr_expense_petty_cash', 'column' => 'id', 'values' => $ids,
                'name' => 'Pencatatan', 'title' => 'no_pencatatan', 'ref' => 'no_pencatatan',
                'fields' => array(
                    'no_pencatatan' => Audit_documents::field('No. pencatatan'),
                    'tanggal' => Audit_documents::field('Tanggal'),
                    'company' => Audit_documents::field('Company'),
                    'request_by' => Audit_documents::field('Request by'),
                    'keterangan' => Audit_documents::field('Keterangan'),
                    'petty_cash_id' => Audit_documents::field('Master petty cash', 'text', $labels->lookup('ms_petty_cash', 'id', 'nama')),
                    'grand_total' => $money('Grand total'),
                    'status' => Audit_documents::field('Status', 'text', array(
                        'draft' => 'Draft', 'waiting approval' => 'Menunggu approval', 'approved' => 'Disetujui', 'reject' => 'Ditolak')),
                    'journal_status' => Audit_documents::field('Status jurnal', 'text', array(
                        'pending' => 'Belum dibuat', 'success' => 'Berhasil', 'failed' => 'Gagal')),
                ),
            );
        };
        $items = function ($id) use ($money) {
            return array(
                'table' => 'tr_expense_petty_cash_detail', 'column' => 'pencatatan_id', 'values' => array($id),
                'name' => 'Item', 'title' => 'pengeluaran', 'ref' => null,
                'fields' => array(
                    'coa_code' => Audit_documents::field('COA'),
                    'pengeluaran' => Audit_documents::field('Pengeluaran'),
                    'spesifikasi' => Audit_documents::field('Spesifikasi'),
                    'jumlah' => $money('Jumlah'),
                    'nominal' => $money('Nominal'),
                    'total' => $money('Total'),
                ),
            );
        };
        $evidence = function ($column, array $values) {
            return array(
                'table' => 'tr_expense_petty_cash_evidence', 'column' => $column, 'values' => $values,
                'name' => 'Lampiran', 'title' => 'original_name', 'ref' => null,
                'fields' => array('original_name' => Audit_documents::field('File')),
            );
        };
        $journal = function (array $numbers) use ($money) {
            return array(
                'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => $numbers,
                'name' => 'Jurnal', 'title' => '_line', 'ref' => null,
                'row' => function ($row) {
                    $row['_line'] = trim($row['no_transaksi'] . ' ' . $row['nm_company'] . ' ' . $row['coa']);
                    return $row;
                },
                'fields' => array('_line' => Audit_documents::field('Baris jurnal'), 'debit' => $money('Debit'), 'kredit' => $money('Kredit')),
            );
        };
        $pelaporan = function ($id) use ($labels, $money) {
            return array(
                'table' => 'tr_pelaporan_petty_cash', 'column' => 'id', 'values' => array($id),
                'name' => 'Pelaporan', 'title' => 'no_pelaporan', 'ref' => 'no_pelaporan',
                'fields' => array(
                    'no_pelaporan' => Audit_documents::field('No. pelaporan'),
                    'company' => Audit_documents::field('Company'),
                    'periode_start' => Audit_documents::field('Periode mulai'),
                    'periode_end' => Audit_documents::field('Periode selesai'),
                    'grand_total' => $money('Grand total'),
                    'status' => Audit_documents::field('Status', 'text', array(
                        'draft' => 'Draft', 'waiting' => 'Menunggu approval', 'approved' => 'Disetujui', 'reject' => 'Ditolak')),
                    'approver_id' => Audit_documents::field('Approver', 'text', $labels->lookup('users', 'id_user', 'nm_lengkap')),
                    'alasan_reject' => Audit_documents::field('Alasan reject'),
                    'saldo_seharusnya' => $money('Saldo seharusnya'),
                    'saldo_petty_cash' => $money('Saldo petty cash'),
                    'selisih_saldo' => $money('Selisih saldo'),
                ),
            );
        };

        // Dokumen yang nomornya baru ada setelah disimpan.
        if ($ctx['created']) {
            if ($method === 'save' && !$int($post['id'] ?? '') && ($id = $int($ctx['result']['id'] ?? ''))) {
                return array($pencatatan(array($id)), $items($id));
            }
            if ($method === 'create_pelaporan' && ($id = $int($ctx['result']['pelaporan_id'] ?? ''))) {
                return array($pelaporan($id), array(
                    'table' => 'tr_pelaporan_petty_cash_detail', 'column' => 'pelaporan_id', 'values' => array($id),
                    'name' => 'Pelaporan', 'title' => '_number', 'ref' => null,
                    'row' => function ($row) use ($labels) {
                        $source = $labels->row('tr_expense_petty_cash', 'id', $row['pencatatan_id']);
                        $row['_number'] = $source['no_pencatatan'] ?? '';
                        return $row;
                    },
                    'fields' => array('_number' => Audit_documents::field('Pencatatan')),
                ));
            }
            return array();
        }

        if ($method === 'create_pelaporan') {
            $ids = array_values(array_filter(array_map($int, is_array($post['pencatatan_ids'] ?? null) ? $post['pencatatan_ids'] : array())));
            return $ids ? array($pencatatan($ids)) : array();
        }

        if ($method === 'delete_evidence') {
            $id = $ctx['args'][0] ?? '';
            if ($id === '' || $id === null || $id === 'undefined') { $id = $post['id'] ?? ''; }
            $name = is_string($post['encrypted_name'] ?? null) ? $post['encrypted_name'] : '';
            if (is_string($id) && $id !== 'undefined' && $id !== '' && !is_numeric($id) && $name === '') { $name = $id; }
            $row = $int($id) ? $labels->row('tr_expense_petty_cash_evidence', 'id', $int($id)) : array();
            if (!$row && $name !== '') { $row = $labels->row('tr_expense_petty_cash_evidence', 'encrypted_name', basename($name)); }
            if (!$row) { return array(); }
            $detail = $labels->row('tr_expense_petty_cash_detail', 'id', $row['detail_id']);
            $specs = $detail ? array($pencatatan(array($detail['pencatatan_id']))) : array();
            $specs[] = $evidence('id', array($row['id']));
            return $specs;
        }

        if (in_array($method, array('save', 'delete', 'retry_journal'), true)) {
            $id = $int($method === 'save' ? ($post['id'] ?? '') : ($ctx['args'][0] ?? ''));
            $number = $id ? (string) ($labels->row('tr_expense_petty_cash', 'id', $id)['no_pencatatan'] ?? '') : '';
            $specs = $number === '' ? array() : array($pencatatan(array($id)));
            if ($number !== '' && $method !== 'retry_journal') { $specs[] = $items($id); }

            if ($method !== 'retry_journal') {
                // Simpan ulang membuat ID lampiran baru; nama file tersimpan yang tetap. Tanpa koma agar
                // subquery tidak dipecah from() milik CI.
                $names = $number === '' ? array() : array_values($labels->lookup(
                    '(SELECT * FROM tr_expense_petty_cash_evidence WHERE detail_id IN'
                    . ' (SELECT id FROM tr_expense_petty_cash_detail WHERE pencatatan_id = ' . $id . ')) evidence_lama',
                    'id', 'encrypted_name'));
                if ($method === 'save') {
                    foreach (is_array($post['evidences'] ?? null) ? $post['evidences'] : array() as $files) {
                        foreach (is_array($files) ? $files : array() as $file) { $names[] = $file['encrypted_name'] ?? ''; }
                    }
                }
                if ($names) { $specs[] = $evidence('encrypted_name', $names); }
            }
            if ($number !== '') { $specs[] = $journal(array($number)); }
            return $specs;
        }

        if (in_array($method, array('submit_pelaporan', 'approve', 'reject', 'print_pelaporan'), true)) {
            $id = $int($ctx['args'][0] ?? '');
            $header = $id ? $labels->row('tr_pelaporan_petty_cash', 'id', $id) : array();
            if (!$header) { return array(); }
            $specs = array($pelaporan($id));
            if ($method === 'print_pelaporan') { return $specs; }

            $members = $labels->lookup(
                '(SELECT * FROM tr_expense_petty_cash WHERE id IN'
                . ' (SELECT pencatatan_id FROM tr_pelaporan_petty_cash_detail WHERE pelaporan_id = ' . $id . ')) anggota',
                'id', 'no_pencatatan');
            if ($members) { $specs[] = $pencatatan(array_keys($members)); }
            if ($method !== 'approve') { return $specs; }

            if ($members) { $specs[] = $journal(array_values($members)); }
            $specs[] = array(
                'table' => 'request_payment', 'column' => 'no_doc', 'values' => array($header['no_pelaporan']),
                'name' => 'Request Payment', 'title' => 'no_doc', 'ref' => null,
                'fields' => array('no_doc' => Audit_documents::field('No. dokumen'), 'jumlah' => $money('Jumlah')),
            );
            if (in_array(strtoupper(trim($header['company'])), array('VUCA', 'SUSTAIN'), true)) {
                try {
                    // Modul penampungnya opsional; tanpa tabelnya rincian lain tetap tercatat.
                    $labels->row('tr_petty_cash_vuca_sustain', 'pelaporan_id', $id);
                    $specs[] = array(
                        'table' => 'tr_petty_cash_vuca_sustain', 'column' => 'pelaporan_id', 'values' => array($id),
                        'name' => 'Payment Hutang', 'title' => 'no_payment_hutang', 'ref' => 'no_payment_hutang',
                        'fields' => array(
                            'no_payment_hutang' => Audit_documents::field('No. payment hutang'),
                            'grand_total' => $money('Jumlah'),
                        ),
                    );
                } catch (RuntimeException $error) {
                    log_message('error', 'Activity log: tabel payment hutang tidak terbaca.');
                }
            }
            return $specs;
        }

        return array();
    },
);
