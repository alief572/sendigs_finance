<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Plan_tagih_specs.php';

/** Peta Activity Log Plan Tagih. */
return array(
    'writes' => array('save_plan_tagih' => 'Tambah', 'revisi_plan_tagih' => 'Edit', 'updateee' => 'Sinkron'),
    'reads' => array('index', 'add_plan_tagih', 'view_plan_tagih', 'edit_plan_tagih', 'get_data_spk'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $text = function ($value) { return is_scalar($value) ? trim((string) $value) : ''; };

        if ($ctx['method'] === 'updateee') {
            // Sinkron menyentuh banyak SPK; hanya perubahannya yang dicatat, tanpa tautan dokumen.
            return $ctx['created'] ? array() : array(Plan_tagih_specs::terms('status_terakhir', array('0', '1', '2', '3'), null, null));
        }
        if ($ctx['method'] === 'save_plan_tagih') {
            if ($ctx['created']) {
                $id = $text($ctx['result']['id'] ?? '');
                return array(Plan_tagih_specs::terms('id_header', array($id)), Plan_tagih_specs::header('id', array($id)));
            }
            // Sebelum disimpan belum ada dokumen; SPK yang sudah punya plan (ditolak) tetap tertaut.
            return array(Plan_tagih_specs::terms('id_spk_penawaran', array($text($ctx['post']['id_spk_penawaran'] ?? '')), array()));
        }
        if ($ctx['created']) { return array(); }
        $id = $text($ctx['post']['id_header'] ?? '');
        return array(Plan_tagih_specs::terms('id_header', array($id)), Plan_tagih_specs::header('id', array($id)));
    },
);
