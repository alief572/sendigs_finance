<?php
// Parameter tabel approval PR Stock tidak boleh masuk mentah ke SQL. Model asli; DB fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases'] = ($GLOBALS['cases'] ?? 0) + 1; if (!$ok) throw new RuntimeException($message); }
function get_list_user() { return array(); }
class Result { function num_rows() { return 0; } function result_array() { return array(); } }
class Db
{
    public $sql = array();
    function escape_like_str($v) { return addslashes((string)$v); }
    function query($sql) { $this->sql[] = $sql; return new Result; }
}
class BF_Model { public $db; }
require dirname(__DIR__) . '/models/App_pr_stock_model.php';

function run($request)
{
    $model = (new ReflectionClass('App_pr_stock_model'))->newInstanceWithoutConstructor();
    $model->db = new Db;
    $_REQUEST = array_replace(array('tanda' => 'head', 'draw' => '1', 'start' => '0', 'length' => '10',
        'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc'))), $request);
    ob_start();
    $model->data_side_approval_pr_material();
    check(is_array(json_decode(ob_get_clean(), true)), 'keluaran JSON');
    return preg_replace('/\s+/', ' ', trim(end($model->db->sql)));
}

check(substr(run(array()), -55) === 'ORDER BY a.booking_date DESC, so_number asc LIMIT 0 ,10', 'input normal tidak berubah');
check(substr(run(array('start' => '20', 'length' => '25', 'order' => array(array('column' => '3', 'dir' => 'desc')))), -53) ==='ORDER BY a.booking_date DESC, no_pr desc LIMIT 20 ,25', 'halaman dan urutan');
$evil = "1; DROP TABLE users -- ";
foreach (array(
    array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('start' => array('x')),
    array('order' => array(array('column' => '1', 'dir' => 'asc, SLEEP(5)'))),
    array('order' => array(array('column' => $evil, 'dir' => $evil))),
    array('order' => 'x'),
) as $bad) {
    $sql = run($bad);
    check(!preg_match('/DROP|SLEEP|-5/', $sql), 'injeksi lolos: ' . $sql);
    check((bool)preg_match('/ORDER BY a\.booking_date DESC, (nomor|so_number|no_pr) (asc|desc) LIMIT \d+ ,\d+$/', $sql), 'bentuk SQL: ' . $sql);
}
check(strpos(run(array('length' => '-1')), 'LIMIT') === false, 'tampilkan semua tanpa LIMIT');

echo "PASS app_pr_stock query: {$GLOBALS['cases']} pemeriksaan\n";
