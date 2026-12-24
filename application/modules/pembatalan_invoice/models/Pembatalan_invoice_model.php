<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Pembatalan_invoice_rules.php';
require_once dirname(__DIR__, 2) . '/penghapusan_piutang/libraries/Penghapusan_piutang_rules.php';
require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_consulting_service.php';

/** Semua method tulis dipanggil di dalam Invoice_consulting_service::serialized() (lock bersama Penerimaan Piutang). */
class Pembatalan_invoice_model extends CI_Model
{
    const R = 'Pembatalan_invoice_rules';

    public function __construct()
    {
        parent::__construct();
        $this->config->load('pembatalan_invoice', true, true);
    }

    public function coa_retur()
    {
        return [(string) $this->config->item('coa_retur_penjualan', 'pembatalan_invoice'),
            (string) ($this->config->item('nm_coa_retur_penjualan', 'pembatalan_invoice') ?: 'Retur Penjualan')];
    }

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

    private function in($values)
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    private function placeholder_customers()
    {
        $db = $this->load->database('consultant', true);
        return array_map('strval', array_column($db->select('id_customer')->like('nm_customer', 'Lihat Lampiran', 'after')->get('customer')->result_array(), 'id_customer'));
    }

    /** Invoice beserta jumlah penerimaan dan debit piutang di jurnal invoicing. */
    private function invoice_sql()
    {
        return "SELECT i.id, i.no_invoice, i.tanggal_invoice, i.id_customer, i.nm_customer, i.non_kons, i.tax_treatment, i.total_nominal_jurnal, i.ppn_jurnal,
                i.total_akhir_jurnal, i.saldo_piutang, i.sts_close, i.sts_batal, i.id_detail_plan_tagih, i.id_penawaran, i.id_spk_penawaran,
                (SELECT COUNT(*) FROM tr_penerimaan_piutang_detail p WHERE p.id_inv = i.id) AS penerimaan,
                (SELECT SUM(j.debit) FROM tr_jurnal j WHERE j.no_transaksi = i.id AND j.jenis_transaksi = 'Invoicing' AND j.coa = '1102-01-01') AS jurnal_debit,
                (SELECT MAX(j.id_company) FROM tr_jurnal j WHERE j.no_transaksi = i.id AND j.jenis_transaksi = 'Invoicing') AS id_company,
                (SELECT MAX(j.nm_company) FROM tr_jurnal j WHERE j.no_transaksi = i.id AND j.jenis_transaksi = 'Invoicing') AS nm_company
            FROM tr_invoicing i";
    }

    public function invoice($id)
    {
        return $this->one($this->invoice_sql() . ' WHERE i.id = ?', [(string) $id]);
    }

    /** id_invoice => keterangan kunci (pengajuan pembatalan terbuka atau penghapusan piutang). */
    private function locks($exceptHeader = 0)
    {
        $map = [];
        foreach (Penghapusan_piutang_rules::invoice_terikat($this->db, Penghapusan_piutang_rules::TERBUKA) as $id => $no) {
            $map[$id] = 'Sedang diajukan penghapusan piutang (' . $no . ').';
        }
        foreach ($this->rows('SELECT id_invoice, no_doc, status FROM tr_pembatalan_invoice WHERE status IN (' . $this->in(Pembatalan_invoice_rules::TERBUKA) . ') AND id <> ?',
            array_merge(Pembatalan_invoice_rules::TERBUKA, [(int) $exceptHeader])) as $r) {
            $map[$r['id_invoice']] = $r['status'] === 'PENDING' ? 'Sedang diajukan di ' . $r['no_doc'] . ' (Menunggu Approval).'
                : 'Pernah ditolak di ' . $r['no_doc'] . '. Gunakan Ajukan Ulang dari daftar pengajuan.';
        }
        return $map;
    }

