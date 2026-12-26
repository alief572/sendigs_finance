<?php
// Peta Activity Log batch 9a (data master), termasuk aturan penyamaran data sensitif.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$create = function ($table, $columns, $key = 'id INTEGER PRIMARY KEY') use ($db) {
    $db->query('CREATE TABLE ' . $table . ' (' . $key . ', ' . implode(' TEXT, ', explode(',', $columns)) . ' TEXT)');
};
$create('ms_bank', 'bank,rekening,nama,coa_bank,deleted');
$create('ms_satuan', 'code,nama,deleted');
$create('employees', 'name,nik,company_id,address,salary', 'id TEXT PRIMARY KEY');
$create('new_supplier', 'kode_supplier,nama,telp,email,address,bank_account,deleted_date');
$create('supplier_rekening', 'id_supplier,bank,nomor,atas_nama,utama');
$create('supplier_penilaian', 'id_supplier,skor,catatan,created_at');
$create('master_customers', 'id_customer,name_customer,telephone,telephone_2,fax,email,address_office,name_bank,no_rekening,nama_rekening,alamat_bank,npwp,npwp_name,npwp_address,payment_term,activation,deleted');
$create('child_customer_pic', 'id_customer,name_pic,phone_pic,email_pic,position_pic');
$create('child_category_customer', 'id_customer,name_category_customer');

$activity = function ($module) use ($db) {
    return new Document_activity($db, require APPPATH . "modules/$module/libraries/" . ucfirst($module) . '_activity_map.php');
};
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, array $expected) use ($lines) {
    $missing = array_diff($expected, $lines($r));
    check(!$missing, 'Tidak tampil: ' . implode('; ', $missing) . ' dalam ' . implode('; ', $lines($r)));
};
$secret = function ($r, array $values) {
    $json = json_encode($r);
    foreach ($values as $value) { check(strpos($json, $value) === false, "Data sensitif bocor: $value"); }
};

// Bank: tambah, ganti nama, hapus; rekening disamarkan.
$bank = $activity('master_bank');
$bank->begin('save_bank', array('id' => ''));
$db->insert('ms_bank', array('id' => 1, 'bank' => 'BCA', 'rekening' => '9876543210', 'nama' => 'PT A', 'deleted' => '0'));
$r = $bank->finish(1, array('id' => '1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'BCA', 'Tambah bank');
$has($r, array('Rekening bank BCA|Nomor rekening|>******3210'));
$secret($r, array('9876543210'));
$bank->begin('save_bank', array('id' => '1'));
$db->update('ms_bank', array('rekening' => '1111113210', 'bank' => 'BCA Baru'), array('id' => 1));
$r = $bank->finish(1, array('id' => '1'));
check(array_column($r['refs'], 'ref_no') === array('BCA Baru', 'BCA'), 'Ganti nama tertaut');
$has($r, array('Rekening bank BCA Baru|Nomor rekening|******3210>******3210 (diubah)'));
$bank->begin('add');
check(!empty($bank->finish(1, array())['read']), 'Form tercatat');

// Satuan: aksi dari isi request.
$unit = $activity('unit');
$unit->begin('add', array('id' => '', 'nama' => 'Rim'));
$db->insert('ms_satuan', array('id' => 3, 'code' => 'RIM', 'nama' => 'Rim', 'deleted' => 'N'));
$has($unit->finish(1, array('id' => '3')), array('Satuan Rim|Kode|>RIM'));

// Employee: NIK disamarkan, alamat dan gaji hanya ditandai.
$db->insert('employees', array('id' => 'E1', 'name' => 'Budi', 'nik' => '3174000011112222', 'address' => 'Jalan Rahasia 1', 'salary' => '5000000'));
$employee = $activity('employees');
$employee->begin('edit', array('name' => 'Budi'), array('E1'));
$db->update('employees', array('address' => 'Jalan Rahasia 2', 'salary' => '7500000'), array('id' => 'E1'));
$r = $employee->finish(1, array('id' => 'E1'));
$has($r, array('Employee Budi|Alamat|(tersembunyi)>(tersembunyi) (diubah)', 'Employee Budi|Gaji|(tersembunyi)>(tersembunyi) (diubah)'));
$secret($r, array('Rahasia', '5000000', '7500000', '3174000011112222'));

// Supplier: kontak dan rekening disamarkan; tabel rekening ikut.
$supplier = $activity('supplier');
$supplier->begin('add', array('id' => ''));
$db->insert('new_supplier', array('id' => 5, 'kode_supplier' => 'SUP-1', 'nama' => 'PT Pemasok', 'telp' => '081234567890', 'email' => 'finance@pemasok.co.id', 'address' => 'Jalan Gudang 9', 'bank_account' => '5550001234'));
$db->insert('supplier_rekening', array('id' => 1, 'id_supplier' => '5', 'bank' => 'BNI', 'nomor' => '5550001234', 'atas_nama' => 'PT Pemasok', 'utama' => '1'));
$r = $supplier->finish(1, array('id' => '5'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'PT Pemasok', 'Tambah supplier');
$has($r, array('Supplier PT Pemasok|Telepon|>********7890', 'Rekening BNI|Nomor rekening|>******1234', 'Supplier PT Pemasok|Alamat|>(tersembunyi)'));
$secret($r, array('081234567890', 'finance@pemasok', 'Jalan Gudang', '5550001234'));

// Customer: header, PIC, dan kategori; semua kontak disamarkan.
$customer = $activity('master_customers');
$customer->begin('saveNewcustomer', array('name_customer' => 'PT Pelanggan'));
$db->insert('master_customers', array('id' => 1, 'id_customer' => 'C1', 'name_customer' => 'PT Pelanggan', 'email' => 'admin@pelanggan.id', 'no_rekening' => '7770009999', 'deleted' => '0'));
$db->insert('child_customer_pic', array('id' => 1, 'id_customer' => 'C1', 'name_pic' => 'Sari', 'phone_pic' => '089998887776'));
$r = $customer->finish(1, array('id' => 'C1'));
check($r['ref_no'] === 'PT Pelanggan', 'Nama customer');
$has($r, array('Customer PT Pelanggan|Nomor rekening|>******9999', 'PIC Sari|Telepon|>********7776'));
$secret($r, array('admin@pelanggan', '7770009999', '089998887776'));

$customer = $activity('master_customers');
$customer->begin('deletelokal', array('id' => 'C1'));
$db->update('master_customers', array('deleted' => '1'), array('id_customer' => 'C1'));
$r = $customer->finish(1, array('id' => 'C1'));
$has($r, array('Customer PT Pelanggan|Dihapus|Tidak>Ya'));

// Halaman baca tidak dicatat.
foreach (array('coa_expense' => 'index', 'departements' => 'index', 'unit_packing' => 'index', 'accessories' => 'data_side_accessories', 'accessories_category' => 'index') as $module => $method) {
    $page = $activity($module);
    $page->begin($method);
    check(!empty($page->finish(1, array())['read']), "Halaman $module tercatat");
}

echo "PASS: peta activity log batch 9a (master)\n";
