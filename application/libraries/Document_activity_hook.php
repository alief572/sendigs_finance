<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Document_activity.php';

/**
 * Kait Activity Log Tahap 2 untuk controller. Kegagalan di sini tidak boleh mengganggu proses bisnis.
 *
 * Controller ber-Audit_endpoint: cukup `use Document_activity_hook;` (endpointStart dan endpointContext
 * dipanggil oleh Audit_endpoint).
 *
 * Controller ber-beginAudit/completeAudit:
 *   setelah recorder->begin() berhasil : $this->startActivity('<modul>', $method, $args);
 *   di completeAudit()                 : array(...) + $this->activityContext($status, $data)
 */
trait Document_activity_hook
{
    private $documentActivity;

    private function startActivity($module, $method, array $args = array())
    {
        $this->documentActivity = null;
        try {
            $file = dirname(__DIR__) . '/modules/' . $module . '/libraries/' . ucfirst($module) . '_activity_map.php';
            if (!is_file($file)) { return; }
            $activity = new Document_activity(function () {
                if (!isset($this->load) || !method_exists($this->load, 'database')) { throw new RuntimeException('Audit reader unavailable'); }
                $reader = $this->load->database('default', true);
                // Foto tidak boleh memakai koneksi transaksi bisnis.
                if ($reader === ($this->db ?? null)) { throw new RuntimeException('Audit reader unavailable'); }
                return $reader;
            }, require $file);
            $activity->begin($method, (array) $_POST, $args);
            $this->documentActivity = $activity;
        } catch (Throwable $error) {
            log_message('error', 'Activity log tidak tersedia untuk ' . $module . '.');
        }
    }

    private function activityContext($status, array $data = array())
    {
        try {
            return $this->documentActivity ? $this->documentActivity->finish($status, $data) : array();
        } catch (Throwable $error) {
            log_message('error', 'Activity log gagal disusun.');
            return array();
        }
    }

    private function endpointStart($module, $method, array $args)
    {
        $this->startActivity($module, $method, $args);
    }

    private function endpointContext($status, array $data)
    {
        // Audit_endpoint: argumen URL dan endpointNote() ikut diteruskan ke peta.
        return $this->activityContext($status, $data + (property_exists($this, 'endpointData') ? $this->endpointData : array()));
    }
}
