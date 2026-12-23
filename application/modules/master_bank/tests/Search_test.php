<?php
define('BASEPATH', __DIR__);
#[\AllowDynamicProperties]
class BF_Model {}
function has_permission($permission) { return false; }
function html_escape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
require dirname(__DIR__) . '/models/Master_bank_model.php';
class BankSearchInput
{
    public function post($key)
    {
        $values = array('draw' => '3', 'length' => '10', 'start' => '0', 'search' => array('value' => 'BCA'));
        return $values[$key];
    }
}
class BankSearchResult
{
    public $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
    public function row_array() { return array('nama' => 'Bank BCA'); }
}
class BankSearchDb
{
    public $filters = array();
    public function select($value) {}
    public function from($value) {}
    public function join($table, $condition, $type) {}
    public function where($field, $value) {}
    public function group_start() {}
    public function group_end() {}
    public function like($field, $value, $side) { $this->filters[$field] = $value; }
    public function or_like($field, $value, $side) { $this->like($field, $value, $side); }
    public function limit($length, $start) {}
    public function rows()
    {
        $bank = array('id' => '7', 'bank' => '2', 'rekening' => '0012345', 'nama' => 'Perusahaan', 'coa_bank' => '1101-02-01', 'nama_bank' => 'BCA');
        $values = array('a.bank' => $bank['bank'], 'b.nama_bank' => $bank['nama_bank'], 'a.rekening' => $bank['rekening'], 'a.nama' => $bank['nama']);
        foreach ($this->filters as $field => $search) {
            if (stripos($values[$field], $search) !== false) { return array($bank); }
        }
        return array();
    }
    public function count_all_results($table, $reset) { return count($this->rows()); }
    public function get() { return new BankSearchResult($this->rows()); }
}
class BankSearchModel extends Master_bank_model
{
    public function __construct()
    {
        $this->db = new BankSearchDb();
        $this->accounting = new BankSearchDb();
        $this->input = new BankSearchInput();
    }
}
ob_start();
(new BankSearchModel())->get_data_bank();
$response = json_decode(ob_get_clean(), true);
if ($response['draw'] !== 3 || $response['recordsFiltered'] !== 1 || count($response['data']) !== 1) {
    throw new RuntimeException('Searching the displayed bank name did not find its account');
}
if ($response['data'][0]['account_number'] !== '0012345' || trim($response['data'][0]['action']) !== '') {
    throw new RuntimeException('Account number or action permissions changed');
}
echo 'PASS: bank name search finds numeric bank id; account number and permissions preserved' . PHP_EOL;
