<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';
require_once dirname(__DIR__) . '/libraries/Pph_bukti_potong.php';

/** Data Bukti Potong PPh. Modul tidak membuat jurnal. */
class Penerimaan_pph_23_model extends BF_Model
{
    /**
     * Berkas upload yang hanya boleh dibuka lewat controller berkas() (folder diblokir di .htaccess root).
     * Identifier di bawah konstan, bukan input; hanya nilai kunci yang berasal dari request dan selalu di-bind.
     */
    const BERKAS = array(
        'bupot' => array('dir' => 'uploads/pph_bukti_potong/', 'table' => 'tr_pph_bukti_potong', 'column' => 'file', 'key' => 'id_detail_penerimaan'),
        'surat' => array('dir' => 'uploads/pph_pengembalian/', 'table' => 'tr_pph_pengembalian', 'column' => 'surat', 'key' => 'id_detail_penerimaan'),
        'draft' => array('dir' => 'uploads/pph_bukti_potong/', 'table' => 'tr_pph_bukti_potong_draft', 'column' => 'files', 'key' => 'id_detail_penerimaan'),
        'lama' => array('dir' => 'uploads/penerimaan_pph_23/', 'table' => 'tr_penerimaan_pph_23', 'column' => 'upload_bukti_setor', 'key' => 'id'),
    );

    protected $consultant;

    public function __construct()
    {
        parent::__construct();
        $this->consultant = $this->load->database('consultant', true);
    }

    private function rows_of($query)
    {
        if ($query === false) throw new RuntimeException('Query bukti potong gagal.');
        return $query->result_array();
    }

    public function installed()
    {
        return $this->db->table_exists('tr_pph_bukti_potong') && $this->db->table_exists('tr_pph_tindak');
    }

    public function refund_installed()
    {
        return $this->db->table_exists('tr_pph_pengembalian');
    }

    /** Kolom file tambahan bukti potong (migrasi 005). */
    public function multi_file_installed()
    {
        return $this->db->field_exists('file_lain', 'tr_pph_bukti_potong');
    }

    /** Tabel draft Input Bukti Potong (migrasi 007). */
    public function draft_installed()
    {
        return $this->db->table_exists('tr_pph_bukti_potong_draft');
    }

    /** Nama file tambahan dari kolom file_lain (array JSON). */
    private static function file_lain($json)
    {
        $list = json_decode((string) $json, true);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : array();
    }

    /**
     * array('dir', 'name') untuk berkas yang tercatat di database, null bila jenis tidak dikenal, tabel belum ada, atau kosong.
     * $urut > 0 hanya untuk file tambahan bukti potong.
     */
    public function berkas($jenis, $id, $urut = 0)
    {
        if (!is_string($jenis) || !isset(self::BERKAS[$jenis]) || !is_scalar($id)) return null;
        $b = self::BERKAS[$jenis];
        if (!$this->db->table_exists($b['table'])) return null;
        if ($urut > 0 && $jenis !== 'draft') {
            if ($jenis !== 'bupot' || !$this->multi_file_installed()) return null;
            $b['column'] = 'file_lain';
        }
        $rows = $this->rows_of($this->db->query('SELECT ' . $b['column'] . ' AS name FROM ' . $b['table'] . ' WHERE ' . $b['key'] . ' = ? LIMIT 1', array((string) $id)));
        $name = $rows ? (string) $rows[0]['name'] : '';
        if ($jenis === 'draft') {
            // Draft menyimpan semua file di satu array JSON; urutan mulai dari 0.
            $all = self::file_lain($name);
            $name = isset($all[$urut]) ? $all[$urut] : '';
        } elseif ($urut > 0) {
            $lain = self::file_lain($name);
            $name = isset($lain[$urut - 1]) ? $lain[$urut - 1] : '';
        }
        return $name === '' ? null : array('dir' => $b['dir'], 'name' => $name);
    }

