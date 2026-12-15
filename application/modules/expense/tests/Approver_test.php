<?php
// Nama approver expense project Consultant diambil dari user Consultant, bukan user Finance ber-id sama. Tanpa DB.
// Jalankan: php application/modules/expense/tests/Approver_test.php
define('BASEPATH', __DIR__);
define('DBCNL', 'cnl_fixture');
require dirname(__DIR__) . '/libraries/Expense_approver.php';

class ApproverDb {
    public $queries = array();
    public function query($sql, $params) {
        $this->queries[] = $sql;
        $row = $params[0] === '12' ? array('nm_lengkap' => 'Approver Consultant') : null;
        return new class($row) { function __construct(private $row) {} function row_array() { return $this->row; } };
    }
}
function ok($c, $m) { if (!$c) throw new RuntimeException('GAGAL: ' . $m); }

$db = new ApproverDb;
ok(Expense_approver::consultant_name($db, array('project_consultant' => '1', 'approved_by' => '12')) === 'Approver Consultant', 'array dari list');
ok(Expense_approver::consultant_name($db, (object) array('project_consultant' => 1, 'approved_by' => 12)) === 'Approver Consultant', 'object dari view');
ok(strpos($db->queries[0], 'cnl_fixture.users') !== false, 'membaca user Consultant');
ok(Expense_approver::consultant_name($db, array('project_consultant' => '1', 'approved_by' => '99')) === 'User Consultant #99', 'id tidak ditemukan tidak jatuh ke user Finance');
$before = count($db->queries);
ok(Expense_approver::consultant_name($db, array('project_consultant' => null, 'approved_by' => '12')) === null, 'expense Finance biasa tidak berubah');
ok(Expense_approver::consultant_name($db, array('project_consultant' => '1', 'approved_by' => 'ria')) === null, 'username Finance tidak berubah');
ok(Expense_approver::consultant_name($db, array('project_consultant' => '1', 'approved_by' => '')) === null && count($db->queries) === $before, 'tanpa query bila bukan id Consultant');
echo "PASS: 7 cek approver expense Consultant\n";
