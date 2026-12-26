<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Approval Perubahan Budget Periodik. */
require_once dirname(__DIR__, 2) . '/budget_coa/libraries/Budget_specs.php';

return array(
    'writes' => array('save_decision' => function (array $ctx) {
        $decisions = array_values((array) ($ctx['post']['decision'] ?? array()));
        $rejected = count(array_keys($decisions, 'R', true));
        if ($rejected === 0) { return 'Setujui'; }
        return $rejected === count($decisions) ? 'Tolak' : 'Approval';
    }),
    'reads' => array('index', 'get_data', 'view', 'proses'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['created']) { return array(); }
        $number = is_scalar($ctx['post']['no_bg'] ?? '') ? trim((string) ($ctx['post']['no_bg'] ?? '')) : '';
        $specs = Budget_specs::change($number, $labels);
        // Master budget periodik yang terkena keputusan.
        $ids = array();
        $owner = $labels->lookup('tr_budget_bg_line', 'id', 'no_bg');
        foreach ($labels->lookup('tr_budget_bg_line', 'id', 'id_budget') as $line => $id) {
            if (($owner[$line] ?? '') === $number && $id !== null && $id !== '') { $ids[] = (string) $id; }
        }
        $specs[] = array(
            'table' => 'ms_budget_rutin', 'column' => 'id', 'values' => $ids, 'name' => 'Budget periodik', 'title' => 'nama', 'ref' => null,
            'fields' => array(
                'nama' => Audit_documents::field('Nama'),
                'coa' => Audit_documents::field('COA', 'text', Budget_specs::coa($labels)),
                'tipe' => Audit_documents::field('Tipe'),
                'tanggal' => Audit_documents::field('Tanggal'),
                'nilai' => Audit_documents::field('Nilai', 'number'),
                'aktif' => Audit_documents::field('Aktif', 'text', array('1' => 'Ya', '0' => 'Tidak')),
            ),
        );
        return $specs;
    },
);