    private function source_sql()
    {
        $refund = $this->refund_installed();
        $fileLain = $this->multi_file_installed() ? 'b.file_lain' : 'NULL';
        // Status pengembalian dibaca dari data Request Payment; modul ini tidak mengubah approval maupun payment.
        $kolom = $refund ? "g.no_dokumen AS kpph_no, g.nominal AS kpph_nominal, g.surat AS kpph_surat, g.bank AS kpph_bank, g.no_rekening AS kpph_rekening,
                g.nama_rekening AS kpph_nama, g.tanggal_request AS kpph_tanggal,
                (SELECT r.status FROM request_payment r WHERE r.no_doc = g.no_dokumen AND r.tipe = 'pengembalian_pph' LIMIT 1) AS rp_status,
                (SELECT MAX(pa.status) FROM payment_approve pa WHERE pa.no_doc = g.no_dokumen) AS pay_status,
                (SELECT COALESCE(NULLIF(pa.id_payment, ''), pa.id) FROM payment_approve pa WHERE pa.no_doc = g.no_dokumen AND pa.status = 2 LIMIT 1) AS pay_no,
                (SELECT pa.tgl_bayar FROM payment_approve pa WHERE pa.no_doc = g.no_dokumen AND pa.status = 2 LIMIT 1) AS pay_date,
                (SELECT ph.no_pengajuan FROM tr_rp_pengajuan_d pd JOIN tr_rp_pengajuan_h ph ON ph.id = pd.id_pengajuan
                    WHERE pd.no_dokumen = g.no_dokumen AND ph.deleted = 0 AND ph.status = 'pending' LIMIT 1) AS pgj_pending,"
            : "NULL AS kpph_no, NULL AS pay_status,";
        $join = $refund ? ' LEFT JOIN tr_pph_pengembalian g ON g.id_detail_penerimaan = d.id' : '';
        $draft = $this->draft_installed()
            ? 'dr.no_bukti_potong AS dr_nomor, dr.tanggal AS dr_tanggal, dr.npwp AS dr_npwp, dr.nilai AS dr_nilai, dr.files AS dr_files, dr.updated_by AS dr_by, dr.updated_date AS dr_date, dr.id AS dr_id,'
            : 'NULL AS dr_id,';
        $kolom = $draft . ' ' . $kolom;
        return "SELECT $kolom d.id, d.id_header, d.id_inv, d.id_customer, d.nm_customer, d.dpp, d.pph23, d.penerimaan, d.sisa_piutang, d.sts_pph_23,
                d.consulting_version, d.consulting_snapshot, h.pph23_dipotong, h.created_date AS tgl_penerimaan,
                i.no_invoice, i.tipe_invoice, i.tax_treatment, i.total_nominal, i.total_nominal_jurnal, i.total_akhir, i.total_akhir_jurnal,
                i.pph_jurnal, i.id_penawaran, i.id_spk_penawaran, i.consulting_company_id, i.non_kons, i.nm_project, i.nm_customer AS inv_customer, i.tanggal_invoice, i.print_keterangan,
                (SELECT COUNT(*) FROM tr_penerimaan_piutang_detail x WHERE x.id_inv = d.id_inv) AS receipts,
                EXISTS (SELECT 1 FROM tr_penerimaan_pph_23 p WHERE p.id_detail_penerimaan = d.id) AS ada_setor_lama,
                b.id AS bupot_id, b.no_record, b.no_bukti_potong, b.tanggal AS bupot_tanggal, b.npwp AS bupot_npwp, b.nilai_pph AS bupot_nilai, b.file AS bupot_file, $fileLain AS bupot_file_lain,
                t.status AS tindak_status, t.alasan AS tindak_alasan, t.created_date AS tindak_tanggal, t.created_by AS tindak_by
            FROM tr_penerimaan_piutang_detail d
            JOIN tr_penerimaan_piutang h ON h.no_surat = d.id_header
            JOIN tr_invoicing i ON i.id = d.id_inv
            LEFT JOIN tr_pph_bukti_potong b ON b.id_detail_penerimaan = d.id
            LEFT JOIN tr_pph_tindak t ON t.id_detail_penerimaan = d.id" . $join
            . ($this->draft_installed() ? ' LEFT JOIN tr_pph_bukti_potong_draft dr ON dr.id_detail_penerimaan = d.id' : '');
    }

