<?php
/**
 * Konversi tabel yang dipakai posting atomik (Consulting_posting) dari MyISAM ke InnoDB,
 * beserta pelebaran kolom yang dibutuhkan, dengan backup dan verifikasi.
 * Runbook: docs/convert-accounting-innodb-runbook-2026-12-02.md
 *
 * CLI only. Kredensial dibaca dari application/config/<env>/database.php (atau --config=).
 *
 *   php convert_accounting_innodb.php                      dry-run (hanya SELECT): pre-check + rencana ALTER
 *   php convert_accounting_innodb.php --backup-only        tulis backup + manifest, tanpa mengubah apa pun
 *   php convert_accounting_innodb.php --apply --confirm=KONVERSI-INNODB
 *                                                          backup -> ALTER -> verifikasi
 * Opsi: --out=<folder backup> (default: ./backup_innodb_<waktu>), --config=<path database.php>
 *
 * Catatan: ALTER TABLE adalah DDL (implicit commit, tidak bisa di-rollback). Jalankan di jam sepi,
 * setelah persetujuan Accounting/DBA. Skrip idempoten: tabel yang sudah selesai dilewati.
 */
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('BASEPATH', __DIR__);
define('ENVIRONMENT', 'development');

$opts = array('apply' => false, 'backup-only' => false, 'confirm' => '', 'out' => '', 'config' => '');
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') { $opts['apply'] = true; }
    elseif ($arg === '--backup-only') { $opts['backup-only'] = true; }
    elseif (strpos($arg, '--confirm=') === 0) { $opts['confirm'] = substr($arg, 10); }
    elseif (strpos($arg, '--out=') === 0) { $opts['out'] = substr($arg, 6); }
    elseif (strpos($arg, '--config=') === 0) { $opts['config'] = substr($arg, 9); }
    else { fwrite(STDERR, "Opsi tidak dikenal: $arg\n"); exit(2); }
}
if ($opts['apply'] && $opts['confirm'] !== 'KONVERSI-INNODB') {
    fwrite(STDERR, "--apply wajib disertai --confirm=KONVERSI-INNODB\n"); exit(2);
}

$configFile = $opts['config'] !== '' ? $opts['config'] : dirname(__DIR__, 3) . '/config/development/database.php';
require $configFile;

// group konfigurasi => [nama database yang diizinkan, tabel, pelebaran kolom]
$targets = array(
    'accounting_sustain' => array('db_sendigs_ss_sustain', array('javh', 'jarh', 'jurnal', 'pastibisa_tb_cabang')),
    'accounting_stm'     => array('db_sendigs_ss_stm',     array('javh', 'jarh', 'jurnal', 'pastibisa_tb_cabang')),
    'accounting_vuca'    => array('db_sendigs_ss_vuca',    array('javh', 'jarh', 'jurnal', 'pastibisa_tb_cabang')),
    'default'            => array('db_sendigs_ss',         array('tr_kartu_piutang')),
);
// tabel.kolom => definisi tipe baru (nullability, default, charset, comment dipertahankan dari kolom saat ini)
$widen = array(
    'jurnal.debet'            => array('type' => 'decimal(22,2)', 'test' => 'bigint'),
    'jurnal.kredit'           => array('type' => 'decimal(22,2)', 'test' => 'bigint'),
    'jurnal.nm_perusahaan'    => array('type' => 'varchar(255)',  'test' => 'varchar', 'min' => 255),
    'jarh.customer'           => array('type' => 'varchar(255)',  'test' => 'varchar', 'min' => 255),
    'tr_kartu_piutang.keterangan' => array('type' => 'varchar(350)', 'test' => 'varchar', 'min' => 350),
);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
function out($m) { echo $m, "\n"; }
function q(mysqli $c, $sql, array $p = array()) {
    $s = $c->prepare($sql);
    if ($p) { $s->bind_param(str_repeat('s', count($p)), ...$p); }
    $s->execute();
    $r = $s->get_result();
    $rows = $r ? $r->fetch_all(MYSQLI_ASSOC) : array();
    $s->close();
    return $rows;
}
function ident($n) { return '`' . str_replace('`', '``', $n) . '`'; }

