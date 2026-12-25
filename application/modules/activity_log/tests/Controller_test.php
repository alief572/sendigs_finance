<?php
define('BASEPATH', __DIR__);
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class CI_Model { public function __construct() {} }
require dirname(__DIR__) . '/models/Activity_log_model.php';
require dirname(__DIR__) . '/controllers/Activity_log.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function log_message($level, $message) {}
function base_url($path) { return '/test/' . $path; }
function site_url($path) { return '/test/' . $path; }
function audit_log($message, $status = null, $context = array()) { $GLOBALS['logged'][] = array($message, $context); return true; }
class ControllerAuth { public $allow = false; public function has_permission($permission) { return $this->allow && $permission === 'Activity_Log.View'; } }
class ControllerInput { public $values = array(); public function get($key, $filter) { return $this->values; } }
class ControllerOutput {
    public $status = 200, $body;
    public function set_status_header($status) { $this->status = $status; return $this; }
    public function set_content_type($type, $charset) { return $this; }
    public function set_header($header) { return $this; }
    public function set_output($body) { $this->body = $body; return $this; }
}
class ControllerTemplate { public $rendered; public function render($view, $data) { $this->rendered = array($view, $data); } }
class ControllerDb {
    public $save_queries = true, $committed = false;
    public function query($sql) { return true; }
    public function trans_begin() { return true; }
    public function trans_commit() { $this->committed = true; return true; }
    public function trans_rollback() { return true; }
}
class ControllerModel extends Activity_log_model {
    public $calls = 0;
    public function page($options) { $this->calls++; return array('draw' => $options['draw'], 'recordsTotal' => 1, 'recordsFiltered' => 1, 'data' => array()); }
    public function detail($id) { $this->calls++; return $id === 'ok' ? array('id' => 'ok', 'status' => '1', 'module' => 'request_payment') : null; }
    public function choices() { $this->calls++; return array('modules' => array('<script>alert(1)</script>'), 'actions' => array('Edit'), 'users' => array('"><img src=x>')); }
    public function export_rows($options, $batchSize = 500) {
        $this->calls++;
        yield array('2026-10-01 10:00:00', 'andi', 'Expense', 'Edit', 'ER-1', "=FORMULA\nbaris dua", '', 'Sukses');
    }
}
class TestController extends Activity_log {
    public function __construct() {
        $this->auth = new ControllerAuth(); $this->input = new ControllerInput(); $this->output = new ControllerOutput();
        $this->template = new ControllerTemplate(); $this->Activity_log_model = new ControllerModel(); $this->db = new ControllerDb();
    }
}
$GLOBALS['logged'] = array();
foreach (array('index', 'data', 'detail', 'export_csv') as $endpoint) {
    $controller = new TestController(); $controller->$endpoint();
    check($controller->output->status === 403 && $controller->Activity_log_model->calls === 0, 'Endpoint tanpa izin membaca log: ' . $endpoint);
}
check($GLOBALS['logged'] === array(), 'Export ditolak tidak boleh dicatat sebagai Export');
$controller = new TestController(); $controller->auth->allow = true;
$controller->data();
check($controller->output->status === 200 && isset(json_decode($controller->output->body, true)['recordsTotal']), 'Daftar tidak tampil');
$controller->detail('missing'); check($controller->output->status === 404, 'ID hilang harus 404');
$controller->detail('ok'); check(json_decode($controller->output->body, true)['data']['module_label'] === 'Request Payment', 'Label modul salah');
$controller->input->values = array('date_from' => 'invalid'); $controller->data();
check($controller->output->status === 422, 'Filter tidak valid harus ditolak');
$controller->export_csv(); check($controller->output->status === 422 && $GLOBALS['logged'] === array(), 'Filter export tidak valid harus ditolak');
$controller->input->values = array();
ob_start(); $controller->export_csv(); $csv = ob_get_clean();
check($controller->db->committed && $controller->db->save_queries === true, 'Export harus menutup snapshot');
$stream = fopen('php://memory', 'r+'); fwrite($stream, substr($csv, 3)); rewind($stream);
$header = fgetcsv($stream, 0, ',', '"', ''); $first = fgetcsv($stream, 0, ',', '"', ''); fclose($stream);
check(count($header) === 8 && $first[5] === "'=FORMULA\nbaris dua", 'CSV salah atau formula tidak dinetralkan');
check(count($GLOBALS['logged']) === 1 && $GLOBALS['logged'][0][1]['action'] === 'Export', 'Export harus dicatat sekali');
$controller->index(); extract($controller->template->rendered[1]);
ob_start(); require dirname(__DIR__) . '/views/index.php'; $html = ob_get_clean();
check(strpos($html, '<script>alert(1)</script>') === false && strpos($html, '"><img src=x>') === false, 'Pilihan filter tidak di-escape');
echo "PASS: izin di setiap endpoint, validasi, CSV, export dicatat, escaping\n";
