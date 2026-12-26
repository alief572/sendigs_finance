<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Spec dokumen PR Stok, dipakai peta request_pr_stok dan app_pr_stock. */
class Pr_stock_specs
{
    const DECISION = array('N' => 'Menunggu', 'Y' => 'Disetujui', 'D' => 'Ditolak');

    public static function document($so_number, Activity_labels $labels)
    {
        $values = array(is_scalar($so_number) ? trim((string) $so_number) : '');
        $fields = array(
            'tgl_dibutuhkan' => Audit_documents::field('Tanggal dibutuhkan'),
            'tingkat_pr' => Audit_documents::field('Tingkat PR', 'text', array('1' => 'Normal', '2' => 'Urgent')),
            'qty_propose' => Audit_documents::field('Total qty diajukan', 'number'),
            'qty_use_stok' => Audit_documents::field('Total qty pakai stok', 'number'),
            'no_rev' => Audit_documents::field('Revisi'),
            'rejected' => Audit_documents::field('Ditolak', 'text', array('1' => 'Ya')),
            'close_pr' => Audit_documents::field('PR ditutup', 'text', array('1' => 'Ya')),
            'close_pr_desc' => Audit_documents::field('Alasan penutupan'),
        );
        foreach (array('1' => 'Head', '2' => 'Cost Control', '3' => 'Management') as $level => $name) {
            $fields['app_' . $level] = Audit_documents::field('Approval ' . $name, 'text', array('1' => 'Disetujui'));
            $fields['sts_reject' . $level] = Audit_documents::field('Penolakan ' . $name, 'text', array('1' => 'Ditolak'));
            $fields['reject_reason' . $level] = Audit_documents::field('Alasan penolakan ' . $name);
            $fields['keterangan_' . $level] = Audit_documents::field('Keterangan ' . $name);
        }
        $header = array(
            'table' => 'material_planning_base_on_produksi', 'column' => 'so_number', 'values' => $values,
            'name' => 'PR Stok', 'title' => 'so_number', 'ref' => 'so_number', 'fields' => $fields,
        );
        $materials = $labels->lookup('accessories', 'id', 'stock_name') + $labels->lookup('new_inventory_4', 'code_lv4', 'nama');
        return array(
            $header,
            // Nomor PR yang dikenal user di daftar PO/kasbon.
            array('ref' => 'no_pr', 'fields' => array(), 'row' => function ($row) {
                $row['id'] = $row['id'] . '#pr';
                return $row;
            }) + $header,
            array(
                'table' => 'material_planning_base_on_produksi_detail', 'column' => 'so_number', 'values' => $values,
                'name' => 'Item', 'title' => '_item', 'ref' => null,
                'row' => function ($row) use ($materials) {
                    $row['_item'] = $materials[$row['id_material']] ?? $row['id_material'];
                    return $row;
                },
                'fields' => array(
                    'use_stock' => Audit_documents::field('Qty pakai stok', 'number'),
                    'propose_purchase' => Audit_documents::field('Qty diajukan', 'number'),
                    'propose_rev' => Audit_documents::field('Qty disetujui', 'number'),
                    'status_app' => Audit_documents::field('Status item', 'text', self::DECISION),
                    'note' => Audit_documents::field('Catatan'),
                ),
            ),
        );
    }

    /** Usulan reorder yang disimpan di master barang sebelum menjadi PR. */
    public static function materials($column, $value)
    {
        return array(
            'table' => 'accessories', 'column' => $column, 'values' => array(is_scalar($value) ? (string) $value : ''),
            'name' => 'Barang', 'title' => 'stock_name', 'ref' => null,
            'fields' => array(
                'request' => Audit_documents::field('Qty usulan', 'number'),
                'tgl_dibutuhkan' => Audit_documents::field('Tanggal dibutuhkan'),
                'info_pr' => Audit_documents::field('Keterangan PR'),
                'price_ref_use' => Audit_documents::field('Harga referensi', 'number'),
            ),
        );
    }
}