// ---- koneksi + pre-check -------------------------------------------------------------------
$conns = array(); $serverIds = array(); $plan = array(); $problems = array();
foreach ($targets as $group => $t) {
    list($schema, $tables) = $t;
    if (!isset($db[$group])) { $problems[] = "Group $group tidak ada di config"; continue; }
    $cfg = $db[$group];
    if ($cfg['database'] !== $schema) {
        $problems[] = "Group $group menunjuk {$cfg['database']}, diharapkan $schema (config bukan production?)"; continue;
    }
    $c = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password'], $cfg['database'], $cfg['port'] ?? 3306);
    $c->set_charset('utf8mb4');
    $c->query('SET SESSION lock_wait_timeout = 30');
    $conns[$group] = $c;
    $info = q($c, 'SELECT @@server_id AS sid, @@hostname AS h, @@version AS v')[0];
    $serverIds[$info['sid'] . '|' . $info['h']] = true;
    out("== $schema @ {$cfg['hostname']} (MySQL {$info['v']}, server_id {$info['sid']})");
    foreach ($tables as $table) {
        $st = q($c, 'SELECT ENGINE, TABLE_ROWS, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', array($schema, $table));
        if (!$st) { $problems[] = "$schema.$table tidak ditemukan"; continue; }
        $trg = q($c, 'SELECT COUNT(*) n FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA = ? AND EVENT_OBJECT_TABLE = ?', array($schema, $table))[0]['n'];
        $fk = q($c, 'SELECT COUNT(*) n FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND (TABLE_NAME = ? OR REFERENCED_TABLE_NAME = ?) AND REFERENCED_TABLE_NAME IS NOT NULL', array($schema, $table, $table))[0]['n'];
        $ft = q($c, "SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_TYPE IN ('FULLTEXT','SPATIAL')", array($schema, $table))[0]['n'];
        $cnt = (int) q($c, 'SELECT COUNT(*) n FROM ' . ident($table))[0]['n'];
        if ((int) $trg || (int) $fk || (int) $ft) { $problems[] = "$schema.$table punya trigger/FK/fulltext (trg=$trg fk=$fk ft=$ft); tinjau manual"; }
        $alters = array();
        foreach ($widen as $key => $w) {
            list($wt, $wc) = explode('.', $key);
            if ($wt !== $table) { continue; }
            $col = q($c, 'SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', array($schema, $table, $wc));
            if (!$col) { $problems[] = "$schema.$table.$wc tidak ditemukan"; continue; }
            $col = $col[0];
            $need = $w['test'] === 'bigint'
                ? strtolower($col['DATA_TYPE']) === 'bigint'
                : (strtolower($col['DATA_TYPE']) === 'varchar' && (int) $col['CHARACTER_MAXIMUM_LENGTH'] < $w['min']);
            if (!$need) { continue; }
            $def = ident($wc) . ' ' . $w['type'];
            if (!empty($col['CHARACTER_SET_NAME']) && $w['test'] === 'varchar') {
                $def .= ' CHARACTER SET ' . $col['CHARACTER_SET_NAME'] . ' COLLATE ' . $col['COLLATION_NAME'];
            }
            $def .= $col['IS_NULLABLE'] === 'YES' ? ' NULL' : ' NOT NULL';
            if ($col['COLUMN_DEFAULT'] !== null) { $def .= " DEFAULT '" . $c->real_escape_string($col['COLUMN_DEFAULT']) . "'"; }
            elseif ($col['IS_NULLABLE'] === 'YES') { $def .= ' DEFAULT NULL'; }
            if ($col['COLUMN_COMMENT'] !== '') { $def .= " COMMENT '" . $c->real_escape_string($col['COLUMN_COMMENT']) . "'"; }
            $alters[] = 'MODIFY COLUMN ' . $def;
        }
        if (strcasecmp($st[0]['ENGINE'], 'InnoDB') !== 0) { array_unshift($alters, 'ENGINE=InnoDB'); }
        $plan[$group][$table] = array('schema' => $schema, 'engine' => $st[0]['ENGINE'], 'rows' => $cnt, 'alters' => $alters);
        out(sprintf('   %-22s engine=%-7s rows=%-6d %s', $table, $st[0]['ENGINE'], $cnt, $alters ? 'ALTER ' . implode(', ', $alters) : '(sudah selesai, dilewati)'));
    }
}
if (count($serverIds) > 1 && !$problems) { $problems[] = 'Skema berada di server MySQL berbeda: ' . implode(', ', array_keys($serverIds)) . ' (posting atomik wajib 1 server)'; }
if ($problems) {
    out("\nPRE-CHECK GAGAL:"); foreach ($problems as $p) { out(" - $p"); }
    exit(1);
}
out("\nPre-check OK (1 server, tidak ada trigger/FK/fulltext).");

$pending = 0; foreach ($plan as $tbls) { foreach ($tbls as $t) { $pending += $t['alters'] ? 1 : 0; } }
if (!$opts['apply'] && !$opts['backup-only']) {
    out("DRY-RUN: $pending tabel perlu diubah. Tidak ada yang ditulis. Gunakan --backup-only atau --apply --confirm=KONVERSI-INNODB.");
    exit(0);
}

