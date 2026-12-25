<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Peta kode/id → nama untuk tampilan Activity Log, dipakai peta modul. Dibaca saat pertama kali
 * dibutuhkan. Gagal dibaca: array kosong, sehingga yang tampil kodenya.
 */
class Activity_labels
{
    private $documents;
    private $cache = array();

    public function __construct(Audit_documents $documents)
    {
        $this->documents = $documents;
    }

    /** list_bank.id => nama bank. */
    public function banks()
    {
        return $this->lookup('list_bank', 'id', 'nama_bank');
    }

    /** Id departemen HRIS => nama. */
    public function departments()
    {
        return defined('DBHRIS') ? $this->lookup(DBHRIS . '.departments', 'id', 'name') : array();
    }

    /** Satu baris; kosong bila tidak ada. */
    public function row($table, $key, $value)
    {
        $query = Audit_documents::result($this->documents->db()->where($key, $value)->limit(1)->get($table));
        return (array) ($query->result_array()[0] ?? array());
    }

    /** Peta bebas: tabel, kolom kode, kolom nama. */
    public function lookup($table, $key, $value)
    {
        $cached = $table . '|' . $key . '|' . $value;
        if (!isset($this->cache[$cached])) {
            $this->cache[$cached] = array();
            try {
                $query = Audit_documents::result($this->documents->db()->select("$key, $value")->get($table));
                $this->cache[$cached] = array_column((array) $query->result_array(), $value, $key);
            } catch (Throwable $error) {
                // Nama hanya pelengkap tampilan.
            }
        }
        return $this->cache[$cached];
    }
}
