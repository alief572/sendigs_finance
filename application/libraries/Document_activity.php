<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Audit_documents.php';
require_once __DIR__ . '/Activity_labels.php';

/**
 * Activity Log berbasis peta, untuk modul Tahap 2. Foto sebelum di begin, foto sesudah di finish.
 * Hanya membaca database.
 *
 * Peta dikembalikan oleh modules/<modul>/libraries/<Modul>_activity_map.php:
 *
 * return array(
 *     'writes'  => array('method' => 'Setujui'),       // 'save' = Tambah bila $post[id_key] kosong, selain itu Edit
 *                                                     // Closure($ctx): aksi dari isi request, null = hanya membuka halaman
 *     'reads'   => array('index'),                     // sukses tidak dicatat
 *     'exports' => array('download_excel'),
 *     'prints'  => array('print_doc'),
 *     'id_key'  => 'id',                               // opsional, untuk aksi 'save'
 *     'specs'   => function (array $ctx, Activity_labels $labels) { return array(...); },
 * );
 *
 * $ctx = array('method', 'post', 'args' (parameter endpoint), 'result' (data penutup controller),
 * 'created' (bool)). Spec mengikuti Audit_documents. Dipanggil dua kali: 'created' => false untuk baris
 * yang sudah ada sebelum aksi, 'created' => true untuk baris yang baru dibuat aksi itu.
 */
class Document_activity
{
    private $map;
    private $documents;
    private $labels;
    private $blind;
    private $ctx;
    private $specs = array();
    private $before = array();

    public function __construct($db, array $map)
    {
        $this->map = $map;
        $this->documents = new Audit_documents($db);
        $this->labels = new Activity_labels($this->documents);
    }

    public function begin($method, array $post = array(), array $args = array())
    {
        $this->ctx = array('method' => $method, 'post' => $post, 'args' => array_values($args), 'result' => array(), 'created' => false);
        $this->specs = $this->before = array();
        $this->blind = false;
        if (!in_array($method, $this->listed('prints'), true) && $this->write($method) === null) { return; }
        // Gagal membaca tidak boleh menghilangkan aksinya; hanya rinciannya.
        try {
            $this->specs = $this->specs(array(), false);
            if ($this->specs) { $this->before = $this->documents->snapshot($this->specs); }
        } catch (RuntimeException $error) {
            $this->blind = true;
        }
    }

    /** Konteks tambahan untuk Module_audit_recorder::complete(). $result = data penutup dari controller. */
    public function finish($status, array $result)
    {
        if ($this->ctx === null) { return array(); }
        $method = $this->ctx['method'];
        $success = (string) $status === '1';
        $write = $this->write($method);
        // Method yang aksinya ditentukan request dan request ini tidak menulis diperlakukan sebagai baca.
        $opened = isset($this->map['writes'][$method]) && $write === null;
        if ($opened || in_array($method, $this->listed('reads'), true) || ($success && ($result['outcome'] ?? null) === 'preview')) {
            if ($success) { return array('read' => true); }
            return ($result['outcome'] ?? null) === 'forbidden' ? array('action' => 'Akses ditolak') : array();
        }
        if (in_array($method, $this->listed('exports'), true)) { return array('action' => 'Export'); }
        if (in_array($method, $this->listed('prints'), true)) { return $this->named(array('action' => 'Cetak'), $this->before); }
        if ($write === null) { return array(); }

        $action = $this->action($write);
        if (($result['reason'] ?? null) === 'permission_denied' || ($result['outcome'] ?? null) === 'forbidden') {
            $action = 'Akses ditolak';
            $success = false;
        }
        $specs = $this->specs;
        $before = $this->before;
        $after = array();
        if ($success) {
            try {
                // Nomor baru baru ada setelah disimpan; ditaruh di depan agar menjadi dokumen utama.
                $new = $this->specs($result, true);
                $specs = array_merge($new, $specs);
                $before = array_merge(array_fill(0, count($new), array()), $before);
                if ($specs) { $after = $this->documents->snapshot($specs); }
            } catch (RuntimeException $error) {
                $this->blind = true;
            }
        }
        $context = $this->named(array('action' => $action), $before, $after, $specs);
        if ($success && $after && !$this->blind) {
            $changes = $this->documents->changes($specs, $before, $after);
            if ($changes) {
                $context['changes'] = $changes;
            } elseif ($action === 'Edit' && array_filter($before)) {
                $context['read'] = true; // simpan tanpa perubahan (FR-10)
            }
        }
        return $context;
    }

    private function named(array $context, array $before, array $after = array(), $specs = null)
    {
        $refs = $this->documents->refs($specs === null ? $this->specs : $specs, $before, $after);
        if ($refs) {
            $context['refs'] = $refs;
            $context['ref_no'] = $refs[0]['ref_no'];
        }
        return $context;
    }

    /** Aksi tulis method ini untuk request sekarang; null bila bukan aksi tulis. */
    private function write($method)
    {
        $action = $this->map['writes'][$method] ?? null;
        return $action instanceof Closure ? $action($this->ctx) : $action;
    }

    private function action($action)
    {
        if ($action !== 'save') { return $action; }
        $key = $this->map['id_key'] ?? 'id';
        $id = $this->ctx['post'][$key] ?? $this->ctx['args'][0] ?? '';
        // Sebagian form baru mengirim id=0.
        return is_scalar($id) && (string) $id !== '' && (string) $id !== '0' ? 'Edit' : 'Tambah';
    }

    private function listed($key)
    {
        return (array) ($this->map[$key] ?? array());
    }

    private function specs(array $result, $created)
    {
        if (empty($this->map['specs'])) { return array(); }
        return (array) call_user_func($this->map['specs'], array('result' => $result, 'created' => $created) + $this->ctx, $this->labels);
    }
}