    /** Baris menu (sudah diklasifikasi); $id membatasi ke satu detail penerimaan. */
    public function get_rows($today, $id = null)
    {
        $sql = $this->source_sql();
        $sql .= $id === null ? ' ORDER BY d.id DESC' : ' WHERE d.id = ' . (int) $id;
        $raw = $this->rows_of($this->db->query($sql));
        $meta = $this->lookups($raw);
        $names = $this->user_names(array_column($raw, 'dr_by'));
        $out = array();
        foreach ($raw as $r) {
            $info = Pph_bukti_potong::classify($r);
            if ($info === null) continue;
            $m = $this->describe($r, $meta);
            $out[] = $info + $m + array(
                'id' => (int) $r['id'],
                'id_inv' => (string) $r['id_inv'],
                'no_invoice' => (string) $r['no_invoice'],
                'id_customer' => (string) $r['id_customer'],
                'penerimaan' => (string) $r['id_header'],
                'tanggal' => substr((string) $r['tgl_penerimaan'], 0, 10),
                'umur' => Pph_bukti_potong::age_days($r['tgl_penerimaan'], $today),
                'dipotong' => $r['pph23_dipotong'] === 'Y',
                'bupot' => $r['bupot_id'] ? array('no_record' => $r['no_record'], 'nomor' => $r['no_bukti_potong'], 'tanggal' => $r['bupot_tanggal'],
                    'npwp' => (string) $r['bupot_npwp'], 'nilai' => (int) round($r['bupot_nilai'] * 100), 'file' => $r['bupot_file'],
                    'files' => array_merge(array($r['bupot_file']), self::file_lain($r['bupot_file_lain'] ?? ''))) : null,
                'draft' => empty($r['dr_id']) ? null : array('nomor' => (string) $r['dr_nomor'], 'tanggal' => (string) $r['dr_tanggal'], 'npwp' => (string) $r['dr_npwp'],
                    'nilai' => (string) $r['dr_nilai'], 'files' => self::file_lain($r['dr_files'] ?? ''), 'oleh' => $names[(string) $r['dr_by']] ?? (string) $r['dr_by'], 'diubah' => (string) $r['dr_date']),
                'refund' => empty($r['kpph_no']) ? null : array('no' => $r['kpph_no'], 'tahap' => Pph_bukti_potong::refund_stage($r), 'tanggal' => $r['kpph_tanggal'],
                    'bank' => $r['kpph_bank'], 'no_rekening' => $r['kpph_rekening'], 'nama_rekening' => $r['kpph_nama'], 'surat' => $r['kpph_surat'],
                    'no_payment' => $r['pay_no'], 'tanggal_bayar' => $r['pay_date']),
                'close' => $r['tindak_status'] === 'closed' ? array('alasan' => $r['tindak_alasan'], 'tanggal' => $r['tindak_tanggal'], 'user' => $r['tindak_by']) : null,
            );
        }
        return $out;
    }

    /** id_user => nm_lengkap untuk penyimpan draft; kosong bila tabel users tidak ada (mis. tes SQLite), pemanggil memakai id. */
    private function user_names(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen')));
        if (!$ids || !$this->db->table_exists('users')) return array();
        $map = array();
        foreach ($this->rows_of($this->db->select('id_user, nm_lengkap')->from('users')->where_in('id_user', $ids)->get()) as $u) {
            if ((string) $u['nm_lengkap'] !== '') $map[(string) $u['id_user']] = (string) $u['nm_lengkap'];
        }
        return $map;
    }

    /** Data lama menu Penerimaan PPH 23 (read-only). */
    public function get_history()
    {
        $raw = $this->rows_of($this->db->query(
            "SELECT p.id, p.nm_customer, p.nm_project, p.keterangan_invoice, p.nilai_pph, p.nilai_setor, p.upload_bukti_setor, p.created_date,
                    i.no_invoice, i.id_penawaran, i.id_spk_penawaran, i.consulting_company_id, i.non_kons, i.nm_customer AS inv_customer
             FROM tr_penerimaan_pph_23 p LEFT JOIN tr_invoicing i ON i.id = p.id_inv ORDER BY p.created_date DESC"));
        $meta = $this->lookups($raw);
        $out = array();
        foreach ($raw as $r) {
            $m = $this->describe($r, $meta);
            $out[] = array('id' => (string) $r['id'], 'no_invoice' => (string) $r['no_invoice'], 'customer' => (string) $r['nm_customer'] ?: $m['customer'],
                'company' => $m['company'], 'grup' => $m['grup'], 'project' => (string) $r['nm_project'], 'keterangan' => (string) $r['keterangan_invoice'],
                'nilai_pph' => (int) round($r['nilai_pph'] * 100), 'nilai_setor' => (int) round($r['nilai_setor'] * 100),
                'tanggal' => substr((string) $r['created_date'], 0, 10), 'file' => (string) $r['upload_bukti_setor']);
        }
        return $out;
    }

    private function in_map($table, $key, array $ids, $select)
    {
        $ids = array_values(array_unique(array_filter($ids, 'strlen')));
        if (!$ids) return array();
        $map = array();
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->rows_of($this->consultant->select($select)->from($table)->where_in($key, $chunk)->get()) as $row) {
                $map[(string) $row[$key]] = $row;
            }
        }
        return $map;
    }

