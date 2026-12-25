<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Kwitansi Deposit: terbit, posting jurnal, dan cetak (menyimpan Keterangan Print).
 * Posting yang datang dari Jurnal All dicatat oleh Jurnal All, bukan oleh peta ini.
 */
return array(
    // Cetak didaftarkan sebagai tulis supaya perubahan Keterangan Print tampil sebelum -> sesudah.
    'writes' => array('save' => 'Tambah', 'post_journal' => 'Posting', 'print_kwitansi' => 'Cetak'),
    'reads' => array('index', 'add', 'preview_no_kwitansi', 'get_spk_by_customer', 'detail', 'journal'),
    'exports' => array('export_excel'),
    'prints' => array(),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        // Hanya 'save' membuat dokumen baru; id barunya diteruskan controller setelah commit.
        if ($ctx['created'] !== ($method === 'save')) { return array(); }

        $column = 'id';
        if ($method === 'save') {
            $id = $ctx['result']['id'] ?? '';
        } elseif ($method === 'post_journal') {
            $id = $ctx['post']['id'] ?? '';
            $anchor = is_scalar($id) && preg_match('/^[1-9]\d{0,9}$/D', (string) $id) ? $labels->row('tr_jurnal', 'id', (string) $id) : array();
            if (($anchor['jenis_transaksi'] ?? '') !== 'Kwitansi Deposit') { return array(); }
            $id = $anchor['no_transaksi'];
            $column = 'no_kwitansi';
        } else {
            $id = $ctx['args'][0] ?? '';
            $column = is_numeric($id) ? 'id' : 'no_kwitansi';
        }
        $header = is_scalar($id) && (string) $id !== '' ? $labels->row('tr_kwitansi_deposit', $column, (string) $id) : array();
        if (!$header) { return array(); }
        $number = (string) $header['no_kwitansi'];

        $field = function ($label, $type = 'text', $map = null) { return Audit_documents::field($label, $type, $map); };
        $status = array('MENUNGGU_PEMBAYARAN' => 'Menunggu Pembayaran', 'LUNAS' => 'Lunas');
        $companies = defined('DBCNL') ? $labels->lookup(DBCNL . '.kons_tr_company', 'id', 'nm_company') : array();

        $specs = array(array(
            'table' => 'tr_kwitansi_deposit', 'column' => 'no_kwitansi', 'values' => array($number), 'name' => 'Kwitansi',
            'title' => 'no_kwitansi', 'ref' => 'no_kwitansi',
            'row' => function ($row) {
                $snapshot = json_decode((string) ($row['spk_snapshot'] ?? ''), true);
                $row['_spk'] = (string) ($snapshot['spk']['no_spk'] ?? '') ?: (string) ($row['id_spk_penawaran'] ?? '');
                return $row;
            },
            'fields' => array(
                'no_kwitansi' => $field('No Kwitansi'),
                'tanggal_kwitansi' => $field('Tanggal'),
                'nm_customer' => $field('Customer'),
                'id_company' => $field('Company', 'text', $companies),
                '_spk' => $field('No SPK'),
                'nilai_kwitansi' => $field('Nilai kwitansi', 'number'),
                'status' => $field('Status', 'text', $status),
                'keterangan' => $field('Keterangan'),
            ),
        ));

        if ($method === 'print_kwitansi') {
            // Piutang DEP kwitansi ini; hanya keterangan cetaknya yang diubah.
            $specs[] = array(
                'table' => 'tr_invoicing', 'column' => 'no_invoice', 'values' => array($number), 'name' => 'Kwitansi',
                'title' => 'no_invoice', 'ref' => null,
                'fields' => array('no_invoice' => $field('No Kwitansi'), 'print_keterangan' => $field('Keterangan print')),
            );
            return $specs;
        }

        if ($method === 'save') {
            $specs[] = array(
                'table' => 'tr_customer_deposit', 'column' => 'no_referensi', 'values' => array($number), 'name' => 'Voucher deposit',
                'title' => 'no_deposit', 'ref' => 'no_deposit',
                'fields' => array(
                    'no_deposit' => $field('No Deposit'),
                    'nominal_awal' => $field('Nominal deposit', 'number'),
                    'sisa_saldo' => $field('Sisa saldo', 'number'),
                    'status' => $field('Status', 'text', $status + array('AKTIF' => 'Aktif')),
                ),
            );
        }

        $specs[] = array(
            'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => array($number), 'name' => 'Jurnal', 'title' => '_line', 'ref' => null,
            'row' => function ($row) {
                $kwitansi = (string) ($row['jenis_transaksi'] ?? '') === 'Kwitansi Deposit';
                $row['_line'] = trim($row['no_transaksi'] . ' ' . $row['coa']);
                $row['_status'] = (string) ($row['sts'] ?? '') === '1' ? 'Sudah posting' : 'Belum posting';
                // Nomor yang sama di jenis jurnal lain tidak diubah aksi ini.
                return $kwitansi ? $row : array('id' => $row['id']);
            },
            'fields' => array(
                '_line' => $field('Baris jurnal'),
                'debit' => $field('Debit', 'number'),
                'kredit' => $field('Kredit', 'number'),
                '_status' => $field('Status jurnal'),
            ),
        );

        if ($method === 'post_journal') {
            // Nomor jurnal accounting tersimpan di kartu piutang; no_reff terpotong, jadi dicari dari keterangan.
            $specs[] = array(
                'table' => 'tr_kartu_piutang', 'column' => 'keterangan', 'values' => array($number), 'name' => 'Posting',
                'title' => 'keterangan', 'ref' => null,
                'fields' => array('keterangan' => $field('No Kwitansi'), 'nomor' => $field('Nomor jurnal accounting')),
            );
        }
        return $specs;
    },
);
