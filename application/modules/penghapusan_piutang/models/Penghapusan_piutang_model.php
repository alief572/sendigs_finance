<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Penghapusan_piutang_rules.php';
require_once dirname(__DIR__, 2) . '/pembatalan_invoice/libraries/Pembatalan_invoice_rules.php';

/** Semua method tulis dipanggil di dalam Invoice_consulting_service::serialized() (lock bersama Penerimaan Piutang). */
class Penghapusan_piutang_model extends CI_Model
{
    const R = 'Penghapusan_piutang_rules';

    private function rows($sql, $bind = [])
    {
        $q = $this->db->query($sql, $bind);
        if (!$q) {
            throw new RuntimeException('Data tidak dapat dibaca.');
        }
        return $q->result_array();
    }

    private function one($sql, $bind = [])
    {
        $rows = $this->rows($sql, $bind);
        return $rows ? $rows[0] : null;
    }

    private function must($ok)
    {
        if ($ok === false) {
            throw new RuntimeException('Penyimpanan gagal; perubahan dibatalkan.');
        }
    }

    public function placeholder_customers()
    {
        $db = $this->load->database('consultant', true);
        return array_map('strval', array_column($db->select('id_customer')->like('nm_customer', 'Lihat Lampiran', 'after')->get('customer')->result_array(), 'id_customer'));
    }

    /** Invoice bersisa (bukan deposit) beserta buku GL-nya dan debit piutang di jurnal invoicing. */
    public function open_invoices($buku, array $ids = null, $lock = false)
    {
        // Aturan company sama dengan Jurnal_all_model::invoiceMap().
        $company = "CASE WHEN i.non_kons='1' AND i.consulting_version=3 THEN i.consulting_company_id ELSE COALESCE(NULLIF(p.company,''),NULLIF(s.id_company,''),NULLIF(n.id_company,''),CASE WHEN i.consulting_version=3 THEN NULLIF(i.consulting_company_id,'') END) END";
        $sql = "SELECT i.id, i.no_invoice, i.tanggal_invoice, i.id_customer, i.nm_customer, i.total_akhir_jurnal, i.saldo_piutang, i.sts_close, i.tax_treatment, $company AS company,
                (SELECT SUM(j.debit) FROM tr_jurnal j WHERE j.no_transaksi = i.id AND j.jenis_transaksi = 'Invoicing' AND j.coa = '1102-01-01') AS jurnal_debit
            FROM tr_invoicing i
            LEFT JOIN " . DBCNL . ".kons_tr_penawaran p ON p.id_quotation = i.id_penawaran
            LEFT JOIN " . DBCNL . ".kons_tr_spk_penawaran s ON s.id_spk_penawaran = i.id_spk_penawaran
            LEFT JOIN " . DBCNL . ".kons_tr_penawaran_non_konsultasi n ON n.id_penawaran = i.id_penawaran
            WHERE ";
        $bind = [];
        if ($ids === null) {
            $sql .= "i.saldo_piutang > 0 AND COALESCE(i.tax_treatment,'') <> 'DEP' AND COALESCE(i.sts_close,'0') <> '1'";
        } else {
            if (!$ids) {
                return [];
            }
            $sql .= 'i.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $bind = $ids;
        }
        $out = [];
        $locked = [];
        if ($lock && $ids) {
            foreach ($this->rows('SELECT id FROM tr_invoicing WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') FOR UPDATE', $ids) as $r) {
                $locked[$r['id']] = true;
            }
        }
        foreach ($this->rows($sql . ' ORDER BY i.tanggal_invoice, i.no_invoice', $bind) as $r) {
            if (Penghapusan_piutang_rules::buku($r['company']) === (string) $buku) {
                $out[$r['id']] = $r;
            }
        }
        return $out;
    }

