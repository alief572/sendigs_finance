<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Spec dokumen Purchase Order, dipakai peta purchase_order, approval_po, dan purchase_order_payment. */
class Po_specs
{
    /** Nomor surat PO yang dikenal user menjadi dokumen utama; nomor internal ikut tersambung. */
    public static function header($column, array $values, Activity_labels $labels, $fields = null)
    {
        $header = array(
            'table' => 'tr_purchase_order', 'column' => $column, 'values' => $values,
            'name' => 'PO', 'title' => 'no_surat', 'ref' => 'no_surat',
            'fields' => $fields !== null ? $fields : array(
                'tanggal' => Audit_documents::field('Tanggal'),
                'id_suplier' => Audit_documents::field('Supplier', 'text', $labels->lookup('new_supplier', 'kode_supplier', 'nama')),
                'status' => Audit_documents::field('Status', 'text', array('1' => 'Menunggu Approval', '2' => 'Disetujui')),
                'reject_reason' => Audit_documents::field('Alasan penolakan'),
                'matauang' => Audit_documents::field('Mata uang'),
                'hargatotal' => Audit_documents::field('Total barang', 'number'),
                'nilai_disc' => Audit_documents::field('Diskon', 'number'),
                'total_ppn' => Audit_documents::field('PPN', 'number'),
                'subtotal' => Audit_documents::field('Total', 'number'),
                'expect_tanggal' => Audit_documents::field('Estimasi datang'),
                'note' => Audit_documents::field('Catatan'),
                'close_po' => Audit_documents::field('PO ditutup', 'text', array('1' => 'Ya')),
                'close_po_desc' => Audit_documents::field('Alasan penutupan'),
                // Kolom alur versi 2; tidak tampil bila belum ada.
                'revisi' => Audit_documents::field('Revisi'),
                'mode_pr' => Audit_documents::field('Pengambilan PR', 'text', array('penuh' => 'Penuh', 'partial' => 'Partial')),
                'ongkir' => Audit_documents::field('Ongkos kirim', 'number'),
                'rek_bank' => Audit_documents::field('Bank'),
                'rek_nomor' => Audit_documents::field('Nomor rekening', 'account'),
                'rek_nama' => Audit_documents::field('Nama rekening'),
            ),
        );
        return $header;
    }

    /** Header, item, dan TOP satu PO berdasarkan nomor internal. */
    public static function document($no_po, Activity_labels $labels)
    {
        $values = array(is_scalar($no_po) ? trim((string) $no_po) : '');
        $header = self::header('no_po', $values, $labels);
        $top = $labels->lookup('list_help', 'id', 'name');
        return array_merge(array(
            $header,
            array('ref' => 'no_po', 'fields' => array(), 'row' => function ($row) {
                $row['id'] = $row['no_po'] . '#po';
                return $row;
            }) + $header,
            array('ref' => 'no_pr', 'fields' => array(), 'row' => function ($row) {
                $row['id'] = $row['no_po'] . '#pr';
                // Beberapa nomor PR dalam satu kolom tidak bisa ditautkan sebagai satu dokumen.
                // '0' berarti tanpa nomor PR di header (PR Departemen ditautkan lewat item).
                if (strpos((string) $row['no_pr'], ',') !== false || (string) $row['no_pr'] === '0') { $row['no_pr'] = ''; }
                return $row;
            }) + $header,
            array(
                'table' => 'dt_trans_po', 'column' => 'no_po', 'values' => $values,
                'name' => 'Item', 'title' => 'namamaterial', 'ref' => null,
                'fields' => array(
                    'namamaterial' => Audit_documents::field('Barang/jasa'),
                    'qty' => Audit_documents::field('Qty', 'number'),
                    'hargasatuan' => Audit_documents::field('Harga satuan', 'number'),
                    'jumlahharga' => Audit_documents::field('Jumlah', 'number'),
                    'ppn' => Audit_documents::field('PPN', 'number'),
                    'description' => Audit_documents::field('Deskripsi'),
                ),
            ),
            array(
                'table' => 'tr_top_po', 'column' => 'no_po', 'values' => $values,
                'name' => 'TOP', 'title' => '_top', 'ref' => null,
                'row' => function ($row) use ($top) {
                    $row['_top'] = $top[$row['group_top']] ?? $row['group_top'];
                    return $row;
                },
                'fields' => array(
                    'progress' => Audit_documents::field('Persentase', 'number'),
                    'nilai' => Audit_documents::field('Nilai', 'number'),
                    'keterangan' => Audit_documents::field('Keterangan'),
                ),
            ),
            array(
                'table' => 'tr_po_lampiran', 'column' => 'no_po', 'values' => $values, 'optional' => true,
                'name' => 'Lampiran', 'title' => 'nama', 'ref' => null,
                'fields' => array('nama' => Audit_documents::field('Nama file')),
            ),
        ), self::departmentRequests($values[0], $labels));
    }

    /** Tautan ke PR Departemen asal item PO, supaya riwayat PR dan PO tersambung. */
    private static function departmentRequests($no_po, Activity_labels $labels)
    {
        if ($no_po === '') { return array(); }
        $items = array_keys($labels->lookup('dt_trans_po', 'id', 'no_po'), $no_po);
        $types = $labels->lookup('dt_trans_po', 'id', 'tipe');
        $sources = $labels->lookup('dt_trans_po', 'id', 'idpr');
        $requests = $labels->lookup('rutin_non_planning_detail', 'id', 'no_pengajuan');
        $numbers = array();
        foreach ($items as $item) {
            if (($types[$item] ?? '') === 'pr depart' && isset($requests[$sources[$item] ?? ''])) { $numbers[] = $requests[$sources[$item]]; }
        }
        if (!$numbers) { return array(); }
        $link = array('table' => 'rutin_non_planning_header', 'column' => 'no_pengajuan', 'values' => $numbers,
            'name' => 'PR', 'title' => 'no_pengajuan', 'fields' => array());
        // log_refs butuh id berbeda untuk nomor pengajuan dan nomor PR dari header yang sama.
        $number = function ($row) { $row['id'] = $row['no_pengajuan'] . '#pr-number'; return $row; };
        return array(array('ref' => 'no_pengajuan') + $link, array('ref' => 'no_pr', 'row' => $number) + $link);
    }
}
