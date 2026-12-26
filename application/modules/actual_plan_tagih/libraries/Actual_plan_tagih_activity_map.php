<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 2) . '/plan_tagih/libraries/Plan_tagih_specs.php';

/** Peta Activity Log Actual Plan Tagih, termasuk invoice dan jurnal buatan Batch Process. */
return array(
    'writes' => array(
        'save_actual_plan_tagih' => 'Tindak Lanjut', 'save_actual_plan_tagih_macet' => 'Tindak Lanjut',
        'batch_process_tagih' => 'Batch Tagih', 'update_actual_plan_tagih' => 'Sinkron',
    ),
    'reads' => array('index', 'add_plan_tagih', 'aktual_tagihan_get', 'aktual_tagihan_macet_get', 'get_actual_plan_tagih', 'view_last_input'),
    'exports' => array('download_excel'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $exists = function ($row) { return trim((string) $row) !== '' ? 'Ada' : ''; };
        $actual = function ($column, array $values, $fields = null) use ($exists) {
            return array(
                'table' => 'kons_tr_actual_plan_tagih', 'column' => $column, 'values' => $values,
                'name' => 'Aktual tagih', 'title' => 'id', 'ref' => 'id',
                // Nama file terenkripsi tidak bermakna bagi user; cukup ada atau tidak.
                'row' => function ($row) use ($exists) {
                    $row['file_surat_mundur'] = $exists($row['file_surat_mundur']);
                    $row['file_laporan_progress'] = $exists($row['file_laporan_progress']);
                    return $row;
                },
                'fields' => $fields !== null ? $fields : array(
                    'tanggal_actual_plan_tagih' => Audit_documents::field('Tanggal aktual tagih'),
                    'tagih_mundur' => Audit_documents::field('Keputusan', 'text', Plan_tagih_specs::STATUS),
                    'alasan_mundur' => Audit_documents::field('Alasan mundur'),
                    'file_surat_mundur' => Audit_documents::field('Surat mundur'),
                    'file_laporan_progress' => Audit_documents::field('Laporan progress'),
                    'macet' => Audit_documents::field('Macet', 'text', array('1' => 'Ya')),
                ),
            );
        };

        if ($ctx['method'] === 'batch_process_tagih') {
            // Id yang diproses baru diketahui setelah selesai; controller mengirimnya.
            if (!$ctx['created']) { return array(); }
            $invoices = (array) ($ctx['result']['invoice_ids'] ?? array());
            return array(
                Plan_tagih_specs::terms('id', (array) ($ctx['result']['detail_ids'] ?? array()), array(
                    'tgl_aktual_plan_tagih' => Audit_documents::field('Tanggal aktual tagih'),
                    'status_terakhir' => Audit_documents::field('Status', 'text', Plan_tagih_specs::STATUS),
                )),
                $actual('id', (array) ($ctx['result']['actual_ids'] ?? array()), array()),
                array(
                    'table' => 'tr_invoicing', 'column' => 'id', 'values' => $invoices,
                    'name' => 'Invoice draft', 'title' => 'id_spk_penawaran', 'ref' => null,
                    'fields' => array(
                        'total_nominal' => Audit_documents::field('Nominal', 'number'),
                        'ppn_jurnal' => Audit_documents::field('PPN', 'number'),
                        'pph_jurnal' => Audit_documents::field('PPh 23', 'number'),
                        'total_akhir_jurnal' => Audit_documents::field('Total', 'number'),
                    ),
                ),
                array(
                    'table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => $invoices,
                    'name' => 'Jurnal', 'title' => 'no_jurnal', 'ref' => null,
                    'fields' => array(
                        'coa' => Audit_documents::field('COA'),
                        'debit' => Audit_documents::field('Debit', 'number'),
                        'kredit' => Audit_documents::field('Kredit', 'number'),
                    ),
                ),
            );
        }
        if ($ctx['created']) { return array(); }
        if ($ctx['method'] === 'update_actual_plan_tagih') {
            return array(Plan_tagih_specs::terms('status_terakhir', array('1'), null, null));
        }
        $id = $ctx['post']['id_detail_plan_tagih'] ?? '';
        $id = is_scalar($id) ? trim((string) $id) : '';
        return array(Plan_tagih_specs::terms('id', array($id)), $actual('id_detail_plan_tagih', array($id)));
    },
);
