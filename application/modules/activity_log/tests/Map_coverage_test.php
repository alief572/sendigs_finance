<?php
// Setiap modul berpeta: semua method yang dicatat controller harus terklasifikasi tulis, baca, ekspor, atau cetak.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

/** Nama method yang membuka pencatatan di satu controller. */
function recorded_methods($source)
{
    $found = array();
    preg_match_all('/(?:beginAudit|endpoint|audited(?:Page|Write|ModelWrite)?)\(__FUNCTION__|writeAction\([^;]*__FUNCTION__|recorder->begin\([^;]*__FUNCTION__/', $source, $hits, PREG_OFFSET_CAPTURE);
    foreach ($hits[0] as $hit) {
        preg_match_all('/function\s+(\w+)\s*\(/', substr($source, 0, $hit[1]), $m);
        if ($m[1]) { $found[] = end($m[1]); }
    }
    // Gaya laporan: nama method ditulis sebagai teks.
    preg_match_all("/->audited\(\s*'(\w+)'/", $source, $m);
    $reported = $m[1];
    // Gaya PR Stok: nama method diambil router, jadi setiap method yang menutup log ikut terhitung.
    preg_match_all('/\$this->recordAudit\(/', $source, $hits, PREG_OFFSET_CAPTURE);
    foreach ($hits[0] as $hit) {
        preg_match_all('/function\s+(\w+)\s*\(/', substr($source, 0, $hit[1]), $m);
        if ($m[1] && !in_array(end($m[1]), array('__construct', 'guard', 'reject', 'missing'), true)) { $found[] = end($m[1]); }
    }
    // Gaya RFQ: nama aksi diteruskan sebagai teks ke pembungkus Rfq_controller.
    preg_match_all("/->(?:page|write|send_file)\(\s*'(rfq_\w+)'/", $source, $m);
    $found = array_merge($found, $reported, $m[1]);
    preg_match_all("/endpointAudit\(\s*'\w+'\s*,\s*'(\w+)'/", $source, $m);
    return array_unique(array_merge($found, $m[1]));
}

$sample = "function a() { \$this->beginAudit(__FUNCTION__); } function b() { \$this->endpointAudit('x', 'b', 'B', 'runB'); }";
check(recorded_methods($sample) === array('a', 'b'), 'Pembaca method salah');
$sample = 'function c() { $this->endpoint(__FUNCTION__, $x); } function d() { $this->writeAction("post", __FUNCTION__); }'
    . ' function e() { $this->module_audit_recorder->begin("m", __FUNCTION__, []); }';
check(recorded_methods($sample) === array('c', 'd', 'e'), 'Pembaca method salah (gaya Jurnal All)');

$maps = glob(APPPATH . 'modules/*/libraries/*_activity_map.php');
foreach ($maps as $file) {
    $module = basename(dirname($file, 2));
    $map = require $file;
    $known = array_merge(array_keys($map['writes'] ?? array()), $map['reads'] ?? array(), $map['exports'] ?? array(), $map['prints'] ?? array());
    $found = array();
    foreach (glob(APPPATH . "modules/$module/controllers/*.php") as $controller) {
        $found = array_merge($found, recorded_methods(file_get_contents($controller)));
    }
    $unknown = array_diff($found, $known);
    check($found && !$unknown, $module . ' belum terklasifikasi: ' . implode(',', $unknown));
    check(is_callable($map['specs'] ?? null) || empty($map['writes']), $module . ': specs tidak bisa dipanggil');
}
$sample = "function f() { \$this->audited(__FUNCTION__, 'F', 'runF'); } function guard() { \$this->recordAudit('x', 0); } function g() { \$this->recordAudit('G', 1); }";
check(recorded_methods($sample) === array('f', 'g'), 'Pembaca method salah (gaya PR)');

$sample = 'function h() { $this->auditedPage(__FUNCTION__, 1); } function i() { $this->auditedWrite(__FUNCTION__, 1); } function j() { $this->auditedModelWrite(__FUNCTION__, 1); }';
check(recorded_methods($sample) === array('h', 'i', 'j'), 'Pembaca method salah (gaya pembelian)');

$sample = "function k() { return \$this->write('rfq_save', 'x'); }";
check(recorded_methods($sample) === array('rfq_save'), 'Pembaca method salah (gaya RFQ)');

echo 'PASS: ' . count($maps) . " peta modul terklasifikasi\n";
