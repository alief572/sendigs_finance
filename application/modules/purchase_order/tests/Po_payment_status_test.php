<?php
// Status bayar RI dibaca dari payment_approve (status 2 + id_payment), bukan tr_expense.status. SQLite di memori.
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_post.php';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) exit("SKIP: pdo_sqlite tidak tersedia\n");
$db = new PDO('sqlite::memory:');
$db->exec("CREATE TABLE tr_invoice_po (id TEXT); CREATE TABLE payment_approve (no_doc TEXT, status INT, id_payment TEXT);
    INSERT INTO tr_invoice_po VALUES ('RI-1'), ('RI-2'), ('RI-3'), ('RI-4');
    INSERT INTO payment_approve VALUES ('RI-1', 2, 'BK-1'), ('RI-2', 1, ''), ('RI-3', 2, '');");
$hasil = $db->query('SELECT i.id, ' . Po_post::SQL_PAYMENT . ' FROM tr_invoice_po i ORDER BY i.id')->fetchAll(PDO::FETCH_KEY_PAIR);
if ($hasil !== array('RI-1' => 'BK-1', 'RI-2' => null, 'RI-3' => null, 'RI-4' => null)) {
    fwrite(STDERR, 'FAIL: ' . json_encode($hasil) . "\n");
    exit(1);
}
echo "PASS status bayar RI\n";