    private function lookups(array $rows)
    {
        $col = function ($name) use ($rows) { return array_map('strval', array_column($rows, $name)); };
        $companies = array();
        foreach ($this->rows_of($this->consultant->select('id, nm_company')->from('kons_tr_company')->get()) as $c) $companies[(string) $c['id']] = $c['nm_company'];
        return array(
            'companies' => $companies,
            'quote' => $this->in_map('kons_tr_penawaran', 'id_quotation', $col('id_penawaran'), 'id_quotation, company'),
            'spk' => $this->in_map('kons_tr_spk_penawaran', 'id_spk_penawaran', $col('id_spk_penawaran'), 'id_spk_penawaran, id_company, nm_customer'),
            'nonkons' => $this->in_map('kons_tr_penawaran_non_konsultasi', 'id_penawaran', $col('id_penawaran'), 'id_penawaran, id_company, nm_customer'),
            'npwp' => $this->in_map('master_customers', 'id_customer', $col('id_customer'), 'id_customer, npwp'),
        );
    }

    private function describe(array $r, array $meta)
    {
        $quote = $meta['quote'][(string) ($r['id_penawaran'] ?? '')] ?? null;
        $spk = $meta['spk'][(string) ($r['id_spk_penawaran'] ?? '')] ?? null;
        $other = $meta['nonkons'][(string) ($r['id_penawaran'] ?? '')] ?? null;
        // Urutan sama dengan kolom Company menu lama: penawaran didahulukan atas SPK.
        $companyId = (string) (($r['consulting_company_id'] ?? '') ?: ($quote['company'] ?? ($other['id_company'] ?? ($spk['id_company'] ?? ''))));
        $grup = '';
        // Sama dengan Invoicing: STM-Vuca (1) dan STM-Sustain (6) milik STM.
        foreach (Piutang_aging::COMPANY_GROUPS as $g => $ids) {
            if (in_array($companyId, $ids, true)) $grup = $g;
        }
        // Keterangan invoice: termin di snapshot, selain itu keterangan cetak, selain itu nama project.
        $top = json_decode((string) ($r['consulting_snapshot'] ?? ''), true)['top'] ?? array();
        $termin = trim(($top['term_payment'] ?? '') . ' ' . ($top['desc_payment'] ?? ''));
        return array(
            'tgl_invoice' => (string) ($r['tanggal_invoice'] ?? ''),
            'ket_invoice' => $termin ?: trim((string) (($r['print_keterangan'] ?? '') ?: ($r['nm_project'] ?? ''))),
            'company' => (string) ($meta['companies'][$companyId] ?? '-'),
            'grup' => $grup,
            'customer' => (string) (($r['nm_customer'] ?? '') ?: (($r['inv_customer'] ?? '') ?: ($spk['nm_customer'] ?? ($other['nm_customer'] ?? '-')))),
            'project' => (string) ($r['nm_project'] ?? ''),
            'npwp' => (string) ($meta['npwp'][(string) ($r['id_customer'] ?? '')]['npwp'] ?? ''),
        );
    }

    /** FOR UPDATE untuk MySQL; SQLite (tes) tidak mengenalnya. */
    private function lock_clause()
    {
        $driver = (isset($this->db->dbdriver) ? $this->db->dbdriver : '') . (isset($this->db->subdriver) ? $this->db->subdriver : '');
        return stripos($driver, 'sqlite') !== false ? '' : ' FOR UPDATE';
    }

    /**
     * Satu nomor bukti potong boleh untuk beberapa invoice, tetapi hanya dari customer yang sama.
     * Locking read (indeks ix_bupot_nomor): di dalam transaksi ia membaca commit terbaru, bukan snapshot, dan
     * mengunci rentang nomor itu sehingga penulis lain dengan nomor sama menunggu atau di-rollback oleh deadlock detector.
     */
    public function number_used_by_other($nomor, $idCustomer)
    {
        return (bool) $this->rows_of($this->db->query('SELECT id FROM tr_pph_bukti_potong WHERE no_bukti_potong = ? AND COALESCE(id_customer, \'\') <> ? LIMIT 1' . $this->lock_clause(), array($nomor, (string) $idCustomer)));
    }

