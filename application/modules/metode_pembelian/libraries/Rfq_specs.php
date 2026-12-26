<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Spec dokumen RFQ: kepala, item (beserta nomor PR), supplier, dan harga penawaran. */
class Rfq_specs
{
    public static function document($id, Activity_labels $labels)
    {
        $values = array((string) (int) $id);
        $names = $labels->lookup('new_supplier', 'id', 'nama');
        // id baris supplier RFQ => nama supplier, hanya untuk RFQ ini.
        $suppliers = array();
        $owner = $labels->lookup('tr_rfq_supplier', 'id', 'id_rfq');
        foreach ($labels->lookup('tr_rfq_supplier', 'id', 'id_supplier') as $row => $supplier) {
            if ((int) ($owner[$row] ?? 0) === (int) $id) { $suppliers[$row] = $names[$supplier] ?? $supplier; }
        }
        $items = $labels->lookup('tr_rfq_item', 'id', 'nm_item');

        $item = array(
            'table' => 'tr_rfq_item', 'column' => 'id_rfq', 'values' => $values, 'name' => 'Item', 'title' => 'nm_item', 'ref' => null,
            'fields' => array(
                'nm_item' => Audit_documents::field('Barang/jasa'),
                'qty' => Audit_documents::field('Qty', 'number'),
                'spec_diminta' => Audit_documents::field('Spesifikasi diminta'),
                'id_usul' => Audit_documents::field('Usulan supplier', 'text', $suppliers),
                'id_menang' => Audit_documents::field('Supplier terpilih', 'text', $suppliers),
            ),
        );
        return array(
            array(
                'table' => 'tr_rfq', 'column' => 'id', 'values' => $values, 'name' => 'RFQ', 'title' => 'no_rfq', 'ref' => 'no_rfq',
                'fields' => array(
                    'tanggal' => Audit_documents::field('Tanggal'),
                    'status' => Audit_documents::field('Status', 'text', array('penawaran' => 'Penawaran', 'perbandingan' => 'Perbandingan',
                        'approval' => 'Menunggu Approval', 'ditolak' => 'Ditolak', 'disetujui' => 'Disetujui', 'po' => 'Sudah PO')),
                    'keterangan' => Audit_documents::field('Keterangan'),
                    'alasan_pilih' => Audit_documents::field('Alasan pemilihan'),
                    'pic_rfq' => Audit_documents::field('PIC'),
                ),
            ),
            array('ref' => 'no_pr', 'fields' => array(), 'row' => function ($row) {
                $row['id'] = $row['id'] . '#pr';
                return $row;
            }) + $item,
            $item,
            array(
                'table' => 'tr_rfq_supplier', 'column' => 'id_rfq', 'values' => $values, 'name' => 'Supplier', 'title' => '_nama', 'ref' => null,
                'row' => function ($row) use ($names) {
                    $row['_nama'] = $names[$row['id_supplier']] ?? $row['id_supplier'];
                    return $row;
                },
                'fields' => array(
                    'status' => Audit_documents::field('Status', 'text', array('menunggu' => 'Menunggu harga', 'dicatat' => 'Harga dicatat', 'tidak' => 'Tidak menawar')),
                    'alasan_tidak' => Audit_documents::field('Alasan tidak menawar'),
                    'lead_time' => Audit_documents::field('Lead time'),
                    'berlaku_sd' => Audit_documents::field('Berlaku sampai'),
                    'ongkir' => Audit_documents::field('Ongkos kirim', 'number'),
                    'file_nama' => Audit_documents::field('File penawaran'),
                    'catatan' => Audit_documents::field('Catatan'),
                ),
            ),
            array(
                'table' => 'tr_rfq_harga', 'column' => 'id_rfq_supplier', 'values' => array_map('strval', array_keys($suppliers)),
                'name' => 'Harga', 'title' => '_line', 'ref' => null,
                'row' => function ($row) use ($suppliers, $items) {
                    $row['_line'] = ($suppliers[$row['id_rfq_supplier']] ?? '') . ' - ' . ($items[$row['id_rfq_item']] ?? '');
                    return $row;
                },
                'fields' => array(
                    'harga' => Audit_documents::field('Harga', 'number'),
                    'spec_ditawarkan' => Audit_documents::field('Spesifikasi ditawarkan'),
                ),
            ),
        );
    }
}
