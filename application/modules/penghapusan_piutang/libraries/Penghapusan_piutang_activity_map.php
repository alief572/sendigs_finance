<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Penghapusan_piutang_rules.php';

/** Peta Activity Log Penghapusan Piutang: pengajuan/revisi, pengembalian, dan approval. */
return array(
    'writes' => array('save' => 'save', 'approve' => 'Setujui', 'kembalikan' => 'Kembalikan'),
    'reads' => array('index', 'add', 'edit', 'customers', 'invoices', 'view', 'approval'),
    'exports' => array('export', 'file'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        $raw = $ctx['post']['id'] ?? 0;
        $id = is_scalar($raw) ? (int) $raw : 0;
        // Hanya pengajuan baru yang membuat baris baru; aksi lain sudah tercakup foto sebelum.
        if ($ctx['created']) {
            if ($method !== 'save' || $id) { return array(); }
            $id = (int) ($ctx['result']['id'] ?? 0);
        }
        if ($id < 1) { return array(); }

        $field = array('Audit_documents', 'field');
        $specs = array(array(
            'table' => 'tr_penghapusan_piutang', 'column' => 'id', 'values' => array($id), 'name' => 'Pengajuan', 'title' => 'no_doc', 'ref' => 'no_doc',
            'row' => function ($row) {
                $row['_coa'] = trim($row['coa_biaya'] . ' - ' . $row['nm_coa_biaya'], ' -');
                return $row;
            },
            'fields' => array(
                'no_doc' => $field('No pengajuan'),
                'tgl_pengajuan' => $field('Tanggal pengajuan'),
                'id_company' => $field('Company', 'text', Penghapusan_piutang_rules::NAMA_BUKU),
                'nm_customer' => $field('Customer'),
                '_coa' => $field('COA biaya'),
                'keterangan' => $field('Keterangan'),
                'total' => $field('Total dihapus', 'number'),
                'status' => $field('Status', 'text', Penghapusan_piutang_rules::STATUS),
                'revision_note' => $field('Alasan pengembalian'),
                'no_jurnal' => $field('No jurnal'),
            ),
        ));

        // Menyambung catatan ke riwayat tiap nomor invoice.
        $detail = array('table' => 'tr_penghapusan_piutang_detail', 'column' => 'id_header', 'values' => array($id), 'name' => 'Invoice', 'title' => 'no_invoice', 'ref' => 'no_invoice',
            'fields' => array(
                'no_invoice' => $field('No invoice'),
                'nilai_invoice' => $field('Nilai invoice', 'number'),
                'saldo_before' => $field('Piutang dihapus', 'number'),
            ));
        if ($method === 'approve') {
            $detail['row'] = function ($row) use ($labels) {
                $invoice = $labels->row('tr_invoicing', 'id', $row['id_invoice']);
                $row['_sisa'] = $invoice['saldo_piutang'] ?? null;
                return $row;
            };
            $detail['fields']['_sisa'] = $field('Sisa piutang invoice', 'number');
        }
        $specs[] = $detail;

        if ($method === 'save') {
            // Hanya nama asli lampiran; path penyimpanan tidak dicatat.
            $specs[] = array('table' => 'tr_penghapusan_piutang_file', 'column' => 'id_header', 'values' => array($id), 'name' => 'Lampiran', 'title' => 'nama', 'ref' => null,
                // Waktu unggah membedakan file pengganti yang namanya sama.
                'fields' => array('nama' => $field('Nama file'), 'created_at' => $field('Diunggah')));
        }
        return $specs;
    },
);
