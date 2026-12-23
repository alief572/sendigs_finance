<?php
// Standalone regression test: no application bootstrap or database writes.
define('BASEPATH', __DIR__);
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__) . '/controllers/Master_bank.php';

// Audit Trail Fase 15: controller memakai has_permission().
function has_permission($permission) { return true; }
function history($message) {}
function log_message($level, $message) { $GLOBALS['bank_coa_log'][] = $message; }
function show_error($message, $status = 500) { throw new RuntimeException($message, $status); }
function checkBankCoa($condition, $message)
{
    if (!$condition) { throw new RuntimeException($message); }
}
class BankCoaAuth { public function restrict($permission) {} }
class BankCoaSession { public function userdata($key) { return array(); } }
class BankCoaInput { public function post($key) { return '7'; } }
class BankCoaTemplate
{
    public $values = array();
    public $rendered = false;
    public function page_icon($icon) {}
    public function title($title) {}
    public function set($key, $value) { $this->values[$key] = $value; }
    public function render($view) { $this->rendered = true; }
}
class BankCoaResult
{
    public $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result() { return array(); }
    public function result_array() { return $this->rows; }
    public function row() { return (object) $this->rows[0]; }
}
class BankCoaDb
{
    public $hasKodeBank = false;
    public $fail = false;
    public $filters = array();
    public $rows = array();
    public function field_exists($field, $table)
    {
        checkBankCoa($field === 'kode_bank' && $table === 'coa_master', 'Wrong schema lookup');
        return $this->hasKodeBank;
    }
    public function select($fields) { return $this; }
    public function from($table) { return $this; }
    public function where($field, $value = null) { $this->filters[$field] = $value; return $this; }
    public function like($field, $value, $side) { $this->filters['prefix'] = array($field, $value, $side); return $this; }
    public function get()
    {
        if (!$this->hasKodeBank && array_key_exists('a.kode_bank IS NOT NULL', $this->filters)) { return false; }
        if ($this->fail) { return false; }
        $rows = array_filter($this->rows, function ($row) {
            if (array_key_exists('a.kode_bank IS NOT NULL', $this->filters)) { return $row['kode_bank'] !== null; }
            if (isset($this->filters['prefix'])) {
                return strpos($row['no_perkiraan'], $this->filters['prefix'][1]) === 0 && $row['level'] === '5';
            }
            return true;
        });
        return new BankCoaResult(array_values($rows));
    }
    public function error() { return array('code' => 1146, 'message' => 'Simulated missing table'); }
    public function get_where($table, $where)
    {
        return new BankCoaResult(array(array('id' => '7', 'bank' => '2', 'rekening' => '0012345', 'nama' => 'Perusahaan', 'coa_bank' => '1101-02-01')));
    }
}
class BankCoaController extends Master_bank
{
    public function __construct($accounting)
    {
        $this->accounting = $accounting;
        $this->db = new BankCoaDb();
        $this->auth = new BankCoaAuth();
        $this->session = new BankCoaSession();
        $this->input = new BankCoaInput();
        $this->template = new BankCoaTemplate();
    }
}
$rows = array(
    array('no_perkiraan' => '1101-02-00', 'nama' => 'BANK', 'level' => '4', 'kode_bank' => null),
    array('no_perkiraan' => '1101-02-01', 'nama' => 'Bank BCA', 'level' => '5', 'kode_bank' => 'BCA'),
    array('no_perkiraan' => '1101-02-02', 'nama' => 'Bank Mandiri', 'level' => '5', 'kode_bank' => null),
    array('no_perkiraan' => '1101-01-01', 'nama' => 'Kas Besar', 'level' => '5', 'kode_bank' => null)
);
foreach (array(false, true) as $hasKodeBank) {
    $db = new BankCoaDb();
    $db->hasKodeBank = $hasKodeBank;
    $db->rows = $rows;
    $controller = new BankCoaController($db);
    $controller->index();
    $expected = $hasKodeBank ? array('1101-02-01') : array('1101-02-01', '1101-02-02');
    checkBankCoa(array_column($controller->template->values['list_coa_bank'], 'no_perkiraan') === $expected, 'Incorrect bank COA options');
    checkBankCoa($controller->template->rendered, 'Master Bank page was not rendered');
    if (!$hasKodeBank) {
        checkBankCoa($db->filters['prefix'] === array('a.no_perkiraan', '1101-02-', 'after'), 'Incorrect fallback prefix');
    }
    echo 'PASS: ' . ($hasKodeBank ? 'schema with kode_bank' : 'legacy schema without kode_bank') . PHP_EOL;
}
$controller = new BankCoaController(new BankCoaDb());
$controller->index();
checkBankCoa($controller->template->values['list_coa_bank'] === array(), 'Empty COA should be supported');
echo 'PASS: empty bank COA list' . PHP_EOL;
$db = new BankCoaDb();
$db->fail = true;
$controller = new BankCoaController($db);
$GLOBALS['bank_coa_log'] = array();
try {
    $controller->index();
    throw new RuntimeException('Query failure was silently ignored');
} catch (RuntimeException $error) {
    checkBankCoa($error->getCode() === 500, 'Query failure should produce a controlled server error');
    checkBankCoa(!$controller->template->rendered, 'Failed query rendered an empty dropdown');
    checkBankCoa(count($GLOBALS['bank_coa_log']) === 1, 'Query failure was not logged');
}
echo 'PASS: database query failure' . PHP_EOL;
$controller = new BankCoaController(new BankCoaDb());
ob_start();
$controller->EditBank();
$response = json_decode(ob_get_clean(), true);
checkBankCoa(isset($response['coa_bank']) && $response['coa_bank'] === '1101-02-01', 'Edit form did not receive saved bank COA');
checkBankCoa($response['no_rek'] === '0012345', 'Account number lost leading zeros');
echo 'PASS: edit form receives saved COA and account number' . PHP_EOL;