    /** Invoice yang masih punya piutang, belum batal; 'bisa' = belum ada penerimaan sama sekali. */
    private function open_invoices()
    {
        $ph = $this->placeholder_customers();
        $lock = $this->locks();
        $rows = $this->rows($this->invoice_sql() . " WHERE i.saldo_piutang > 0 AND i.sts_batal = 0 AND COALESCE(i.tax_treatment,'') <> 'DEP' AND i.id NOT LIKE 'KD-%'
            AND COALESCE(i.sts_close,'0') <> '1' ORDER BY i.tanggal_invoice DESC, i.no_invoice DESC");
        foreach ($rows as &$r) {
            $r['key'] = Penghapusan_piutang_rules::customer_key($r['id_customer'], $r['nm_customer'], $ph);
            $r['blok'] = Pembatalan_invoice_rules::block_reason($r);
            $r['kunci'] = $lock[$r['id']] ?? null;
        }
        return $rows;
    }

    public function customers()
    {
        $out = [];
        foreach ($this->open_invoices() as $r) {
            if ($r['blok'] !== null) {
                continue;
            }
            if (!isset($out[$r['key']])) {
                $out[$r['key']] = ['key' => $r['key'], 'name' => trim((string) $r['nm_customer']), 'bisa' => 0, 'kunci' => 0];
            }
            $out[$r['key']][$r['kunci'] === null ? 'bisa' : 'kunci']++;
        }
        usort($out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        return $out;
    }

    /** ['rows' => invoice customer yang belum ada penerimaan, 'dibayar' => jumlah yang tidak tampil]. */
    public function invoices_for($customerKey)
    {
        $rows = [];
        $dibayar = 0;
        foreach ($this->open_invoices() as $r) {
            if ($r['key'] !== $customerKey) {
                continue;
            }
            if ($r['blok'] !== null) {
                $dibayar++;
                continue;
            }
            $rows[] = $r;
        }
        return ['rows' => $rows, 'dibayar' => $dibayar];
    }

    /** Asal tagihan: baris plan tagih (Konsultasi) atau penawaran non konsultasi. */
    public function sumber(array $inv)
    {
        if ((string) $inv['non_kons'] === '1') {
            $q = $this->one('SELECT id_penawaran, sts_close, keterangan_penawaran FROM ' . DBCNL . '.kons_tr_penawaran_non_konsultasi WHERE id_penawaran = ?', [(string) $inv['id_penawaran']]);
            return ['jenis' => 'N', 'no' => (string) $inv['id_penawaran'], 'ket' => (string) ($q['keterangan_penawaran'] ?? ''), 'close' => (string) ($q['sts_close'] ?? '0') === '1'];
        }
        $p = (int) $inv['id_detail_plan_tagih']
            ? $this->one('SELECT id, id_spk_penawaran, term_payment, tgl_aktual_plan_tagih FROM kons_tr_plan_tagih_detail WHERE id = ?', [$inv['id_detail_plan_tagih']])
            : null;
        return ['jenis' => 'K', 'plan_id' => $p['id'] ?? null, 'spk' => (string) ($p['id_spk_penawaran'] ?? $inv['id_spk_penawaran']),
            'termin' => (string) ($p['term_payment'] ?? ''), 'tgl' => $p['tgl_aktual_plan_tagih'] ?? null];
    }

    public function jurnal_asal($idInvoice)
    {
        return $this->rows("SELECT tgl_jurnal, coa, nm_coa, debit, kredit, keterangan, id_company, nm_company FROM tr_jurnal WHERE no_transaksi = ? AND jenis_transaksi = 'Invoicing' ORDER BY id", [(string) $idInvoice]);
    }

    public function jurnal_retur($idInvoice, $noInvoice, $customer)
    {
        list($coa, $nm) = $this->coa_retur();
        return Pembatalan_invoice_rules::jurnal_retur($this->jurnal_asal($idInvoice), $coa, $nm, $noInvoice, $customer);
    }

    public function get($id)
    {
        return $this->one('SELECT * FROM tr_pembatalan_invoice WHERE id = ?', [(int) $id]);
    }

    public function files($id)
    {
        return $this->rows('SELECT * FROM tr_pembatalan_invoice_file WHERE id_header = ? ORDER BY id', [(int) $id]);
    }

    public function file($id)
    {
        return $this->one('SELECT * FROM tr_pembatalan_invoice_file WHERE id = ?', [(int) $id]);
    }

    public function logs($id)
    {
        return $this->rows('SELECT * FROM tr_pembatalan_invoice_log WHERE id_header = ? ORDER BY id', [(int) $id]);
    }

    /** Baris daftar sesuai filter (termasuk status). */
    public function listing(array $f)
    {
        $sql = 'SELECT * FROM tr_pembatalan_invoice h WHERE 1=1';
        $bind = [];
        foreach (['bulan' => 'MONTH(h.tgl_pengajuan) = ?', 'company' => 'h.id_company = ?', 'jenis' => 'h.non_kons = ?', 'status' => 'h.status = ?'] as $k => $cond) {
            $v = (string) ($f[$k] ?? '');
            if ($v !== '') {
                $sql .= ' AND ' . $cond;
                $bind[] = $k === 'jenis' ? ($v === 'N' ? '1' : '0') : $v;
            }
        }
        if (($f['cari'] ?? '') !== '') {
            $like = '%' . $this->db->escape_like_str($f['cari']) . '%';
            $sql .= ' AND (h.no_doc LIKE ? OR h.no_invoice LIKE ? OR h.nm_customer LIKE ?)';
            array_push($bind, $like, $like, $like);
        }
        return $this->rows($sql . ' ORDER BY h.tgl_pengajuan DESC, h.id DESC', $bind);
    }

    public function summary(array $f)
    {
        $f['status'] = '';
        $out = array_fill_keys(array_keys(Pembatalan_invoice_rules::STATUS), ['n' => 0, 'total' => 0]);
        foreach ($this->listing($f) as $r) {
            $out[$r['status']]['n']++;
            $out[$r['status']]['total'] += (float) $r['nilai_piutang'];
        }
        return $out;
    }

    public function companies()
    {
        return array_column($this->rows('SELECT DISTINCT id_company, nm_company FROM tr_pembatalan_invoice ORDER BY nm_company'), 'nm_company', 'id_company');
    }

    private function log($header, $aksi, $user, $catatan = null)
    {
        $this->must($this->db->insert('tr_pembatalan_invoice_log', ['id_header' => $header, 'aksi' => $aksi, 'catatan' => $catatan, 'created_by' => $user, 'created_at' => date('Y-m-d H:i:s')]));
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

    /**
     * Pengajuan baru, atau ajukan ulang pengajuan Ditolak ($input['id']).
     * $files = ['BUKTI_KOMUNIKASI' => [[path, nama], ...], 'FAKTUR_PEMBATALAN' => [...]] yang sudah diunggah.
     */
    public function save(array $input, array $files, $user)
    {
        $id = (int) ($input['id'] ?? 0);
        $token = (string) ($input['token'] ?? '');
        $alasan = trim((string) ($input['alasan'] ?? ''));
        $bulan = (string) ($input['bulan'] ?? '');
        $tglJurnal = (string) ($input['tgl_jurnal'] ?? '');
        $hapus = array_map('intval', (array) ($input['hapus_file'] ?? []));
        if (!preg_match('/^[A-Za-z0-9]{16,64}$/D', $token)) {
            throw new InvalidArgumentException('Token formulir tidak valid. Muat ulang halaman.');
        }
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }
        $d = DateTime::createFromFormat('!Y-m-d', $tglJurnal);
        if (!$d || $d->format('Y-m-d') !== $tglJurnal) {
            throw new InvalidArgumentException('Tanggal dijurnal tidak valid.');
        }
        $hash = hash('sha256', json_encode([$id, $input['invoice'] ?? '', $alasan, $bulan, $tglJurnal, $hapus,
            array_map(function ($f) { return array_column($f, 1); }, $files)]));

        return $this->atomic(function () use ($id, $token, $hash, $input, $alasan, $bulan, $tglJurnal, $hapus, $files, $user) {
            $done = $this->one('SELECT id, no_doc, payload_hash FROM tr_pembatalan_invoice WHERE request_token = ?', [$token]);
            if ($done) {
                if ($done['payload_hash'] !== $hash) {
                    throw new InvalidArgumentException('Formulir ini sudah pernah disimpan dengan isi lain. Muat ulang halaman.');
                }
                return ['id' => (int) $done['id'], 'no_doc' => $done['no_doc'], 'duplikat' => true];
            }
            $h = null;
            if ($id) {
                // Ajukan ulang: nomor, customer, dan invoice tetap dari database.
                $h = $this->one('SELECT * FROM tr_pembatalan_invoice WHERE id = ? FOR UPDATE', [$id]);
                if (!$h || $h['status'] !== 'REJECTED') {
                    throw new InvalidArgumentException('Hanya pengajuan berstatus Ditolak yang bisa diajukan ulang.');
                }
            }
            $idInvoice = $h ? $h['id_invoice'] : (string) ($input['invoice'] ?? '');
            $this->rows('SELECT id FROM tr_invoicing WHERE id = ? FOR UPDATE', [$idInvoice]);
            $inv = $this->invoice($idInvoice);
            if (!$inv) {
                throw new InvalidArgumentException('Pilih invoice.');
            }
            $blok = Pembatalan_invoice_rules::block_reason($inv);
            $kunci = $this->locks($id);
            if ($blok !== null || isset($kunci[$idInvoice])) {
                throw new InvalidArgumentException('Invoice ' . $inv['no_invoice'] . ': ' . ($blok ?: $kunci[$idInvoice]));
            }
            $sumber = $this->sumber($inv);
            if ($sumber['jenis'] === 'K' && $sumber['plan_id']) {
                if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $bulan)) {
                    throw new InvalidArgumentException('Pindah ke bulan wajib dipilih.');
                }
            } else {
                $bulan = '';
            }
            // Memastikan jurnal retur bisa dibentuk sebelum pengajuan diterima.
            $this->jurnal_retur($idInvoice, $inv['no_invoice'], $inv['nm_customer']);

            foreach (array_keys(Pembatalan_invoice_rules::FILE_JENIS) as $jenis) {
                $lama = $h ? $this->rows('SELECT id FROM tr_pembatalan_invoice_file WHERE id_header = ? AND jenis = ?', [$id, $jenis]) : [];
                $sisa = count(array_diff(array_column($lama, 'id'), $hapus));
                if ($sisa + count($files[$jenis] ?? []) < 1) {
                    throw new InvalidArgumentException('Lampiran "' . Pembatalan_invoice_rules::FILE_JENIS[$jenis] . '" wajib diisi.');
                }
            }

            $now = date('Y-m-d H:i:s');
            $set = ['alasan' => $alasan, 'pindah_bulan' => $bulan === '' ? null : $bulan, 'tgl_jurnal_retur' => $tglJurnal, 'status' => 'PENDING', 'reject_note' => null,
                'id_company' => (string) $inv['id_company'], 'nm_company' => (string) $inv['nm_company'], 'nilai_dpp' => (float) $inv['total_nominal_jurnal'],
                'nilai_ppn' => (float) $inv['ppn_jurnal'], 'nilai_piutang' => $inv['saldo_piutang'], 'request_token' => $token, 'payload_hash' => $hash];
            if ($h) {
                $this->must($this->db->update('tr_pembatalan_invoice', $set + ['updated_by' => $user, 'updated_at' => $now], ['id' => $id]));
                $header = $id;
                $noDoc = $h['no_doc'];
                $aksi = 'Diajukan ulang';
            } else {
                $tgl = date('Y-m-d');
                $max = $this->one("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(no_doc,'-',-1) AS UNSIGNED)),0) AS n FROM tr_pembatalan_invoice WHERE no_doc LIKE ?", ['PB-' . date('ym', strtotime($tgl)) . '-%']);
                $noDoc = Pembatalan_invoice_rules::nomor($tgl, $max['n'] + 1);
                $this->must($this->db->insert('tr_pembatalan_invoice', $set + ['no_doc' => $noDoc, 'tgl_pengajuan' => $tgl, 'non_kons' => (string) $inv['non_kons'] === '1' ? '1' : '0',
                    'id_invoice' => $idInvoice, 'no_invoice' => (string) $inv['no_invoice'], 'id_customer' => (string) $inv['id_customer'], 'nm_customer' => (string) $inv['nm_customer'],
                    'tax_treatment' => (string) $inv['tax_treatment'], 'created_by' => $user, 'created_at' => $now]));
                $header = (int) $this->db->insert_id();
                $aksi = 'Diajukan';
            }
            foreach ($hapus as $fileId) {
                $this->must($this->db->delete('tr_pembatalan_invoice_file', ['id' => $fileId, 'id_header' => $header]));
            }
            foreach ($files as $jenis => $list) {
                foreach ($list as $f) {
                    $this->must($this->db->insert('tr_pembatalan_invoice_file', ['id_header' => $header, 'jenis' => $jenis, 'path' => $f[0], 'nama' => $f[1], 'created_by' => $user, 'created_at' => $now]));
                }
            }
            $this->log($header, $aksi, $user);
            return ['id' => $header, 'no_doc' => $noDoc, 'duplikat' => false];
        });
    }

