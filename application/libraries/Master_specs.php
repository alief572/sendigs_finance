<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Bantuan peta Activity Log untuk data master. Master tidak bernomor dokumen, jadi riwayatnya memakai namanya.
 */
class Master_specs
{
    /**
     * Satu record master. $name = kolom nama yang dipakai user untuk mengenalinya (null = tanpa tautan).
     * $row opsional mengubah nilai internal sebelum dibandingkan.
     */
    public static function record($table, $column, $value, $label, $name, array $fields, $row = null)
    {
        return array(
            'table' => $table, 'column' => $column, 'values' => array(is_scalar($value) ? (string) $value : ''),
            'name' => $label, 'title' => '_title', 'ref' => $name === null ? null : '_ref', 'fields' => $fields,
            // Pasangan sebelum/sesudah memakai id asli, supaya ganti nama tampil sebagai perubahan.
            'key' => '_key',
            'row' => function ($data) use ($name, $row, $column) {
                if ($row) { $data = $row($data); }
                $title = $name === null ? '' : trim((string) ($data[$name] ?? ''));
                $data['_title'] = $title;
                $data['_ref'] = $title;
                // Ganti nama menautkan nama lama dan baru; log_refs butuh id berbeda untuk keduanya.
                $data['_key'] = (string) ($data['id'] ?? $data[$column] ?? '');
                $data['id'] = $data['_key'] . '#' . substr(md5($title), 0, 8);
                return $data;
            },
        );
    }

    /** Id dari POST/URL atau dari controller untuk record baru; kosong bila bukan angka/kode wajar. */
    public static function id($value)
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        return preg_match('/^[A-Za-z0-9_\-]{1,64}$/D', $value) === 1 && $value !== '0' ? $value : '';
    }

    public static function yes()
    {
        return array('1' => 'Ya', 'Y' => 'Ya', '0' => 'Tidak', 'N' => 'Tidak');
    }
}
