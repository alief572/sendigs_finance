<?php

require_once dirname(__DIR__, 2).'/pembayaran_material/libraries/Rp_transfer_payment.php';
require_once dirname(__DIR__, 2).'/pembayaran_material/libraries/Bbk_voucher.php';
require_once dirname(__DIR__, 2).'/request_payment/libraries/Rp_sort.php';

final class Rp_transfer_record
{
    private const COMPANIES = ['7' => 'STM', '3' => 'Sustain', '4' => 'Vuca'];
    public const CATEGORIES = ['Kasbon', 'Direct Payment', 'Cash', 'Periodik', 'Transport', 'Expense', 'Petty Cash'];
    private const NOTE = 'Catatan: semua angka positif seperti di sistem. DIBAYARKAN = DPP + PPN - PPh per dokumen. ADMIN dihitung 1x per transfer, penanggungnya di kolom ADMIN DITANGGUNG. JUMLAH DIBAYARKAN BANK = uang keluar bank per transfer (= Payment Bank di Form Payment = kredit Bank di jurnal): total DIBAYARKAN dokumen dalam transfer itu, ditambah ADMIN bila ditanggung perusahaan (ditanggung penerima: transfer dikurangi admin, biaya bank tetap keluar, totalnya sama dengan DIBAYARKAN).';

