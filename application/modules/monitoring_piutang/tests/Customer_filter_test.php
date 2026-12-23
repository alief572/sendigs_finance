<?php
// Jalankan: php application/modules/monitoring_piutang/tests/Customer_filter_test.php (tanpa database)
// Nama customer berspasi di ujung harus tetap cocok dengan nilai filter (yang selalu di-trim oleh Piutang_aging::param).
define('BASEPATH', __DIR__);
define('DBCNL', 'db_consultant_new');
#[\AllowDynamicProperties]
class BF_Model {}
require_once __DIR__ . '/../models/Monitoring_piutang_model.php';

class CustomerResult { function __construct(private array $rows) {} function result_array() { return $this->rows; } }
class CustomerDb {
    public $rows = [];
    function table_exists($table) { return false; }
    function query($sql, $bind = []) { return new CustomerResult(strpos($sql, 'FROM tr_invoicing') !== false ? $this->rows : []); }
}

$n = 0;
function check($value, $message) { global $n; $n++; if (!$value) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$model = (new ReflectionClass('Monitoring_piutang_model'))->newInstanceWithoutConstructor();
$model->db = new CustomerDb();
$row = ['id' => 'a', 'no_invoice' => '276/STM/2026', 'tgl_invoice' => '2026-11-03', 'customer' => 'PT A ',
    'company' => '7', 'saldo' => 100, 'sts_close' => null, 'plan_bayar' => '2026-11-20'];
$model->db->rows = [$row, ['id' => 'b', 'customer' => " PT A\r\n"] + $row, ['id' => 'c', 'customer' => null] + $row];

$rows = $model->get_rows(true);
check(array_column($rows, 'customer') === ['PT A', 'PT A', ''], 'customer di-trim, null menjadi string kosong');

$f = ['tab' => '4', 'customer' => Piutang_aging::param('PT A ')];
check(array_column(Piutang_aging::filter_ar_rows($rows, $f, '2026-12-23'), 'id') === ['a', 'b'], 'filter customer Follow Up');
check(count(Piutang_aging::monitoring_base($rows, ['customer' => $f['customer']], '2026-12-23')) === 2, 'filter customer Monitoring');
check($model->get_row('a')['customer'] === 'PT A', 'get_row ikut di-trim');
echo "PASS: $n assertions\n";