    private function pending_for_review($id, $user)
    {
        $h = $this->one('SELECT * FROM tr_pembatalan_invoice WHERE id = ? FOR UPDATE', [(int) $id]);
        if (!$h || $h['status'] !== 'PENDING') {
            throw new InvalidArgumentException('Pengajuan tidak sedang menunggu approval.');
        }
        if (!Pembatalan_invoice_rules::boleh_review($h, $user)) {
            throw new InvalidArgumentException('Pembuat pengajuan tidak boleh me-review pengajuannya sendiri.');
        }
        return $h;
    }

    public function tolak($id, $alasan, $user)
    {
        $alasan = trim((string) $alasan);
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan penolakan wajib diisi.');
        }
        return $this->atomic(function () use ($id, $alasan, $user) {
            $h = $this->pending_for_review($id, $user);
            $this->must($this->db->update('tr_pembatalan_invoice', ['status' => 'REJECTED', 'reject_note' => $alasan], ['id' => $h['id']]));
            $this->log($h['id'], 'Ditolak', $user, $alasan);
            return $h['no_doc'];
        });
    }

    /** Jurnal retur Pending, invoice dibatalkan, tagihan kembali Uninvoiced; semuanya satu transaksi. */
    public function approve($id, $user, $userId)
    {
        return $this->atomic(function () use ($id, $user, $userId) {
            $h = $this->pending_for_review($id, $user);
            $this->rows('SELECT id FROM tr_invoicing WHERE id = ? FOR UPDATE', [$h['id_invoice']]);
            $inv = $this->invoice($h['id_invoice']);
            $blok = $inv ? Pembatalan_invoice_rules::block_reason($inv) : 'Invoice tidak ditemukan.';
            $terhapus = Penghapusan_piutang_rules::invoice_terikat($this->db, Penghapusan_piutang_rules::TERBUKA);
            if ($blok === null && isset($terhapus[$h['id_invoice']])) {
                $blok = 'Sedang diajukan penghapusan piutang.';
            }
            if ($blok === null && Pembatalan_invoice_rules::cents($inv['saldo_piutang']) !== Pembatalan_invoice_rules::cents($h['nilai_piutang'])) {
                $blok = 'Nilai invoice sudah berubah sejak diajukan.';
            }
            if ($blok !== null) {
                throw new InvalidArgumentException('Approve ditolak. Invoice ' . $h['no_invoice'] . ': ' . $blok . ' Tolak pengajuan ini.');
            }
            list($coa) = $this->coa_retur();
            if ($coa === '') {
                throw new InvalidArgumentException('COA Retur Penjualan belum diatur (config pembatalan_invoice). Approve belum bisa dilakukan.');
            }
            $book = $this->load->database(Invoice_consulting_service::accounting_group($h['id_company']), true);
            if (!$book->query('SELECT 1 FROM coa_master WHERE no_perkiraan = ? LIMIT 1', [$coa])->row_array()) {
                throw new InvalidArgumentException('COA ' . $coa . ' tidak ada di buku ' . $h['nm_company'] . '.');
            }

            $lines = $this->jurnal_retur($h['id_invoice'], $h['no_invoice'], $h['nm_customer']);
            $periode = int_to_roman((int) date('n', strtotime($h['tgl_jurnal_retur']))) . '-' . date('y', strtotime($h['tgl_jurnal_retur']));
            $max = $this->one("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(no_jurnal,'-',1) AS UNSIGNED)),0) AS n FROM tr_jurnal WHERE no_jurnal LIKE ?", ['%-AJV-' . $periode]);
            $noJurnal = sprintf('%05d', $max['n'] + 1) . '-AJV-' . $periode;
            $now = date('Y-m-d H:i:s');
            foreach ($lines as $line) {
                $this->must($this->db->insert('tr_jurnal', $line + ['no_jurnal' => $noJurnal, 'tgl_jurnal' => $h['tgl_jurnal_retur'], 'id_company' => $h['id_company'],
                    'nm_company' => $h['nm_company'], 'sts' => '0', 'no_transaksi' => $h['no_doc'], 'jenis_transaksi' => Pembatalan_invoice_rules::JENIS,
                    'created_by' => $userId, 'created_date' => $now]));
            }

            // consulting_top_key unik: dilepas supaya TOP bisa dibuatkan invoice baru.
            $this->must($this->db->query("UPDATE tr_invoicing SET saldo_piutang = 0, saldo_piutang_tanpa_ppn = 0, saldo_piutang_tanpa_pph = 0, sts_close = '1',
                sts_batal = 1, id_pembatalan = ?, consulting_top_key = NULL WHERE id = ? AND saldo_piutang = ? AND sts_batal = 0", [(int) $h['id'], $h['id_invoice'], $inv['saldo_piutang']]));
            if ($this->db->affected_rows() !== 1) {
                throw new RuntimeException('Invoice gagal diperbarui.');
            }

            $sumber = $this->sumber($inv);
            $set = ['status' => 'APPROVED', 'approved_by' => $user, 'approved_at' => $now, 'no_jurnal' => $noJurnal];
            if ($sumber['jenis'] === 'K') {
                if ($sumber['plan_id']) {
                    $set['tgl_plan_tagih_lama'] = $sumber['tgl'];
                    $this->pindah_plan($sumber['plan_id'], $h, $userId);
                }
            } elseif ($sumber['close']) {
                $this->must($this->db->query('UPDATE ' . DBCNL . ".kons_tr_penawaran_non_konsultasi SET sts_close = '0' WHERE id_penawaran = ?", [$sumber['no']]));
                $set['penawaran_dibuka'] = 1;
            }
            $this->must($this->db->update('tr_pembatalan_invoice', $set, ['id' => $h['id']]));
            $this->log($h['id'], 'Disetujui', $user, 'Jurnal ' . $noJurnal . '. Nomor invoice ' . $h['no_invoice'] . ' hangus.');
            return ['no_doc' => $h['no_doc'], 'no_invoice' => $h['no_invoice'], 'no_jurnal' => $noJurnal];
        });
    }

    /** Actual Plan Tagih pindah ke tanggal 1 bulan yang dipilih, TOP kembali Uninvoiced, riwayat dicatat. */
    private function pindah_plan($planId, array $h, $userId)
    {
        if (!$h['pindah_bulan']) {
            throw new InvalidArgumentException('Bulan penagihan ulang belum dipilih. Tolak pengajuan ini.');
        }
        $tanggal = $h['pindah_bulan'] . '-01';
        $this->must($this->db->update('kons_tr_plan_tagih_detail', ['sts_invoice' => '0', 'tgl_invoice' => null, 'tgl_aktual_plan_tagih' => $tanggal], ['id' => $planId]));
        $this->must($this->db->update('kons_tr_actual_plan_tagih', ['sts_invoice' => 0], ['id_detail_plan_tagih' => $planId]));
        $last = $this->one("SELECT * FROM kons_tr_actual_plan_tagih WHERE id_detail_plan_tagih = ? AND tagih_mundur = '1' ORDER BY id DESC LIMIT 1", [$planId]);
        if (!$last) {
            return; // TOP tanpa baris actual: cukup plan tagih yang dipindah.
        }
        // Format id sama dengan Actual_plan_tagih_model::generate_id().
        $max = $this->one('SELECT MAX(id) AS id FROM kons_tr_actual_plan_tagih WHERE id LIKE ?', ['%/' . date('y') . '%']);
        $this->must($this->db->insert('kons_tr_actual_plan_tagih', ['id' => sprintf('%05d', (int) substr((string) $max['id'], 0, 5) + 1) . '/ACT-TGH/' . int_to_roman(date('m')) . '/' . date('y'),
            'tanggal_actual_plan_tagih' => $tanggal, 'tagih_mundur' => '1', 'alasan_mundur' => 'Pembatalan invoice ' . $h['no_invoice'] . ' (' . $h['no_doc'] . ')',
            'file_surat_mundur' => '', 'file_laporan_progress' => '', 'sts_invoice' => 0, 'created_by' => $userId, 'created_date' => date('Y-m-d H:i:s')]
            + array_intersect_key($last, array_flip(['id_detail_plan_tagih', 'id_top', 'id_spk_penawaran', 'id_penawaran', 'term_payment', 'persen_payment', 'nominal_payment', 'desc_payment', 'tgl_plan_tagih', 'urutan']))));
    }
}
