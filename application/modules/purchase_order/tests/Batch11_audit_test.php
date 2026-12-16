<?php
// Audit Trail Fase 8 batch 11 (purchase_order): saveEditInventory, saveEditInventorylama, saveEditInventoryOld.
// Ketiganya memanggil Pr_model::generate_id() yang tidak ada: selalu Error sebelum menulis, dan tetap demikian.
// Controller dan recorder asli; DB, auth, dan model adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {}
class P8Denied extends RuntimeException {}
class P8Db
{
    public $log = array();
    function __call($name, $args) { $this->log[] = $name; return $this; }
}
class P8Auth
{
    public $restricted = array();
    function restrict($p) { $this->restricted[] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); }
    function user_id() { return 7; }
}
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load { function library($name, $config = null) {} }
class P8PrModel {} // seperti model asli: tanpa generate_id()
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PO_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order.php';

function runP8($method, $options = array())
{
    global $ci, $scenario, $events, $cases;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Purchase_order'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->Pr_model = new P8PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    $_POST = array('hd1' => array('1' => array('id_category3' => 'PRIVATE', 'id_bentuk' => 'PRIVATE')));
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0];
    check($event['context']['module'] === 'purchase_order' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    check($out === '' && $event['status'] === 0, $method . ': no response body, event is a failure');
    check($ci->auth->restricted === array('Purchase_Order.Add'), $method . ' needs Purchase_Order.Add');
    // Satu-satunya pemanggilan DB yang boleh adalah rollback pengaman di auditedWrite.
    check(array_diff($ci->db->log, array('trans_rollback')) === array(), $method . ' must not touch data: ' . implode(',', $ci->db->log));
    return array($event, $error, $ci);
}

// Model asli (dan kelas dasarnya) memang tidak punya generate_id().
foreach (array('modules/purchase_order/models/Pr_model.php', 'core/BF_Model.php') as $file) {
    $source = is_file(APPPATH . $file) ? file_get_contents(APPPATH . $file) : '';
    check(!preg_match('/function\s+generate_id\s*\(/i', $source), 'generate_id now exists in ' . $file . ': review batch 11');
}

foreach (array('saveEditInventory', 'saveEditInventorylama', 'saveEditInventoryOld') as $method) {
    list($event, $error) = runP8($method);
    check($error instanceof Error && strpos($error->getMessage(), 'generate_id') !== false, $method . ' still fatals on generate_id');
    check($event['context']['data']['reason'] === 'exception' && $event['context']['data']['outcome'] === 'failed', $method . ' logged as exception');

    list($event, $error, $ci) = runP8($method, array('deny' => true));
    check($error instanceof P8Denied && $event['context']['data']['reason'] === 'permission_denied' && $ci->db->log === array(), $method . ' denied');

    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, $error) = runP8($method, array($fault => true));
        check($error instanceof Error && strpos($error->getMessage(), 'generate_id') !== false, $method . ' behaviour unchanged on ' . $fault);
    }
}

echo 'PASS purchase_order batch 11: ' . $cases . " controller/recorder scenarios\n";