    /**
     * Awal setiap transaksi tulis: kunci baris induk dulu, baru baca ulang status. Snapshot REPEATABLE READ baru dibuat
     * oleh pembacaan biasa pertama, jadi urutan ini membuat get_rows() melihat commit transaksi lain. Keputusan
     * dari posted_row() (di luar transaksi) tidak dipercaya untuk menulis. $nilai (sen), bila diberikan, harus masih sama.
     */
    protected function guard($id, $flag, $nilai = null)
    {
        $locked = $this->rows_of($this->db->query('SELECT id FROM tr_penerimaan_piutang_detail WHERE id = ?' . $this->lock_clause(), array((int) $id)));
        $fresh = $locked ? $this->get_rows(date('Y-m-d'), $id) : array();
        if (!$fresh || empty($fresh[0][$flag]) || ($nilai !== null && (int) $fresh[0]['nilai'] !== (int) $nilai)) {
            throw new InvalidArgumentException('Status baris sudah berubah, muat ulang halaman.');
        }
        return $fresh[0];
    }

    private function next_record_number($date)
    {
        $prefix = 'BPT/' . date('Y/m', strtotime($date)) . '/';
        $rows = $this->rows_of($this->db->query('SELECT no_record FROM tr_pph_bukti_potong WHERE no_record LIKE ? ORDER BY no_record DESC LIMIT 1' . $this->lock_clause(), array($prefix . '%')));
        $last = $rows ? (int) substr($rows[0]['no_record'], -4) : 0;
        return $prefix . sprintf('%04d', $last + 1);
    }

