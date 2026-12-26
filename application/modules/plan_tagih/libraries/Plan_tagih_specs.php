<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Spec tabel Plan Tagih, dipakai peta plan_tagih dan actual_plan_tagih. */
class Plan_tagih_specs
{
    const STATUS = array('0' => 'Belum ditindaklanjuti', '1' => 'Tagih', '2' => 'Mundur', '3' => 'Tagihan Macet');
    const INVOICE = array('0' => 'Belum', '1' => 'Sudah');

    /** Termin plan tagih. Nomor SPK menjadi dokumen utama karena itu yang dikenal user di daftar. */
    public static function terms($column, array $values, $fields = null, $ref = 'id_spk_penawaran')
    {
        return array(
            'table' => 'kons_tr_plan_tagih_detail', 'column' => $column, 'values' => $values,
            'name' => 'Termin', 'title' => '_term', 'ref' => $ref,
            'row' => function ($row) {
                $row['_term'] = $row['id_spk_penawaran'] . ' - ' . $row['urutan'] . '. ' . $row['term_payment'];
                return $row;
            },
            'fields' => $fields !== null ? $fields : array(
                'nominal_payment' => Audit_documents::field('Nominal', 'number'),
                'tgl_plan_tagih' => Audit_documents::field('Tanggal plan tagih'),
                'tgl_aktual_plan_tagih' => Audit_documents::field('Tanggal aktual tagih'),
                'status_terakhir' => Audit_documents::field('Status', 'text', self::STATUS),
                'sts_invoice' => Audit_documents::field('Sudah invoice', 'text', self::INVOICE),
                'tgl_invoice' => Audit_documents::field('Tanggal invoice'),
            ),
        );
    }

    public static function header($column, array $values)
    {
        return array(
            'table' => 'kons_tr_plan_tagih_header', 'column' => $column, 'values' => $values,
            'name' => 'Plan tagih', 'title' => 'id', 'ref' => 'id',
            'fields' => array(
                'id_spk_penawaran' => Audit_documents::field('SPK'),
                'nm_customer' => Audit_documents::field('Customer'),
                'nm_project' => Audit_documents::field('Project'),
                'nilai_bersih_project' => Audit_documents::field('Nilai bersih project', 'number'),
                'keterangan_penagihan' => Audit_documents::field('Keterangan penagihan'),
            ),
        );
    }
}
