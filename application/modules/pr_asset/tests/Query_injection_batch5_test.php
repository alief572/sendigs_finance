<?php
// Parameter tabel kategori dan PR Asset tidak boleh masuk mentah ke SQL. Model asli; DB fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases'] = ($GLOBALS['cases'] ?? 0) + 1; if (!$ok) throw new RuntimeException($message); }
function getAcccesmenu($c) { return array('update' => '0', 'delete' => '0'); }
class Result { function num_rows() { return 0; } function result_array() { return array(); } }
class Uri { function segment($i) { return 'pr_asset'; } }
class Auth { function is_admin() { return true; } function user_id() { return 7; } }
class Db
{
    public $sql = array();
    function escape_like_str($v) { return addslashes((string)$v); }
    function escape($v) { return "'" . addslashes((string)$v) . "'"; }
    function query($sql) { $this->sql[] = $sql; return new Result; }
}
class BF_model { public $db, $uri, $auth; }
require dirname(__DIR__) . '/models/Pr_asset_model.php';

function run($method, $request)
{
    $model = (new ReflectionClass('Pr_asset_model'))->newInstanceWithoutConstructor();
    $model->db = new Db; $model->uri = new Uri; $model->auth = new Auth;
    $_REQUEST = array_replace(array('tanda' => 'approval_head', 'draw' => '1', 'start' => '0', 'length' => '10',
        'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc'))), $request);
    ob_start();
    $model->$method();
    check(is_array(json_decode(ob_get_clean(), true)), 'keluaran JSON');
    return trim(preg_replace('/\s+/', ' ', end($model->db->sql)));
}
$evil = "1; DROP TABLE x -- ";
foreach (array('get_json_category', 'get_data_json_pr_asset') as $method) {
    check(preg_match('/ORDER BY \S+ (asc|desc) LIMIT 0 ,10$/i', run($method, array())) === 1, "$method input normal");
    foreach (array(
        array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('start' => array('x')),
        array('order' => array(array('column' => '1', 'dir' => 'asc, SLEEP(5)'))),
        array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => array(array('column' => '99', 'dir' => 'asc'))),
        array('order' => 'x'),
    ) as $bad) {
        $sql = run($method, $bad);
        check(!preg_match('/DROP|SLEEP|-5/', $sql), "$method injeksi lolos: $sql");
        check((bool)preg_match('/ORDER BY \S+ (asc|desc) LIMIT \d+ ,\d+$/i', $sql), "$method bentuk SQL: $sql");
    }
    check(strpos(run($method, array('length' => '-1')), 'LIMIT') === false, "$method tampilkan semua tanpa LIMIT");
}
echo "PASS pr_asset query batch 5: {$GLOBALS['cases']} pemeriksaan\n";
