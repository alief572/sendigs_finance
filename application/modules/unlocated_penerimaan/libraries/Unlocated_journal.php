<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_consulting_service.php';
require_once dirname(__DIR__, 2) . '/expense/libraries/Expense_company.php';

/**
 * Unlocated Penerimaan (AP-R-35, AP-R-40..43): Proses (nomor UNL + jurnal Dr Bank / Cr Penerimaan Belum Teridentifikasi),
 * Pindahkan ke Penerimaan Piutang, dan posting jurnalnya dari Jurnal All.
 */
class Unlocated_journal
{
    const JENIS = 'Unlocated Penerimaan';
    const TABLE = 'tr_unlocated_penerimaan';

    public $s;
    private $ci;

    public function __construct($ci, $service = null)
    {
        $this->ci = $ci;
        $this->s = $service ?: new Invoice_consulting_service($ci);
    }

    /** Record UNL untuk split, atau null. Aman dipanggil sebelum migrasi dijalankan (penerimaan lama tetap jalan). */
    public static function source($db, $splitId, $lock = false)
    {
        if (!is_scalar($splitId) || !preg_match('/^[1-9][0-9]*$/D', (string)$splitId) || !$db->table_exists(self::TABLE)) return null;
        $result = $db->query('SELECT * FROM ' . self::TABLE . ' WHERE id_alokasi_split=?' . ($lock ? ' FOR UPDATE' : ''), array((int)$splitId));
        if (!$result) throw new RuntimeException('Data Unlocated tidak dapat dibaca.');
        $row = $result->row_array();
        return $row ?: null;
    }

    const COA_NAME = 'Penerimaan Belum Teridentifikasi';
    const COA_MISSING = 'COA Penerimaan Belum Teridentifikasi belum diisi (application/config/piutang.php). Hubungi Accounting.';

