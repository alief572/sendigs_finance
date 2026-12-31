<?php
// Aturan item Create PO versi 2 (Po_pr::pilih) dan TOP. Jalankan: php Po_create_test.php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_pr.php';
require __DIR__ . '/../libraries/Po_v2.php';

$pass = 0;
function check($ok, $label)
{
    global $pass;
    if (!$ok) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    $pass++;
}
function ditolak(array $items, array $input, $mode)
{
    try {
        Po_pr::pilih($items, $input, $mode);
    } catch (InvalidArgumentException $e) {
        return true;
    }
    return false;
}

$items = array(
    array('id' => 1, 'nama' => 'A', 'sisa' => 0.0),
    array('id' => 2, 'nama' => 'B', 'sisa' => 22.0),
    array('id' => 3, 'nama' => 'C', 'sisa' => 5.0),
);
$baris = function ($qty, $harga = 100, $jenis = 'Barang') {
    return array('on' => '1', 'qty' => $qty, 'harga' => $harga, 'jenis' => $jenis);
};
$penuh = array(1 => $baris(3), 2 => $baris(22), 3 => $baris(5));
$ambil = Po_pr::pilih($items, $penuh, 'penuh');
check(array_column($ambil, 'id') === array(2, 3), 'item bersisa 0 tidak pernah diambil walau dikirim');
check(count(Po_pr::pilih($items, array(2 => $baris(10)), 'partial')) === 1, 'partial');
check(ditolak($items, $penuh, 'partial'), 'partial tetapi semua diambil');
check(ditolak($items, array(2 => $baris(22)), 'penuh'), 'penuh tetapi ada yang tidak dicentang');
check(ditolak($items, array(2 => $baris(23)), 'partial'), 'qty melebihi sisa');
check(ditolak($items, array(2 => $baris(0)), 'partial'), 'qty 0');
check(ditolak($items, array(2 => $baris(1, 0)), 'partial'), 'harga kosong');
check(ditolak($items, array(2 => $baris(1, 100, '')), 'partial'), 'jenis kosong');
check(ditolak($items, array(), 'partial'), 'tidak ada item');
check(ditolak($items, $penuh, ''), 'mode kosong');

$h = Po_v2::hitung(array(2 => array('qty' => 22, 'harga' => 333, 'diskon' => 0)), 1000, true);
check($h['gross'] == 8326 && $h['ppn'] == 916 && $h['total'] == 9242, 'total tanpa diskon dengan ongkir');
check(Po_journal::check_top(array(array('group_top' => 75, 'progress' => 50))) !== null, 'TOP bukan 100%');

// File penawaran RFQ disalin jadi lampiran PO.
$ci = new stdClass;
$ci->db = new class {
    public $ok = true, $baris = array();
    function insert($tabel, $data) { if ($this->ok) $this->baris[] = $data; return $this->ok; }
};
function &get_instance() { return $GLOBALS['ci']; }
$app = sys_get_temp_dir() . '/po_rfq_' . bin2hex(random_bytes(4)) . '/';
mkdir($app . 'uploads/rfq', 0775, true);
file_put_contents($app . 'uploads/rfq/a.pdf', 'isi');
file_put_contents($app . 'rahasia.pdf', 'x');
file_put_contents($app . 'uploads/rfq/b.php', 'x');
$salin = function ($path) use ($app) {
    try {
        (new Po_v2)->copy_rfq_file('P1', array($path, 'Penawaran.pdf'), '7', $app);
        return 'ok';
    } catch (Throwable $e) {
        return get_class($e);
    }
};
$hasil = function () use ($app) { return glob($app . 'uploads/po_lampiran/*'); };
foreach (array('uploads/rfq/tidak_ada.pdf', 'uploads/rfq/../../rahasia.pdf', 'uploads/rfq/b.php') as $p) check($salin($p) === 'InvalidArgumentException', 'ditolak: ' . $p);
check($salin('uploads/rfq/a.pdf') === 'ok' && count($hasil()) === 1 && file_get_contents($hasil()[0]) === 'isi', 'file RFQ disalin');
check($ci->db->baris[0]['nama'] === 'Penawaran.pdf' && is_file($app . $ci->db->baris[0]['path']) && is_file($app . 'uploads/rfq/a.pdf'), 'lampiran tercatat, file asli tetap');
$ci->db->ok = false;
check($salin('uploads/rfq/a.pdf') === 'RuntimeException' && count($hasil()) === 1, 'gagal insert: salinan dibuang');
array_map('unlink', array_merge($hasil(), glob($app . 'uploads/rfq/*'), array($app . 'rahasia.pdf')));
array_map('rmdir', array($app . 'uploads/po_lampiran', $app . 'uploads/rfq', $app . 'uploads', $app));

echo "PASS $pass\n";
