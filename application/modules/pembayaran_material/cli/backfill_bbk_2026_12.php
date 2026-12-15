<?php
// Backfill nomor BBK tersimpan untuk pembayaran yang diproses sejak 1 Desember 2026.
// Bulan = tanggal bayar; urutan = waktu proses (tr_payment_paid.created_on), per company.
// Default dry-run (transaksi READ ONLY, tidak menulis); bila sudah ada nomor tersimpan, dry-run
// menampilkan nomor lama di samping nomor baru. Menulis hanya dengan --apply pada tabel yang masih kosong.
// Usage: php backfill_bbk_2026_12.php [--apply] [--host=HOST] [--port=PORT] [--database=NAME] [--user=USER]
//        Tanpa opsi, koneksi memakai group 'default' di application/config/development/database.php.
//        Dengan --user, password dibaca dari env BBK_DB_PASSWORD (kosong bila tidak diisi).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = ['apply' => false, 'host' => null, 'port' => null, 'database' => null, 'user' => null];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') { $options['apply'] = true; continue; }
    if (preg_match('/^--(host|port|database|user)=(.+)$/', $arg, $match)) { $options[$match[1]] = $match[2]; continue; }
    fwrite(STDERR, "Usage: php backfill_bbk_2026_12.php [--apply] [--host=HOST] [--port=PORT] [--database=NAME] [--user=USER]\n");
    exit(2);
}
$root = dirname(__DIR__, 4);
define('BASEPATH', $root . '/system/');
define('ENVIRONMENT', 'development');
require $root . '/application/config/development/database.php';
require dirname(__DIR__) . '/libraries/Bbk_voucher.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$locked = false;
$exitCode = 0;
try {
    $cfg = $db['default'];
    $host = $options['host'] ?? $cfg['hostname'];
    $port = (int) ($options['port'] ?? ($cfg['port'] ?? 3306));
    $database = $options['database'] ?? $cfg['database'];
    echo 'Target: ' . $host . ':' . $port . '/' . $database . ' | mode: ' . ($options['apply'] ? 'APPLY' : 'dry-run') . PHP_EOL;
    $user = $options['user'] ?? $cfg['username'];
    $password = $options['user'] !== null ? (string) getenv('BBK_DB_PASSWORD') : $cfg['password'];
    $conn = new mysqli($host, $user, $password, $database, $port);
    $conn->set_charset('utf8mb4');
    $read = function ($sql, array $params = []) use ($conn) {
        $statement = $conn->prepare($sql);
        if ($params) { $statement->bind_param(str_repeat('s', count($params)), ...array_map('strval', $params)); }
        $statement->execute();
        return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    };
    $in = function (array $values) { return implode(',', array_fill(0, count($values), '?')); };
    $tableExists = function ($table) use ($read, $database) {
        return (bool) $read('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [$database, $table]);
    };

    if ($options['apply']) {
        // Lock yang sama dengan proses Payment: tidak ada pembayaran baru selama backfill menulis.
        $lock = $read('SELECT GET_LOCK(?, 10) AS acquired', ['payment_reference:write']);
        if ((int) ($lock[0]['acquired'] ?? 0) !== 1) { throw new DomainException('Payment sedang diproses; coba lagi.'); }
        $locked = true;
        $conn->begin_transaction();
    } else {
        $conn->query('START TRANSACTION READ ONLY');
    }
    if (!$tableExists(Bbk_voucher::TABLE)) {
        throw new DomainException('Tabel ' . Bbk_voucher::TABLE . ' belum ada. Jalankan migrations/002_create_tr_bbk_voucher.sql dulu.');
    }
    $stored = array_column($read('SELECT id_payment, no_bbk FROM ' . Bbk_voucher::TABLE), 'no_bbk', 'id_payment');
    if ($options['apply'] && $stored) {
        throw new DomainException('Sudah ada ' . count($stored) . ' nomor BBK tersimpan; backfill ditolak agar tidak tercampur.');
    }

    $paid = $read('SELECT id, created_on FROM tr_payment_paid WHERE created_on >= ? ORDER BY created_on, id', [Bbk_voucher::START]);
    $ids = array_column($paid, 'id');
    $companies = [];
    $sources = [];
    $approvals = [];
    if ($ids) {
        foreach ($read('SELECT id_payment, no_doc, tipe, coa_bank, tgl_bayar FROM payment_approve WHERE id_payment IN (' . $in($ids) . ')', $ids) as $row) {
            $approvals[$row['id_payment']][] = $row;
        }
        // 1. Pembayaran transfer: company header pengajuan.
        if ($tableExists('tr_rp_transfer')) {
            $transfer = $read('SELECT t.id_payment, h.company_id FROM tr_rp_transfer t JOIN tr_rp_pengajuan_h h ON h.id=t.id_pengajuan
                WHERE t.status=\'paid\' AND t.id_payment IN (' . $in($ids) . ')', $ids);
            foreach ($transfer as $row) {
                $companies[$row['id_payment']] = Bbk_voucher::companyOf($row['company_id']);
                $sources[$row['id_payment']] = 'transfer';
            }
        }
        // 2. Payment Hutang Petty Cash: company dokumen PHP (satu company).
        foreach ($approvals as $id => $rows) {
            if (isset($sources[$id]) || array_diff(array_column($rows, 'tipe'), ['petty_cash_hutang'])) { continue; }
            $docs = array_column($rows, 'no_doc');
            $found = [];
            foreach ($read('SELECT company FROM tr_petty_cash_vuca_sustain WHERE no_payment_hutang IN (' . $in($docs) . ')', $docs) as $row) {
                $found[(string) Bbk_voucher::companyOf('', $row['company'])] = true;
            }
            $companies[$id] = count($found) === 1 && key($found) !== '' ? (string) key($found) : null;
            $sources[$id] = 'petty_hutang';
        }
        // 3. Jalur lama lainnya: baris kredit COA bank di jurnal pembayaran.
        $rest = array_values(array_filter($ids, function ($id) use ($sources) { return !isset($sources[$id]); }));
        if ($rest) {
            $journal = [];
            foreach ($read('SELECT no_transaksi, coa, id_company, nm_company, kredit FROM tr_jurnal WHERE no_transaksi IN (' . $in($rest) . ')', $rest) as $row) {
                $journal[$row['no_transaksi']][] = $row;
            }
            foreach ($rest as $id) {
                $bankCoa = $approvals[$id][0]['coa_bank'] ?? '';
                $companies[$id] = Bbk_voucher::companyFromJournal($journal[$id] ?? [], $bankCoa);
                $sources[$id] = 'jurnal';
            }
        }
    }
    $payments = [];
    $offsets = [];
    foreach ($paid as $row) {
        $dates = array_filter(array_column($approvals[$row['id']] ?? [], 'tgl_bayar'));
        $date = $dates ? substr((string) min($dates), 0, 10) : '';
        $company = $companies[$row['id']] ?? null;
        $periode = Bbk_voucher::periode($date);
        if ($company !== null && $periode !== null && !isset($offsets[$company . '|' . $periode]) && $tableExists('tr_rp_transfer')) {
            $offsets[$company . '|' . $periode] = count($read(Bbk_voucher::LEGACY_SQL, [$company, $periode . '-01', $periode . '-01', Bbk_voucher::START]));
        }
        $payments[] = ['id_payment' => $row['id'], 'processed_at' => $row['created_on'], 'paid_date' => $date, 'company_id' => $company];
    }
    $plan = Bbk_voucher::plan($payments, $offsets);

    echo str_pad('NO BBK LAMA', 26) . str_pad('NO BBK', 26) . str_pad('NO BK', 22) . str_pad('DIPROSES', 21) . str_pad('TGL BAYAR', 12) . 'SUMBER' . PHP_EOL;
    $byCompany = [];
    foreach ($plan['rows'] as $row) { $byCompany[$row['company_kode']][] = $row; }
    foreach ($byCompany as $company => $rows) {
        echo '-- ' . $company . ' (' . count($rows) . ')' . PHP_EOL;
        foreach ($rows as $row) {
            echo str_pad($stored[$row['id_payment']] ?? '-', 26) . str_pad($row['no_bbk'], 26) . str_pad($row['id_payment'], 22) . str_pad($row['processed_at'], 21)
                . str_pad((string) ($approvals[$row['id_payment']][0]['tgl_bayar'] ?? '-'), 12) . ($sources[$row['id_payment']] ?? '-') . PHP_EOL;
        }
    }
    echo 'Total: ' . count($plan['rows']) . ' nomor dari ' . count($paid) . ' pembayaran.' . PHP_EOL;
    if ($plan['unresolved']) {
        throw new DomainException('Company atau tanggal bayar tidak dapat ditentukan untuk: ' . implode(', ', $plan['unresolved']) . '. Tidak ada yang ditulis.');
    }
    if ($plan['overflow']) {
        throw new DomainException('Lebih dari ' . Bbk_voucher::MAX_URUT . ' nomor untuk: ' . implode(', ', $plan['overflow']) . '. Tidak ada yang ditulis.');
    }
    if ($options['apply']) {
        $now = date('Y-m-d H:i:s');
        $insert = $conn->prepare('INSERT INTO ' . Bbk_voucher::TABLE . ' (id_payment, company_id, company_kode, periode, urut, no_bbk, processed_at, created_on) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($plan['rows'] as $row) {
            $insert->bind_param('ssssisss', $row['id_payment'], $row['company_id'], $row['company_kode'], $row['periode'], $row['urut'], $row['no_bbk'], $row['processed_at'], $now);
            $insert->execute();
        }
        $conn->commit();
        echo 'APPLY selesai: ' . count($plan['rows']) . ' nomor BBK tersimpan.' . PHP_EOL;
    } else {
        echo 'Dry-run: tidak ada yang ditulis. Jalankan dengan --apply untuk menyimpan.' . PHP_EOL;
    }
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof DomainException ? $error->getMessage() : 'Backfill gagal: ' . $error->getMessage()) . PHP_EOL);
    $exitCode = 2;
} finally {
    if ($conn) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
        if ($locked) { try { $conn->query("SELECT RELEASE_LOCK('payment_reference:write')"); } catch (Throwable $ignored) {} }
        $conn->close();
    }
}
exit($exitCode);
