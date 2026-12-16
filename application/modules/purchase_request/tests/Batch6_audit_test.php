<?php
// Audit Trail Fase 7 batch 6 (purchase_request, 2 endpoint tulis terakhir): saveEditInventorylama, saveEditInventoryOld.
// Keduanya memanggil Pr_model::generate_id() yang tidak ada di repo, jadi selalu fatal sebelum menulis; hanya dibungkus audit.
// Controller dan recorder asli; DB, auth dan Pr_model adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'acc');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P7Denied extends RuntimeException {}
class P7Db
{
    public $calls = array(); public $writes = 0;
    function __call($name, $args) { return $this; }
    function trans_begin() { $this->calls[] = 'begin'; return true; }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function trans_commit() { $this->calls[] = 'commit'; return true; }
    function trans_status() { return true; }
    function insert() { $this->writes++; return true; } function update() { $this->writes++; return true; } function delete() { $this->writes++; return true; }
}
class P7Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P7Denied('Denied'); } function user_id() { return 7; } }
class P7Session { function userdata($key) { return array('username' => 'tester'); } }
class P7Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P7PrModel {}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';

function runP7($method, $options = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $_POST = array('hd1' => array('1' => array('id_category3' => 'K1', 'id_bentuk' => 'B1')));
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P7Db; $ci->auth = new P7Auth; $ci->session = new P7Session; $ci->load = new P7Load; $ci->Pr_model = new P7PrModel;
    $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' / ' . $error->getMessage() : ''));
    $event = $events[0]; check($event['context']['module'] === 'purchase_request' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false && empty($event['context']['sql']), $method . ': audit is clean');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

foreach (array('saveEditInventorylama', 'saveEditInventoryOld') as $method) {
    list($event, $out, $error, $ci) = runP7($method);
    check($event['status'] === 0 && data($event)['reason'] === 'exception' && data($event)['outcome'] === 'failed' && $error instanceof Error && $out === '' && $ci->db->writes === 0 && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true),
        $method . ' still fails without Pr_model::generate_id, is audited, writes nothing and rolls back');
    list($event, $out, $error, $ci) = runP7($method, array('deny' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $restricted === array('List_Outstanding_PR.Add') && $ci->db->calls === array(), $method . ' needs Add and does nothing when denied');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, , $error) = runP7($method, array($fault => true));
        check($event['status'] === 0 && $error instanceof Error, $method . ' keeps its original failure when the audit writer fails: ' . $fault);
    }
}
echo 'PASS purchase_request batch 6: ' . $cases . " controller/recorder scenarios\n";
