<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 2) . '/monitoring_piutang/libraries/Piutang_aging.php';

/**
 * Peta Activity Log Follow Up Piutang. Dashboard Plan Bayar (Plan_bayar.php, baca dan ekspor saja) ikut peta ini
 * karena satu folder modul; data, index, dan export-nya sama jenisnya.
 */
return array(
    'writes' => array('save' => 'Edit', 'close' => 'Close'),
    'reads' => array('index', 'data', 'form', 'history', 'plan_data', 'real_data'),
    'exports' => array('export'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = $ctx['post']['id'] ?? '';
        // Simpan/close hanya mengubah invoice yang sudah ada; baris AR/FU/bukti baru ikut terfoto lewat id_invoice.
        if ($ctx['created'] || !is_scalar($id) || trim((string) $id) === '') { return array(); }
        $id = trim((string) $id);
        $invoice = $labels->row('tr_invoicing', 'id', $id);
        if (!$invoice) { return array(); }
        $number = trim((string) ($invoice['no_invoice'] ?? '')) ?: $id;
        $f = array('Audit_documents', 'field');

        $fields = array('_status' => $f('Tahap invoice'), 'tgl_kirim' => $f('Tanggal kirim'), 'kirim_via' => $f('Dikirim via'),
            'ket_kirim' => $f('Keterangan kirim'), 'no_resi' => $f('No resi'), 'tgl_terima' => $f('Tanggal terima'),
            'ket_terima' => $f('Nama penerima'), 'bukti_terima_nama' => $f('Bukti terima'), 'fu_pic_nama' => $f('PIC penerima FU'));
        // Nomor telepon PIC tidak dicatat; hanya tanda bahwa isinya berubah dibanding foto sebelum aksi.
        $fields['_telp'] = $f('Telepon PIC');
        $phone = null;
        for ($i = 1; $i <= 4; $i++) {
            $fields += array("fu{$i}_plan" => $f("FU$i plan"), "fu{$i}_aktual" => $f("FU$i aktual"),
                "fu{$i}_status" => $f("FU$i status"), "fu{$i}_ket" => $f("FU$i keterangan"));
        }
        $fields += array('plan_bayar' => $f('Plan bayar'), 'ket_plan_bayar' => $f('Keterangan plan bayar'),
            'plan_bayar_nominal' => $f('Nominal plan bayar', 'number'));

        $child = function ($table, $name, Closure $row, array $fields) use ($id) {
            return array('table' => $table, 'column' => 'id_invoice', 'values' => array($id), 'name' => $name,
                'title' => '_title', 'ref' => null, 'fields' => $fields, 'row' => $row);
        };
        $titled = function ($row) use ($number) {
            $row['_title'] = $number;
            return $row;
        };
        $header = array('table' => 'tr_invoicing', 'column' => 'id', 'values' => array($id), 'name' => 'Invoice',
            'title' => '_ref', 'ref' => '_ref',
            'row' => function ($row) use ($number) {
                $row['_ref'] = $number;
                $row['_close'] = (string) ($row['sts_close'] ?? '') === '1' ? 'Close' : 'Belum close';
                return $row;
            },
            'fields' => array('no_faktur' => $f('No faktur'), '_close' => $f('Status close'),
                'close_date' => $f('Tanggal close'), 'close_reason' => $f('Keterangan close')));
        return array($header,
            // tr_invoice_ar tidak punya kolom id; satu baris per invoice.
            $child('tr_invoice_ar', 'Follow up', function ($row) use ($number, &$phone) {
                $current = trim((string) ($row['fu_pic_telp'] ?? ''));
                $phone = $phone ?? $current; // panggilan pertama = foto sebelum aksi
                $row['_telp'] = $current === '' ? '' : ($current === $phone || $phone === '' ? 'Tersimpan' : 'Diubah');
                $row['_title'] = $number;
                $row['id'] = $row['id_invoice'];
                $row['_status'] = Piutang_aging::status_label(Piutang_aging::ar_status($row));
                return $row;
            }, $fields),
            $child('tr_invoice_ar_fu', 'FU tambahan', function ($row) use ($number) {
                $row['_title'] = $row['ke'] . ' ' . $number;
                return $row;
            }, array('ke' => $f('FU ke'), 'plan' => $f('Plan'), 'aktual' => $f('Aktual'), 'status' => $f('Status'), 'ket' => $f('Keterangan'))),
            $child('tr_invoice_ar_bukti', 'Bukti tambahan', $titled, array('nama' => $f('Nama file'))));
    },
);