// ---- backup --------------------------------------------------------------------------------
function normalize($v) {
    if ($v === null) { return "\0NULL"; }
    if (preg_match('/^-?\d+\.\d+$/', $v)) { $v = rtrim(rtrim($v, '0'), '.'); if ($v === '-0' || $v === '') { $v = '0'; } }
    return (string) $v;
}
function fingerprint(mysqli $c, $table) {
    $lines = array();
    $r = $c->query('SELECT * FROM ' . ident($table), MYSQLI_USE_RESULT);
    while ($row = $r->fetch_row()) { $lines[] = implode("\x1f", array_map('normalize', $row)); }
    $r->free();
    sort($lines, SORT_STRING);
    return array('rows' => count($lines), 'sha256' => hash('sha256', implode("\n", $lines)));
}
$dir = $opts['out'] !== '' ? $opts['out'] : getcwd() . DIRECTORY_SEPARATOR . 'backup_innodb_' . date('Ymd_His');
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { fwrite(STDERR, "Gagal membuat $dir\n"); exit(1); }
$manifest = array('created' => date('c'), 'tables' => array());
foreach ($plan as $group => $tbls) {
    $c = $conns[$group];
    foreach ($tbls as $table => $info) {
        $schema = $info['schema'];
        $file = $dir . DIRECTORY_SEPARATOR . $schema . '.' . $table . '.sql';
        $fh = fopen($file, 'wb');
        $create = $c->query('SHOW CREATE TABLE ' . ident($table))->fetch_row()[1];
        fwrite($fh, "-- backup $schema.$table " . date('c') . "\nSET NAMES utf8mb4;\nDROP TABLE IF EXISTS " . ident($table) . ";\n$create;\n");
        $bin = array();
        foreach (q($c, "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND DATA_TYPE IN ('blob','tinyblob','mediumblob','longblob','binary','varbinary') ", array($schema, $table)) as $b) { $bin[$b['COLUMN_NAME']] = true; }
        $r = $c->query('SELECT * FROM ' . ident($table), MYSQLI_USE_RESULT);
        $fields = $r->fetch_fields(); $names = array();
        foreach ($fields as $f) { $names[] = ident($f->name); }
        $batch = array();
        while ($row = $r->fetch_row()) {
            $vals = array();
            foreach ($row as $i => $v) {
                $vals[] = $v === null ? 'NULL' : (isset($bin[$fields[$i]->name]) ? '0x' . bin2hex($v) : "'" . $c->real_escape_string($v) . "'");
            }
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 500) { fwrite($fh, 'INSERT INTO ' . ident($table) . ' (' . implode(',', $names) . ") VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = array(); }
        }
        $r->free();
        if ($batch) { fwrite($fh, 'INSERT INTO ' . ident($table) . ' (' . implode(',', $names) . ") VALUES\n" . implode(",\n", $batch) . ";\n"); }
        fclose($fh);
        $fp = fingerprint($c, $table);
        $manifest['tables']["$schema.$table"] = array('file' => basename($file), 'file_sha256' => hash_file('sha256', $file), 'rows' => $fp['rows'], 'data_sha256' => $fp['sha256'], 'engine_before' => $info['engine']);
        out("Backup $schema.$table -> " . basename($file) . " ({$fp['rows']} baris)");
    }
}
file_put_contents($dir . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
out("Backup selesai di $dir (manifest.json berisi hash). SIMPAN folder ini sebelum lanjut.");
if (!$opts['apply']) { exit(0); }

// ---- apply ---------------------------------------------------------------------------------
$default = $conns['default'];
$locks = array('sendigs_invoice_write', 'sendigs_receipt_v2');
foreach ($locks as $name) {
    if ((int) q($default, 'SELECT GET_LOCK(?, 10) AS a', array($name))[0]['a'] !== 1) {
        fwrite(STDERR, "Mutex $name sedang dipegang proses lain; dibatalkan sebelum ALTER pertama.\n"); exit(1);
    }
}
out("Mutex invoice/receipt dipegang. Memulai ALTER (DDL, tidak bisa di-rollback)...");
$failed = null;
foreach ($plan as $group => $tbls) {
    foreach ($tbls as $table => $info) {
        if (!$info['alters']) { continue; }
        $sql = 'ALTER TABLE ' . ident($table) . ' ' . implode(', ', $info['alters']);
        try { $conns[$group]->query($sql); out("OK  {$info['schema']}.$table"); }
        catch (Throwable $e) { $failed = "{$info['schema']}.$table: " . $e->getMessage(); break 2; }
    }
}

// ---- verifikasi ----------------------------------------------------------------------------
$bad = array();
foreach ($plan as $group => $tbls) {
    foreach ($tbls as $table => $info) {
        $key = $info['schema'] . '.' . $table;
        $eng = q($conns[$group], 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', array($info['schema'], $table))[0]['ENGINE'];
        $fp = fingerprint($conns[$group], $table);
        $ok = strcasecmp($eng, 'InnoDB') === 0 && $fp['rows'] === $manifest['tables'][$key]['rows'] && $fp['sha256'] === $manifest['tables'][$key]['data_sha256'];
        out(sprintf('%s %-45s engine=%s rows=%d', $ok ? 'VERIFIED' : 'MISMATCH', $key, $eng, $fp['rows']));
        if (!$ok) { $bad[] = $key; }
    }
}
foreach ($locks as $name) { q($default, 'SELECT RELEASE_LOCK(?)', array($name)); }
if ($failed || $bad) {
    out("\nGAGAL/TIDAK SESUAI: " . ($failed ?: implode(', ', $bad)));
    out("Hentikan posting, jangan ulangi sembarangan; pulihkan dari $dir (lihat runbook) atau jalankan ulang skrip (idempoten) setelah penyebab jelas.");
    exit(1);
}
out("\nSelesai: semua tabel InnoDB, jumlah baris dan hash data identik dengan backup.");
