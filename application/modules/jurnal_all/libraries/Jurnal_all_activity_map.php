<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Jurnal All. Semua posting/revisi (invoicing, kwitansi, penerimaan, payment, expense,
 * petty cash, PO, hutang gabungan) lewat sini; controller jurnal lama ikut catatan ini.
 */
return array(
    'writes' => array('save_posting_jurnal' => 'Posting', 'po_post' => 'Posting', 'revisi_jurnal' => 'Revisi'),
    'reads' => array('index', 'get_data_jurnal', 'get_filters', 'get_summary', 'preview', 'legacy'),
    'exports' => array('export_excel'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = $ctx['post']['id'] ?? '';
        // Posting tidak membuat dokumen baru, jadi tidak ada spec tambahan setelah aksi.
        if ($ctx['created'] || !is_scalar($id) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $id)) { return array(); }
        $anchor = $labels->row('tr_jurnal', 'id', (string) $id);
        if (!$anchor) { return array(); }

        $type = (string) $anchor['jenis_transaksi'];
        $keys = array((string) $anchor['no_transaksi']);
        $shown = array();
        // Posting hutang gabungan mengubah voucher lain dalam kelompoknya; yang dikenal user nomor di daftar.
        if ($type === 'Payment Hutang Petty Cash') {
            try {
                $group = get_instance()->Jurnal_all_model->debt_groups(true)->find($id);
                $shown[] = (string) ($group['header']['display_no_transaksi'] ?? $group['header']['no_transaksi'] ?? '');
                $keys = array_values(array_unique(array_merge($keys, array_column($group['members'], 'no_transaksi'))));
            } catch (Throwable $error) {
                log_message('error', 'Activity log: kelompok hutang tidak terbaca.');
            }
        }
        // Jurnal invoicing menyimpan id invoice; yang dikenal user nomor invoicenya.
        if (in_array($type, array('Invoicing', 'Pembatalan Invoice'), true)) {
            $invoice = $labels->row('tr_invoicing', 'id', $keys[0]);
            $shown[] = (string) ($invoice['no_invoice'] ?? '') ?: $keys[0];
        } else {
            $shown = array_merge($shown, $keys);
        }
        // Payment gabungan menyimpan beberapa voucher dalam satu kolom.
        $numbers = array_values(array_unique(array_filter(array_map('trim', explode(',', implode(',', $shown))))));
        $main = $numbers[0] ?? '';
        $title = function ($key) use ($keys, $main) {
            return count($keys) === 1 ? $main : (string) $key;
        };

        // Spec tanpa field: hanya menyambung catatan ke riwayat tiap nomor, yang pertama dokumen utama.
        $specs = array();
        foreach ($numbers as $number) {
            $specs[] = array('table' => 'tr_jurnal', 'column' => 'id', 'values' => array((string) $id), 'name' => 'Jurnal',
                'title' => '_ref', 'ref' => '_ref', 'fields' => array(),
                'row' => function ($row) use ($number) {
                    // log_refs unik per (tabel, id); tiap nomor butuh id sendiri.
                    return array('_ref' => $number, 'id' => $row['id'] . '#' . $number) + $row;
                });
        }
        $specs[] = array(
            'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => $keys, 'name' => 'Jurnal', 'title' => '_line', 'ref' => null,
            'row' => function ($row) use ($type, $title) {
                $status = (string) ($row['sts'] ?? '');
                $row['_status'] = $status === '1' ? 'Sudah posting'
                    : (trim((string) ($row['alasan_revisi'] ?? '')) !== '' ? 'Diminta revisi' : 'Belum posting');
                // Nomor yang sama bisa dipakai jenis jurnal lain; barisnya tidak berubah sehingga tidak tampil.
                $row['_line'] = trim(((string) $row['jenis_transaksi'] === $type ? $title($row['no_transaksi']) : (string) $row['no_transaksi']) . ' ' . $row['coa']);
                return $row;
            },
            'fields' => array(
                '_line' => Audit_documents::field('Baris jurnal'),
                '_status' => Audit_documents::field('Status jurnal'),
                'alasan_revisi' => Audit_documents::field('Alasan revisi'),
            ),
        );
        $specs[] = array(
            'table' => 'tr_jurnal_postings', 'column' => 'no_transaksi', 'values' => $keys, 'name' => 'Posting', 'title' => '_line', 'ref' => null,
            'row' => function ($row) use ($title) {
                $entries = json_decode((string) ($row['accounting_numbers'] ?? ''), true);
                $row['id'] = $row['group_key'];
                $row['_number'] = implode(', ', array_filter(array_column(is_array($entries) ? $entries : array(), 'number')));
                $row['_line'] = $title($row['no_transaksi']);
                return $row;
            },
            'fields' => array('_number' => Audit_documents::field('Nomor jurnal accounting')),
        );
        return $specs;
    },
);
