<?php
// Nomor BBK tersimpan: urut per company per bulan waktu proses, mulai Desember 2026.
// SQLite in-memory + query builder CodeIgniter asli.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException($message); }
function load_class($name, $directory) { return null; }
$checks = 0;
function check($ok, $message) { global $checks; $checks++; if (!$ok) { throw new RuntimeException($message); } }
function rejected(callable $call, $needle, $message) {
    try { $call(); } catch (DomainException $e) { check(strpos($e->getMessage(), $needle) !== false, $message . ': ' . $e->getMessage()); return; }
    check(false, $message . ': tidak ditolak');
}
require BASEPATH . 'database/DB.php';
require APPPATH . 'modules/pembayaran_material/libraries/Bbk_voucher.php';

function fixture($withTable = true) {
    $db = DB(['dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false], true);
    if ($withTable) {
        $db->query('CREATE TABLE tr_bbk_voucher (id_payment TEXT PRIMARY KEY, company_id TEXT NOT NULL, company_kode TEXT NOT NULL, periode TEXT NOT NULL,
            urut INTEGER NOT NULL, no_bbk TEXT NOT NULL UNIQUE, processed_at TEXT NOT NULL, created_on TEXT NOT NULL, UNIQUE (company_id, periode, urut))');
    }
    $db->query('CREATE TABLE tr_payment_paid (id TEXT PRIMARY KEY, created_on TEXT)');
    return $db;
}

// Format: tahun & romawi dari periode, kode company uppercase, 2 digit.
check(Bbk_voucher::format('Stm', '2026-12', 1) === '2026-STM/BBK/XII/01', 'Format Desember');
check(Bbk_voucher::format('VUCA', '2027-01', 12) === '2027-VUCA/BBK/I/12', 'Format Januari 2 digit');
check(Bbk_voucher::format('SUSTAIN', '2027-04', 99) === '2027-SUSTAIN/BBK/IV/99', 'Format batas 99');

// Normalisasi company.
check(Bbk_voucher::companyOf('7') === '7' && Bbk_voucher::companyOf(3) === '3' && Bbk_voucher::companyOf('4', 'apa saja') === '4', 'Id company dikenali');
check(Bbk_voucher::companyOf('1', 'Vuca') === '4' && Bbk_voucher::companyOf('', 'SUSTAIN') === '3' && Bbk_voucher::companyOf('', 'stm') === '7', 'Nama singkat dikenali tanpa id');
check(Bbk_voucher::companyOf('', 'PT Vuca Indonesia') === '4', 'Nama panjang mengandung kode company');
check(Bbk_voucher::companyOf('1', '') === null && Bbk_voucher::companyOf('', 'Customer') === null && Bbk_voucher::companyOf('', 'STMX') === null, 'Company tidak dikenal = null');

// Company dari jurnal: kredit COA bank pembayar menentukan; tanpa baris bank, semua baris harus satu company.
$journal = [
    ['coa' => '5101-01', 'id_company' => '3', 'nm_company' => 'Sustain', 'debit' => '100', 'kredit' => '0'],
    ['coa' => '1101-02-09', 'id_company' => '1', 'nm_company' => 'STM', 'debit' => '0', 'kredit' => '1,000.00'],
];
check(Bbk_voucher::companyFromJournal($journal, '1101-02-09') === '7', 'Baris kredit bank menentukan company');
check(Bbk_voucher::companyFromJournal($journal, '1101-99') === null, 'Tanpa baris bank dan company campur = null');
check(Bbk_voucher::companyFromJournal([$journal[0]], '1101-99') === '3', 'Tanpa baris bank, satu company dari semua baris');
check(Bbk_voucher::companyFromJournal([], '1101-02-09') === null, 'Jurnal kosong = null');

// Assign: urut per company per bulan waktu proses, tersimpan.
$db = fixture();
check(Bbk_voucher::assign($db, 'BK--1126-0099', '7', '2026-11-30 23:59:59') === null, 'Diproses sebelum Desember 2026 tidak diberi nomor');
check(Bbk_voucher::assign($db, 'BK--1226-0001', '7', '2026-12-01 00:00:00') === '2026-STM/BBK/XII/01', 'Pembayaran pertama Desember STM');
check(Bbk_voucher::assign($db, 'BK--1226-0002', '3', '2026-12-01 08:00:00') === '2026-SUSTAIN/BBK/XII/01', 'Company lain mulai dari 01');
check(Bbk_voucher::assign($db, 'BK--1226-0003', '7', '2026-12-05 10:00:00') === '2026-STM/BBK/XII/02', 'Urut STM berlanjut');
check(Bbk_voucher::assign($db, 'BK--1226-0004', '7', '2027-01-02 09:00:00') === '2027-STM/BBK/I/01', 'Diproses Januari (tgl bayar Desember) masuk BBK Januari 2027');
check(Bbk_voucher::find($db, 'BK--1226-0003') === '2026-STM/BBK/XII/02', 'Nomor tersimpan dapat dibaca');
check(Bbk_voucher::find($db, 'BK--1126-0099') === null, 'Pembayaran sebelum Desember tidak tersimpan');
check(Bbk_voucher::findMany($db, ['BK--1226-0001', 'BK--1226-0002', 'X', '']) === [
    'BK--1226-0001' => '2026-STM/BBK/XII/01', 'BK--1226-0002' => '2026-SUSTAIN/BBK/XII/01',
], 'Baca banyak sekaligus');
$row = $db->query('SELECT * FROM tr_bbk_voucher WHERE id_payment=?', ['BK--1226-0004'])->row_array();
check($row['periode'] === '2027-01' && (int) $row['urut'] === 1 && $row['processed_at'] === '2027-01-02 09:00:00' && $row['company_kode'] === 'STM', 'Kolom tersimpan');

rejected(fn() => Bbk_voucher::assign($db, 'BK-X', '1', '2026-12-02 00:00:00'), 'tidak dikenali', 'Company tidak dikenal ditolak');
rejected(fn() => Bbk_voucher::assign($db, 'BK-X', '7', '2026-12-02'), 'tidak valid', 'Waktu proses tanpa jam ditolak');
check((int) $db->query('SELECT COUNT(*) AS n FROM tr_bbk_voucher')->row()->n === 4, 'Penolakan tidak menulis baris');

// Id payment yang sama tidak boleh dapat dua nomor (PK); kegagalan insert dilempar.
$failed = false;
try { Bbk_voucher::assign($db, 'BK--1226-0001', '7', '2026-12-06 00:00:00'); } catch (RuntimeException $e) { $failed = true; }
check($failed, 'Nomor ganda untuk satu pembayaran ditolak database');

// Batas 99 per company per bulan.
$db->query("INSERT INTO tr_bbk_voucher VALUES ('BK-LAST','4','VUCA','2026-12',99,'2026-VUCA/BBK/XII/99','2026-12-07 00:00:00','2026-12-07 00:00:00')");
rejected(fn() => Bbk_voucher::assign($db, 'BK-NEXT', '4', '2026-12-08 00:00:00'), 'mencapai 99', 'Urut ke-100 ditolak');

// Waktu proses dari tr_payment_paid.
$db->insert('tr_payment_paid', ['id' => 'BK--1226-0001', 'created_on' => '2026-12-01 00:00:00']);
check(Bbk_voucher::processedAt($db, 'BK--1226-0001') === '2026-12-01 00:00:00' && Bbk_voucher::processedAt($db, 'BK-NONE') === null, 'Waktu proses dibaca dari tr_payment_paid');
check(Bbk_voucher::applies('2026-12-01 00:00:00') && !Bbk_voucher::applies('2026-11-30 23:59:59'), 'Batas mulai Desember 2026');

// Tabel belum dibuat: baca = kosong, tulis ditolak jelas.
$bare = fixture(false);
check(Bbk_voucher::findMany($bare, ['BK-1']) === [] && Bbk_voucher::find($bare, 'BK-1') === null, 'Tanpa tabel, nomor tersimpan kosong');
rejected(fn() => Bbk_voucher::assign($bare, 'BK-1', '7', '2026-12-02 00:00:00'), 'migration', 'Tanpa tabel, assign ditolak');
check(Bbk_voucher::assign($bare, 'BK-0', '7', '2026-11-02 00:00:00') === null, 'Tanpa tabel, pembayaran lama tetap jalan');

// Rencana backfill: urut waktu proses (bukan nomor BK / tgl bayar), per company per bulan proses.
$plan = Bbk_voucher::plan([
    ['id_payment' => 'BK--1226-0003', 'processed_at' => '2026-12-03 08:00:00', 'company_id' => '7'],
    ['id_payment' => 'BK--1226-0001', 'processed_at' => '2026-12-05 10:00:00', 'company_id' => '7'],
    ['id_payment' => 'BK--1226-0002', 'processed_at' => '2026-12-01 09:00:00', 'company_id' => '3'],
    ['id_payment' => 'BK--1226-0005', 'processed_at' => '2026-12-03 08:00:00', 'company_id' => '7'],
    ['id_payment' => 'BK--1126-0050', 'processed_at' => '2026-11-30 23:00:00', 'company_id' => '7'],
    ['id_payment' => 'BK--1226-0009', 'processed_at' => '2027-01-02 07:00:00', 'company_id' => '7'],
    ['id_payment' => 'BK--1226-0007', 'processed_at' => '2026-12-04 07:00:00', 'company_id' => null],
]);
check(array_column($plan['rows'], 'no_bbk', 'id_payment') === [
    'BK--1226-0002' => '2026-SUSTAIN/BBK/XII/01',
    'BK--1226-0003' => '2026-STM/BBK/XII/01',
    'BK--1226-0005' => '2026-STM/BBK/XII/02',
    'BK--1226-0001' => '2026-STM/BBK/XII/03',
    'BK--1226-0009' => '2027-STM/BBK/I/01',
], 'Backfill urut waktu proses, id sebagai penentu bila sama, per company per bulan proses');
check($plan['unresolved'] === ['BK--1226-0007'] && $plan['overflow'] === [], 'Company tidak diketahui dilaporkan, bukan ditebak');
$many = [];
for ($i = 1; $i <= 100; $i++) { $many[] = ['id_payment' => sprintf('BK-%03d', $i), 'processed_at' => '2026-12-10 10:00:00', 'company_id' => '4']; }
check(Bbk_voucher::plan($many)['overflow'] === ['VUCA 2026-12'] && count(Bbk_voucher::plan($many)['rows']) === 99, 'Backfill melaporkan lebih dari 99');

echo "PASS Bbk voucher: {$checks} checks\n";
