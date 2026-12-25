<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Pengajuan Pembayaran Periodik (pengajuan, tutup item, hapus batch, approval).
 * Riwayat tersambung ke nomor batch, nomor item, dan nomor item asal revisi.
 */
return array(
    'writes' => array('save_data' => 'save', 'hapus_data' => 'Hapus', 'close_item' => 'Tutup', 'save_decision' => 'Approval'),
    'reads' => array('get_user_department', 'index', 'data_list', 'create', 'edit', 'view', 'app_list', 'app_data', 'proses', 'download_doc'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };
        $method = $ctx['method'];
        $id = $text($ctx['post']['id'] ?? '');
        $item = '';
        $batch = '';
        // Hanya batch baru yang belum punya nomor sebelum aksi.
        if ($ctx['created']) {
            if ($method !== 'save_data' || $id !== '') { return array(); }
            $batch = $text($ctx['result']['no_doc'] ?? '');
        } elseif ($method === 'hapus_data') {
            $batch = $text($ctx['args'][0] ?? '');
        } elseif ($method === 'close_item') {
            $item = $text($ctx['post']['no_item'] ?? '');
            $batch = $item === '' ? '' : (string) ($labels->row('tr_pengajuan_rutin_detail', 'no_item', $item)['no_doc'] ?? '');
        } elseif (preg_match('/^[1-9]\d{0,18}$/D', $id)) {
            $batch = (string) ($labels->row('tr_pengajuan_rutin', 'id', $id)['no_doc'] ?? '');
        }
        if ($batch === '') { return array(); }

        $f = array('Audit_documents', 'field');
        $lines = array('table' => 'tr_pengajuan_rutin_detail', 'column' => $item === '' ? 'no_doc' : 'no_item', 'values' => array($item === '' ? $batch : $item));
        return array(
            array('table' => 'tr_pengajuan_rutin', 'column' => 'no_doc', 'values' => array($batch), 'name' => 'Batch', 'title' => 'no_doc', 'ref' => 'no_doc',
                'row' => function ($row) {
                    $row['_status'] = (int) ($row['sts_reject'] ?? 0) === 1 ? 'Ditolak' : ((int) ($row['status'] ?? 0) === 0 ? 'Menunggu approval' : 'Disetujui');
                    return $row;
                },
                'fields' => array(
                    'no_doc' => $f('No. batch'),
                    'departement' => $f('Departemen', 'text', $labels->departments()),
                    'periode' => $f('Periode'),
                    '_status' => $f('Status batch'),
                    'reject_ket' => $f('Alasan reject batch'),
                )),
            $lines + array('name' => 'Item', 'title' => '_line', 'ref' => 'no_item',
                'row' => function ($row) {
                    $row['_line'] = (string) ($row['no_item'] ?? '') !== '' ? $row['no_item'] : (string) ($row['nama'] ?? '');
                    $status = (int) ($row['item_status'] ?? 0);
                    $row['_status'] = $status === 0 ? 'Menunggu approval' : ($status === 8 ? 'Ditolak' : 'Disetujui');
                    return $row;
                },
                'fields' => array(
                    'no_item' => $f('No. item'),
                    'nama' => $f('Nama budget'),
                    'nilai' => $f('Perkiraan biaya', 'number'),
                    'keterangan' => $f('Keterangan'),
                    'bank_id' => $f('Bank'),
                    'accnumber' => $f('No. rekening', 'account'),
                    'accname' => $f('Nama pemilik rekening'),
                    'doc_file' => $f('Lampiran'),
                    '_status' => $f('Status item'),
                    'item_approved_by' => $f('Diputuskan oleh'),
                    'item_reject_ket' => $f('Alasan reject'),
                    'revisi_dari' => $f('Revisi dari'),
                    'diajukan_ulang_sebagai' => $f('Diajukan ulang sebagai'),
                    'closed_note' => $f('Alasan ditutup'),
                    'closed_by' => $f('Ditutup oleh'),
                )),
            // Tanpa field: hanya menyambung catatan ke riwayat item asal revisi.
            $lines + array('name' => 'Item asal', 'title' => 'revisi_dari', 'ref' => 'revisi_dari', 'fields' => array(),
                'row' => function ($row) {
                    // log_refs unik per (tabel, id); id item sudah dipakai spec item.
                    return array('id' => 'asal#' . $row['id']) + $row;
                }),
        );
    },
);
