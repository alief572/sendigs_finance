<?php defined('BASEPATH') || exit('No direct script access allowed');

class Activity_log_model extends CI_Model
{
    const LOGIN_ACTIONS = array('Login', 'Logout', 'Login gagal');

    public function options($input)
    {
        if (!is_array($input)) { throw new InvalidArgumentException('Filter tidak valid.'); }
        $today = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $defaults = array('date_from' => $today->format('Y-m-01'), 'date_to' => $today->format('Y-m-d'),
            'module' => '', 'action' => '', 'user' => '', 'search' => '', 'ref' => '');
        $options = array();
        foreach ($defaults as $key => $default) {
            $value = array_key_exists($key, $input) ? $input[$key] : $default;
            // DataTables mengirim search sebagai array(value => ...).
            if ($key === 'search' && is_array($value)) { $value = isset($value['value']) ? $value['value'] : ''; }
            if (!is_string($value) || strlen($value) > 200) { throw new InvalidArgumentException('Filter tidak valid.'); }
            $options[$key] = trim($value);
        }
        foreach (array('date_from', 'date_to') as $key) {
            if ($options[$key] === '') { continue; }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $options[$key], new DateTimeZone('Asia/Jakarta'));
            if (!$date || $date->format('Y-m-d') !== $options[$key] || $options[$key] < '1000' || $options[$key] > '9998') {
                throw new InvalidArgumentException('Tanggal harus valid dengan format YYYY-MM-DD.');
            }
        }
        if ($options['date_from'] !== '' && $options['date_to'] !== '' && $options['date_from'] > $options['date_to']) {
            throw new InvalidArgumentException('Tanggal Dari tidak boleh melewati Sampai.');
        }
        foreach (array('login', 'failed', 'legacy') as $key) {
            $options[$key] = isset($input[$key]) && (string) $input[$key] === '1';
        }
        foreach (array('draw' => 0, 'start' => 0, 'length' => 10) as $key => $default) {
            $value = isset($input[$key]) ? $input[$key] : $default;
            if (filter_var($value, FILTER_VALIDATE_INT) === false) { throw new InvalidArgumentException('Pagination tidak valid.'); }
            $options[$key] = max(0, (int) $value);
        }
        $options['length'] = max(1, min(100, $options['length']));
        return $options;
    }

    private function filtered($options)
    {
        $this->db->from('logs');
        $logins = "'" . implode("','", self::LOGIN_ACTIONS) . "'";
        if (!$options['login']) { $this->db->where("(`action` IS NULL OR `action` NOT IN ($logins))", null, false); }
        if (!$options['legacy']) { $this->db->where('`action` IS NOT NULL', null, false); }
        // Login gagal ikut centang Login, bukan centang Aksi gagal.
        if (!$options['failed']) { $this->db->where("(status IS NULL OR status <> '0' OR `action` IN ($logins))", null, false); }
        if ($options['date_from'] !== '') { $this->db->where('created_at >=', $options['date_from'] . ' 00:00:00'); }
        if ($options['date_to'] !== '') {
            $end = new DateTimeImmutable($options['date_to'], new DateTimeZone('Asia/Jakarta'));
            $this->db->where('created_at <', $end->modify('+1 day')->format('Y-m-d') . ' 00:00:00');
        }
        if ($options['module'] !== '') { $this->db->where('module', $options['module']); }
        if ($options['action'] !== '') { $this->db->where('action', $options['action']); }
        if ($options['user'] !== '') { $this->db->where('username', $options['user']); }
        if ($options['ref'] !== '') {
            $ref = $this->db->escape($options['ref']);
            $this->db->where("(ref_no = $ref OR id IN (SELECT log_id FROM log_refs WHERE ref_no = $ref))", null, false);
        }
        if ($options['search'] !== '') {
            $like = "'%" . $this->db->escape_like_str($options['search']) . "%' ESCAPE '!'";
            $this->db->where("(ref_no LIKE $like OR message LIKE $like OR username LIKE $like OR id IN (SELECT log_id FROM log_refs WHERE ref_no LIKE $like))", null, false);
        }
    }

    private function fetch($options, $select, $limit, $offset)
    {
        $this->filtered($options);
        $query = $this->db->select($select)->order_by('created_at', 'desc')->order_by('id', 'desc')->limit($limit, $offset)->get();
        if (!$query) { throw new RuntimeException('Logs unavailable'); }
        return $query->result_array();
    }

    public function page($options)
    {
        $total = (int) $this->db->count_all('logs');
        $this->filtered($options);
        $filtered = (int) $this->db->count_all_results();
        $rows = $this->fetch($options, 'id, created_at, username, module, action, ref_no, message, status, changes', $options['length'], $options['start']);
        foreach ($rows as &$row) {
            $lines = self::lines($row['changes']);
            $row['preview'] = array_slice($lines['lines'], 0, 2);
            $row['more'] = max(0, count($lines['lines']) - 2) + $lines['omitted'];
            unset($row['changes']); // tidak dikirim utuh ke daftar
        }
        unset($row);
        return array('draw' => $options['draw'], 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $rows);
    }

    /** logs.changes (hasil Audit_changes) menjadi baris {group, field, old, new}. */
    public static function lines($json)
    {
        $data = is_string($json) ? json_decode($json, true) : null;
        $data = is_array($data) ? $data : array();
        $old = isset($data['old']) && is_array($data['old']) ? $data['old'] : array();
        $new = isset($data['new']) && is_array($data['new']) ? $data['new'] : array();
        $text = function ($value) { return is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE); };
        $lines = array();
        foreach (array_keys($old + $new) as $field) {
            $lines[] = array('group' => '', 'field' => (string) $field, 'old' => $text($old[$field] ?? null), 'new' => $text($new[$field] ?? null));
        }
        foreach (isset($data['detail_changes']) && is_array($data['detail_changes']) ? $data['detail_changes'] : array() as $change) {
            $lines[] = array('group' => $text($change['row'] ?? null), 'field' => $text($change['field'] ?? null),
                'old' => $text($change['old'] ?? null), 'new' => $text($change['new'] ?? null));
        }
        return array('lines' => $lines, 'omitted' => (int) ($data['omitted'] ?? 0));
    }

    private function refs($ids)
    {
        if (!$ids) { return array(); }
        $query = $this->db->select('log_id, ref_no')->from('log_refs')->where_in('log_id', $ids)->order_by('ref_table', 'asc')->order_by('ref_id', 'asc')->get();
        if (!$query) { throw new RuntimeException('Logs unavailable'); }
        $refs = array();
        foreach ($query->result_array() as $ref) {
            if ((string) $ref['ref_no'] !== '') { $refs[$ref['log_id']][$ref['ref_no']] = $ref['ref_no']; }
        }
        return $refs;
    }

    /** Dokumen utama di depan, lalu dokumen terkait lain. */
    private static function documents($row, $refs)
    {
        $main = (string) ($row['ref_no'] ?? '') === '' ? array() : array($row['ref_no']);
        return array_values(array_unique(array_merge($main, array_values($refs[$row['id']] ?? array()))));
    }

    public function detail($id)
    {
        if (!is_string($id) || $id === '' || strlen($id) > 50) { return null; }
        $query = $this->db->get_where('logs', array('id' => $id));
        if (!$query) { throw new RuntimeException('Logs unavailable'); }
        $row = $query->row_array();
        if (!$row) { return null; }
        $row['documents'] = self::documents($row, $this->refs(array($id)));
        $row += self::lines($row['changes'] ?? null);
        unset($row['changes']);
        return $row;
    }

    /** Pilihan dropdown. */
    public function choices()
    {
        $result = array();
        foreach (array('modules' => 'module', 'actions' => 'action', 'users' => 'username') as $key => $column) {
            $query = $this->db->distinct()->select("`$column` AS v", false)->from('logs')->where("`$column` IS NOT NULL AND `$column` <> ''", null, false)->order_by('v', 'asc')->get();
            if (!$query) { throw new RuntimeException('Logs unavailable'); }
            $result[$key] = array_column($query->result_array(), 'v');
        }
        return $result;
    }

    public function export_rows($options, $batchSize = 500)
    {
        $offset = 0;
        do {
            $rows = $this->fetch($options, 'id, created_at, username, module, action, ref_no, message, status, changes', $batchSize, $offset);
            $refs = $this->refs(array_column($rows, 'id'));
            foreach ($rows as $row) {
                $changes = self::lines($row['changes']);
                $parts = array();
                foreach ($changes['lines'] as $line) {
                    $parts[] = ($line['group'] === '' ? '' : $line['group'] . ' · ') . $line['field'] . ': ' . $line['old'] . ' -> ' . $line['new'];
                }
                if ($changes['omitted']) { $parts[] = '+' . $changes['omitted'] . ' perubahan tidak ditampilkan'; }
                yield array($row['created_at'], $row['username'], self::module_label($row['module']), $row['action'] === null ? 'Log lama' : $row['action'],
                    implode('; ', self::documents($row, $refs)), $row['message'], implode('; ', $parts), self::status_label($row['status']));
            }
            $offset += count($rows);
        } while (count($rows) === $batchSize);
    }

    public static function module_label($module)
    {
        return ucwords(str_replace('_', ' ', (string) $module));
    }

    public static function status_label($status)
    {
        return (string) $status === '1' ? 'Sukses' : ((string) $status === '0' ? 'Gagal' : 'Tidak diketahui');
    }

    public static function csv_cell($value)
    {
        $value = $value === null ? '' : (string) $value;
        return preg_match('/^[\s\x00-\x20]*[=+@-]|^[\t\r\n]/', $value) ? "'" . $value : $value;
    }
}
