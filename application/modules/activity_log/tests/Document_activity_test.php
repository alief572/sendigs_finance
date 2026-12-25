<?php
// Mesin Activity Log berbasis peta (Tahap 2), dengan query builder CI asli di SQLite memori.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
require APPPATH . 'libraries/Document_activity_hook.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE doc (id INTEGER PRIMARY KEY, no_doc TEXT, bank TEXT, amount TEXT, status TEXT)');
$db->query('CREATE TABLE list_bank (id INTEGER PRIMARY KEY, nama_bank TEXT)');
$db->insert('list_bank', array('id' => 7, 'nama_bank' => 'BCA'));

$map = array(
    'writes' => array('save' => 'save', 'approve' => 'Setujui', 'delete' => 'Hapus'),
    'reads' => array('index'),
    'exports' => array('excel'),
    'prints' => array('print_doc'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $f = array('Audit_documents', 'field');
        $spec = function ($column, $value) use ($f, $labels) {
            return array(array('table' => 'doc', 'column' => $column, 'values' => array($value), 'name' => 'Dok', 'title' => 'no_doc', 'ref' => 'no_doc',
                'fields' => array('no_doc' => $f('Nomor'), 'bank' => $f('Bank', 'text', $labels->banks()), 'amount' => $f('Jumlah', 'number'),
                    'status' => $f('Status', 'text', array('0' => 'Menunggu', '1' => 'Disetujui')))));
        };
        if ($ctx['created']) { return $ctx['method'] === 'save' && empty($ctx['post']['id']) ? $spec('no_doc', $ctx['result']['no_doc'] ?? '') : array(); }
        return $spec('id', $ctx['post']['id'] ?? $ctx['args'][0] ?? '');
    },
);
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };

// Tambah: dokumen baru dicari dari hasil, jadi dokumen utama; kode tampil sebagai nama.
$activity->begin('save', array('id' => ''));
$db->insert('doc', array('id' => 1, 'no_doc' => 'D-1', 'bank' => '7', 'amount' => '100', 'status' => '0'));
$r = $activity->finish(1, array('no_doc' => 'D-1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'D-1', 'Tambah: dokumen salah');
check(in_array('Dok D-1|Bank|>BCA', $lines($r), true) && in_array('Dok D-1|Status|>Menunggu', $lines($r), true), 'Tambah: ' . implode('; ', $lines($r)));

// Edit, lalu simpan ulang tanpa perubahan.
$activity->begin('save', array('id' => '1'));
$db->update('doc', array('amount' => '150'), array('id' => 1));
$r = $activity->finish(1, array());
check($r['action'] === 'Edit' && $r['ref_no'] === 'D-1' && $lines($r) === array('Dok D-1|Jumlah|100>150'), 'Edit: ' . implode('; ', $lines($r)));
$activity->begin('save', array('id' => '1'));
$r = $activity->finish(1, array());
check(!empty($r['read']) && !isset($r['changes']), 'Edit tanpa perubahan harus dilewati');

// Aksi lewat parameter URL, gagal, ditolak.
$activity->begin('approve', array(), array('1'));
$db->update('doc', array('status' => '1'), array('id' => 1));
$r = $activity->finish(1, array());
check($r['action'] === 'Setujui' && $lines($r) === array('Dok D-1|Status|Menunggu>Disetujui'), 'Setujui: ' . implode('; ', $lines($r)));
$activity->begin('approve', array(), array('1'));
$r = $activity->finish(0, array());
check($r['action'] === 'Setujui' && $r['ref_no'] === 'D-1' && !isset($r['changes']), 'Gagal tetap bernomor tanpa rincian');
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak' && !isset($r['changes']), 'Ditolak salah');

// Baca, preview, ekspor, cetak, method tak dikenal.
$activity->begin('index');
check($activity->finish(1, array()) === array('read' => true) && $activity->finish(0, array()) === array(), 'Baca salah');
$activity->begin('approve', array(), array('1'));
check($activity->finish(1, array('outcome' => 'preview')) === array('read' => true), 'Preview salah');
$activity->begin('excel');
check($activity->finish(1, array()) === array('action' => 'Export'), 'Ekspor salah');
$activity->begin('print_doc', array(), array('1'));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === 'D-1' && !isset($r['changes']), 'Cetak salah');
$activity->begin('lain');
check($activity->finish(1, array()) === array(), 'Method tak dikenal harus kosong');

// id=0 dari form baru tetap Tambah; halaman baca yang ditolak berlabel.
$activity->begin('save', array('id' => '0'));
check($activity->finish(0, array())['action'] === 'Tambah', 'id=0 harus Tambah');
$activity->begin('index');
check($activity->finish(0, array('outcome' => 'forbidden')) === array('action' => 'Akses ditolak'), 'Baca ditolak harus berlabel');

// Hapus permanen: isi lama tetap terlihat.
$activity->begin('delete', array(), array('1'));
$db->delete('doc', array('id' => 1));
$r = $activity->finish(1, array());
check($r['action'] === 'Hapus' && $r['ref_no'] === 'D-1' && in_array('Dok D-1|Jumlah|150>', $lines($r), true), 'Hapus: ' . implode('; ', $lines($r)));

// Pembaca gagal: aksi tetap tercatat, tanpa rincian.
$broken = new Document_activity(function () { throw new RuntimeException('tidak ada koneksi'); }, $map);
$broken->begin('approve', array(), array('1'));
check($broken->finish(1, array()) === array('action' => 'Setujui'), 'Pembaca gagal harus tetap mencatat aksi');

// Kait controller: modul tanpa peta tidak menambah konteks.
class Hook_probe
{
    use Document_activity_hook;
    public function run() { $this->endpointStart('modul_tanpa_peta', 'save', array()); return $this->endpointContext(1, array()); }
}
check((new Hook_probe())->run() === array(), 'Modul tanpa peta harus kosong');

echo "PASS: tambah, edit, tanpa perubahan, setujui, gagal, ditolak, baca, ekspor, cetak, hapus, pembaca gagal, kait\n";
