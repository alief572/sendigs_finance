<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Asset_journal
{
    // Existing pairs. The local category IDs do not match the legacy COA labels.
    const ACCOUNTS = [
        1 => ['Kendaraan', '6831-02-01', '1309-05-01'],
        2 => ['Harta lainnya', '6831-06-01', '1309-08-01'],
        3 => ['Bangunan', '6831-01-01', '1309-07-01']
    ];

    private $db;
    private $branch;
    private $period;

    public function __construct(mysqli $db, $branch, $period)
    {
        if (!preg_match('/^(localhost|127\.0\.0\.1|::1) /i', $db->host_info)) {
            throw new RuntimeException('Jurnal aset hanya tersedia pada database lokal.');
        }
        if (!preg_match('/^[A-Za-z0-9]{3}$/D', $branch) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period)) {
            throw new InvalidArgumentException('Cabang atau bulan jurnal tidak valid.');
        }
        $this->db = $db;
        $this->branch = $branch;
        $this->period = $period;
    }

    private function query($sql, $params)
    {
        $stmt = $this->db->prepare($sql);
        if (!$stmt || !$stmt->bind_param(str_repeat('s', count($params)), ...$params) || !$stmt->execute() || $this->db->warning_count) {
            throw new RuntimeException('Gagal memproses jurnal.');
        }
        $result = $stmt->get_result();
        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function preview($lock = false)
    {
        $rows = $this->query("SELECT g.category, g.nm_category, g.nilai_susut, g.flag
            FROM asset_generate g JOIN asset a ON a.kd_asset=g.kd_asset AND a.kdcab=g.kdcab
            WHERE a.deleted='N' AND g.kdcab=? AND g.tahun=? AND g.bulan=?
            ORDER BY g.category,g.kd_asset" . ($lock ? ' FOR UPDATE' : ''),
            [$this->branch, substr($this->period,0,4), substr($this->period,5)]);
        $totals = [];
        foreach ($rows as $row) {
            if ($row['flag'] !== 'N') continue;
            $category = (int)$row['category'];
            if (!isset($totals[$category])) {
                $totals[$category] = ['name'=>$row['nm_category'], 'amount'=>0];
            }
            $totals[$category]['amount'] += (int)$row['nilai_susut'];
        }
        return array_filter($totals, function ($total) { return $total['amount'] > 0; });
    }

    public function post($user, array $accounts, array $preview)
    {
        $engines = $this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('asset','asset_generate','jurnal','javh','asset_jurnal_log') AND ENGINE='InnoDB'");
        if (!$engines || (int)$engines->fetch_row()[0] !== 5 || !$this->db->begin_transaction()) {
            throw new RuntimeException('Tabel jurnal tidak mendukung transaksi.');
        }
        try {
            $totals = $this->preview(true);
            if (!$totals || $totals !== $preview) {
                throw new InvalidArgumentException('Jadwal berubah atau sudah dijurnal. Buka ulang pratinjau.');
            }
            list($year, $month) = explode('-', $this->period);
            $date = $this->period . '-01';
            foreach ($totals as $category => $total) {
                $pair = $accounts[$category] ?? 0;
                if (!isset(self::ACCOUNTS[$pair])) throw new InvalidArgumentException('Pilih akun setiap kategori.');
                list($label, $debit, $credit) = self::ACCOUNTS[$pair];
                $amount = $total['amount'];
                // Later acquisitions can add pending units to a previously posted month.
                $prefix = 'AS-' . $this->branch . '-' . $year . $month . '-';
                $last = $this->query("SELECT MAX(nomor) AS last_number FROM javh WHERE nomor LIKE ?", [$prefix.'%']);
                $seq = (int)substr((string)$last[0]['last_number'], -6) + 1;
                $number = $prefix . sprintf('%06d', $seq);
                $this->query("INSERT INTO javh (nomor,tgl,jml,kdcab,jenis,keterangan,bulan,tahun,user_id,memo,tgl_jvkoreksi)
                    VALUES (?,?,?,?,'V','PENYUSUTAN ASSET',?,?,?,'',?)",
                    [$number,$date,$amount,$this->branch,$month,$year,$user,$date]);
                $this->query("INSERT INTO jurnal (nomor,tanggal,tipe,no_perkiraan,keterangan,no_reff,debet,kredit,jenis_trans)
                    VALUES (?,?,'JV',?,?,?, ?,0,'asset jurnal'), (?,?,'JV',?,?,?,0,?,'asset jurnal')",
                    [$number,$date,$debit,'Biaya penyusutan '.$label,$number,$amount,
                     $number,$date,$credit,'Akumulasi penyusutan '.$label,$number,$amount]);
                $this->query("UPDATE asset_generate g JOIN asset a ON a.kd_asset=g.kd_asset AND a.kdcab=g.kdcab
                    SET g.flag='Y' WHERE a.deleted='N' AND g.kdcab=? AND g.tahun=? AND g.bulan=? AND g.category=? AND g.flag='N'",
                    [$this->branch,$year,$month,$category]);
            }
            $this->query("INSERT INTO asset_jurnal_log (tanggal,ket,jurnal_by,bulan,tahun,kdcab) VALUES (NOW(),'SUCCESS',?,?,?,?)",
                [$user,$month,$year,$this->branch]);
            if (!$this->db->commit()) throw new RuntimeException('Gagal menyimpan jurnal.');
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
