<?php
// Monitoring Deposit: membuka halaman tidak dicatat, unduhan dicatat sebagai Export.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

// Peta tanpa aksi tulis tidak boleh menyentuh database.
$activity = new Document_activity(function () { throw new LogicException('Database tidak boleh dibaca'); },
    require APPPATH . 'modules/deposit_customer/libraries/Deposit_customer_activity_map.php');
foreach (array('index', 'detail') as $method) {
    $activity->begin($method);
    check($activity->finish(1, array()) === array('read' => true), $method . ' harus dianggap baca');
}
$activity->begin('export_excel', array(), array('CUST-1'));
check($activity->finish(1, array()) === array('action' => 'Export'), 'Unduhan harus Export');
$activity->begin('export_excel', array(), array('TIDAK-ADA'));
check($activity->finish(0, array('reason' => 'not_found')) === array('action' => 'Export'), 'Unduhan gagal tetap Export');

echo "PASS: baca, ekspor, ekspor gagal\n";
