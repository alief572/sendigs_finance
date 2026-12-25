<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Receipt_activity.php';

/** Kait Activity Log untuk controller Penerimaan. Kegagalan di sini tidak boleh mengganggu proses bisnis. */
trait Receipt_activity_hook
{
    private $activity;

    private function startActivity($module, $method)
    {
        $this->activity = null;
        try {
            $activity = new Receipt_activity(function () {
                if (!isset($this->load) || !method_exists($this->load, 'database')) { throw new RuntimeException('Audit reader unavailable'); }
                $reader = $this->load->database('default', true);
                // Foto tidak boleh memakai koneksi transaksi bisnis.
                if ($reader === ($this->db ?? null)) { throw new RuntimeException('Audit reader unavailable'); }
                return $reader;
            });
            $activity->begin($module, $method, (array) $_POST);
            $this->activity = $activity;
        } catch (Throwable $error) {
            log_message('error', 'Penerimaan: activity log tidak tersedia.');
        }
    }

    private function activityContext($status, array $data)
    {
        try {
            return $this->activity ? $this->activity->finish($status, $data) : array();
        } catch (Throwable $error) {
            log_message('error', 'Penerimaan: activity log tidak tersedia.');
            return array();
        }
    }
}
