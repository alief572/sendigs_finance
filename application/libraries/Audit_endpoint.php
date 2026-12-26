<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Satu event audit per request untuk endpoint controller. Perilaku endpoint tidak diubah.
 * Jenis: 'page' (sukses bila selesai), 'read' (JSON; status gagal = ditolak), 'write' (JSON; sukses hanya bila status positif).
 * Kode yang berakhir dengan exit (export, redirect, show_error, restrict) wajib memanggil endpointDone/endpointReject dulu.
 * Event yang dibuka di sini membuat pencatat di lapisan bawah (mis. Invoice_consulting_service::mutate) mengalah.
 */
trait Audit_endpoint
{
    private $endpointOwned = false;
    private $endpointLabel = '';
    private $endpointData = array();

    protected function endpointAudit($module, $method, $label, $run, $args = array(), $kind = 'page')
    {
        $this->endpointOwned = false;
        $this->endpointLabel = $label;
        $this->endpointData = $this->endpointFilters($args);
        if (isset($this->load) && method_exists($this->load, 'library')) {
            $this->load->library('Module_audit_recorder');
        }
        if (isset($this->module_audit_recorder)) {
            $this->endpointOwned = (bool) $this->module_audit_recorder->begin($module, $method, array(), array(
                'id', 'id_customer', 'company', 'tahun', 'bulan', 'dari', 'sampai', 'tab', 'status', 'kategori',
                'start_date', 'end_date', 'reason', 'outcome'));
        }
        // Kait opsional Activity Log: foto data sebelum endpoint dijalankan.
        if ($this->endpointOwned && method_exists($this, 'endpointStart')) {
            $this->endpointStart($module, $method, $args);
        }
        ob_start();
        try {
            $result = call_user_func_array(array($this, $run), $args);
        } catch (Throwable $e) {
            ob_end_clean();
            $this->endpointFinish(' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        $echoed = (string) ob_get_clean();
        echo $echoed;
        $reason = $kind === 'page' ? null : $this->endpointReason($echoed, $kind);
        if ($reason !== null) {
            $this->endpointFinish(' ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        } else {
            $this->endpointDone();
        }
        return $result;
    }

    /** Data yang baru diketahui saat endpoint berjalan (mis. id dokumen baru). Hanya kunci dalam allowlist yang disimpan di log. */
    protected function endpointNote($key, $value)
    {
        $this->endpointData[$key] = $value;
    }

    protected function endpointDone()
    {
        $this->endpointFinish('', 1, array('outcome' => 'success'));
    }

    protected function endpointReject($reason, $outcome = 'rejected')
    {
        $this->endpointFinish(' ditolak', 0, array('reason' => $reason, 'outcome' => $outcome));
    }

    /** Sama dengan auth->restrict, tetapi penolakan dicatat lebih dulu (restrict mengakhiri request). */
    protected function endpointRestrict($permission)
    {
        if (function_exists('has_permission') && !has_permission($permission)) {
            $this->endpointReject('permission_denied', 'denied');
        }
        // Jangan pakai isset($this->auth): di HMVC hanya terbaca lewat __get sehingga selalu false dan izin terlewat.
        $this->auth->restrict($permission);
    }

    private function endpointFinish($suffix, $status, $data)
    {
        if ($this->endpointOwned) {
            $this->endpointOwned = false;
            // Controller boleh menambah konteks Activity Log lewat endpointContext().
            $extra = method_exists($this, 'endpointContext') ? $this->endpointContext($status, $data) : array();
            $this->module_audit_recorder->complete($this->endpointLabel . $suffix, $status,
                array('data' => $data + $this->endpointData, 'sql' => null) + $extra);
        }
    }

    private function endpointReason($echoed, $kind)
    {
        $body = $echoed;
        $output = $kind === 'page' ? null : $this->output; // bukan isset(): lihat endpointRestrict
        if (is_object($output) && method_exists($output, 'get_output')) {
            $body .= (string) $output->get_output();
        }
        $reply = json_decode(trim($body), true);
        $status = is_array($reply) ? ($reply['status'] ?? null) : null;
        if (in_array($status, array(0, '0', false, 'error'), true) || (is_array($reply) && !empty($reply['error']) && $status === null)) {
            return 'request_failed';
        }
        if ($kind === 'write' && !in_array($status, array(1, '1', true, 'success'), true)) {
            return 'unknown_result';
        }
        return null;
    }

    /** Hanya filter berbentuk kode/tanggal pendek; nama, teks pencarian, dan isi formulir tidak dicatat. */
    private function endpointFilters($args)
    {
        $values = array();
        foreach (array('id', 'id_customer', 'company', 'tahun', 'bulan', 'dari', 'sampai', 'tab', 'status', 'kategori', 'start_date', 'end_date') as $key) {
            $values[$key] = $_POST[$key] ?? $_GET[$key] ?? null;
        }
        if (isset($args[0])) {
            $values['id'] = $args[0];
        }
        return array_filter($values, function ($value) {
            return (is_string($value) || is_int($value)) && preg_match('#^[A-Za-z0-9_.\-/]{1,64}$#D', (string) $value);
        });
    }
}
