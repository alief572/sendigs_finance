<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Bukti Potong PPh. Semua aksi tulis menunjuk satu detail penerimaan (post id), jadi
 * spec mencari lewat id_detail_penerimaan: baris yang baru dibuat ikut terbaca pada foto sesudah.
 * Riwayat tersambung ke nomor record/pengembalian, nomor invoice, dan nomor penerimaan.
 */
return array(
    'writes' => array('save_bukti' => 'Tambah', 'save_draft' => 'Edit', 'close_pph' => 'Close', 'process_refund' => 'Ajukan pengembalian'),
    // Membuka berkas upload hanya melihat; sukses tidak dicatat.
    'reads' => array('index', 'berkas'),
    'prints' => array('cetak'),
    'exports' => array('export_excel'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        $id = $method === 'cetak' ? ($ctx['args'][0] ?? '') : ($ctx['post']['id'] ?? '');
        if ($ctx['created'] || !is_scalar($id) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $id)) { return array(); }
        $detail = $labels->row('tr_penerimaan_piutang_detail', 'id', (string) $id);
        if (!$detail) { return array(); }
        $invoice = $labels->row('tr_invoicing', 'id', (string) $detail['id_inv']);
        $number = (string) ($invoice['no_invoice'] ?? '') ?: (string) $detail['id_header'];

        $field = array('Audit_documents', 'field');
        // Nama file di server acak; potongan pendeknya cukup untuk menandai file yang diganti.
        $files = function (array $names) {
            $names = array_values(array_filter($names, 'strlen'));
            return $names ? count($names) . ' file (' . implode(', ', array_map(function ($n) { return substr($n, 0, 8); }, $names)) . ')' : '';
        };
        $doc = function ($table, $name, $title, $ref, array $fields, $row) use ($id) {
            return array('table' => $table, 'column' => 'id_detail_penerimaan', 'values' => array((string) $id),
                'name' => $name, 'title' => $title, 'ref' => $ref, 'fields' => $fields, 'row' => $row);
        };
        $line = function (array $row) use ($number) { return array('_line' => $number) + $row; };

        $specs = array();
        if ($method === 'save_bukti' || $method === 'cetak') {
            $specs[] = $doc('tr_pph_bukti_potong', 'Bukti potong', 'no_record', 'no_record', array(
                'no_record' => $field('No. record'),
                'no_bukti_potong' => $field('No. bukti potong'),
                'tanggal' => $field('Tanggal bukti potong'),
                'npwp' => $field('NPWP / NITKU'),
                'nilai_pph' => $field('Nilai PPh', 'number'),
                '_files' => $field('File bukti potong'),
            ), function (array $row) use ($files) {
                $other = json_decode((string) ($row['file_lain'] ?? ''), true);
                $row['_files'] = $files(array_merge(array((string) ($row['file'] ?? '')), is_array($other) ? $other : array()));
                return $row;
            });
        } elseif ($method === 'save_draft') {
            $specs[] = $doc('tr_pph_bukti_potong_draft', 'Draft bukti potong', '_line', null, array(
                '_status' => $field('Draft'),
                'no_bukti_potong' => $field('No. bukti potong'),
                'tanggal' => $field('Tanggal bukti potong'),
                'npwp' => $field('NPWP / NITKU'),
                'nilai' => $field('Nilai PPh', 'number'),
                '_files' => $field('File bukti potong'),
            ), function (array $row) use ($files, $line) {
                $names = json_decode((string) ($row['files'] ?? ''), true);
                $row['_files'] = $files(is_array($names) ? $names : array());
                $row['_status'] = 'Tersimpan';
                // Draft menyimpan isian apa adanya; pemisah ribuan bukan perubahan nilai.
                $row['nilai'] = str_replace(',', '', (string) ($row['nilai'] ?? ''));
                return $line($row);
            });
        } elseif ($method === 'close_pph') {
            $specs[] = $doc('tr_pph_tindak', 'PPh', '_line', null, array(
                'status' => $field('Status', 'text', array('closed' => 'Closed')),
                'alasan' => $field('Alasan Close'),
            ), $line);
        } elseif ($method === 'process_refund') {
            $specs[] = $doc('tr_pph_pengembalian', 'Pengembalian PPh', 'no_dokumen', 'no_dokumen', array(
                'no_dokumen' => $field('No. dokumen'),
                'tanggal_request' => $field('Tanggal request'),
                'nominal' => $field('Nominal', 'number'),
                'nm_customer' => $field('Customer'),
                'nm_company' => $field('Company'),
                'bank' => $field('Bank tujuan'),
                'no_rekening' => $field('No. rekening', 'account'),
                'nama_rekening' => $field('Nama rekening'),
                'keterangan' => $field('Keterangan'),
            ), null);
        } else {
            return array();
        }
        // Tanpa field: hanya menyambung catatan ke riwayat invoice dan penerimaan.
        $specs[] = array('table' => 'tr_invoicing', 'column' => 'id', 'values' => array((string) $detail['id_inv']),
            'name' => 'Invoice', 'title' => 'no_invoice', 'ref' => 'no_invoice', 'fields' => array());
        $specs[] = array('table' => 'tr_penerimaan_piutang_detail', 'column' => 'id', 'values' => array((string) $id),
            'name' => 'Penerimaan', 'title' => 'id_header', 'ref' => 'id_header', 'fields' => array());
        return $specs;
    },
);
