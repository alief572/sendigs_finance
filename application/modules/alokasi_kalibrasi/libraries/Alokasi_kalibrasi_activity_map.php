<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Alokasi Kalibrasi. Dokumennya nomor rekening koran (tr_alokasi.id), sama dengan modul
 * Alokasi, sehingga riwayat satu nomor tampil utuh. Keterangan mutasi teks bebas, jadi tidak direkam.
 */
return array(
    'writes' => array('upload_rekening_koran' => 'Tambah', 'save_alokasi' => 'Edit'),
    'reads' => array('index', 'get_bank_sesuai_alokasi', 'get_alokasi_detail', 'get_jenis_bank', 'get_alokasi'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $line = null;
        if ($ctx['method'] === 'upload_rekening_koran') {
            // Nomor baru ada setelah disimpan.
            $header = $ctx['created'] ? ($ctx['result']['id_header'] ?? '') : '';
        } else {
            $line = $ctx['post']['id'] ?? '';
            if ($ctx['created'] || !is_scalar($line) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $line)) { return array(); }
            $header = $labels->row('tr_alokasi_detail', 'id', (string) $line)['id_header'] ?? '';
        }
        if ($line === null && $header === '') { return array(); }

        $f = array('Audit_documents', 'field');
        $status = array('0' => 'Open', '1' => 'Penerimaan Piutang', '2' => 'Unlocated Penerimaan', '3' => 'Pengembalian Kasbon',
            '4' => 'Mutasi', '5' => 'Transaksi Bank', '6' => 'Pembayaran', '7' => 'Alokasi Kalibrasi', '8' => 'Deposit');

        return array(
            array('table' => 'tr_alokasi', 'column' => 'id', 'values' => array($header), 'name' => 'Alokasi', 'title' => 'id', 'ref' => 'id',
                'fields' => array(
                    'id' => $f('No. Alokasi'),
                    'tipe_bank' => $f('Rekening Bank', 'text', $labels->lookup('ms_bank', 'id', 'nama')),
                    'jenis_bank' => $f('Bank', 'text', $labels->banks()),
                    'account_no' => $f('No. Rekening', 'account'),
                    'tanggal_transaksi_from' => $f('Dari Tanggal'),
                    'tanggal_transaksi_to' => $f('Sampai Tanggal'),
                    'saldo_awal' => $f('Saldo Awal', 'number'),
                    'total_debit' => $f('Total Debit', 'number'),
                    'total_credit' => $f('Total Kredit', 'number'),
                    'saldo_akhir' => $f('Saldo Akhir', 'number'),
                    'status_alokasi' => $f('Status', 'text', array('1' => 'Belum Selesai', '2' => 'Selesai Dialokasikan')),
                )),
            array('table' => 'tr_alokasi_detail', 'column' => $line === null ? 'id_header' : 'id', 'values' => array($line === null ? $header : $line),
                'name' => 'Mutasi', 'title' => '_line', 'ref' => null,
                'row' => function ($row) {
                    // Rekening koran BCA tanpa reference no: nominal dan saldo membedakan baris bertanggal sama.
                    $row['_line'] = trim($row['id_header'] . ' ' . (trim((string) $row['reference_no']) ?: $row['tanggal_transaksi']))
                        . ' Rp ' . number_format((float) $row['nominal_debit'] + (float) $row['nominal_kredit'], 2)
                        . ' (saldo ' . number_format((float) $row['saldo'], 2) . ')';
                    return $row;
                },
                'fields' => array(
                    'tanggal_transaksi' => $f('Tanggal'),
                    'reference_no' => $f('Reference No'),
                    'nominal_debit' => $f('Debit', 'number'),
                    'nominal_kredit' => $f('Kredit', 'number'),
                    'saldo' => $f('Saldo', 'number'),
                    'sts' => $f('Status Alokasi', 'text', $status),
                )),
        );
    },
);
