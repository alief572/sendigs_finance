<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Spec transaksi gudang (warehouse_adjustment), dipakai peta adjustment, outgoing, dan incoming. */
class Stock_specs
{
    /** Header, barang, pergerakan stok, dan jurnal satu transaksi gudang. */
    public static function transaction($code, Activity_labels $labels, $name)
    {
        $values = array(is_scalar($code) ? trim((string) $code) : '');
        $orders = $labels->lookup('tr_purchase_order', 'no_po', 'no_surat');
        $header = array(
            'table' => 'warehouse_adjustment', 'column' => 'kode_trans', 'values' => $values,
            'name' => $name, 'title' => 'kode_trans', 'ref' => 'kode_trans',
            'fields' => array(
                'tanggal' => Audit_documents::field('Tanggal'),
                'adjustment_type' => Audit_documents::field('Jenis', 'text', array('plus' => 'Tambah', 'minus' => 'Kurang', 'mutasi' => 'Mutasi', 'IN' => 'Masuk')),
                'kd_gudang_dari' => Audit_documents::field('Dari'),
                'kd_gudang_ke' => Audit_documents::field('Ke'),
                'id_dept' => Audit_documents::field('Departemen', 'text', $labels->departments()),
                'jumlah_mat' => Audit_documents::field('Total qty', 'number'),
                'pic' => Audit_documents::field('PIC'),
                'note' => Audit_documents::field('Keterangan'),
                'checked' => Audit_documents::field('Sudah diperiksa', 'text', array('Y' => 'Ya', 'N' => 'Belum')),
            ),
        );
        $warehouses = $labels->lookup('warehouse', 'id', 'nm_gudang');
        // Sebagian gudang bernama "-"; kodenya yang dipakai.
        foreach ($labels->lookup('warehouse', 'id', 'kd_gudang') as $id => $code) {
            if (trim((string) ($warehouses[$id] ?? ''), ' -') === '') { $warehouses[$id] = strtoupper((string) $code); }
        }
        $materials = $labels->lookup('accessories', 'id', 'stock_name');
        return array(
            $header,
            // Nomor surat PO supaya penerimaan muncul di riwayat PO.
            array('ref' => '_po', 'fields' => array(), 'row' => function ($row) use ($orders) {
                $row['id'] = $row['id'] . '#po';
                $row['_po'] = $orders[(string) $row['no_ipp']] ?? '';
                return $row;
            }) + $header,
            array(
                'table' => 'warehouse_adjustment_detail', 'column' => 'kode_trans', 'values' => $values,
                'name' => 'Barang', 'title' => '_item', 'ref' => null,
                // Outgoing tidak mengisi nama barang di detailnya.
                'row' => function ($row) use ($materials) {
                    $row['_item'] = trim((string) $row['nm_material']) ?: ($materials[(string) $row['id_material']] ?? '');
                    return $row;
                },
                'fields' => array(
                    'qty_order' => Audit_documents::field('Qty diminta', 'number'),
                    'qty_oke' => Audit_documents::field('Qty', 'number'),
                    'no_ba' => Audit_documents::field('No. BA'),
                    'keterangan' => Audit_documents::field('Keterangan'),
                ),
            ),
            array(
                // Pergerakan stok yang dicatat aplikasi; stok sebelum dan sesudah diambil apa adanya.
                'table' => 'warehouse_history', 'column' => 'no_ipp', 'values' => $values,
                'name' => 'Stok', 'title' => '_item', 'ref' => null,
                'row' => function ($row) use ($warehouses) {
                    $number = function ($value) { return rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.'); };
                    $warehouse = $warehouses[(string) $row['id_gudang']] ?? '';
                    $row['_item'] = $row['nm_material'] . ' - ' . ($warehouse ?: (trim((string) $row['kd_gudang'], ' -') ?: 'gudang ' . $row['id_gudang']));
                    $row['_move'] = $number($row['qty_stock_awal']) . ' → ' . $number($row['qty_stock_akhir']);
                    return $row;
                },
                'fields' => array('_move' => Audit_documents::field('Stok')),
            ),
            array(
                'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => $values, 'name' => 'Jurnal', 'title' => 'coa', 'ref' => null,
                'fields' => array(
                    'coa' => Audit_documents::field('COA'),
                    'debit' => Audit_documents::field('Debit', 'number'),
                    'kredit' => Audit_documents::field('Kredit', 'number'),
                ),
            ),
        );
    }
}