    /**
     * Nomor COA dari config/piutang.php; string kosong bila belum diisi. Dibaca setiap dipanggil, jadi begitu Accounting
     * mengisinya, Proses/Posting/Penerimaan berikutnya langsung memakainya tanpa perubahan data.
     */
    public static function config_coa($ci)
    {
        $ci->config->load('piutang', true, true);
        $code = trim((string)$ci->config->item('coa_penerimaan_belum_teridentifikasi', 'piutang'));
        if ($code !== '' && !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $code)) throw new RuntimeException('Format COA Penerimaan Belum Teridentifikasi tidak valid.');
        return $code;
    }

    /** COA record UNL: yang tersimpan, atau (record diproses sebelum COA ada) yang kini di config. Gagal bila keduanya kosong. */
    public static function resolve_coa($ci, $record)
    {
        $stored = trim((string)($record['coa_unlocated'] ?? ''));
        if ($stored !== '') return $stored;
        $code = self::config_coa($ci);
        if ($code === '') throw new RuntimeException(self::COA_MISSING);
        return $code;
    }

    public function coa_code()
    {
        return self::resolve_coa($this->ci, array());
    }

    /** Akun kredit untuk Proses. Config kosong -> placeholder (code '') dan $pending true: Unlocated tetap bisa diinput, COA diisi saat posting. */
    private function unlocated_account($owner, &$pending)
    {
        $code = self::config_coa($this->ci);
        $pending = $code === '';
        if ($pending) return array('code' => '', 'name' => self::COA_NAME);
        return $this->account($owner, $code, self::COA_NAME);
    }

    public function account($owner, $code, $label)
    {
        if (!is_string($code) || trim($code) === '') throw new RuntimeException('COA ' . $label . ' belum diisi.');
        $matches = array_values(array_filter($this->s->master($owner), function ($row) use ($code) { return $row['no_perkiraan'] === $code; }));
        if (count($matches) !== 1 || trim((string)$matches[0]['nama']) === '') throw new RuntimeException('COA ' . $label . ' ' . $code . ' tidak tersedia atau ambigu pada accounting company ini.');
        return array('code' => $code, 'name' => $matches[0]['nama']);
    }

    private function ready()
    {
        if (!$this->s->db->table_exists(self::TABLE)) throw new RuntimeException('Jalankan migrasi unlocated_penerimaan/migrations/001_create_tr_unlocated_penerimaan.sql terlebih dahulu.');
    }

    private static function id($value)
    {
        if (!is_scalar($value) || !preg_match('/^[1-9][0-9]*$/D', (string)$value)) throw new InvalidArgumentException('Data Unlocated tidak valid.');
        return (int)$value;
    }

    /** Baris rekening koran, bank, company pemilik rekening dan rincian split untuk pop-up Proses. */
    public function context($splitId, $lock = false)
    {
        $s = $this->s; $splitId = self::id($splitId); $for = $lock ? ' FOR UPDATE' : '';
        $split = $s->one('SELECT * FROM tr_alokasi_split WHERE id=?' . $for, array($splitId));
        if (!$split) throw new RuntimeException('Data Unlocated tidak ditemukan; muat ulang daftar.');
        $detail = $s->one('SELECT * FROM tr_alokasi_detail WHERE id=?' . $for, array($split['id_alokasi_detail']));
        if (!$detail) throw new RuntimeException('Transaksi rekening koran tidak ditemukan.');
        $bank = $s->one('SELECT a.*, b.nama_bank FROM ms_bank a LEFT JOIN list_bank b ON b.id=? WHERE a.id=?', array($detail['jenis_bank'], $detail['tipe_bank']));
        if (!$bank) throw new RuntimeException('Rekening bank transaksi tidak ditemukan di Master Bank.');
        try { $owner = Expense_company::bankCompanyId($bank); }
        catch (DomainException $error) { throw new RuntimeException('Rekening ' . $bank['rekening'] . ' (' . $bank['nama'] . ') belum memiliki company STM / VUCA / SUSTAIN.'); }
        $company = $s->company($owner);
        $splits = $s->rows('SELECT id, jenis_alokasi, nominal FROM tr_alokasi_split WHERE id_alokasi_detail=? ORDER BY id', array($split['id_alokasi_detail']));
        return array('split' => $split, 'detail' => $detail, 'bank' => $bank, 'owner' => (string)$owner, 'company' => $company['nm_company'], 'splits' => $splits);
    }

    /** Dua baris jurnal: Dr Bank / Cr Penerimaan Belum Teridentifikasi, tanggal = tanggal rekening koran. Keterangan mengikuti mockup (AP-R-43). */
    public static function lines($ctx, $bankAccount, $unlocatedAccount, $number, $note)
    {
        $amount = Invoice_calculation::cents($ctx['split']['nominal']);
        $note = trim((string)$note) !== '' ? trim((string)$note) : trim((string)$ctx['detail']['keterangan']);
        $date = $ctx['detail']['tanggal_transaksi'];
        $base = array('date' => $date, 'owner' => $ctx['owner'], 'company' => $ctx['company']);
        return array(
            $base + array('coa' => $bankAccount['code'], 'name' => $bankAccount['name'], 'debit' => $amount, 'credit' => 0,
                'description' => 'Penerimaan belum teridentifikasi - ' . $note . ' (masuk ' . $bankAccount['name'] . ' ' . date('d-F-Y', strtotime($date)) . ')'),
            $base + array('coa' => $unlocatedAccount['code'], 'name' => $unlocatedAccount['name'], 'debit' => 0, 'credit' => $amount,
                'description' => 'Unlocated ' . ($number !== null ? $number : 'baru') . ' - ' . $note . ', menunggu dipindahkan ke Penerimaan Piutang')
        );
    }

    private function check_open($ctx)
    {
        if ((string)$ctx['split']['jenis_alokasi'] !== '2') throw new RuntimeException('Data ini sudah bukan Unlocated Penerimaan; muat ulang daftar.');
        $date = (string)$ctx['detail']['tanggal_transaksi'];
        if ($date === '' || $date === '0000-00-00') throw new RuntimeException('Tanggal transaksi bank masih PEND; Unlocated belum bisa diproses.');
        if (Invoice_calculation::cents($ctx['detail']['nominal_debit'] ?? '0') <= 0) throw new RuntimeException('Unlocated Penerimaan hanya untuk uang masuk (Total Debit).');
        if (Invoice_calculation::cents($ctx['split']['nominal']) <= 0) throw new RuntimeException('Nominal Unlocated tidak valid.');
    }

    /** Data pop-up Proses. Kesalahan COA tidak menggagalkan pop-up: ditampilkan sebagai peringatan dan Simpan dinonaktifkan. */
    public function preview($splitId, $note = '')
    {
        $this->ready();
        $ctx = $this->context($splitId);
        if (self::source($this->s->db, $splitId)) throw new RuntimeException('Unlocated ini sudah diproses.');
        $this->check_open($ctx);
        $error = null; $warning = null; $lines = array(); $bankAccount = null;
        try {
            $bankAccount = $this->account($ctx['owner'], (string)$ctx['bank']['coa_bank'], 'Bank');
            $unlocatedAccount = $this->unlocated_account($ctx['owner'], $pending);
            if ($pending) {
                // COA belum ditetapkan Accounting: boleh diproses, tapi jurnal baru bisa diposting setelah COA diisi di config.
                $warning = 'COA Penerimaan Belum Teridentifikasi belum diisi. Unlocated tetap bisa diproses, tetapi jurnalnya belum bisa diposting sampai COA diisi (application/config/piutang.php).';
                $unlocatedAccount['code'] = '(belum diisi)';
            }
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
            // Baris jurnal tetap ditampilkan seperti mockup; Simpan nonaktif selama ada error.
            $unlocatedAccount = array('code' => '(belum diisi)', 'name' => self::COA_NAME);
        }
        if ($bankAccount) $lines = self::lines($ctx, $bankAccount, $unlocatedAccount, null, $note);
        return $ctx + array('lines' => $lines, 'error' => $error, 'warning' => $warning, 'bank_account_name' => $bankAccount ? $bankAccount['name'] : null);
    }

    private function next_number($date)
    {
        $prefix = 'UNL-' . date('ym', strtotime($date));
        $row = $this->s->one('SELECT MAX(CAST(SUBSTRING(no_unlocated,9) AS UNSIGNED)) AS last_no FROM ' . self::TABLE . ' WHERE no_unlocated LIKE ?', array($prefix . '%'));
        $next = (int)($row['last_no'] ?? 0) + 1;
        if ($next > 99999) throw new RuntimeException('Nomor Unlocated bulan ini sudah penuh.');
        return $prefix . sprintf('%05d', $next);
    }

    private function history($detailId, $action, $text)
    {
        if (!$this->s->db->table_exists('log_alokasi_history')) return;
        $this->s->checked($this->s->db->insert('log_alokasi_history', array('id_alokasi_detail' => $detailId, 'action' => $action, 'deskripsi_log' => $text,
            'created_by' => $this->ci->auth->user_id(), 'created_date' => date('Y-m-d H:i:s'))));
    }

    public function process($post)
    {
        $s = $this->s;
        return $s->mutate('process_unlocated', function () use ($s, $post) {
            if (!has_permission('Unlocated Penerimaan.Manage')) throw new RuntimeException('Tidak memiliki izin memproses Unlocated Penerimaan.');
            $this->ready();
            $s->transactional(array('tr_alokasi_split', 'tr_alokasi_detail', self::TABLE, 'tr_jurnal'));
            $splitId = self::id($post['id'] ?? null);
            $note = isset($post['keterangan']) && is_scalar($post['keterangan']) ? trim((string)$post['keterangan']) : '';
            if (mb_strlen($note, 'UTF-8') > 255) throw new InvalidArgumentException('Keterangan maksimal 255 karakter.');
            $ctx = $this->context($splitId, true);
            if (self::source($s->db, $splitId, true)) throw new RuntimeException('Unlocated ini sudah diproses.');
            $this->check_open($ctx);
            $bankAccount = $this->account($ctx['owner'], (string)$ctx['bank']['coa_bank'], 'Bank');
            $unlocatedAccount = $this->unlocated_account($ctx['owner'], $pending);
            if (!$pending && $bankAccount['code'] === $unlocatedAccount['code']) throw new RuntimeException('COA Bank dan COA Penerimaan Belum Teridentifikasi tidak boleh sama.');

            $date = $ctx['detail']['tanggal_transaksi'];
            $number = $this->next_number($date);
            $now = date('Y-m-d H:i:s'); $user = $this->ci->auth->user_id();
            $s->checked($s->db->insert(self::TABLE, array(
                'no_unlocated' => $number, 'id_alokasi_split' => $splitId, 'id_alokasi_detail' => $ctx['split']['id_alokasi_detail'],
                'id_company' => $ctx['owner'], 'nm_company' => $ctx['company'], 'tgl_jurnal' => $date,
                'nominal' => Invoice_calculation::decimal(Invoice_calculation::cents($ctx['split']['nominal'])), 'keterangan' => $note,
                'coa_bank' => $bankAccount['code'], 'coa_unlocated' => $unlocatedAccount['code'], 'status' => 'processed',
                'created_by' => $user, 'created_date' => $now
            )));
            $journals = array();
            foreach (self::lines($ctx, $bankAccount, $unlocatedAccount, $number, $note) as $i => $line) {
                $journals[] = array(
                    'no_jurnal' => Invoice_calculation::journal_number($s->db, $i + 1), 'tgl_jurnal' => $line['date'],
                    'coa' => $line['coa'], 'nm_coa' => $line['name'], 'id_company' => $line['owner'], 'nm_company' => $line['company'],
                    'debit' => Invoice_calculation::decimal($line['debit']), 'kredit' => Invoice_calculation::decimal($line['credit']),
                    'keterangan' => $line['description'], 'no_transaksi' => $number, 'jenis_transaksi' => self::JENIS, 'sts' => '0',
                    'created_by' => $user, 'created_date' => $now
                );
            }
            $s->checked($s->db->insert_batch('tr_jurnal', $journals));
            $this->history($ctx['split']['id_alokasi_detail'], 'PROSES_UNLOCATED', 'Proses Unlocated ' . $number . ' (Rp. ' . number_format((float)$ctx['split']['nominal'], 2) . '), jurnal Dr ' . $bankAccount['code'] . ' / Cr ' . $unlocatedAccount['code'] . '.');
            return array('no_unlocated' => $number);
        }, 'unlocated_penerimaan');
    }

    /** Sudah Diproses -> draft Penerimaan Piutang Invoice (jenis 1) atau Kwitansi Deposit (jenis 8). */
    public function move($post)
    {
        $s = $this->s;
        return $s->mutate('move_unlocated', function () use ($s, $post) {
            if (!has_permission('Unlocated Penerimaan.Manage')) throw new RuntimeException('Tidak memiliki izin memindahkan Unlocated Penerimaan.');
            $this->ready();
            $s->transactional(array('tr_alokasi_split', self::TABLE));
            $ids = $post['ids'] ?? null;
            if (!is_array($ids) || !$ids || count($ids) > 100) throw new InvalidArgumentException('Silakan pilih minimal satu data untuk dipindahkan!');
            $ids = array_values(array_unique(array_map(array(__CLASS__, 'id'), $ids)));
            $target = $post['tujuan'] ?? '';
            if (!in_array($target, array('invoice', 'deposit'), true)) throw new InvalidArgumentException('Tujuan pemindahan tidak valid.');
            $kwitansi = $target === 'deposit' && isset($post['no_kwitansi']) && is_scalar($post['no_kwitansi']) ? trim((string)$post['no_kwitansi']) : '';
            if ($kwitansi !== '') {
                if (count($ids) !== 1) throw new InvalidArgumentException('Kwitansi deposit hanya bisa dipilih untuk 1 data.');
                if (!$s->db->field_exists('no_kwitansi', 'tr_alokasi_split')) throw new RuntimeException('Terapkan migrasi alokasi 004_add_no_kwitansi_to_split terlebih dahulu.');
                if (!$s->one("SELECT no_kwitansi FROM tr_kwitansi_deposit WHERE no_kwitansi=? AND status='MENUNGGU_PEMBAYARAN' FOR UPDATE", array($kwitansi))) throw new RuntimeException('Kwitansi deposit ' . $kwitansi . ' tidak ditemukan atau sudah lunas.');
            }
            $jenis = $target === 'deposit' ? 8 : 1; $label = $target === 'deposit' ? 'Penerimaan Piutang Kwitansi Deposit' : 'Penerimaan Piutang Invoice';
            $now = date('Y-m-d H:i:s'); $user = $this->ci->auth->user_id(); $numbers = array();
            sort($ids);
            foreach ($ids as $id) {
                $record = self::source($s->db, $id, true);
                if (!$record || $record['status'] !== 'processed') throw new RuntimeException('Hanya Unlocated yang sudah diproses dan belum dipindahkan yang bisa dipindahkan; muat ulang daftar.');
                $split = $s->one('SELECT * FROM tr_alokasi_split WHERE id=? FOR UPDATE', array($id));
                if (!$split || (string)$split['jenis_alokasi'] !== '2') throw new RuntimeException('Data ' . $record['no_unlocated'] . ' sudah bukan Unlocated; muat ulang daftar.');
                $update = array('jenis_alokasi' => $jenis);
                if ($s->db->field_exists('no_kwitansi', 'tr_alokasi_split')) $update['no_kwitansi'] = $kwitansi !== '' ? $kwitansi : null;
                $s->checked($s->db->update('tr_alokasi_split', $update, array('id' => $id)));
                $s->checked($s->db->update(self::TABLE, array('status' => 'moved', 'moved_to_jenis' => $jenis, 'moved_by' => $user, 'moved_date' => $now), array('id' => $record['id'])));
                $this->history($split['id_alokasi_detail'], 'PINDAH_UNLOCATED', 'Unlocated ' . $record['no_unlocated'] . ' dipindahkan ke ' . $label . ($kwitansi !== '' ? ' (' . $kwitansi . ')' : '') . '.');
                $numbers[] = $record['no_unlocated'];
            }
            return array('numbers' => $numbers, 'tujuan' => $label);
        }, 'unlocated_penerimaan');
    }

    /**
     * Posting dari Jurnal All (tab Penerimaan) ke accounting company UNL, mengikuti posting BUM penerimaan lama
     * karena tabel accounting masih MyISAM. Dipanggil di dalam lock Jurnal_penerimaan::save_posting_jurnal.
     */
    public function post($journalId)
    {
        $s = $this->s; $db = $s->db; $started = false; $old = $db->db_debug; $db->db_debug = false;
        try {
            if (!has_permission('Jurnal_Penerimaan.Manage') && !has_permission('Jurnal_All.Manage')) throw new RuntimeException('Tidak memiliki izin posting penerimaan.');
            $this->ready();
            $s->transactional(array('tr_jurnal', self::TABLE));
            $s->checked($db->trans_begin()); $started = true;
            $anchor = $s->one('SELECT * FROM tr_jurnal WHERE id=? AND jenis_transaksi=? FOR UPDATE', array($journalId, self::JENIS));
            if (!$anchor) throw new RuntimeException('Jurnal Unlocated tidak ditemukan.');
            $record = $s->one('SELECT * FROM ' . self::TABLE . ' WHERE no_unlocated=? FOR UPDATE', array($anchor['no_transaksi']));
            if (!$record) throw new RuntimeException('Record Unlocated ' . $anchor['no_transaksi'] . ' tidak ditemukan.');
            $rows = $s->rows('SELECT * FROM tr_jurnal WHERE no_transaksi=? AND jenis_transaksi=? ORDER BY id FOR UPDATE', array($record['no_unlocated'], self::JENIS));
            // Diproses sebelum COA ditetapkan: COA diambil dari config sekarang; kosong -> ditolak dengan peringatan, data tidak berubah.
            $coaUnlocated = trim((string)$record['coa_unlocated']);
            $backfill = $coaUnlocated === '';
            if ($backfill) {
                $coaUnlocated = self::resolve_coa($this->ci, $record);
                $unlocatedAccount = $this->account($record['id_company'], $coaUnlocated, self::COA_NAME);
                if ($coaUnlocated === (string)$record['coa_bank']) throw new RuntimeException('COA Bank dan COA Penerimaan Belum Teridentifikasi tidak boleh sama.');
            }
            $amount = Invoice_calculation::cents($record['nominal']);
            $expected = array(array($record['coa_bank'], $amount, 0), array($coaUnlocated, 0, $amount));
            if (count($rows) !== 2 || $amount <= 0) throw new RuntimeException('Jurnal Unlocated tidak lengkap; perlu rekonsiliasi.');
            foreach ($rows as $i => $row) {
                if ((string)$row['sts'] === '1') throw new RuntimeException('Jurnal Unlocated sudah diposting.');
                $rowCoa = ($backfill && $i === 1 && (string)$row['coa'] === '') ? $coaUnlocated : $row['coa'];
                if ($rowCoa !== $expected[$i][0] || Invoice_calculation::cents($row['debit']) !== $expected[$i][1] || Invoice_calculation::cents($row['kredit']) !== $expected[$i][2]
                    || (string)$row['id_company'] !== (string)$record['id_company'] || $row['tgl_jurnal'] !== $record['tgl_jurnal']) throw new RuntimeException('Jurnal Unlocated berbeda dari record ' . $record['no_unlocated'] . '; perlu rekonsiliasi.');
            }
            if ($backfill) {
                $s->checked($db->update('tr_jurnal', array('coa' => $coaUnlocated, 'nm_coa' => $unlocatedAccount['name']), array('id' => $rows[1]['id'])));
                $s->checked($db->update(self::TABLE, array('coa_unlocated' => $coaUnlocated), array('id' => $record['id'])));
                $rows[1]['coa'] = $coaUnlocated;
            }
            $acc = $s->accounting($record['id_company']);
            $dup = $acc->query('SELECT nomor FROM jarh WHERE no_reff=? LIMIT 1', array($record['no_unlocated']));
            if ($dup === false) throw new RuntimeException('Accounting tujuan tidak dapat dibaca.');
            if ($dup->row_array()) throw new RuntimeException('Posting ' . $record['no_unlocated'] . ' sudah ada di accounting; jangan posting ulang.');
            $branch = $acc->query("SELECT nobum FROM pastibisa_tb_cabang WHERE nocab='101'");
            $branch = $branch ? $branch->row_array() : null;
            if (!$branch) throw new RuntimeException('Cabang accounting 101 belum tersedia.');
            $date = $record['tgl_jurnal'];
            $number = '101BM' . date('y', strtotime($date)) . str_pad((int)$branch['nobum'] + 1, 5, '0', STR_PAD_LEFT);
            if ($acc->insert('jarh', array('nomor' => $number, 'tgl' => $date, 'jml' => Invoice_calculation::decimal($amount), 'kdcab' => '101', 'jenis_reff' => 'BUM',
                'no_reff' => $record['no_unlocated'], 'customer' => self::JENIS, 'terima_dari' => $this->ci->auth->user_name(), 'jenis_ar' => 'BUM',
                'note' => $record['no_unlocated'], 'user_id' => $this->ci->auth->user_id(), 'tgl_invoice' => $date)) === false) throw new RuntimeException('Gagal menulis jurnal Unlocated ke accounting.');
            $lines = array();
            foreach ($rows as $row) $lines[] = array('tipe' => 'BUM', 'nomor' => $number, 'tanggal' => $date, 'no_perkiraan' => $row['coa'], 'keterangan' => $row['keterangan'],
                'no_reff' => $record['no_unlocated'], 'debet' => $row['debit'], 'kredit' => $row['kredit'], 'id_perusahaan' => $row['id_company'], 'nm_perusahaan' => $row['nm_company']);
            if ($acc->insert_batch('jurnal', $lines) === false) throw new RuntimeException('Gagal menulis detail jurnal Unlocated ke accounting.');
            if ($acc->query("UPDATE pastibisa_tb_cabang SET nobum=nobum+1 WHERE nocab='101'") === false) throw new RuntimeException('Gagal memperbarui nomor BUM accounting.');
            $s->checked($db->update('tr_jurnal', array('sts' => '1'), array('no_transaksi' => $record['no_unlocated'], 'jenis_transaksi' => self::JENIS)));
            $s->checked($db->trans_commit()); $started = false;
            return array('status' => 1, 'save' => 1, 'msg' => 'Posting jurnal ' . $record['no_unlocated'] . ' berhasil (' . $number . ').', 'accounting_numbers' => array(array('company' => (string)$record['id_company'], 'number' => $number)));
        } catch (Throwable $error) {
            if ($started) $db->trans_rollback();
            $message = $error instanceof RuntimeException || $error instanceof InvalidArgumentException ? $error->getMessage() : 'Posting gagal; perubahan dibatalkan.';
            return array('status' => 0, 'save' => 0, 'msg' => $message);
        } finally {
            $db->db_debug = $old;
        }
    }
}
