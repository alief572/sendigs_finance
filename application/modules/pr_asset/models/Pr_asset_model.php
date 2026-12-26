<?php

class Pr_asset_model extends BF_model
{

	protected $hris;

	/** Alasan kegagalan terakhir untuk Audit Trail; dibaca controller. */
	public $auditReason = null;
	public $auditData = array();

	private function beginWrite()
	{
		if ($this->db->trans_begin()) return true;
		$this->auditReason = 'begin_failed';
		return false;
	}

	private function finishWrite()
	{
		if ($this->db->trans_status() === false) {
			$this->auditReason = 'write_failed';
		} elseif (!$this->db->trans_commit()) {
			$this->auditReason = 'commit_failed';
		}
		if ($this->auditReason === null) return true;
		$this->db->trans_rollback();
		return false;
	}

	private function reject($message, $reason, $extra = array())
	{
		$this->auditReason = $reason;
		echo json_encode(array('pesan' => $message, 'status' => 0) + $extra);
	}

	/** PR milik user sendiri yang belum diproses approval dan belum punya dokumen (hasil add_pr yang baru dibuat). */
	private function ownDraftPr($no_pr)
	{
		if (!is_string($no_pr) || $no_pr === '') return null;
		$header = $this->db->get_where('tran_pr_header', array('no_pr' => $no_pr))->row();
		if (!$header || (string) $header->created_by !== (string) $this->auth->user_id()) return null;
		foreach (array('app_status_1', 'app_status_2', 'app_status_3') as $field) {
			if (!empty($header->$field)) return null;
		}
		return $header;
	}

	public function __construct()
	{
		parent::__construct();

		$this->hris = $this->load->database('hris', true);
	}

	public function getList($table)
	{
		$queryList = $this->db->where('status', 'Y')->get($table)->result_array();
		return $queryList;
	}

	public function getWhere($table, $flied, $value)
	{
		$queryList = $this->db->get_where($table, array($flied => $value))->result_array();
		return $queryList;
	}

	public function saveData($table, $dataArr)
	{

		$this->db->trans_start();
		$this->db->insert($table, $dataArr);
		$this->db->trans_complete();

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$Arr_Data	= array(
				'pesan'		=> 'Asset gagal disimpan ...',
				'status'	=> 0
			);
		} else {
			$this->db->trans_commit();
			$Arr_Data	= array(
				'pesan'		=> 'Asset berhasil disimpan. Thanks ...',
				'status'	=> 1
			);
		}