    public function customers($buku)
    {
        $ph = $this->placeholder_customers();
        $out = [];
        foreach ($this->open_invoices($buku) as $r) {
            $key = Penghapusan_piutang_rules::customer_key($r['id_customer'], $r['nm_customer'], $ph);
            $out[$key] = ['key' => $key, 'name' => (string) $r['nm_customer']];
        }
        usort($out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        return $out;
    }

    /** Invoice milik customer di buku itu, dengan alasan tidak bisa dipilih (null = bisa). */
    public function invoices_for($buku, $customerKey, $exceptHeader = 0)
    {
        $ph = $this->placeholder_customers();
        $lock = $this->locks($exceptHeader);
        $out = [];
        foreach ($this->open_invoices($buku) as $id => $r) {
            if (Penghapusan_piutang_rules::customer_key($r['id_customer'], $r['nm_customer'], $ph) !== $customerKey) {
                continue;
            }
            $r['blok'] = isset($lock[$id]) ? 'Sudah diajukan di ' . $lock[$id] . '.' : Penghapusan_piutang_rules::block_reason($r);
            $out[] = $r;
        }
        return $out;
    }

    private function locks($exceptHeader = 0)
    {
        $map = [];
        foreach ($this->rows("SELECT d.id_invoice, h.no_doc, h.status FROM tr_penghapusan_piutang_detail d JOIN tr_penghapusan_piutang h ON h.id = d.id_header
            WHERE h.status IN ('PENDING','REVISI') AND h.id <> ?", [(int) $exceptHeader]) as $r) {
            $map[$r['id_invoice']] = $r['no_doc'] . ' (' . Penghapusan_piutang_rules::STATUS[$r['status']] . ')';
        }
        foreach (Pembatalan_invoice_rules::invoice_terikat($this->db) as $id => $no) {
            $map[$id] = $no . ' (pembatalan invoice)';
        }
        return $map;
    }

    /** COA biaya dari coa_master buku STM (keputusan user), berlaku untuk semua company. */
    public function coa_biaya()
    {
        $db = $this->load->database('accounting_stm', true);
        $rows = $db->query("SELECT no_perkiraan, MAX(nama) AS nama FROM coa_master WHERE level = '5' AND (no_perkiraan LIKE '6%' OR no_perkiraan LIKE '72%') GROUP BY no_perkiraan ORDER BY no_perkiraan")->result_array();
        return array_column($rows, 'nama', 'no_perkiraan');
    }

    private function coa_ada_di_buku($coa, $buku)
    {
        require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_consulting_service.php';
        $db = $this->load->database(Invoice_consulting_service::accounting_group($buku), true);
        return (bool) $db->query('SELECT 1 FROM coa_master WHERE no_perkiraan = ? LIMIT 1', [$coa])->row_array();
    }

    public function get($id)
    {
        return $this->one('SELECT * FROM tr_penghapusan_piutang WHERE id = ?', [(int) $id]);
    }

    public function details($id)
    {
        return $this->rows('SELECT d.*, i.saldo_piutang AS saldo_sekarang FROM tr_penghapusan_piutang_detail d LEFT JOIN tr_invoicing i ON i.id = d.id_invoice WHERE d.id_header = ? ORDER BY d.tgl_invoice, d.no_invoice', [(int) $id]);
    }

    public function files($id)
    {
        return $this->rows('SELECT * FROM tr_penghapusan_piutang_file WHERE id_header = ? ORDER BY id', [(int) $id]);
    }

    public function file($id)
    {
        return $this->one('SELECT * FROM tr_penghapusan_piutang_file WHERE id = ?', [(int) $id]);
    }

    public function logs($id)
    {
        return $this->rows('SELECT * FROM tr_penghapusan_piutang_log WHERE id_header = ? ORDER BY id', [(int) $id]);
    }

    private function filter_sql(array $f, &$bind)
    {
        $sql = ' WHERE 1=1';
        foreach (['bulan' => 'MONTH(h.tgl_pengajuan) = ?', 'tahun' => 'YEAR(h.tgl_pengajuan) = ?', 'company' => 'h.id_company = ?', 'status' => 'h.status = ?'] as $k => $cond) {
            if (($f[$k] ?? '') !== '') {
                $sql .= ' AND ' . $cond;
                $bind[] = $f[$k];
            }
        }
        if (($f['cari'] ?? '') !== '') {
            $like = '%' . $this->db->escape_like_str($f['cari']) . '%';
            $sql .= ' AND (h.no_doc LIKE ? OR h.nm_customer LIKE ? OR EXISTS (SELECT 1 FROM tr_penghapusan_piutang_detail x WHERE x.id_header = h.id AND x.no_invoice LIKE ?))';
            array_push($bind, $like, $like, $like);
        }
        return $sql;
    }

    public function listing(array $f)
    {
        $bind = [];
        return $this->rows('SELECT h.*, (SELECT COUNT(*) FROM tr_penghapusan_piutang_detail x WHERE x.id_header = h.id) AS jml_invoice FROM tr_penghapusan_piutang h'
            . $this->filter_sql($f, $bind) . ' ORDER BY h.tgl_pengajuan DESC, h.id DESC', $bind);
    }

    /** status => ['n'=>, 'total'=>] mengikuti filter selain status. */
    public function summary(array $f)
    {
        $bind = [];
        $f['status'] = '';
        $out = array_fill_keys(array_keys(Penghapusan_piutang_rules::STATUS), ['n' => 0, 'total' => 0]);
        foreach ($this->rows('SELECT h.status, COUNT(*) n, SUM(h.total) total FROM tr_penghapusan_piutang h' . $this->filter_sql($f, $bind) . ' GROUP BY h.status', $bind) as $r) {
            $out[$r['status']] = ['n' => (int) $r['n'], 'total' => (float) $r['total']];
        }
        return $out;
    }

    /** Satu baris per invoice dari pengajuan Disetujui sesuai filter. */
    public function export_rows(array $f)
    {
        if (($f['status'] ?? '') !== '' && $f['status'] !== 'APPROVED') {
            return [];
        }
        $f['status'] = 'APPROVED';
        $bind = [];
        return $this->rows('SELECT h.no_doc, h.tgl_pengajuan, h.id_company, h.nm_customer, d.no_invoice, d.tgl_invoice, d.nilai_invoice, d.saldo_before,
                CONCAT(h.coa_biaya, \' - \', h.nm_coa_biaya) AS coa, h.no_jurnal, h.approved_by, h.approved_at, h.keterangan
            FROM tr_penghapusan_piutang h JOIN tr_penghapusan_piutang_detail d ON d.id_header = h.id' . $this->filter_sql($f, $bind) . ' ORDER BY h.tgl_pengajuan, h.id, d.no_invoice', $bind);
    }

    private function log($header, $aksi, $user, $catatan = null)
    {
        $this->must($this->db->insert('tr_penghapusan_piutang_log', ['id_header' => $header, 'aksi' => $aksi, 'catatan' => $catatan, 'created_by' => $user, 'created_at' => date('Y-m-d H:i:s')]));
    }

    /** $callback berjalan dalam satu transaksi; exception = rollback. */
    private function atomic($callback)
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        if ($this->db->trans_begin() === false) {
            throw new RuntimeException('Gagal memulai transaksi.');
        }
        try {
            $result = $callback();
            if (!$this->db->trans_status() || $this->db->trans_commit() === false) {
                throw new RuntimeException('Penyimpanan gagal; perubahan dibatalkan.');
            }
            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        } finally {
            $this->db->db_debug = $debug;
        }
    }

    private function nomor($tanggal)
    {
        $suffix = '/WO/' . int_to_roman((int) date('n', strtotime($tanggal))) . '/' . date('y', strtotime($tanggal));
        $max = $this->one("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(no_doc,'/',1) AS UNSIGNED)),0) AS n FROM tr_penghapusan_piutang WHERE no_doc LIKE ?", ['%' . $suffix]);
        return sprintf('%05d', $max['n'] + 1) . $suffix;
    }

    /**
     * Pengajuan baru atau revisi ($input['id']). $files = [[path, nama], ...] yang sudah diunggah.
     * Mengembalikan ['id', 'no_doc', 'duplikat'].
     */
    public function save(array $input, array $files, $user)
    {
        $id = (int) ($input['id'] ?? 0);
        $token = (string) ($input['token'] ?? '');
        $invoiceIds = array_values(array_unique(array_filter(array_map('strval', (array) ($input['invoice'] ?? [])), 'strlen')));
        sort($invoiceIds);
        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        $coa = (string) ($input['coa'] ?? '');
        $hapusFile = array_map('intval', (array) ($input['hapus_file'] ?? []));
        if (!preg_match('/^[A-Za-z0-9]{16,64}$/D', $token)) {
            throw new InvalidArgumentException('Token formulir tidak valid. Muat ulang halaman.');
        }
        if (!$invoiceIds) {
            throw new InvalidArgumentException('Pilih minimal 1 invoice.');
        }
        $coaList = $this->coa_biaya();
        if (!isset($coaList[$coa])) {
            throw new InvalidArgumentException('Pilih COA biaya.');
        }
        $hash = hash('sha256', json_encode([$id, $input['tanggal'] ?? '', $input['company'] ?? '', $input['customer'] ?? '', $invoiceIds, $coa, $keterangan,
            array_column($files, 1), $hapusFile]));

        return $this->atomic(function () use ($id, $token, $hash, $input, $invoiceIds, $coa, $coaList, $keterangan, $hapusFile, $files, $user) {
            $done = $this->one('SELECT id, no_doc, payload_hash FROM tr_penghapusan_piutang WHERE request_token = ?', [$token]);
            if ($done) {
                if ($done['payload_hash'] !== $hash) {
                    throw new InvalidArgumentException('Formulir ini sudah pernah disimpan dengan isi lain. Muat ulang halaman.');
                }
                return ['id' => (int) $done['id'], 'no_doc' => $done['no_doc'], 'duplikat' => true];
            }
            $now = date('Y-m-d H:i:s');
            if ($id) {
                // Revisi: tanggal, company, customer, dan nomor tetap dari database.
                $h = $this->one('SELECT * FROM tr_penghapusan_piutang WHERE id = ? FOR UPDATE', [$id]);
                if (!$h || !in_array($h['status'], Penghapusan_piutang_rules::TERBUKA, true)) {
                    throw new InvalidArgumentException('Pengajuan ini tidak bisa direvisi.');
                }
                $buku = $h['id_company'];
                $key = Penghapusan_piutang_rules::customer_key($h['id_customer'], $h['nm_customer'], $this->placeholder_customers());
            } else {
                $tanggal = (string) ($input['tanggal'] ?? '');
                $d = DateTime::createFromFormat('!Y-m-d', $tanggal);
                if (!$d || $d->format('Y-m-d') !== $tanggal) {
                    throw new InvalidArgumentException('Tanggal pengajuan tidak valid.');
                }
                $buku = (string) ($input['company'] ?? '');
                if (!isset(Penghapusan_piutang_rules::BUKU[$buku])) {
                    throw new InvalidArgumentException('Pilih company.');
                }
                $key = (string) ($input['customer'] ?? '');
            }
            if (!$this->coa_ada_di_buku($coa, $buku)) {
                throw new InvalidArgumentException('COA ' . $coa . ' tidak ada di buku ' . Penghapusan_piutang_rules::NAMA_BUKU[$buku] . '.');
            }
            $this->rows('SELECT id FROM tr_invoicing WHERE id IN (' . implode(',', array_fill(0, count($invoiceIds), '?')) . ') FOR UPDATE', $invoiceIds);
            $available = [];
            foreach ($this->invoices_for($buku, $key, $id) as $inv) {
                $available[(string) $inv['id']] = $inv;
            }
            $selected = [];
            foreach ($invoiceIds as $invId) {
                if (!isset($available[$invId])) {
                    throw new InvalidArgumentException('Ada invoice yang bukan milik company / customer ini atau sudah tidak bersisa. Muat ulang daftar invoice.');
                }
                if ($available[$invId]['blok'] !== null) {
                    throw new InvalidArgumentException('Invoice ' . $available[$invId]['no_invoice'] . ': ' . $available[$invId]['blok']);
                }
                $selected[] = $available[$invId];
            }
            $total = 0;
            foreach ($selected as $inv) {
                $total += Penghapusan_piutang_rules::cents($inv['saldo_piutang']);
            }
            $set = ['coa_biaya' => $coa, 'nm_coa_biaya' => $coaList[$coa], 'keterangan' => $keterangan === '' ? null : $keterangan, 'total' => $total / 100,
                'status' => 'PENDING', 'revision_note' => null, 'request_token' => $token, 'payload_hash' => $hash];
            if ($id) {
                $noDoc = $h['no_doc'];
                $aksi = $h['status'] === 'REVISI' ? 'Direvisi dan diajukan ulang' : 'Direvisi';
                $this->must($this->db->update('tr_penghapusan_piutang', $set + ['updated_by' => $user, 'updated_at' => $now], ['id' => $id]));
                $this->must($this->db->delete('tr_penghapusan_piutang_detail', ['id_header' => $id]));
                $header = $id;
            } else {
                $noDoc = $this->nomor($input['tanggal']);
                $aksi = 'Diajukan';
                $this->must($this->db->insert('tr_penghapusan_piutang', $set + ['no_doc' => $noDoc, 'tgl_pengajuan' => $input['tanggal'], 'id_company' => $buku,
                    'id_customer' => (string) $selected[0]['id_customer'], 'nm_customer' => (string) $selected[0]['nm_customer'], 'created_by' => $user, 'created_at' => $now]));
                $header = (int) $this->db->insert_id();
            }
            foreach ($selected as $inv) {
                $this->must($this->db->insert('tr_penghapusan_piutang_detail', ['id_header' => $header, 'id_invoice' => $inv['id'], 'no_invoice' => (string) $inv['no_invoice'],
                    'tgl_invoice' => $inv['tanggal_invoice'], 'nilai_invoice' => $inv['total_akhir_jurnal'], 'saldo_before' => $inv['saldo_piutang']]));
            }
            foreach ($hapusFile as $fileId) {
                $this->must($this->db->delete('tr_penghapusan_piutang_file', ['id' => $fileId, 'id_header' => $header]));
            }
            foreach ($files as $f) {
                $this->must($this->db->insert('tr_penghapusan_piutang_file', ['id_header' => $header, 'path' => $f[0], 'nama' => $f[1], 'created_by' => $user, 'created_at' => $now]));
            }
            $this->log($header, $aksi, $user);
            return ['id' => $header, 'no_doc' => $noDoc, 'duplikat' => false];
        });
    }

    private function pending_for_review($id, $user)
    {
        $h = $this->one('SELECT * FROM tr_penghapusan_piutang WHERE id = ? FOR UPDATE', [(int) $id]);
        if (!$h || $h['status'] !== 'PENDING') {
            throw new InvalidArgumentException('Pengajuan tidak sedang menunggu approval.');
        }
        if (!Penghapusan_piutang_rules::boleh_review($h, $user)) {
            throw new InvalidArgumentException('Pembuat / perevisi pengajuan tidak boleh me-review pengajuannya sendiri.');
        }
        return $h;
    }

    public function kembalikan($id, $alasan, $user)
    {
        $alasan = trim((string) $alasan);
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pengembalian wajib diisi.');
        }
        return $this->atomic(function () use ($id, $alasan, $user) {
            $h = $this->pending_for_review($id, $user);
            $this->must($this->db->update('tr_penghapusan_piutang', ['status' => 'REVISI', 'revision_note' => $alasan], ['id' => $h['id']]));
            $this->log($h['id'], 'Dikembalikan untuk revisi', $user, $alasan);
            return $h['no_doc'];
        });
    }

    /** Jurnal Pending ke tr_jurnal, saldo invoice jadi 0, status final. */
    public function approve($id, $user, $userId)
    {
        return $this->atomic(function () use ($id, $user, $userId) {
            $h = $this->pending_for_review($id, $user);
            $details = $this->details($h['id']);
            $current = $this->open_invoices($h['id_company'], array_column($details, 'id_invoice'), true);
            foreach ($details as $d) {
                $inv = $current[$d['id_invoice']] ?? null;
                if (!$inv || Penghapusan_piutang_rules::cents($inv['saldo_piutang']) !== Penghapusan_piutang_rules::cents($d['saldo_before'])) {
                    throw new InvalidArgumentException('Sisa piutang invoice ' . $d['no_invoice'] . ' sudah berubah sejak diajukan. Kembalikan pengajuan untuk direvisi.');
                }
                $blok = Penghapusan_piutang_rules::block_reason($inv);
                if ($blok !== null) {
                    throw new InvalidArgumentException('Invoice ' . $d['no_invoice'] . ': ' . $blok);
                }
            }
            if (!$this->coa_ada_di_buku($h['coa_biaya'], $h['id_company'])) {
                throw new InvalidArgumentException('COA biaya tidak ada di buku company pengajuan.');
            }
            $company = $this->one('SELECT nm_company FROM ' . DBCNL . '.kons_tr_company WHERE id = ?', [$h['id_company']]);
            if (!$company) {
                throw new RuntimeException('Company tidak ditemukan.');
            }
            $lines = Penghapusan_piutang_rules::jurnal_lines($h, $details);
            $periode = int_to_roman((int) date('n', strtotime($h['tgl_pengajuan']))) . '-' . date('y', strtotime($h['tgl_pengajuan']));
            $max = $this->one("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(no_jurnal,'-',1) AS UNSIGNED)),0) AS n FROM tr_jurnal WHERE no_jurnal LIKE ?", ['%-AJV-' . $periode]);
            $noJurnal = sprintf('%05d', $max['n'] + 1) . '-AJV-' . $periode;
            $now = date('Y-m-d H:i:s');
            foreach ($lines as $line) {
                $this->must($this->db->insert('tr_jurnal', $line + ['no_jurnal' => $noJurnal, 'tgl_jurnal' => $h['tgl_pengajuan'], 'id_company' => $h['id_company'],
                    'nm_company' => $company['nm_company'], 'sts' => '0', 'no_transaksi' => $h['no_doc'], 'jenis_transaksi' => Penghapusan_piutang_rules::JENIS,
                    'created_by' => $userId, 'created_date' => $now]));
            }
            foreach ($details as $d) {
                $this->must($this->db->query('UPDATE tr_invoicing SET saldo_piutang = 0 WHERE id = ? AND saldo_piutang = ?', [$d['id_invoice'], $d['saldo_before']]));
                if ($this->db->affected_rows() !== 1) {
                    throw new RuntimeException('Saldo invoice ' . $d['no_invoice'] . ' gagal diperbarui.');
                }
            }
            $this->must($this->db->update('tr_penghapusan_piutang', ['status' => 'APPROVED', 'approved_by' => $user, 'approved_at' => $now, 'no_jurnal' => $noJurnal], ['id' => $h['id']]));
            $this->log($h['id'], 'Disetujui', $user, 'Jurnal ' . $noJurnal);
            return ['no_doc' => $h['no_doc'], 'no_jurnal' => $noJurnal];
        });
    }
}
