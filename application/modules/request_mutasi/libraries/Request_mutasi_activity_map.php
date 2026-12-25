<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta Activity Log Request Mutasi: request mutasi (MTS), realisasinya (MTR), dan transaksi bank (KK/KM).
 * bank_asal/bank_tujuan berisi nomor COA, ditampilkan bersama namanya.
 */
return array(
    'writes' => array(
        'save' => 'Tambah', 'save_approval' => 'Setujui', 'reject_mutasi' => 'Tolak',
        'save_mutasi' => 'Tambah', 'save_transaksi' => 'Tambah',
        // Publik, jadi bisa dipanggil langsung lewat URL; dari save_transaksi tidak tercatat terpisah.
        'save_jurnal_BUM' => 'Posting', 'save_jurnal_BUK' => 'Posting',
    ),
    'reads' => array('index', 'create', 'mutasi', 'approval_mutasi', 'add_mutasi', 'get_coa_by_target', 'approval',
        'index_transaksi', 'create_transaksi', 'terbilang', 'getMataUangByKode'),
    'prints' => array('printout', 'printout_mutasi', 'printout_transaksi'),
    'specs' => function (array $ctx) {
        $bank = function ($row) {
            $row['_asal'] = trim(($row['bank_asal'] ?? '') . ' ' . ($row['nama_bank_asal'] ?? ''));
            $row['_tujuan'] = trim(($row['bank_tujuan'] ?? '') . ' ' . ($row['nama_bank_tujuan'] ?? ''));
            return $row;
        };
        $target = array('accounting_stm' => 'STM', 'accounting_vuca' => 'VUCA', 'accounting_sustain' => 'SUSTAIN');
        $spec = function ($table, $column, $value, $name, array $fields) use ($bank, $target) {
            return array(array('table' => $table, 'column' => $column, 'values' => array($value), 'name' => $name,
                'title' => $column, 'ref' => $column, 'row' => $bank, 'fields' => array(
                    $column => Audit_documents::field('Nomor'),
                    '_asal' => Audit_documents::field('Bank asal'),
                    '_tujuan' => Audit_documents::field('Bank tujuan'),
                    'mata_uang' => Audit_documents::field('Mata uang'),
                    'target_accounting' => Audit_documents::field('Accounting', 'text', $target),
                    'keterangan' => Audit_documents::field('Keterangan'),
                ) + $fields));
        };
        $request = function ($number) use ($spec) {
            return $spec('tr_request_mutasi', 'kd_mutasi', $number, 'Request mutasi', array(
                'tgl_request' => Audit_documents::field('Tanggal request'),
                'nilai_request' => Audit_documents::field('Nilai', 'number'),
                'status_approve' => Audit_documents::field('Status approval', 'text',
                    array('0' => 'Menunggu approval', '1' => 'Disetujui', '2' => 'Ditolak')),
                'alasan' => Audit_documents::field('Alasan ditolak'),
                'status' => Audit_documents::field('Status realisasi', 'text',
                    array('0' => 'Belum direalisasi', '1' => 'Sudah direalisasi')),
            ));
        };
        $actual = function ($number) use ($spec) {
            return $spec('tr_request_mutasi_aktual', 'kd_mutasi_aktual', $number, 'Realisasi mutasi', array(
                'kd_mutasi_request' => Audit_documents::field('Nomor request'),
                'tgl_mutasi' => Audit_documents::field('Tanggal mutasi'),
                'nilai_request' => Audit_documents::field('Nilai request', 'number'),
                'kurs' => Audit_documents::field('Kurs', 'number'),
                'nilai_aktual' => Audit_documents::field('Nilai aktual (IDR)', 'number'),
                'jurnal' => Audit_documents::field('Nomor jurnal BUM'),
            ));
        };
        $transaction = function ($number) use ($spec) {
            return $spec('tr_request_mutasi_admin', 'kd_mutasi', $number, 'Transaksi bank', array(
                'tgl_request' => Audit_documents::field('Tanggal transaksi'),
                'jenis_transaksi' => Audit_documents::field('Jenis transaksi', 'text',
                    array('terima' => 'Penerimaan', 'keluar' => 'Pengeluaran')),
                'nilai' => Audit_documents::field('Nilai', 'number'),
                'kurs' => Audit_documents::field('Kurs', 'number'),
                'transaksi' => Audit_documents::field('Nilai transaksi (IDR)', 'number'),
                'jurnal1' => Audit_documents::field('Nomor jurnal BUM'),
                'jurnal2' => Audit_documents::field('Nomor jurnal BUK'),
            ));
        };

        $method = $ctx['method'];
        if ($ctx['created']) {
            if ($method === 'save') { return $request($ctx['result']['request_id'] ?? ''); }
            if ($method === 'save_mutasi') { return $actual($ctx['result']['actual_id'] ?? ''); }
            if ($method === 'save_transaksi') { return $transaction($ctx['result']['request_id'] ?? ''); }
            return array();
        }
        $argument = $ctx['args'][0] ?? '';
        switch ($method) {
            case 'save_approval':
            case 'reject_mutasi':
            case 'save_mutasi': // realisasi mengubah status request asalnya
                return $request($ctx['post']['no_request'] ?? '');
            case 'printout':
                return $request($argument);
            case 'printout_mutasi':
                return $actual($argument);
            case 'printout_transaksi':
            case 'save_jurnal_BUM':
            case 'save_jurnal_BUK':
                return $transaction($argument);
        }
        return array();
    },
);