		return $Arr_Data;
	}

	public function getDataJSON()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		$Arr_Akses			= getAcccesmenu($controller);
		$requestData	= $_REQUEST;
		// Nilai ini disambung ke SQL, jadi dinormalkan lebih dulu.
		$kategori = $requestData['kategori'] ?? '0';
		$column = $requestData['order'][0]['column'] ?? null;
		$dir = $requestData['order'][0]['dir'] ?? null;
		$start = $requestData['start'] ?? null;
		$length = $requestData['length'] ?? null;
		$requestData['kategori'] = (is_scalar($kategori) && ctype_digit((string) $kategori)) ? (string) $kategori : '0';
		$requestData['order'] = array(array(
			'column' => (is_scalar($column) && ctype_digit((string) $column) && $column <= 7) ? (int) $column : 0,
			'dir' => ($dir === 'desc') ? 'desc' : 'asc',
		));
		$requestData['start'] = is_scalar($start) ? max(0, (int) $start) : 0;
		$requestData['length'] = is_scalar($length) ? (int) $length : 10;
		$fetch			= $this->queryDataJSON(
			$requestData['kategori'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];
		$totalAset		= $fetch['totalAset'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		$sumx	= 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$KEL_PENYUSUTAN = (!empty($row['no_perkiraan'])) ? strtoupper($row['no_perkiraan'] . ' | ' . $row['ket_coa']) : '';

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['kd_asset'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['nm_asset'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['tgl_perolehan'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['nm_category'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . $KEL_PENYUSUTAN . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['cost_center'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['depresiasi'] . " Year</div>";
			$nestedData[]	= "<div align='right'>" . number_format($row['nilai_asset']) . "</div>";

			$edit 	= "";
			$edit2 	= "";
			$delete = "";

			if ($Arr_Akses['update'] == '1') {
				$edit	= "&nbsp;<a href='" . site_url('asset/add/' . $row['id']) . "' class='btn btn-sm btn-primary edit' data-code='" . $row['id'] . "' title='Pindah Lokasi' data-role='qtip'><i class='fa fa-exchange'></i></a>";
				$edit2	= "&nbsp;<a href='" . site_url('asset/edit/' . $row['id']) . "' class='btn btn-sm btn-primary edit' data-code='" . $row['id'] . "' title='Edit Coa' data-role='qtip'><i class='fa fa-edit'></i></a>";
			}
			if ($Arr_Akses['delete'] == '1') {
				$delete = "&nbsp;<button type='button' class='btn btn-sm btn-danger delete_asset' title='Hapus Asset' data-id='" . $row['kd_asset'] . "' data-role='qtip'><i class='fa fa-trash'></i></button>";
			}

			$nestedData[]	= "<div align='center'>
									<button type='button' class='btn btn-sm btn-warning detail' title='Detail' data-id='" . $row['id'] . "' data-role='qtip'><i class='fa fa-eye'></i></button>
									" . $edit . "
									" . $edit2 . "
									" . $delete . "
									</div>";
			$data[] = $nestedData;
			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data,
			"recordsAset"		=> intval($totalAset)
		);

		echo json_encode($json_data);
	}

	public function queryDataJSON($kategori, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where_kategori = "";
		if ($kategori != '0') {
			$where_kategori = " AND a.category = '" . $kategori . "' ";
		}

		$sql = "
				SELECT
					a.id,
					a.kd_asset,
					a.nm_asset,
					a.category,
					a.penyusutan,
					c.nm_category,
					a.nilai_asset,
					a.depresiasi,
					a.`value`,
					a.department,
					a.kdcab,
					a.cost_center,
					a.tgl_perolehan,
					d.coa AS no_perkiraan,
					d.keterangan AS ket_coa
				FROM
					asset a 
					LEFT JOIN asset_category c ON a.category = c.id
					LEFT JOIN asset_coa d ON a.id_coa = d.id
				WHERE 1=1
					AND a.deleted_date IS NULL
					" . $where_kategori . "
					AND (
						a.nm_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						OR a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						OR a.kd_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
					)
				GROUP BY a.kd_asset
			";

		$Query_Sum	= "	SELECT
								SUM(a.nilai_asset) AS total_aset
							FROM
								asset a
							WHERE 1=1
								AND a.deleted_date IS NULL
								" . $where_kategori . "
								AND (
									a.nm_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
									OR a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
									OR a.kd_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
								)
							";

		// echo $Query_Sum; exit;

		$Total_Aset = 0;
		$Hasil_SUM		   	= $this->db->query($Query_Sum)->result_array();
		if ($Hasil_SUM) {
			$Total_Aset		= $Hasil_SUM[0]['total_aset'];
		}
		$data['totalData'] 		= $this->db->query($sql)->num_rows();
		$data['totalAset'] 		= $Total_Aset;
		$data['totalFiltered'] 	= $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'id',
			1 => 'kd_asset',
			2 => 'nm_asset',
			3 => 'tgl_perolehan',
			4 => 'nm_category',
			5 => 'd.coa',
			6 => 'depresiasi',
			7 => 'nilai_asset'

		);

		$sql .= " ORDER BY " . $columns_order_by[$column_order] . " " . $column_dir . " ";
		// length -1 = pilihan "tampilkan semua" DataTables
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	/** Parameter DataTables disambung ke SQL, jadi dinormalkan: kolom angka, arah asc/desc, start/length angka. */
	private function normalizeTable($requestData, $maxColumn)
	{
		$column = $requestData['order'][0]['column'] ?? null;
		$dir = $requestData['order'][0]['dir'] ?? null;
		$start = $requestData['start'] ?? null;
		$length = $requestData['length'] ?? null;
		$requestData['order'] = array(array(
			'column' => (is_scalar($column) && ctype_digit((string) $column) && $column <= $maxColumn) ? (int) $column : 0,
			'dir' => ($dir === 'desc') ? 'desc' : 'asc',
		));
		$requestData['start'] = is_scalar($start) ? max(0, (int) $start) : 0;
		$requestData['length'] = is_scalar($length) ? (int) $length : 10;
		return $requestData;
	}

	//CATEGORY
	public function get_json_category()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		$Arr_Akses			= getAcccesmenu($controller);
		$requestData	= $this->normalizeTable($_REQUEST, 1);
		$fetch			= $this->get_query_json_category(
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['nm_category'])) . "</div>";
			$value = "Active";
			$color = "bg-green";
			if ($row['status'] == 'N') {
				$value = "Not Active";
				$color = "bg-red";
			}
			// $nestedData[]	= "<div align='center'><span class='badge ".$color." '>".$value."</span></div>";

			$last_create = (!empty($row['updated_by'])) ? $row['updated_by'] : $row['created_by'];
			$nestedData[]	= "<div align='center'>" . strtolower($last_create) . "</div>";

			$last_date = (!empty($row['updated_date'])) ? $row['updated_date'] : $row['created_date'];
			$nestedData[]	= "<div align='center'>" . date('d-m-Y', strtotime($last_date)) . "</div>";

			$detail		= "";
			$edit		= "";
			$delete		= "";

			if ($Arr_Akses['delete'] == '1') {
				$delete	= "&nbsp;<button type='button' class='btn btn-sm btn-danger delete' title='Delete data' data-code='" . $row['id'] . "'><i class='fa fa-trash'></i></button>";
			}

			if ($Arr_Akses['update'] == '1') {
				$edit	= "&nbsp;<button type='button' class='btn btn-sm btn-primary edit' data-code='" . $row['id'] . "' title='Edit Data' data-role='qtip'><i class='fa fa-edit'></i></button>";
			}
			$nestedData[]	= "<div align='left'>
                                    " . $edit . "
                                    " . $delete . "
                                    </div>";
			$data[] = $nestedData;
			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data
		);

		echo json_encode($json_data);
	}

	public function get_query_json_category($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$sql = "
            SELECT
                (@row:=@row+1) AS nomor,
				a.*
			FROM
                asset_category a,
                (SELECT @row:=0) r 
            WHERE 
                1=1 AND a.deleted='N' AND (
                a.nm_category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.created_by LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.updated_by LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData']  = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'nm_category'
		);

		$sql .= " ORDER BY " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		// length -1 = pilihan "tampilkan semua" DataTables
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	// PR ASSET
	public function pr()
	{

		$tanda = $this->uri->segment(3);

		$where = '';
		if (!empty($tanda)) {
			if ($tanda == 'approval_head') {
				$where = " AND (b.app_status_1 = '' OR b.app_status_1 IS NULL)";
			}
			if ($tanda == 'approval_cost_control') {
				$where = " AND b.app_status_1 = 'Y' AND (b.app_status_2 = '' OR b.app_status_2 IS NULL)";
			}
			if ($tanda == 'approval_management') {
				$where = " AND b.app_status_3 IS NULL";
			}
		}

		$data = array(
			'title'			=> 'Indeks Of PR Assets',
			'action'		=> 'asset',
			'tanda'			=> ''
		);
		history("View index PR asset");
		$this->template->set($data);
		$this->template->render('pr');
	}

	public function approval_head()
	{
		$data = array(
			'title'			=> 'Approval PR Asset by Head',
			'action'		=> 'asset',
			'tanda'			=> 'approval_head'
		);
		history('Approval PR Asset by Head');
		$this->template->set($data);
		$this->template->render('approval_pr_head');
	}

	public function approval_cost_control()
	{
		$data = array(
			'title'			=> 'Approval PR Asset by Cost Control',
			'action'		=> 'asset',
			'tanda'			=> 'approval_cost_control'
		);
		history('Approval PR Asset by Cost Control');
		$this->template->set($data);
		$this->template->render('approval_pr_cost_control');
	}

	public function approval_management()
	{
		$data = array(
			'title'			=> 'Approval PR Asset by Management',
			'action'		=> 'asset',
			'tanda'			=> 'approval_management'
		);
		history('Approval PR Asset by Management');
		$this->template->set($data);
		$this->template->render('approval_pr_management');
	}

	public function add_pr()
	{
		if ($this->input->post()) {
			$data = $this->input->post();
			$code_plan 	= $data['code_plan'] ?? null;
			$qty_rev 	= $data['qty_rev'] ?? null;
			$nil_pr 	= $data['nil_pr'] ?? null;
			$tgl_butuh 	= $data['tgl_butuh'] ?? null;
			if (!is_string($code_plan) || $code_plan === '' || !is_scalar($qty_rev) || !is_numeric($qty_rev) || !is_scalar($nil_pr) || !is_numeric($nil_pr)
				|| !is_string($tgl_butuh) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_butuh)) {
				return $this->reject('Data tidak valid.', 'invalid_input');
			}

			$get_asset = $this->db->query("SELECT * FROM asset_planning WHERE code_plan=? LIMIT 1", array($code_plan))->result();
			if (!$get_asset) {
				return $this->reject('Data tidak valid.', 'not_found');
			}

			$Ym = date('y');
			$qIPP			= "SELECT MAX(no_pr) as maxP FROM tran_pr_header WHERE no_pr LIKE 'PRA" . $Ym . "%' ";
			$resultIPP		= $this->db->query($qIPP)->result_array();
			$angkaUrut2		= $resultIPP[0]['maxP'];
			$urutan2		= (int)substr($angkaUrut2, 5, 4);
			$urutan2++;
			$urut2			= sprintf('%04s', $urutan2);
			$no_pr			= "PRA" . $Ym . $urut2;
			$this->auditData['id'] = $no_pr;

			$ArrHeader = array(
				'no_pr' => $no_pr,
				'category' => 'asset',
				'tgl_pr'	=> date('Y-m-d'),
				'no_coa' => $get_asset[0]->no_coa,
				'nm_coa' => $get_asset[0]->nm_coa,
				'created_by' => $this->auth->user_id(),
				'created_date' => date('Y-m-d H:i:s')
			);

			$ArrDetail = array(
				'no_pr' => $no_pr,
				'category' => 'asset',
				'tgl_pr'	=> date('Y-m-d'),
				'id_barang' => $code_plan,
				'nm_barang' => $get_asset[0]->nama_asset,
				'qty' => $qty_rev,
				'satuan' => '21',
				'nilai_pr' => $nil_pr,
				'tgl_dibutuhkan' => $tgl_butuh,
				'created_by' => $this->auth->user_id(),
				'created_date' => date('Y-m-d H:i:s')
			);

			$ArrUpdate = array(
				'no_pr' => $no_pr
			);
			if (!$this->beginWrite()) {
				return print json_encode(array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0));
			}
			$this->db->insert('tran_pr_header', $ArrHeader);
			$this->db->insert('tran_pr_detail', $ArrDetail);

			$this->db->where('code_plan', $code_plan);
			$this->db->update('asset_planning', $ArrUpdate);
			if (!$this->finishWrite()) {
				$Arr_Data	= array(
					'pesan'		=> 'Save process failed. Please try again later ...',
					'status'	=> 0
				);
			} else {
				$Arr_Data	= array(
					'pesan'		=> 'Save process success. Thanks ...',
					'status'	=> 1,
					'id_pr' => $no_pr
				);
				history('Create PR asset ' . $no_pr);
			}
			echo json_encode($Arr_Data);
		} else {
			$data = array(
				'title'			=> 'Add PR Assets',
				'action'		=> 'asset'
			);
			$this->template->set($data);
			$this->template->render('add_pr');
		}
	}

	public function upload_dokumen_pendukung()
	{
		$post = $this->input->post();
		$id_pr = $post['id_pr'] ?? null;
		// Hanya PR yang baru dibuat user ini lewat add_pr dan belum diproses.
		$header = $this->ownDraftPr($id_pr);
		if (!$header || !empty($header->dokumen_pendukung)) {
			return $this->reject('Data tidak valid.', 'invalid_input');
		}
		$this->auditData['id'] = $id_pr;

		$config['upload_path'] = './assets/pr/';
		$config['allowed_types'] = 'pdf|doc|docx|xls|xlsx|jpg|jpeg|png|zip';
		$config['remove_spaces'] = TRUE;
		$config['encrypt_name'] = TRUE;

		$file_name = '';
		$this->load->library('upload');
		$this->upload->initialize($config);
		if ($this->upload->do_upload('dokumen_pendukung')) {
			$uploadData = $this->upload->data();
			$file_name = $uploadData['file_name'];
			$valid_upload = 1;
		} else {
			$valid_upload = 0;
		}

		if (!$this->beginWrite()) {
			return print json_encode(array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0, 'id_pr' => $id_pr));
		}
		if ($valid_upload == 1) {
			$this->db->update('tran_pr_header', array('dokumen_pendukung' => $file_name), array('no_pr' => $id_pr));
			$ok = $this->finishWrite();
			echo json_encode($ok
				? array('pesan' => 'Save process success. Thanks ...', 'status' => 1)
				: array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0, 'id_pr' => $id_pr));
			return;
		}
		// Upload gagal: PR yang baru dibuat dibatalkan dan klien diberi tahu.
		$this->db->delete('tran_pr_header', array('no_pr' => $id_pr));
		$this->db->delete('tran_pr_detail', array('no_pr' => $id_pr));
		$this->db->update('asset_planning', array('no_pr' => null), array('no_pr' => $id_pr));
		$this->auditReason = 'upload_failed';
		if ($this->db->trans_status() === false || !$this->db->trans_commit()) {
			$this->auditReason = 'commit_failed';
			$this->db->trans_rollback();
		}
		echo json_encode(array('pesan' => 'Upload dokumen gagal.', 'status' => 0, 'id_pr' => $id_pr));
	}

	public function get_data_json_pr_asset()
	{

		$requestData	= $this->normalizeTable($_REQUEST, 5);
		$fetch			= $this->query_data_json_pr_asset(
			$requestData['tanda'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$tanda = $requestData['tanda'];

			if (empty($tanda)) {
				$nestedData 	= array();
				$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
				$nestedData[]	= "<div align='center'><span class='no-pr'>" . strtoupper($row['no_pr']) . "</span></div>";
				$nestedData[]	= "<div align='left' class='proj'>" . strtoupper($row['nm_barang']) . "</div>";
				$nestedData[]	= "<div align='left' class='dept'>" . strtoupper($row['nm_dept']) . "</div>";
				$nestedData[]	= "<div align='center' class='pic'>" . ($row['dibuat_oleh'] ?? '-') . "</div>";
				$nestedData[]	= "<div align='center'>" . date('d M Y H:i', strtotime($row['created_date'])) . "</div>";
				$nestedData[]	= "<div class='progress-cell'>" . render_pr_progress_cell('asset', (object)$row) . "</div>";

				$btn_view = "<a href='" . base_url('pr_asset/view/' . $row['id']) . "' class='opt-btn b-view' title='Detail' style='display:inline-flex;'><i class='fa fa-eye'></i></a>";
				$btn_print = "<a href='" . base_url('pr_asset/print_pr_asset/' . $row['no_pr']) . "' target='_blank' class='opt-btn b-print' title='Print' style='display:inline-flex;'><i class='fa fa-print'></i></a>";

				$nestedData[]	= "<div align='center'><div class='opts' style='justify-content:center;'>" . $btn_view . " " . $btn_print . (function_exists('activity_history_link') ? activity_history_link($row['no_pr']) : '') . "</div></div>";
				$data[] = $nestedData;
			} else {
				$nestedData 	= array();
				$nestedData[]	= "<div class='prt_" . $nomor . "' align='center'>" . $nomor . "</div><script type='text/javascript'>$('.prt_" . $nomor . "').parent().parent().attr('id','" . $nomor . "');</script>";
				$nestedData[]	= "<div align='center'>" . strtoupper($row['no_pr']) . "</div>";
				$nestedData[]	= "<div align='center'>" . date('d M Y', strtotime($row['tgl_pr'])) . "</div>";
				$nestedData[]	= "<div align='left'>" . strtoupper($row['nm_barang']) . "</div>";
				$nestedData[]	= "<div align='center'>" . $row['dibuat_oleh'] . "</div>";
				$nestedData[]	= "<div align='center'>" . date('d M Y', strtotime($row['created_date'])) . "</div>";

				$approve_stat = 0;

				if (
					($row['app_status_1'] == '' || $row['app_status_1'] == null) &&
					($row['app_status_2'] == '' || $row['app_status_2'] == null) &&
					($row['app_status_3'] == '' || $row['app_status_3'] == null)
				) {
					$status = 'Waiting Approval';
					$color = 'blue';
				}
				if (
					$row['app_status_1'] == 'D' ||
					$row['app_status_2'] == 'D' ||
					$row['app_status_3'] == 'D'
				) {
					$status = 'Rejected';
					$color = 'red';
				}

				if (
					$row['app_status_3'] == 'Y'
				) {
					$status = 'Approved';
					$color = 'green';

					$approve_stat = 1;
				}
				$nestedData[]	= "<div align='left'><span class='badge bg-" . $color . "'>" . strtoupper($status) . "</span></div>";

				$print = '';
				$edit = '';
				$view = "<a href='" . base_url('pr_asset/view/' . $row['id']) . "' class='btn btn-sm btn-info'><i class='fa fa-eye'></i></a>";

				$nestedData[]	= "<div align='center'>" . $view . "" . $print . "" . $edit . (function_exists('activity_history_link') ? activity_history_link($row['no_pr']) : '') . "</div>";
				$data[] = $nestedData;

				$tipe_approve = '';
				if ($requestData['tanda'] == 'approval_head') {
					$tipe_approve = 1;
				}
				if ($requestData['tanda'] == 'approval_cost_control') {
					$tipe_approve = 2;
				}
				if ($requestData['tanda'] == 'approval_management') {
					$tipe_approve = 3;
				}

				//detail
				$nestedData2 	= array();
				$nestedData2[]	= "<div class='prtCh_" . $nomor . "' align='center'></div>";
				$nestedData2[]	= "<div align='right'><b>COA</b><br>" . strtoupper($row['no_coa'] . ' - ' . $row['nm_coa']) . "</div>";
				$nestedData2[]	= "<div align='right'><b>QTY BARANG</b><br>" . number_format($row['qty']) . "</div>";
				$nestedData2[]	= "<div align='right'><b>NILAI PR</b></br>" . number_format($row['nilai_pr']) . "</div>";
				$nestedData2[]	= "<div align='right'><b>TGL DIBUTUHKAN</b></br>" . date('d F Y', strtotime($row['tgl_dibutuhkan'])) . "</div>";
				$approve = "<button type='button' class='btn btn-sm btn-success approve' title='Approve' data-id='" . $nomor . "' data-tipe_approve='" . $tipe_approve . "' data-role='qtip'><i class='fa fa-check'></i></button>";

				$app_by = '';
				$app_date = '';
				if (!empty($row['app_reason_1'])) {
					$app_reason = $row['app_reason_1'];
					$app_date = date('d-M-Y H:i:s', strtotime($row['app_date_1']));

					$get_create_by = $this->db->get_where('users', ['id_user' => $row['app_by_1']])->row();
					if (!empty($get_create_by)) {
						$app_by = $get_create_by->nm_lengkap;
					}
				} else if (!empty($row['app_reason_2'])) {
					$app_reason = $row['app_reason_2'];
					$app_date = date('d-M-Y H:i:s', strtotime($row['app_date_2']));

					$get_create_by = $this->db->get_where('users', ['id_user' => $row['app_by_2']])->row();
					if (!empty($get_create_by)) {
						$app_by = $get_create_by->nm_lengkap;
					}
				} else if (!empty($row['app_reason_3'])) {
					$app_reason = $row['app_reason_3'];
					$app_date = date('d-M-Y H:i:s', strtotime($row['app_date_3']));

					$get_create_by = $this->db->get_where('users', ['id_user' => $row['app_by_3']])->row();
					if (!empty($get_create_by)) {
						$app_by = $get_create_by->nm_lengkap;
					}
				} else {
					$app_reason = 'tidak ada';
				}
				$sts_app = "";
				$sts_by = "";
				if ($row['app_status_1'] !== '' || $row['app_status_2'] !== '' || $row['app_status_3'] !== '') {
					$sts_app = "<b>" . $status . " REASON</b><br>" . ucfirst($app_reason);
					$sts_by = "<b>" . $status . " BY</b><br>" . ucfirst($app_by . " (" . $app_date . ")");
				}

				$nestedData2[]	= "<div align='right'><b>ACTION</b></br>
									<select id='action_" . $nomor . "' class='form-control input-sm chosen-select' style='width:100%;'>
										<option value='Y'>APPROVE</option>
										<option value='D'>REJECT</option>
									</select>
									</div>";
				$nestedData2[]	= "<div align='right'><b>REASON REJECT</b></br>
									<input type='input' id='reason_" . $nomor . "' class='form-control input-sm text-left' style='width:100%;' placeholder='Reason'>
									<input type='hidden' id='no_pr_" . $nomor . "' class='form-control input-sm' value='" . $row['no_pr'] . "'>
									</div>";
				$nestedData2[]	= "<div align='center'><br>" . $approve . "</div>";
				$data[] = $nestedData2;
			}

			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data
		);

		echo json_encode($json_data);
	}

	public function query_data_json_pr_asset($tanda, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{
		if (empty($tanda)) {
			$is_admin = $this->auth->is_admin();
			$user_id  = $this->auth->user_id();
			$where_user = "";
			if (!$is_admin) {
				$where_user = " AND b.created_by = " . $this->db->escape($user_id);
			}

			$where_search = "";
			if (!empty($like_value)) {
				$esc = $this->db->escape_like_str($like_value);
				$where_search = " AND (
					b.no_pr LIKE '%" . $esc . "%'
					OR a.nm_barang LIKE '%" . $esc . "%'
					OR c.nm_lengkap LIKE '%" . $esc . "%'
					OR dept.name LIKE '%" . $esc . "%'
					OR msdept.nama LIKE '%" . $esc . "%'
				)";
			}

			$sql = "
				SELECT
					b.id,
					b.no_pr,
					b.tgl_pr,
					b.category,
					b.created_by,
					b.created_date,
					b.app_status_1,
					b.app_reason_1,
					b.app_by_1,
					b.app_date_1,
					b.app_status_2,
					b.app_reason_2,
					b.app_by_2,
					b.app_date_2,
					b.app_status_3,
					b.app_reason_3,
					b.app_by_3,
					b.app_date_3,
					b.metode_pembelian,
					b.dokumen_pendukung,
					b.close_pr,
					GROUP_CONCAT(DISTINCT a.nm_barang SEPARATOR ', ') as nm_barang,
					c.nm_lengkap as dibuat_oleh,
					COALESCE(dept.name, msdept.nama, '-') as nm_dept,
					GROUP_CONCAT(DISTINCT kb.no_doc SEPARATOR ', ') as no_doc_kasbon,
					MAX(kb.status) as kasbon_status,
					MAX(kb.sts_finance) as kasbon_sts_finance,
					MAX(kb.sts_reject) as kasbon_sts_reject,
					MAX(kb.st_reject) as kasbon_reject_reason,
					GROUP_CONCAT(DISTINCT np.no_non_po SEPARATOR ', ') as no_doc_non_po,
					MAX(pa_np.tgl_bayar) as tgl_bayar_dp,
					MAX(CASE WHEN pa_np.status = 2 OR np.sts = '2' THEN 1 ELSE 0 END) as dp_paid,
					GROUP_CONCAT(DISTINCT po.no_po SEPARATOR ', ') as no_doc_po,
					MAX(po.status) as po_status,
					MAX(CASE WHEN po.reject_reason IS NOT NULL AND po.reject_reason != '' THEN 1 ELSE 0 END) as po_rejected
				FROM
					tran_pr_header b
					LEFT JOIN tran_pr_detail a ON a.no_pr = b.no_pr AND a.category = 'asset'
					LEFT JOIN users c ON c.id_user = b.created_by
					LEFT JOIN departments dept ON dept.id = c.department_id
					LEFT JOIN ms_department msdept ON msdept.id = c.department_id
					LEFT JOIN tr_pr_detail_kasbon pdk ON pdk.no_pr = b.no_pr
					LEFT JOIN tr_kasbon kb ON kb.no_doc = pdk.id_kasbon OR kb.id_pr = b.no_pr
					LEFT JOIN tr_pr_non_po np ON np.no_pr = b.no_pr AND np.jenis_pr = 'pr asset'
					LEFT JOIN payment_approve pa_np ON pa_np.no_doc = np.no_non_po AND pa_np.status = 2
					LEFT JOIN tr_purchase_order po ON po.no_pr = b.no_pr
				WHERE b.category = 'asset' " . $where_user . $where_search . "
				GROUP BY b.no_pr
			";

			$data['totalData'] = $this->db->query($sql)->num_rows();
			$data['totalFiltered'] = $this->db->query($sql)->num_rows();

			$columns_order_by = array(
				0 => 'b.id',
				1 => 'b.no_pr',
				2 => 'a.nm_barang',
				3 => 'dept.name',
				4 => 'c.nm_lengkap',
				5 => 'b.created_date',
			);

			$order_col = $columns_order_by[$column_order] ?? 'b.created_date';
			$order_dir = (strtolower($column_dir) === 'asc') ? 'ASC' : 'DESC';
			$sql .= " ORDER BY " . $order_col . " " . $order_dir . " ";
			if ($limit_length != -1 && $limit_length !== null) {
				$sql .= " LIMIT " . intval($limit_start) . " ," . intval($limit_length) . " ";
			}

			$data['query'] = $this->db->query($sql);
			return $data;
		}

		$where = '';
		if (!empty($tanda)) {
			if ($tanda == 'approval_head') {
				$where = " AND (b.app_status_1 = '' OR b.app_status_1 IS NULL)";
			}
			if ($tanda == 'approval_cost_control') {
				$where = " AND b.app_status_1 = 'Y' AND (b.app_status_2 = '' OR b.app_status_2 IS NULL)";
			}
			if ($tanda == 'approval_management') {
				$where = " AND b.app_status_3 IS NULL";
			}
		}

		$sql = "
			SELECT
				(@row:=@row+1) AS nomor,
				a.*,
				b.app_status_1,
				b.app_status_2,
				b.app_status_3,
				b.no_coa,
				b.nm_coa,
				c.nm_lengkap as dibuat_oleh
			FROM
				tran_pr_detail a 
				LEFT JOIN tran_pr_header b ON a.no_pr = b.no_pr
				LEFT JOIN users c ON c.id_user = b.created_by,
				(SELECT @row:=0) r
		    WHERE  1=1 " . $where . " AND a.category = 'asset' AND (
				a.id LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_barang LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR c.nm_lengkap LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'id'
		);

		$sql .= " ORDER BY " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		// length -1 = pilihan "tampilkan semua" DataTables
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function get_data_json_add_pr_asset()
	{

		$requestData	= $this->normalizeTable($_REQUEST, 3);
		$fetch			= $this->query_data_json_add_pr_asset(
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$this->hris->select('a.id, a.name as nm_dept, b.name as nm_comp');
			$this->hris->from('departments a');
			$this->hris->join('companies b', 'b.id = a.company_id', 'left');
			$this->hris->where('a.id', $row['id_dept']);
			$get_department = $this->hris->get()->row();

			$nm_dept = (!empty($get_department)) ? $get_department->nm_dept : '';
			$nm_comp = (!empty($get_department)) ? $get_department->nm_comp : '';

			$nestedData 	= array();
			$nestedData[]	= "<div class='prt_" . $nomor . "' align='center'>" . $nomor . "</div><script type='text/javascript'>$('.prt_" . $nomor . "').parent().parent().attr('id','" . $nomor . "');</script>";
			$nestedData[]	= "<div align='left'>" . strtoupper($row['nama_asset'] ?? '') . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper($nm_dept . ' - ' . $nm_comp) . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['qty'] . "</div>";
			$nestedData[]	= "<div align='center'>" . strtolower($row['nm_user'] ?? '') . "</div>";
			$nestedData[]	= "<div align='center'>" . (!empty($row['app_date']) ? date('d M Y', strtotime($row['app_date'])) : '') . "</div>";

			$view = "<button type='button' class='btn btn-sm btn-primary look_hide' title='Look and Hide' data-id='" . $nomor . "' data-role='qtip'><i class='fa fa-plus'></i></button>";

			$nestedData[]	= "<div align='center'>" . $view . "</div>";

			$data[] = $nestedData;


			//detail
			$nestedData2 	= array();
			$nestedData2[]	= "<div class='prtCh_" . $nomor . "' align='center'></div><script type='text/javascript'>$('.prtCh_" . $nomor . "').parent().parent().attr('class','child-" . $nomor . "');$('.child-" . $nomor . "').hide()</script>"; //$('.prtCh_".$nomor."').parent().parent().attr('height','200px');
			$nestedData2[]	= "<div align='right'><b>BUDGET</b><br>" . number_format($row['budget']) . "<br><b>SISA BUDGET PO</b><br>" . number_format($row['budget_po']) . "<br><b>SISA BUDGET PR</b></br>" . number_format($row['budget_pr']) . "</div>";
			$nestedData2[]	= "<div align='right'><b>RENCANA BELI</b><br>" . date('F Y', strtotime($row['tahun'] . '-' . $row['bulan'] . '-01')) . "<br><b>KETERANGAN</b><br>" . strtoupper($row['keterangan']) . "<br><b>COA</b><br>" . strtoupper($row['no_coa'] . ' - ' . $row['nm_coa']) . "</div>";
			$nestedData2[]	= "<div align='right'><b>QTY</b><input type='text' id='qty_rev_" . $nomor . "' class='form-control input-sm text-center maskM' placeholder='Qty Rev' value='" . number_format($row['qty']) . "' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero='' readonly></div>";
			$nestedData2[]	= "<div align='right'><b>NILAI PR</b><input type='text' id='nil_pr_" . $nomor . "' class='form-control input-sm text-right maskM' placeholder='Nilai PR' value='" . number_format($row['budget']) . "' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero='' readonly></div>";
			$nestedData2[]	= "<div align='right'>
			<b>TGL DIBUTUHKAN</b>
								<input type='date' class='form-control input-sm text-center' id='tgl_butuh_" . $nomor . "'>
								<input type='hidden' id='code_plan_" . $nomor . "' class='form-control input-sm' value='" . $row['code_plan'] . "'>
								<br>
								<b>DOKUMEN PENDUKUNG</b>
								<input type='file' class='form-control input-sm' name='dokumen_pendukung' id='dokumen_pendukung_" . $nomor . "'>
								</div>
								<style>.datepicker{cursor:pointer;}</style>
								";
			$app = "<button type='button' class='btn btn-sm btn-success add_pr' title='Tambahkan PR' data-id='" . $nomor . "' data-role='qtip'><i class='fa fa-check'></i></button>";

			$nestedData2[]	= "<div align='center' style='vertical-align:middle;'><br>" . $app . "</div>";

			$data[] = $nestedData2;

			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data
		);

		echo json_encode($json_data);
	}

	public function query_data_json_add_pr_asset($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$sql = "
			SELECT
				a.*,
				b.nm_lengkap as nm_user
			FROM
				asset_planning a
			LEFT JOIN users b ON b.id_user = a.app_by 
		    WHERE  a.deleted='N' AND a.status='Y' AND a.no_pr IS NULL AND (
				a.id LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'nama_asset',
			2 => 'nm_dept',
			3 => 'nm_costcenter'
		);

		$sql .= " ORDER BY " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function approve_pr()
	{
		$data = $this->input->post();
		$no_pr 		= $data['no_pr'] ?? null;
		$action 	= $data['action'] ?? null;
		$tipe_approve = $data['tipe_approve'] ?? null;
		$reason 	= $data['reason'] ?? '';
		// Level menentukan nama kolom yang ditulis, jadi harus 1/2/3 dan sudah dicek izinnya oleh controller.
		if (!in_array($tipe_approve, array('1', '2', '3', 1, 2, 3), true) || !in_array($action, array('Y', 'D'), true)
			|| !is_string($no_pr) || $no_pr === '' || !is_string($reason)) {
			return $this->reject('Data tidak valid.', 'invalid_input');
		}
		$tipe_approve = (string) $tipe_approve;
		$this->auditData['id'] = $no_pr;
		$this->auditData['level'] = $tipe_approve;
		$this->auditData['action'] = $action === 'Y' ? 'approve' : 'reject';
		if (!$this->db->get_where('tran_pr_header', array('no_pr' => $no_pr, 'category' => 'asset'))->row()) {
			return $this->reject('Data tidak valid.', 'not_found');
		}
		$reason = strtolower($reason);

		$ArrUpdate = array(
			'app_status_' . $tipe_approve => $action,
			'app_reason_' . $tipe_approve => $reason,
			'app_by_' . $tipe_approve => $this->auth->user_id(),
			'app_date_' . $tipe_approve => date('Y-m-d H:i:s')
		);
		if (!$this->beginWrite()) {
			return print json_encode(array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0));
		}
		$this->db->where('no_pr', $no_pr);
		$this->db->update('tran_pr_header', $ArrUpdate);

		$this->db->where('no_pr', $no_pr);
		$this->db->update('tran_pr_detail', $ArrUpdate);
		if (!$this->finishWrite()) {
			$Arr_Data	= array(
				'pesan'		=> 'Save process failed. Please try again later ...',
				'status'	=> 0
			);
		} else {
			$Arr_Data	= array(
				'pesan'		=> 'Save process success. Thanks ...',
				'status'	=> 1
			);
			history('Approve PR asset ' . $no_pr);
		}
		echo json_encode($Arr_Data);
	}

	public function data_side_depreciation()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		$Arr_Akses			= getAcccesmenu($controller);
		$requestData	= $this->normalizeTable($_REQUEST, 9);
		// Nilai berikut disambung ke SQL; nilai tidak sah dikosongkan.
		$requestData['kdcab'] = (is_string($requestData['kdcab'] ?? null) && preg_match('/^[A-Za-z0-9_-]{0,20}$/', $requestData['kdcab'])) ? $requestData['kdcab'] : '';
		$requestData['kategori'] = (is_string($requestData['kategori'] ?? null) && ctype_digit($requestData['kategori'])) ? $requestData['kategori'] : '0';
		$requestData['bulan'] = (is_string($requestData['bulan'] ?? null) && preg_match('/^\d{1,2}$/', $requestData['bulan'])) ? $requestData['bulan'] : '0';
		$requestData['tahun'] = (is_string($requestData['tahun'] ?? null) && preg_match('/^\d{1,4}$/', $requestData['tahun'])) ? $requestData['tahun'] : '0';
		$requestData['tgl'] = (is_string($requestData['tgl'] ?? null) && preg_match('/^[0-9-]{0,10}$/', $requestData['tgl'])) ? $requestData['tgl'] : '0';
		$fetch			= $this->query_depreciation(
			$requestData['kdcab'],
			$requestData['tgl'],
			$requestData['kategori'],
			$requestData['bulan'],
			$requestData['tahun'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];
		$query2			= $fetch['query2'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		$sumx	= 0;
		$GET_DEPRESIASI = get_valueDepresiasi();
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}
			$UNIQ = $row['kd_asset'] . '-' . $requestData['bulan'] . $requestData['tahun'];
			$KEL_PENYUSUTAN = (!empty($row['no_perkiraan'])) ? strtoupper($row['no_perkiraan'] . ' | ' . $row['ket_coa']) : '';

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['kd_asset'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['nm_asset'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['tgl_perolehan'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['nm_category'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . $KEL_PENYUSUTAN . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['cost_center'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['depresiasi'] . " Year</div>";
			$SISA_NILAI 	= ($row['penyusutan'] == 'N') ? $row['nilai_asset'] : $row['sisa_nilai'];

			$TGL_PEROLEHAN 	= date('Y-m-01', strtotime($row['tgl_perolehan']));
			$DEPRESIASI_BLN = $row['depresiasi'] * 12;
			$TGL_LAST_DEPT	= date('Ym', strtotime('+' . $DEPRESIASI_BLN . ' month', strtotime($TGL_PEROLEHAN)));
			$TGL_NOW 		= $requestData['tahun'] . $requestData['bulan'];
			$TGL_NOW_DATE 	= date('Y-m-01', strtotime($requestData['tahun'] . '-' . $requestData['bulan'] . '-01'));
			$DEPRESIASI = 0;
			if ($TGL_LAST_DEPT > $TGL_NOW and $TGL_PEROLEHAN <= $TGL_NOW_DATE) {
				$DEPRESIASI = (!empty($GET_DEPRESIASI[$UNIQ])) ? $GET_DEPRESIASI[$UNIQ] : 0;
			}

			$nestedData[]	= number_format($row['nilai_asset']);
			$nestedData[]	= number_format($DEPRESIASI);
			// $nestedData[]	= number_format($row['nilai_asset'] - $SISA_NILAI);
			$nestedData[]	= number_format($row['total_depresiasi']);
			$nestedData[]	= number_format($SISA_NILAI);

			$nestedData[]	= "<div align='center'>
									<button type='button' class='btn btn-sm btn-warning detail' title='Detail' data-id='" . $row['id'] . "' data-role='qtip'><i class='fa fa-eye'></i></button>
								</div>";
			$data[] = $nestedData;
			$urut1++;
			$urut2++;
		}

		$totalAset = 0;
		$totalSusut = 0;
		$totalSisa = 0;
		$totalSusutnew = 0;
		foreach ($query2->result_array() as $row) {

			$UNIQ = $row['kd_asset'] . '-' . $requestData['bulan'] . $requestData['tahun'];

			$SISA_NILAI 	= ($row['penyusutan'] == 'N') ? $row['nilai_asset'] : $row['sisa_nilai'];
			if (intval($requestData['bulan']) >= 4  and intval($requestData['tahun']) >= 2022 and $row['kd_asset'] == 'ORI-22000000-000122') {
				//$SISA_NILAI = $SISA_NILAI + 29887;
			}

			$TGL_PEROLEHAN 	= date('Y-m-01', strtotime($row['tgl_perolehan']));
			$DEPRESIASI_BLN = $row['depresiasi'] * 12;
			$TGL_LAST_DEPT	= date('Ym', strtotime('+' . $DEPRESIASI_BLN . ' month', strtotime($TGL_PEROLEHAN)));
			$TGL_NOW 		= $requestData['tahun'] . $requestData['bulan'];
			$TGL_NOW_DATE 	= date('Y-m-01', strtotime($requestData['tahun'] . '-' . $requestData['bulan'] . '-01'));
			$DEPRESIASI = 0;
			if ($TGL_LAST_DEPT > $TGL_NOW and $TGL_PEROLEHAN <= $TGL_NOW_DATE) {
				// $DEPRESIASI = $row['value'];
				$DEPRESIASI = (!empty($GET_DEPRESIASI[$UNIQ])) ? $GET_DEPRESIASI[$UNIQ] : 0;
			}

			$NilaiAsset = $row['nilai_asset'];
			$NilaiDeps 	= $DEPRESIASI;
			$TotalDeps 	= $row['total_depresiasi'];
			$SisaNilai 	= $SISA_NILAI;

			$totalAset += $NilaiAsset;
			$totalSusut += $NilaiDeps;
			$totalSisa += $SisaNilai;
			$totalSusutnew += $TotalDeps;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data,
			"recordsAset"		=> intval($totalAset),
			"recordsSusut"		=> intval($totalSusut),
			//			"recordsSusutAk"	=> intval($totalAset-$totalSisa),
			"recordsSusutAk"	=> intval($totalSusutnew),
			"recordsSisa"		=> intval($totalSisa)
		);

		echo json_encode($json_data);
	}

	public function query_depreciation($kdcab, $tgl, $kategori, $bulan, $tahun, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where_kdcab = "";
		if (!empty($kdcab)) {
			$where_kdcab = " AND a.kdcab = '" . $kdcab . "' ";
		}

		$where_kategori = "";
		$where_kategori2 = "";
		if ($kategori != '0') {
			$where_kategori = " AND a.category = '" . $kategori . "' ";
			$where_kategori2 = " AND c.category = '" . $kategori . "' ";
		}

		$WHERE_PERIODE = "AND (b.flag='N' OR b.flag='X')";
		$WHERE_PERIODE2 = "AND (b.flag='N' OR b.flag='X')";
		if ($bulan != '0' and $tahun != '0') {
			//			$WHERE_PERIODE = "AND CONCAT(b.tahun,'-',b.bulan,'-01') > '".$tahun."-".$bulan."-01'";
			$WHERE_PERIODE2 = "AND CONCAT(b.tahun,'-',b.bulan,'-01') <= '" . $tahun . "-" . $bulan . "-01'";
		}

		if ($bulan != '0' and $tahun != '0') {
			$sql = "
					SELECT
						a.id,
						a.kd_asset,
						a.nm_asset,
						a.category,
						a.penyusutan,
						c.nm_category,
						a.nilai_asset,
						a.depresiasi,
						a.`value`,
						(SELECT SUM(b.nilai_susut) FROM asset_generate b WHERE a.kd_asset = b.kd_asset AND a.deleted = 'N' " . $WHERE_PERIODE . ") as sisa_nilai,
						(SELECT SUM(b.nilai_susut) FROM asset_generate b WHERE a.kd_asset = b.kd_asset AND a.deleted = 'N' AND b.flag='Y' " . $WHERE_PERIODE2 . ") as total_depresiasi,
						a.department,
						a.kdcab,
						a.cost_center,
						a.tgl_perolehan,
						d.coa AS no_perkiraan,
						d.keterangan AS ket_coa
					FROM
						asset a 
						LEFT JOIN asset_category c ON a.category = c.id
						LEFT JOIN asset_coa d ON a.id_coa = d.id
					WHERE 1=1
						AND a.deleted_date IS NULL
						" . $where_kdcab . "
						" . $where_kategori . "
						AND (
							a.nm_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
							OR a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
							OR a.kd_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						)
					GROUP BY a.kd_asset
				";
		} else {
			$sql = "
					SELECT
						a.id,
						a.kd_asset,
						a.nm_asset,
						a.category,
						a.penyusutan,
						c.nm_category,
						a.nilai_asset,
						a.depresiasi,
						a.`value`,
						b.sisa_nilai as sisa_nilai,
						(a.nilai_asset - b.sisa_nilai) as total_depresiasi,
						a.department,
						a.kdcab,
						a.cost_center,
						a.tgl_perolehan,
						d.coa AS no_perkiraan,
						d.keterangan AS ket_coa
					FROM
						asset a 
						LEFT JOIN asset_nilai b ON a.kd_asset = b.kd_asset
						LEFT JOIN asset_category c ON a.category = c.id
						LEFT JOIN asset_coa d ON a.id_coa = d.id
					WHERE 1=1
						AND a.deleted_date IS NULL
						" . $where_kdcab . "
						" . $where_kategori . "
						AND (
							a.nm_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
							OR a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
							OR a.kd_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						)
				";
		}

		$data['query2'] = $this->db->query($sql);
		$data['totalData'] 	= $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'id',
			1 => 'kd_asset',
			2 => 'nm_asset',
			3 => 'tgl_perolehan',
			4 => 'nm_category',
			5 => 'd.coa',
			6 => 'depresiasi',
			7 => 'nilai_asset',
			8 => 'value',
			9 => 'sisa_nilai'

		);

		$sql .= " ORDER BY " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	//CATEGORY
	public function get_json_asset_coa()
	{
		$controller		= ucfirst(strtolower($this->uri->segment(1)));
		$Arr_Akses		= getAcccesmenu($controller);
		$requestData	= $this->normalizeTable($_REQUEST, 1);
		$fetch			= $this->get_query_json_asset_coa(
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}
			$status = ($row['status'] == "Y" ? "" : "bg-danger");

			$nestedData 	= array();
			$nestedData[]	= "<div align='center' class='" . $status . "'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='left' class='" . $status . "'>" . strtoupper(strtolower($row['keterangan'])) . "</div>";
			$nestedData[]	= "<div align='left' class='" . $status . "'>" . (($row['coa'])) . "</div>";
			$nestedData[]	= "<div align='left' class='" . $status . "'>" . (($row['coa_kredit'])) . "</div>";

			$edit	= "&nbsp;<button type='button' class='btn btn-sm btn-primary edit' data-code='" . $row['id'] . "' title='Edit Data' data-role='qtip'><i class='fa fa-edit'></i></button>";
			$nestedData[]	= "<div align='left'>
								" . $edit . "
								</div>";
			$data[] = $nestedData;
			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data
		);

		echo json_encode($json_data);
	}

	public function get_query_json_asset_coa($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$sql = "
            SELECT
                (@row:=@row+1) AS nomor,
				a.*
			FROM
                asset_coa a,
                (SELECT @row:=0) r 
            WHERE 
                1=1 AND (
                a.coa LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.keterangan LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.coa_kredit LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData']  = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'keterangan'
		);

		$sql .= " ORDER BY " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function reset_pr_asset()
	{
		$post = $this->input->post();
		$id_pr = $post['id_pr'] ?? null;
		// Hanya membatalkan PR yang baru dibuat user ini dan belum diproses.
		if (!$this->ownDraftPr($id_pr)) {
			return $this->reject('Data tidak valid.', 'invalid_input');
		}
		$this->auditData['id'] = $id_pr;
		if (!$this->beginWrite()) {
			return print json_encode(array('pesan' => 'Reset gagal.', 'status' => 0));
		}

		$this->db->delete('tran_pr_header', ['no_pr' => $id_pr]);
		$this->db->delete('tran_pr_detail', ['no_pr' => $id_pr]);
		$this->db->update('asset_planning', ['no_pr' => null], ['no_pr' => $id_pr]);

		echo json_encode($this->finishWrite()
			? array('pesan' => 'Reset berhasil.', 'status' => 1)
			: array('pesan' => 'Reset gagal.', 'status' => 0));
	}
}
