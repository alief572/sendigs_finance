<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Supplier_model extends BF_Model
{

	public function __construct()
	{
		parent::__construct();

		$this->ENABLE_ADD     = has_permission('Master_Supplier.Add');
		$this->ENABLE_MANAGE  = has_permission('Master_Supplier.Manage');
		$this->ENABLE_VIEW    = has_permission('Master_Supplier.View');
		$this->ENABLE_DELETE  = has_permission('Master_Supplier.Delete');
	}

	public function get_data($table, $where_field = '', $where_value = '')
	{
		if ($where_field != '' && $where_value != '') {
			$query = $this->db->get_where($table, array($where_field => $where_value));
		} else {
			$query = $this->db->get($table);
		}

		return $query->result();
	}

	public function get_data_where_array($table, $where)
	{
		if (!empty($where)) {
			$query = $this->db->get_where($table, $where);
		} else {
			$query = $this->db->get($table);
		}

		return $query->result();
	}

	public function get_data_group($table, $where_field = '', $where_value = '', $where_group = '')
	{
		if ($where_field != '' && $where_value != '') {
			$query = $this->db->group_by($where_group)->get_where($table, array($where_field => $where_value));
		} else {
			$query = $this->db->get($table);
		}

		return $query->result();
	}

	public function get_json_supplier()
	{
		$requestData = $_REQUEST;
		$start = max(0, (int) ($requestData['start'] ?? 0));
		$fetch = $this->get_query_json_supplier(
			is_string($requestData['search']['value'] ?? null) ? $requestData['search']['value'] : '',
			(int) ($requestData['order'][0]['column'] ?? 1),
			($requestData['order'][0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc',
			$start,
			(int) ($requestData['length'] ?? 10) > 0 ? (int) $requestData['length'] : 10,
			is_string($requestData['status'] ?? null) ? $requestData['status'] : ''
		);
		$data = array();
		foreach ($fetch['query']->result_array() as $row) {
			$id = (int) $row['id'];
			$aktif = (int) ($row['aktif'] ?? 1) === 1;
			$ecom = ($row['jenis'] ?? '') === 'ecom';
			$sub = $ecom ? 'harga tayang &amp; link dicatat per RFQ' : html_escape((string) ($row['address'] ?? '') ?: '-');
			$jml = (int) ($row['nilai_jml'] ?? 0);
			$nilai = '<span class="text-muted">-</span>';
			if (!$ecom) {
				$nilai = $jml
					? self::bintang((float) $row['nilai_rata']) . '<span class="t-sub">terakhir ' . date('d-m-Y', strtotime($row['nilai_akhir'])) . '</span>'
					: '<span class="rate-0">Belum dinilai</span>';
				$nilai = $jml ? str_replace('</small></span>', '(' . $jml . ')</small></span>', $nilai) : $nilai;
			}
			$pkp = !isset($row['pkp']) || $row['pkp'] === null || $row['pkp'] === ''
				? '<span class="label label-default">Belum diisi</span>'
				: ((int) $row['pkp'] === 1 ? '<span class="label label-info">PKP</span>' : '<span class="label label-default">Non-PKP</span>');
			$pkp .= '<span class="t-sub">' . html_escape((string) ($row['tax_number'] ?? '') ?: '-') . '</span>';
			$kontak = html_escape((string) ($row['contact_person'] ?? '') ?: '-') . '<span class="t-sub">' . html_escape((string) ($row['telp'] ?? '')) . '</span>';
			$rek = array_filter(explode("\n", (string) ($row['rekening'] ?? '')), 'strlen');
			$rekHtml = $rek ? '' : '-';
			foreach (array_values($rek) as $i => $baris) {
				list($nomor, $an) = explode("\t", $baris . "\t");
				$rekHtml .= '<div class="sup-rek">' . html_escape($nomor) . ($i === 0 && count($rek) > 1 ? ' <span class="label label-primary">utama</span>' : '')
					. ($an !== '' ? '<span class="t-sub">a.n. ' . html_escape($an) . '</span>' : '') . '</div>';
			}

			$aksi = '';
			if ($this->ENABLE_MANAGE) {
				$aksi .= '<a class="btn btn-xs btn-primary" href="' . site_url('supplier/add/' . $id) . '"><i class="fa fa-edit"></i> Edit</a> ';
				if (!$ecom) $aksi .= '<button type="button" class="btn btn-xs btn-warning btn-nilai" data-id="' . $id . '"><i class="fa fa-star"></i> Nilai</button> ';
				$aksi .= '<button type="button" class="btn btn-xs btn-default btn-status" data-id="' . $id . '" data-aktif="' . ($aktif ? 0 : 1) . '" data-nama="' . html_escape((string) $row['nama']) . '">' . ($aktif ? 'Nonaktifkan' : 'Aktifkan') . '</button>';
			}
			if ($this->ENABLE_DELETE) {
				$aksi .= ' <button type="button" class="btn btn-xs btn-danger delete" title="Hapus" data-id="' . $id . '"><i class="fa fa-trash"></i></button>';
			}
			$aksi .= (function_exists('activity_history_link') ? activity_history_link($row['nama']) : '');
			$data[] = array(
				html_escape((string) $row['kode_supplier']),
				'<b>' . html_escape((string) $row['nama']) . '</b>' . ($ecom ? ' <span class="label label-warning">E-commerce</span>' : '') . '<span class="t-sub">' . $sub . '</span>',
				$nilai,
				$pkp,
				html_escape((string) ($row['email'] ?? '') ?: '-'),
				$kontak,
				$rekHtml,
				$aktif ? '<span class="label label-success">Aktif</span>' : '<span class="label label-default">Nonaktif</span>',
				'<div class="sup-aksi">' . $aksi . '</div>'
			);
		}

		echo json_encode(array(
			'draw'            => (int) ($requestData['draw'] ?? 0),
			'recordsTotal'    => (int) $fetch['totalData'],
			'recordsFiltered' => (int) $fetch['totalFiltered'],
			'data'            => $data
		));
	}

	/** Bintang + rata-rata; jumlah penilaian disisipkan pemanggil di dalam <small>. */
	public static function bintang($rata)
	{
		$bulat = (int) round($rata);
		return '<span class="rate"><span class="rate-s">' . str_repeat('&#9733;', $bulat) . str_repeat('&#9734;', 5 - $bulat) . '</span> <b>' . number_format($rata, 1) . '</b> <small></small></span>';
	}

	public function get_query_json_supplier($like_value = '', $column_order = 1, $column_dir = 'asc', $limit_start = 0, $limit_length = 10, $status = '')
	{
		$like = "'%" . $this->db->escape_like_str($like_value) . "%'";
		$where = 'a.deleted_date IS NULL';
		if ($status === 'aktif') $where .= ' AND a.aktif = 1';
		if ($status === 'non') $where .= ' AND a.aktif = 0';
		$cari = "(a.nama LIKE $like OR a.kode_supplier LIKE $like OR a.email LIKE $like OR a.tax_number LIKE $like
			OR EXISTS (SELECT 1 FROM supplier_rekening r WHERE r.id_supplier = a.id AND CONCAT(r.bank, ' ', r.nomor) LIKE $like))";

		$total = $this->db->query("SELECT a.id FROM new_supplier a WHERE $where")->num_rows();
		$filtered = $this->db->query("SELECT a.id FROM new_supplier a WHERE $where AND $cari")->num_rows();
		$urut = array(0 => 'kode_supplier', 1 => 'nama', 2 => 'nilai_rata', 3 => 'pkp', 4 => 'email', 5 => 'contact_person', 7 => 'aktif');
		$sql = "SELECT a.*,
				(SELECT AVG(n.skor) FROM supplier_penilaian n WHERE n.id_supplier = a.id) AS nilai_rata,
				(SELECT COUNT(*) FROM supplier_penilaian n WHERE n.id_supplier = a.id) AS nilai_jml,
				(SELECT MAX(n.created_at) FROM supplier_penilaian n WHERE n.id_supplier = a.id) AS nilai_akhir,
				(SELECT GROUP_CONCAT(CONCAT(TRIM(CONCAT(r.bank, ' ', r.nomor)), '\t', r.atas_nama) ORDER BY r.utama DESC, r.id SEPARATOR '\n') FROM supplier_rekening r WHERE r.id_supplier = a.id) AS rekening
			FROM new_supplier a WHERE $where AND $cari
			ORDER BY  " . ($urut[(int) $column_order] ?? 'nama') . ' ' . ($column_dir === 'desc' ? 'desc' : 'asc') . '  LIMIT ' . (int) $limit_start . ' ,' . (int) $limit_length;

		return array('totalData' => $total, 'totalFiltered' => $filtered, 'query' => $this->db->query($sql));
	}
}