    private function transaction(callable $write)
    {
        if ($this->db->trans_begin() === false) throw new RuntimeException('Transaksi tidak dapat dimulai.');
        try {
            $result = $write();
            if ($this->db->trans_status() === false || $this->db->trans_commit() === false) throw new RuntimeException('Data gagal disimpan.');
            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    /**
     * Mengembalikan no_record setelah commit berhasil. UNIQUE id_detail_penerimaan mencegah input ganda.
     * Status baris dan aturan nomor bukti potong diperiksa ulang di dalam transaksi (lihat guard()).
     */
    public function save_bukti(array $row, array $data, $user)
    {
        return $this->transaction(function () use ($row, $data, $user) {
            $this->guard($row['id'], 'bisa_bukti', isset($row['nilai']) ? $row['nilai'] : null);
            if ($this->number_used_by_other($data['no_bukti_potong'], $row['id_customer'])) {
                throw new InvalidArgumentException('No. Bukti Potong sudah dipakai customer lain.');
            }
            $number = $this->next_record_number(date('Y-m-d'));
            $ok = $this->db->insert('tr_pph_bukti_potong', $data + array('no_record' => $number, 'id_detail_penerimaan' => $row['id'],
                'id_inv' => $row['id_inv'] ?? null, 'id_customer' => $row['id_customer'], 'created_by' => $user, 'created_date' => date('Y-m-d H:i:s')));
            if ($ok === false) throw new RuntimeException('Bukti potong gagal disimpan; mungkin sudah pernah diinput.');
            // Draft sudah menjadi bukti potong final: dihapus di transaksi yang sama.
            if ($this->draft_installed() && $this->db->delete('tr_pph_bukti_potong_draft', array('id_detail_penerimaan' => (int) $row['id'])) === false) {
                throw new RuntimeException('Draft gagal dihapus.');
            }
            return $number;
        });
    }

    /**
     * Simpan draft (insert atau update; satu per detail penerimaan). $data: hasil validate_draft() + 'files' (array nama file).
     * Baris tetap harus menunggu bukti potong (guard), tetapi isian tidak diperiksa lebih jauh.
     */
    public function save_draft(array $row, array $data, $user)
    {
        if (!$this->draft_installed()) throw new InvalidArgumentException('Migrasi 007_bukti_potong_draft belum dijalankan.');
        return $this->transaction(function () use ($row, $data, $user) {
            $this->guard($row['id'], 'bisa_bukti');
            $files = $data['files'];
            $data['files'] = $files ? json_encode(array_values($files)) : null;
            $data += array('updated_by' => $user, 'updated_date' => date('Y-m-d H:i:s'));
            $exists = $this->rows_of($this->db->query('SELECT id FROM tr_pph_bukti_potong_draft WHERE id_detail_penerimaan = ?' . $this->lock_clause(), array((int) $row['id'])));
            $ok = $exists
                ? $this->db->update('tr_pph_bukti_potong_draft', $data, array('id_detail_penerimaan' => (int) $row['id']))
                : $this->db->insert('tr_pph_bukti_potong_draft', $data + array('id_detail_penerimaan' => (int) $row['id']));
            if ($ok === false) throw new RuntimeException('Draft gagal disimpan.');
            return true;
        });
    }

    /** Company pemilik jurnal: dari jurnal penerimaan, cadangan dari grup company invoice. */
    public function owner_company(array $row)
    {
        $owners = array_values(Pph_bukti_potong::OWNER);
        $id = '';
        foreach ($this->rows_of($this->db->query('SELECT DISTINCT id_company FROM tr_jurnal WHERE no_transaksi = ?', array($row['penerimaan']))) as $j) {
            if (in_array((string) $j['id_company'], $owners, true)) $id = (string) $j['id_company'];
        }
        if ($id === '') $id = Pph_bukti_potong::OWNER[$row['grup']] ?? '';
        if ($id === '') throw new InvalidArgumentException('Company penerimaan ini tidak dikenali, pengembalian tidak bisa diajukan.');
        $company = $this->rows_of($this->consultant->select('nm_company')->from('kons_tr_company')->where('id', $id)->get());
        return array('id_company' => $id, 'nm_company' => (string) ($company[0]['nm_company'] ?? ''));
    }

    private function next_refund_number($date)
    {
        $prefix = 'KPPH/' . date('Y/m', strtotime($date)) . '/';
        $rows = $this->rows_of($this->db->query('SELECT no_dokumen FROM tr_pph_pengembalian WHERE no_dokumen LIKE ? ORDER BY no_dokumen DESC LIMIT 1' . $this->lock_clause(), array($prefix . '%')));
        $last = $rows ? (int) substr($rows[0]['no_dokumen'], -4) : 0;
        return $prefix . sprintf('%04d', $last + 1);
    }

    /**
     * Simpan pengembalian dan dokumennya di request_payment (pola Hutang Petty Cash) dalam satu transaksi.
     * Tidak membuat jurnal: jurnal terbentuk saat Payment. Mengembalikan no. dokumen setelah commit.
     */
    public function save_refund(array $row, array $data, $user)
    {
        return $this->transaction(function () use ($row, $data, $user) {
            $this->guard($row['id'], 'bisa_refund', isset($row['nilai']) ? $row['nilai'] : null);
            $number = $this->next_refund_number($data['tanggal_request']);
            $now = date('Y-m-d H:i:s');
            $ok = $this->db->insert('tr_pph_pengembalian', $data + array('no_dokumen' => $number, 'id_detail_penerimaan' => $row['id'],
                'id_inv' => $row['id_inv'] ?? null, 'id_customer' => $row['id_customer'], 'nm_customer' => $row['customer'], 'created_by' => $user, 'created_date' => $now));
            if ($ok === false) throw new RuntimeException('Pengembalian gagal disimpan; mungkin sudah pernah diajukan.');
            $ok = $this->db->insert('request_payment', array(
                'no_doc' => $number, 'nama' => mb_substr($data['nama_rekening'], 0, 150), 'tgl_doc' => $data['tanggal_request'], 'tanggal' => $data['tanggal_request'],
                'keperluan' => $data['keterangan'], 'keterangan' => $data['keterangan'], 'tipe' => Pph_bukti_potong::TIPE_PENGEMBALIAN, 'jumlah' => $data['nominal'], 'status' => 1,
                'created_by' => $user, 'created_on' => $now, 'bank_name' => $data['bank'], 'accnumber' => $data['no_rekening'], 'accname' => $data['nama_rekening'],
                'doc_file' => $data['surat'], 'id_company' => $data['id_company'], 'nm_company' => $data['nm_company'], 'currency' => 'IDR',
                'admin_bank' => 0, 'total_pph' => 0, 'source_module' => 'bukti_potong_pph', 'source_id' => $number,
            ));
            if ($ok === false) throw new RuntimeException('Dokumen Request Payment gagal dibuat.');
            return $number;
        });
    }

    public function close_row($id, $alasan, $user)
    {
        return $this->transaction(function () use ($id, $alasan, $user) {
            $this->guard($id, 'bisa_close');
            $ok = $this->db->insert('tr_pph_tindak', array('id_detail_penerimaan' => (int) $id, 'status' => 'closed', 'alasan' => $alasan, 'created_by' => $user, 'created_date' => date('Y-m-d H:i:s')));
            if ($ok === false) throw new RuntimeException('Close gagal disimpan; mungkin sudah pernah di-Close.');
            return true;
        });
    }
}
