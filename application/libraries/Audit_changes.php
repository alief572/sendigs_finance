<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Menyusun nilai sebelum/sesudah untuk logs.changes. Panggil dengan data yang dibaca dari database
 * SEBELUM update dan data sesudahnya.
 *
 * $fields = array('kolom' => array('label' => 'Jumlah', 'type' => 'number'|'account'|'hidden'|'text'))
 * Hanya kolom terdaftar yang dicatat. 'account' (nomor rekening, NIK, telepon, email) dibandingkan utuh lalu disamarkan.
 * 'hidden' (alamat, data pribadi) hanya menandai terisi atau diubah; isinya tidak pernah disimpan.
 *
 * Field boleh punya 'map' => array(kode => label) untuk menampilkan status dengan bahasa user.
 *
 * $details = array('nama' => array('old' => array(baris), 'new' => array(baris), 'key' => 'id',
 *                                  'label' => fn($row) => 'Item: ...', 'fields' => $fields))
 *
 * Hasil: array() bila tidak ada perubahan (pemanggil boleh melewati pencatatan), atau
 * array('old' => array(label => nilai), 'new' => array(label => nilai),
 *       'detail_changes' => array(array('row' => judul, 'field' => label, 'old' => x, 'new' => y)),
 *       'omitted' => jumlah perubahan yang tidak ditampilkan)
 */
class Audit_changes
{
    const MAX_BYTES = 200000;
    const MAX_VALUE = 1000;

    public function diff($old, $new, array $fields, array $details = array())
    {
        $old = $old === null ? array() : (array) $old;
        $new = $new === null ? array() : (array) $new;
        $result = array();
        foreach ($this->changed($old, $new, $fields) as $change) {
            $result['old'][$change[0]] = $change[1];
            $result['new'][$change[0]] = $change[2];
        }
        foreach ($details as $detail) {
            foreach ($this->pairs($detail) as $pair) {
                list($a, $b) = $pair;
                $title = (string) call_user_func($detail['label'], $b ?: $a);
                foreach ($this->changed($a, $b, $detail['fields']) as $change) {
                    $result['detail_changes'][] = array('row' => $title, 'field' => $change[0], 'old' => $change[1], 'new' => $change[2]);
                }
            }
        }
        return $this->limit($result);
    }

    /**
     * Pasangkan baris lama dan baru. Simpan ulang bisa membuat ID baris baru, jadi urutannya:
     * isi sama persis (dibuang), lalu kunci sama, lalu judul sama. Sisanya hapus atau tambah.
     */
    private function pairs(array $detail)
    {
        $old = array_map(function ($row) { return (array) $row; }, array_values($detail['old'] ?? array()));
        $new = array_map(function ($row) { return (array) $row; }, array_values($detail['new'] ?? array()));
        $key = $detail['key'];
        // Judul ikut dibandingkan: dua barang berbeda dengan nilai yang kebetulan sama bukan baris yang sama.
        $same = function ($a, $b) use ($detail) {
            return call_user_func($detail['label'], $a) === call_user_func($detail['label'], $b) && !$this->changed($a, $b, $detail['fields']);
        };
        $byKey = function ($a, $b) use ($key) { return isset($a[$key], $b[$key]) && (string) $a[$key] !== '' && (string) $a[$key] === (string) $b[$key]; };
        $byTitle = function ($a, $b) use ($detail) { return call_user_func($detail['label'], $a) === call_user_func($detail['label'], $b); };
        $pairs = array();
        foreach (array($same, $byKey, $byTitle) as $pass => $match) {
            foreach ($old as $i => $a) {
                foreach ($new as $j => $b) {
                    if (!$match($a, $b)) { continue; }
                    if ($pass) { $pairs[] = array($a, $b); }
                    unset($old[$i], $new[$j]);
                    break;
                }
            }
        }
        foreach ($old as $a) { $pairs[] = array($a, array()); }
        foreach ($new as $b) { $pairs[] = array(array(), $b); }
        return $pairs;
    }

    private function changed(array $old, array $new, array $fields)
    {
        $changes = array();
        foreach ($fields as $column => $field) {
            $type = $field['type'] ?? 'text';
            $a = $old[$column] ?? null;
            $b = $new[$column] ?? null;
            if ($this->same($a, $b, $type)) {
                continue;
            }
            $a = $this->show($a, $type);
            $b = $this->show($b, $type);
            if (isset($field['map'])) {
                $a = $field['map'][$a] ?? $a;
                $b = $field['map'][$b] ?? $b;
            }
            // Rekening beda dengan 4 digit akhir sama tetap harus terlihat berubah.
            if (($type === 'account' || $type === 'hidden') && $a === $b) {
                $b .= ' (diubah)';
            }
            $changes[] = array($field['label'], $a, $b);
        }
        return $changes;
    }

    private function same($a, $b, $type)
    {
        $a = $a === null ? '' : trim((string) $a);
        $b = $b === null ? '' : trim((string) $b);
        if ($a === $b) {
            return true;
        }
        if ($type !== 'number') {
            return false;
        }
        $a = $a === '' ? '0' : $a;
        $b = $b === '' ? '0' : $b;
        return is_numeric($a) && is_numeric($b) && abs((float) $a - (float) $b) < 0.0001;
    }

    private function show($value, $type)
    {
        $value = $value === null ? '' : trim((string) $value);
        if ($value === '') {
            return '';
        }
        if ($type === 'hidden') {
            return '(tersembunyi)';
        }
        if ($type === 'account') {
            $length = strlen($value);
            return $length > 4 ? str_repeat('*', $length - 4) . substr($value, -4) : str_repeat('*', $length);
        }
        if ($type === 'number' && is_numeric($value)) {
            $text = number_format((float) $value, 2, '.', ',');
            return substr($text, -3) === '.00' ? substr($text, 0, -3) : $text;
        }
        return mb_strlen($value, 'UTF-8') > self::MAX_VALUE ? mb_substr($value, 0, self::MAX_VALUE, 'UTF-8') . '…' : $value;
    }

    private function limit(array $result)
    {
        $size = function ($data) { return strlen((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
        if (!isset($result['detail_changes']) || $size($result) <= self::MAX_BYTES) {
            return $result;
        }
        $rows = $result['detail_changes'];
        $used = $size(array_diff_key($result, array('detail_changes' => 1))) + 64;
        $kept = array();
        foreach ($rows as $row) {
            $used += $size($row) + 1;
            if ($used > self::MAX_BYTES) {
                break;
            }
            $kept[] = $row;
        }
        $result['detail_changes'] = $kept;
        $result['omitted'] = count($rows) - count($kept);
        return $result;
    }
}
