<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Record an activity without changing the business connection or response. */
if (!function_exists('audit_log')) {
    function audit_log($message, $status = null, $context = array())
    {
        try {
            $CI =& get_instance();
            $CI->load->library('Audit_logger');
            return $CI->audit_logger->write($message, $status, $context);
        } catch (Throwable $error) {
            log_message('error', 'Audit Trail: writer unavailable.');
            return false;
        }
    }
}

/** Internal legacy bridge: defer only when an explicitly activated recorder owns the request. */
if (!function_exists('audit_trail_legacy_log')) {
    function audit_trail_legacy_log($message, $status = null, $context = array())
    {
        try {
            $CI =& get_instance();
            if (isset($CI->module_audit_recorder) && $CI->module_audit_recorder->owns_request()) {
                return $CI->module_audit_recorder->defer($message, $status, $context);
            }
            return audit_log($message, $status, $context);
        } catch (Throwable $error) {
            log_message('error', 'Audit Trail: legacy bridge unavailable.');
            return false;
        }
    }
}

/** Tombol "Lihat Riwayat" untuk satu dokumen. Kosong bila user tidak punya Activity_Log.View. */
if (!function_exists('activity_history_link')) {
    function activity_history_link($no_doc, $class = 'btn btn-default btn-sm')
    {
        $no_doc = trim((string) $no_doc);
        // Tombol tambahan: kegagalan cek izin atau URL tidak boleh ikut menggagalkan daftar.
        try {
            if ($no_doc === '' || !function_exists('has_permission') || !has_permission('Activity_Log.View')) {
                return '';
            }
            return ' <a class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" href="'
                . htmlspecialchars(site_url('activity_log') . '?ref=' . rawurlencode($no_doc), ENT_QUOTES, 'UTF-8')
                . '" title="Lihat Riwayat" aria-label="Lihat Riwayat"><i class="fa fa-history"></i></a>';
        } catch (Throwable $error) {
            return '';
        }
    }
}
