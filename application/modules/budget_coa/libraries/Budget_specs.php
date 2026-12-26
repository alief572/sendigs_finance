<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Spec budget, dipakai peta budget_coa, budget_periodik, dan approval_perubahan_budget. */
class Budget_specs
{
    const MONTHS = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

    public static function coa(Activity_labels $labels)
    {
        $names = array();
        if (defined('DBACC')) {
            foreach ($labels->lookup(DBACC . '.coa_master', 'no_perkiraan', 'nama') as $code => $name) {
                $names[$code] = $code . ' - ' . $name;
            }
        }
        return $names;
    }

    /**
     * Budget satu tahun (ms_budget). Tidak punya nomor dokumen, jadi riwayatnya memakai "Budget <tahun>".
     * Semua baris tahun itu difoto; yang tampil hanya yang berubah.
     */
    public static function year($tahun, Activity_labels $labels)
    {
        $coa = self::coa($labels);
        $departments = $labels->departments();
        $fields = array(
            'coa' => Audit_documents::field('COA', 'text', $coa),
            'kategori' => Audit_documents::field('Kategori'),
            'info' => Audit_documents::field('Keterangan'),
            'definisi' => Audit_documents::field('Definisi'),
            'jenis' => Audit_documents::field('Jenis'),
            'nilai' => Audit_documents::field('Nilai acuan', 'number'),
            'variabel_coa' => Audit_documents::field('COA acuan', 'text', $coa),
        );
        foreach (self::MONTHS as $month => $name) {
            $fields['bulan_' . $month] = Audit_documents::field($name, 'number');
        }
        $fields += array(
            'total' => Audit_documents::field('Total', 'number'),
            'status' => Audit_documents::field('Status', 'text', array('0' => 'Belum disetujui', '1' => 'Disetujui', '2' => 'Perlu revisi', '3' => 'Disetujui departemen')),
            'revisi' => Audit_documents::field('Revisi ke'),
        );
        return array(
            'table' => 'ms_budget', 'column' => 'tahun', 'values' => array(is_scalar($tahun) ? (string) $tahun : ''),
            'name' => 'Budget', 'title' => '_title', 'ref' => '_doc', 'fields' => $fields,
            'row' => function ($row) use ($coa, $departments) {
                $division = (string) ($row['divisi'] ?? '');
                $row['_title'] = trim(($coa[$row['coa']] ?? $row['coa']) . ($division !== '' ? ' / ' . ($departments[$division] ?? $division) : ''));
                $row['_doc'] = 'Budget ' . $row['tahun'];
                return $row;
            },
        );
    }

    /** Pengajuan perubahan budget periodik: kepala dan baris usulannya. */
    public static function change($number, Activity_labels $labels)
    {
        $values = array(is_scalar($number) ? trim((string) $number) : '');
        $coa = self::coa($labels);
        return array(
            array(
                'table' => 'tr_budget_bg', 'column' => 'no_bg', 'values' => $values, 'name' => 'Pengajuan', 'title' => 'no_bg', 'ref' => 'no_bg',
                'fields' => array(
                    'departement' => Audit_documents::field('Departemen', 'text', $labels->departments()),
                    'status' => Audit_documents::field('Status', 'text', array('pending' => 'Menunggu Approval', 'done' => 'Sudah diputuskan')),
                ),
            ),
            array(
                'table' => 'tr_budget_bg_line', 'column' => 'no_bg', 'values' => $values, 'name' => 'Usulan', 'title' => '_item', 'ref' => null,
                'row' => function ($row) use ($coa) {
                    $old = (array) json_decode((string) $row['before_json'], true);
                    $new = (array) json_decode((string) $row['after_json'], true);
                    $names = array('nama' => 'Nama', 'coa' => 'COA', 'tipe' => 'Tipe', 'tanggal' => 'Tanggal', 'nilai' => 'Nilai',
                        'masa_berlaku' => 'Masa berlaku', 'masa_awal' => 'Masa awal', 'aktif' => 'Aktif');
                    $show = function ($key, $value) use ($coa) {
                        if ($key === 'coa') { return $coa[(string) $value] ?? (string) $value; }
                        if ($key === 'aktif') { return (int) $value ? 'Ya' : 'Tidak'; }
                        return $key === 'nilai' && is_numeric($value) ? number_format((float) $value, 0, '.', ',') : (string) $value;
                    };
                    $parts = array();
                    foreach ($names as $key => $name) {
                        $a = $old[$key] ?? null;
                        $b = $new[$key] ?? null;
                        if ((string) $a === (string) $b) { continue; }
                        $parts[] = $name . ': ' . ($old ? $show($key, $a) . ' → ' : '') . $show($key, $b);
                    }
                    $row['_item'] = (string) ($new['nama'] ?? $old['nama'] ?? $row['id']);
                    $row['_change'] = implode('; ', $parts);
                    return $row;
                },
                'fields' => array(
                    'kind' => Audit_documents::field('Jenis', 'text', array('new' => 'Item baru', 'edit' => 'Ubah', 'off' => 'Nonaktifkan', 'on' => 'Aktifkan')),
                    '_change' => Audit_documents::field('Usulan'),
                    'decision' => Audit_documents::field('Keputusan', 'text', array('A' => 'Disetujui', 'R' => 'Ditolak')),
                    'note' => Audit_documents::field('Catatan'),
                ),
            ),
        );
    }
}