    public static function filters(array $input)
    {
        $filter = [
            'from' => $input['from'] ?? date('Y-m-01'), 'to' => $input['to'] ?? date('Y-m-d'),
            'status' => $input['status'] ?? 'unpaid', 'category' => $input['category'] ?? '',
        ];
        foreach (['from', 'to'] as $key) {
            $value = $filter[$key];
            $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $value !== $date->format('Y-m-d')) {
                throw new DomainException('Periode tanggal diputuskan wajib diisi.');
            }
        }
        if ($filter['from'] > $filter['to'] || !in_array($filter['status'], ['', 'paid', 'unpaid'], true) ||
            !in_array($filter['category'], array_merge([''], self::CATEGORIES), true)) {
            throw new DomainException('Filter pengajuan tidak valid.');
        }
        return $filter;
    }

    public static function groups($db, $batch = null, array $filter = [])
    {
        if (!Rp_transfer::installed($db)) {
            return [];
        }
        $sql = "SELECT t.*, h.company_id, h.company_nama, h.no_pengajuan, h.decided_at,
            d.id AS detail_id, d.no_dokumen, d.kategori, d.request_by, d.keperluan, d.keterangan_finance, d.dpp,
            d.flag_pph23, d.flag_pph21, d.nilai_ppn, d.nilai_pph, d.dibayarkan,
            EXISTS(SELECT 1 FROM tr_rp_transfer_file f WHERE f.id_detail=d.id) AS has_files,
            paid.bank_charge, pa.tgl_bayar, pa.payment_bank, pa.keterangan_pembayaran, pa.coa_bank, pa.nm_coa_bank
            FROM tr_rp_transfer t JOIN tr_rp_pengajuan_h h ON h.id=t.id_pengajuan
            JOIN tr_rp_pengajuan_d d ON d.id_transfer=t.id AND d.decision='approved'
            LEFT JOIN tr_payment_paid paid ON BINARY paid.id=BINARY t.id_payment
            LEFT JOIN payment_approve pa ON BINARY pa.id=BINARY d.payment_approval_id
            WHERE h.status='done' AND h.deleted=0 AND t.status IN ('approved','paid')";
        $values = [];
        if ($batch !== null) {
            $sql .= ' AND h.id=?';
            $values[] = (int) $batch;
        }
        if (isset($filter['from'], $filter['to'])) {
            $sql .= ' AND h.decided_at>=? AND h.decided_at<DATE_ADD(?, INTERVAL 1 DAY)';
            array_push($values, $filter['from'], $filter['to']);
        }
        if (($filter['status'] ?? '') !== '') {
            $sql .= ' AND t.status=?';
            $values[] = $filter['status'] === 'paid' ? 'paid' : 'approved';
        }
        $sql .= " ORDER BY FIELD(h.company_id, '7','3','4'), h.no_pengajuan, t.urutan, d.id";
        $rows = Rp_transfer::write($db->query($sql, $values))->result_array();
        $groups = [];
        foreach ($rows as $row) {
            $key = $row['id'];
            if (!isset($groups[$key])) {
                $groups[$key] = $row + ['docs' => []];
            }
            $groups[$key]['docs'][] = $row;
        }
        $category = $filter['category'] ?? '';
        if ($category !== '') {
            $groups = array_filter($groups, static function ($group) use ($category) {
                foreach ($group['docs'] as $doc) {
                    if (self::matches($doc['kategori'], $category)) {
                        return true;
                    }
                }
                return false;
            });
        }
        foreach ($groups as &$group) {
            $group['docs'] = Rp_sort::sort($group['docs']);
        }
        unset($group);
        return $groups;
    }

    /** Isi export gabungan: transfer + dokumen tanpa transfer, urut STM, Sustain, Vuca, lalu tanpa company. */
    public static function exportGroups($db, array $filter)
    {
        $groups = array_merge(array_values(self::groups($db, null, $filter)), self::documentGroups($db, $filter));
        $order = array_flip(array_keys(self::COMPANIES));
        $key = static function ($group) use ($order) {
            // Dalam satu PGJ: transfer menurut urutan, lalu dokumen tanpa transfer menurut jenis dan nomor.
            return [$order[(string) $group['company_id']] ?? count($order), (string) $group['no_pengajuan'], $group['urutan'] ?? PHP_INT_MAX,
                empty($group['legacy']) ? (int) $group['id'] : Rp_sort::key($group['kategori'], $group['no_dokumen'])];
        };
        usort($groups, static function ($a, $b) use ($key) {
            return $key($a) <=> $key($b);
        });
        return $groups;
    }

    /**
     * Dokumen disetujui yang tidak masuk transfer (alur lama, Hutang Petty Cash): 1 dokumen = 1 baris.
     * Status bayar mengikuti payment_approve (status 2 = sudah dibayar).
     */
    public static function documentGroups($db, array $filter)
    {
        $rows = Rp_transfer::write($db->query(
            "SELECT d.id, d.id_pengajuan, h.company_id, h.company_nama, h.no_pengajuan, h.decided_at,
                d.no_dokumen, d.kategori, d.request_by, d.keperluan, d.keterangan_finance, d.dpp,
                d.flag_pph23, d.flag_pph21, d.nilai_ppn, d.nilai_pph, d.dibayarkan, d.admin, d.payment_approval_id
             FROM tr_rp_pengajuan_h h JOIN tr_rp_pengajuan_d d ON d.id_pengajuan=h.id
             WHERE h.status='done' AND h.deleted=0 AND d.decision='approved' AND d.id_transfer IS NULL
               AND h.decided_at>=? AND h.decided_at<DATE_ADD(?, INTERVAL 1 DAY)
             ORDER BY h.no_pengajuan, d.id", [$filter['from'], $filter['to']]
        ))->result_array();
        $category = $filter['category'] ?? '';
        if ($category !== '') {
            $rows = array_filter($rows, static function ($row) use ($category) {
                return self::matches($row['kategori'], $category);
            });
        }
        if (!$rows) {
            return [];
        }
        // Dokumen alur lama tidak menyimpan payment_approval_id, jadi dicocokkan lewat no dokumen.
        $payments = [];
        foreach (Rp_transfer::write($db->query(
            'SELECT id, no_doc, id_payment, tgl_bayar FROM payment_approve
             WHERE status=2 AND (deleted IS NULL OR deleted=0) AND no_doc IN (' . implode(',', array_fill(0, count($rows), '?')) . ')',
            array_values(array_column($rows, 'no_dokumen'))
        ))->result_array() as $payment) {
            $payments[$payment['no_doc']][] = $payment;
        }
        $groups = [];
        foreach ($rows as $row) {
            $paid = null;
            foreach ($payments[$row['no_dokumen']] ?? [] as $payment) {
                if (empty($row['payment_approval_id']) || (string) $payment['id'] === (string) $row['payment_approval_id']) {
                    $paid = $payment;
                }
            }
            $status = $paid ? 'paid' : 'approved';
            if (($filter['status'] ?? '') !== '' && $status !== ($filter['status'] === 'paid' ? 'paid' : 'approved')) {
                continue;
            }
            // Di alur lama dibayarkan sudah dipotong admin; format export memakai nilai sebelum admin (penanggung: penerima).
            $row['dibayarkan'] = number_format((float) $row['dibayarkan'] + (float) $row['admin'], 2, '.', '');
            $groups[] = $row + ['legacy' => true, 'status' => $status, 'bearer' => 'recipient', 'urutan' => null,
                'nama' => '', 'bank' => '', 'no_rek' => '', 'id_payment' => $paid['id_payment'] ?? null,
                'tgl_bayar' => $paid['tgl_bayar'] ?? null, 'docs' => [$row]];
        }
        return $groups;
    }

    /**
     * Dokumen untuk PDF dokumen pengajuan (RP-R-40/41), urutan sama dengan export Excel.
     * Tanpa $filter = seluruh dokumen disetujui pada PGJ itu. Filter kategori berlaku per dokumen, bukan per transfer.
     */
    public static function documentList($db, array $batchIds, $filter = null)
    {
        $batchIds = array_values(array_unique(array_map('intval', $batchIds)));
        if (!$batchIds) {
            return [];
        }
        if ($filter === null) {
            $dates = array_column(Rp_transfer::write($db->query(
                "SELECT decided_at FROM tr_rp_pengajuan_h WHERE status='done' AND deleted=0 AND id IN ("
                . implode(',', array_fill(0, count($batchIds), '?')) . ')', $batchIds
            ))->result_array(), 'decided_at');
            if (!$dates) {
                return [];
            }
            $filter = ['from' => substr(min($dates), 0, 10), 'to' => substr(max($dates), 0, 10)];
        }
        $category = $filter['category'] ?? '';
        $documents = [];
        foreach (self::exportGroups($db, $filter) as $group) {
            if (!in_array((int) $group['id_pengajuan'], $batchIds, true)) {
                continue;
            }
            foreach ($group['docs'] as $doc) {
                if ($category !== '' && !self::matches($doc['kategori'], $category)) {
                    continue;
                }
                $documents[] = [
                    'detail_id' => (int) (empty($group['legacy']) ? $doc['detail_id'] : $doc['id']),
                    'id_pengajuan' => (int) $group['id_pengajuan'], 'no_pengajuan' => (string) $group['no_pengajuan'],
                    'company' => (string) ($group['company_nama'] ?? ''), 'no_dokumen' => (string) $doc['no_dokumen'],
                ];
            }
        }
        return $documents;
    }

    private static function matches($kategori, $category)
    {
        $name = strtolower(str_replace('_', ' ', (string) $kategori));
        return $name === strtolower($category) || ($category === 'Transport' && $name === 'transportasi')
            || ($category === 'Petty Cash' && Rp_transfer::groupType($name) === 'refill');
    }

    /** Daftar PGJ untuk modal Export Excel Beberapa PGJ: baris ikut x dari y, status PGJ, dibayarkan. */
    public static function exportBatches($db, array $filter, array $groups)
    {
        $live = [];
        foreach (self::exportGroups($db, ['from' => $filter['from'], 'to' => $filter['to']]) as $group) {
            $id = $group['id_pengajuan'];
            $live[$id] = $live[$id] ?? ['all' => 0, 'paid' => 0];
            $live[$id]['all']++;
            $live[$id]['paid'] += $group['status'] === 'paid' ? 1 : 0;
        }
        $batches = [];
        foreach ($groups as $group) {
            $id = $group['id_pengajuan'];
            $batches[$id] = $batches[$id] ?? ['id' => (int) $id, 'no' => $group['no_pengajuan'], 'company' => $group['company_nama'],
                'decided_at' => $group['decided_at'], 'count' => 0, 'net' => 0] + ($live[$id] ?? ['all' => 0, 'paid' => 0]);
            $batches[$id]['count']++;
            $batches[$id]['net'] += Rp_transfer_payment::planned($group)['net'];
        }
        return array_values($batches);
    }

    /** Ada dokumen disetujui di luar transfer? Hutang Petty Cash memang tidak pernah masuk transfer. */
    public static function hasDocumentsOutside($db, $batch)
    {
        $rows = Rp_transfer::write($db->select('kategori')
            ->get_where('tr_rp_pengajuan_d', ['id_pengajuan' => (int) $batch, 'decision' => 'approved', 'id_transfer' => null]))->result_array();
        foreach ($rows as $row) {
            if (Rp_transfer::groupType($row['kategori']) !== 'debt') {
                return true;
            }
        }
        return false;
    }

    public static function category($value)
    {
        return $value === 'refill_pettycash' ? 'Refill Pettycash' : $value;
    }

    public static function bearer($value)
    {
        return ['company' => 'Perusahaan', 'recipient' => 'Penerima', 'free' => 'Gratis'][$value] ?? '-';
    }

    public static function comparison(array $group)
    {
        $planned = Rp_transfer_payment::planned($group);
        $admin = Rp_transfer::cents($group['admin']);
        $charge = Rp_transfer::cents($group['bank_charge'], true);
        $actualBank = Rp_transfer::cents($group['payment_bank']);
        $received = $actualBank - $charge;
        $plannedBearer = $admin ? self::bearer($group['bearer']) : 'Tanpa admin';
        $actualBearer = $group['actual_bearer'] === 'free' ? 'Gratis' : ($charge || $admin ? self::bearer($group['actual_bearer']) : 'Tanpa admin');
        $differences = [];
        $diffRows = [];
        if ($plannedBearer !== $actualBearer) {
            $differences[] = 'Penanggung admin: ' . $plannedBearer . ' → ' . $actualBearer;
            $diffRows[] = ['Penanggung admin', $plannedBearer, $actualBearer];
        }
        foreach (['Bank Charge' => [$admin, $charge], 'Transfer diterima penerima' => [$planned['transfer'], $received], 'Total keluar bank' => [$planned['bank'], $actualBank]] as $label => $pair) {
            if ($pair[0] !== $pair[1]) {
                $differences[] = $label . ': ' . Rp_transfer::money($pair[0]) . ' → ' . Rp_transfer::money($pair[1]) . ' (' . Rp_transfer::money($pair[1] - $pair[0]) . ')';
                $diffRows[] = [$label === 'Bank Charge' ? 'Bank charge' : $label, $pair[0], $pair[1]];
            }
        }
        return compact('planned', 'admin', 'charge', 'actualBank', 'received', 'plannedBearer', 'actualBearer', 'differences', 'diffRows');
    }

    /** Jurnal Payment yang tersimpan (RP-R-39): sumber Preview Jurnal dan Voucher, bukan dihitung ulang. */
    public static function journalRows($db, $payment)
    {
        return Rp_transfer::write($db->query(
            'SELECT nm_company, coa, nm_coa, keterangan, debit, kredit FROM tr_jurnal WHERE no_transaksi=? ORDER BY id', [(string) $payment]
        ))->result_array();
    }

    /**
     * No voucher BBK (RP-R-37). Pembayaran yang diproses sejak Desember 2026 memakai nomor tersimpan
     * (Bbk_voucher: urut per company per bulan waktu proses). Pembayaran sebelumnya tetap memakai nomor hitung lama:
     * urut nomor BK per company per bulan bayar.
     */
    public static function voucherNo($db, array $group)
    {
        $stored = Bbk_voucher::find($db, $group['id_payment']);
        if ($stored !== null) {
            return $stored;
        }
        $processed = Bbk_voucher::processedAt($db, $group['id_payment']);
        if ($processed !== null && Bbk_voucher::applies($processed)) {
            throw new DomainException('Nomor BBK belum tersedia untuk pembayaran ini.');
        }
        $date = new DateTimeImmutable($group['tgl_bayar']);
        $start = $date->format('Y-m-01');
        $ids = array_column(Rp_transfer::write($db->query(
            "SELECT DISTINCT t.id_payment FROM tr_rp_transfer t JOIN tr_rp_pengajuan_h h ON h.id=t.id_pengajuan
             JOIN tr_rp_pengajuan_d d ON d.id_transfer=t.id AND d.decision='approved'
             JOIN payment_approve pa ON BINARY pa.id=BINARY d.payment_approval_id
             WHERE t.status='paid' AND h.deleted=0 AND h.company_id=? AND pa.tgl_bayar>=? AND pa.tgl_bayar<DATE_ADD(?, INTERVAL 1 MONTH)
             ORDER BY t.id_payment", [(string) $group['company_id'], $start, $start]
        ))->result_array(), 'id_payment');
        $position = array_search($group['id_payment'], $ids, true);
        if ($position === false) {
            throw new DomainException('Payment tidak ditemukan untuk nomor voucher.');
        }
        return Bbk_voucher::format($group['company_nama'], $date->format('Y-m'), $position + 1);
    }

    public static function exportPlan($sheet, array $groups, $title, $subtitle, $single = false)
    {
        $last = 'S';
        self::row($sheet, 1, [$title]);
        self::row($sheet, 2, [$subtitle]);
        $sheet->mergeCells('A1:S1')->mergeCells('A2:S2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        self::row($sheet, 3, ['NO','NO. DOKUMEN','KATEGORI','REQUEST BY','COMPANY','KEPERLUAN','DPP','PPN','PPH23','PPH21','ADMIN',
            'DIBAYARKAN','JUMLAH DIBAYARKAN BANK','NAMA','NO. REK','NO. PENGAJUAN','TRANSFER','ADMIN DITANGGUNG','KETERANGAN PEMBAYARAN']);
        self::headline($sheet, 'A3:' . $last . '3');
        foreach ([5,19,16,25,12,42,14,12,12,12,10,15,28,26,24,16,14,22,65] as $index => $width) {
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }
        $row = 4;
        $number = 0;
        $byCompany = [];
        foreach ($groups as $group) {
            $byCompany[(string) $group['company_id']][] = $group;
        }
        $companyTotals = [];
        $grand = array_fill(0, 7, 0);
        foreach ($byCompany as $id => $transfers) {
            $totals = array_fill(0, 7, 0);
            foreach ($transfers as $group) {
                $first = $row;
                $plan = Rp_transfer_payment::planned($group);
                $count = count($group['docs']);
                $note = 'Pengajuan ' . implode(' + ', array_unique(array_map([self::class, 'category'], array_column($group['docs'], 'kategori')))) . '. ' .
                    ($count === 1 ? '1 dokumen = 1 payment, transfer ke ' : 'Digabung jadi 1 payment: ' . $count . ' dokumen (' . implode(', ', array_column($group['docs'], 'no_dokumen')) . '), 1x transfer ke ') . $group['nama'];
                $admin = (float) $group['admin'];
                $bearer = !$admin ? 'Tanpa admin' : self::bearer($group['bearer']) . ' (Rp ' . number_format($admin, fmod($admin, 1) ? 2 : 0, ',', '.') .
                    ($group['bearer'] === 'recipient' ? ' dipotong dari transfer)' : ' dibayar terpisah)');
                if (!empty($group['legacy'])) {
                    $note = 'Tanpa transfer. ' . ($group['status'] === 'paid'
                        ? 'Sudah dibayar' . ($group['id_payment'] ? ': ' . $group['id_payment'] : '') . ($group['tgl_bayar'] ? ' tgl ' . $group['tgl_bayar'] : '')
                        : 'Belum dibayar') . '.';
                }
                foreach ($group['docs'] as $index => $doc) {
                    $values = [(float) $doc['dpp'], (float) $doc['nilai_ppn'], $doc['flag_pph23'] ? (float) $doc['nilai_pph'] : 0,
                        $doc['flag_pph21'] ? (float) $doc['nilai_pph'] : 0, $index ? 0 : (float) $group['admin'],
                        (float) $doc['dibayarkan'], $index ? 0 : $plan['bank'] / 100];
                    $totals = array_map(static function ($total, $value) { return $total + $value; }, $totals, $values);
                    if ($index) {
                        $values[4] = $values[6] = '';
                    }
                    $company = self::COMPANIES[$id] ?? (string) $group['company_nama'];
                    self::row($sheet, $row++, array_merge([
                        ++$number, $doc['no_dokumen'], self::category($doc['kategori']), $doc['request_by'] . ($company !== '' ? ' - ' . $company : ''), $company,
                        $doc['keterangan_finance'] ?: $doc['keperluan'],
                    ], $values, [
                        $index ? '' : $group['nama'], $index ? '' : trim($group['bank'] . ' - ' . $group['no_rek'], ' -'),
                        $group['no_pengajuan'], $index || !empty($group['legacy']) ? '' : 'Transfer ' . $group['urutan'],
                        $index ? '' : $bearer, $index ? '' : $note,
                    ]));
                }
                if ($row > $first + 1) {
                    foreach (['K','M','N','O','Q','R','S'] as $letter) {
                        $sheet->mergeCells($letter . $first . ':' . $letter . ($row - 1));
                    }
                }
            }
            $companyTotals[$id] = $totals[6];
            $grand = array_map(static function ($a, $b) { return $a + $b; }, $grand, $totals);
            self::row($sheet, $row++, array_merge(['','','','','',$single ? 'TOTAL' : 'TOTAL ' . strtoupper(self::COMPANIES[$id] ?? ($transfers[0]['company_nama'] ?: 'Tanpa Company'))], $totals));
            if (!$single) {
                $row++;
            }
        }
        if (!$single) {
            self::row($sheet, $row++, array_merge(['','','','','','GRAND TOTAL'], $grand));
        }
        $sheet->getStyle('G4:M' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        $row++;
        self::row($sheet, $row, [self::NOTE]);
        $sheet->mergeCells('A' . $row . ':S' . $row);
        $row += 2;
        self::row($sheet, $row++, ['', '', '', '', '', 'RINGKASAN PER COMPANY']);
        self::row($sheet, $row, ['', '', '', '', '', 'COMPANY', 'PENGAJUAN', 'SALDO (isi manual)', 'SISA SALDO']);
        self::headline($sheet, 'F' . $row . ':I' . $row);
        $start = ++$row;
        foreach (self::COMPANIES as $id => $name) {
            self::row($sheet, $row, ['', '', '', '', '', $name, $companyTotals[$id] ?? 0]);
            $sheet->setCellValue('I' . $row, '=IF(H' . $row . '="","",H' . $row . '-G' . $row . ')');
            $row++;
        }
        // Company di luar STM/Sustain/Vuca (mis. Petty Cash tanpa company) tetap masuk grand total ringkasan.
        $others = array_diff_key($companyTotals, self::COMPANIES);
        if ($others) {
            self::row($sheet, $row, ['', '', '', '', '', 'Lainnya / Tanpa Company', array_sum($others)]);
            $sheet->setCellValue('I' . $row, '=IF(H' . $row . '="","",H' . $row . '-G' . $row . ')');
            $row++;
        }
        self::row($sheet, $row, ['', '', '', '', '', 'GRAND TOTAL']);
        foreach (['G','H','I'] as $column) {
            $sheet->setCellValue($column . $row, '=SUM(' . $column . $start . ':' . $column . ($row - 1) . ')');
        }
        $sheet->getStyle('G' . $start . ':I' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('A4');
    }

    public static function row($sheet, $row, array $values)
    {
        foreach ($values as $i => $value) {
            $sheet->setCellValueExplicit([$i + 1, $row], $value ?? '',
                is_int($value) || is_float($value) ? PHPExcel_Cell_DataType::TYPE_NUMERIC : PHPExcel_Cell_DataType::TYPE_STRING);
        }
    }

    public static function headline($sheet, $range)
    {
        $sheet->getStyle($range)->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => ['rgb' => '3C8DBC']]]);
    }
}
