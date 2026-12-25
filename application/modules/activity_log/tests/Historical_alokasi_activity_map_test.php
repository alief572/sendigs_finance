<?php
// Historical Alokasi: semua endpoint baca, tidak ada catatan untuk yang sukses.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

// Peta tanpa aksi tulis tidak boleh menyentuh database.
$activity = new Document_activity(function () { throw new LogicException('Database tidak boleh dibaca'); },
    require APPPATH . 'modules/historical_alokasi/libraries/Historical_alokasi_activity_map.php');
foreach (array('index', 'get_historical_alokasi', 'get_timeline') as $method) {
    $activity->begin($method, array('id' => '1'));
    check($activity->finish(1, array()) === array('read' => true), $method . ' harus dianggap baca');
    $activity->begin($method, array('id' => '1'));
    check($activity->finish(0, array()) === array(), $method . ' gagal tanpa konteks tambahan');
}

echo "PASS: baca sukses dan gagal\n";
