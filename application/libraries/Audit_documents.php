<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Audit_changes.php';

/**
 * Foto banyak dokumen untuk satu aksi Activity Log. Hanya membaca database.
 *
 * $spec = array('table' => 'request_payment', 'column' => 'no_doc', 'values' => array(..),
 *               'name' => 'Dokumen', 'title' => 'no_doc', 'ref' => 'no_doc' atau null,
 *               'fields' => field Audit_changes)
 * Kolom 'title' sebaiknya ikut di 'fields', supaya baris dua dokumen tidak tertukar saat dibandingkan.
 */
class Audit_documents
{
    private $db;

    /** $db = koneksi query builder, atau Closure yang membukanya saat pertama kali dibutuhkan. */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Koneksi baca terpisah dari transaksi bisnis: tidak mengubah query builder, error(), atau
     * last_query() milik controller, dan kegagalan query tidak menampilkan halaman error.
     */
    public function db()
    {
        if ($this->db instanceof Closure) {
            $db = call_user_func($this->db);
            if (!is_object($db)) { throw new RuntimeException('Audit reader unavailable'); }
            $db->db_debug = false;
            $this->db = $db;
        }
        return $this->db;
    }

    public static function result($query)
    {
        if (!$query) { throw new RuntimeException('Audit snapshot failed'); }
        return $query;
    }

    public static function values($values)
    {
        $result = array();
        foreach ((array) $values as $value) {
            if (is_scalar($value) && !is_bool($value) && trim((string) $value) !== '') { $result[] = trim((string) $value); }
        }
        return array_slice(array_values(array_unique($result)), 0, 200);
    }

    public static function field($label, $type = 'text', $map = null)
    {
        return array('label' => $label, 'type' => $type) + ($map ? array('map' => $map) : array());
    }

    public function snapshot(array $specs)
    {
        $result = array();
        foreach ($specs as $i => $spec) {
            $result[$i] = array();
            $values = self::values($spec['values']);
            if (!$values) { continue; }
            $db = $this->db();
            $query = $db->where_in($spec['column'], $values)->get($spec['table']);
            // 'optional' = tabel fitur yang belum tentu dimigrasi; tanpa tabel itu rincian lain tetap dicatat.
            if (!$query && !empty($spec['optional'])) { continue; }
            $result[$i] = (array) self::result($query)->result_array();
            // Spec boleh punya 'row' untuk mengganti nilai internal sebelum dibandingkan.
            if (isset($spec['row'])) { $result[$i] = array_map($spec['row'], $result[$i]); }
        }
        return $result;
    }

    public function changes(array $specs, array $before, array $after)
    {
        $details = array();
        foreach ($specs as $i => $spec) {
            $details[] = array('old' => $before[$i] ?? array(), 'new' => $after[$i] ?? array(), 'key' => $spec['key'] ?? 'id', 'fields' => $spec['fields'],
                'label' => function ($row) use ($spec) {
                    $title = (string) ($row[$spec['title']] ?? '');
                    return trim($spec['name'] . ' ' . ($spec['fields'][$spec['title']]['map'][$title] ?? $title));
                });
        }
        $changes = new Audit_changes();
        return $changes->diff(null, null, array(), $details);
    }

    /** Dokumen yang tersentuh, urut sesuai spec (yang pertama menjadi dokumen utama). */
    public function refs(array $specs, array $before, array $after)
    {
        $refs = array();
        foreach ($specs as $i => $spec) {
            if (empty($spec['ref'])) { continue; }
            foreach (array_merge($after[$i] ?? array(), $before[$i] ?? array()) as $row) {
                $number = trim((string) ($row[$spec['ref']] ?? ''));
                if ($number !== '' && count($refs) < 400) {
                    $refs[$number] = $refs[$number] ?? array('ref_table' => $spec['table'], 'ref_id' => (string) ($row['id'] ?? $number), 'ref_no' => $number);
                }
            }
        }
        return array_values($refs);
    }
}
