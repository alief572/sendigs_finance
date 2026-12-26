<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Asset_model extends BF_Model
{

	public function __construct()
	{
		parent::__construct();

		$this->ENABLE_ADD     = has_permission('Assets.Add');
		$this->ENABLE_MANAGE  = has_permission('Assets.Manage');
		$this->ENABLE_VIEW    = has_permission('Assets.View');
		$this->ENABLE_DELETE  = has_permission('Assets.Delete');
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
		// $Arr_Akses			= getAcccesmenu($controller);
		$requestData	= $_REQUEST;
		$fetch			= $this->queryDataJSON(
			preg_match('/^[A-Za-z0-9]{1,10}$/D', (string) ($requestData['kdcab'] ?? '')) ? $requestData['kdcab'] : '',
			'',
			(int) ($requestData['kategori'] ?? 0),
			is_string($requestData['search']['value'] ?? null) ? $requestData['search']['value'] : '',
			(int) ($requestData['order'][0]['column'] ?? 0),
			($requestData['order'][0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc',
			max(0, (int) ($requestData['start'] ?? 0)),
			(int) ($requestData['length'] ?? 10) > 0 ? (int) $requestData['length'] : 10
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];
		$totalAset		= $fetch['totalAset'];
		$totalSusut		= $fetch['totalSusut'];
		$totalSisa		= $fetch['totalSisa'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		$sumx	= 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = max(0, (int) ($requestData['start'] ?? 0));
			$asc_desc       = ($requestData['order'][0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$tgl_perolehan = $row['tgl_perolehan'];
			$start = new DateTime(date('Y-m-d', strtotime('+' . ($row['depresiasi'] * 12) . ' months', strtotime($row['tgl_perolehan']))));
			$end = new DateTime(); // today

			$diff = $start->diff($end);

			// Total month difference (year * 12 + months)
			$month_difference = ($diff->y * 12) + $diff->m;
			if ($end > $start) {
				$month_difference = 0;
			}

			$pembagi = ($month_difference / ($row['depresiasi'] * 12));

			$nilai_akumulasi = ($month_difference < 1) ? $row['nilai_asset'] : ($row['nilai_asset'] * $pembagi);

			$nilai_buku = ($row['nilai_asset'] - $nilai_akumulasi);

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower((string) $row['kd_asset']))) . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower((string) $row['nm_asset']))) . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower((string) $row['nm_category']))) . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['depresiasi'] . " Tahun</div>";
			$nestedData[]	= number_format($row['nilai_asset']);
			$nestedData[]	= number_format($row['value']);
			$nestedData[]	= number_format($nilai_akumulasi);
			$nestedData[]	= number_format($nilai_buku);

			$update = "";
			$delete = "";

			if ($this->ENABLE_MANAGE) {
				$update = "<button type='button' id='edit' class='btn btn-sm btn-success' title='Edit' data-id='" . $row['id'] . "' data-role='qtip'><i class='fa fa-edit'></i></button>";
			}

			$nestedData[]	= "<div align='center'>
									<button type='button' id='detail' class='btn btn-sm btn-primary' title='Detail' data-id='" . $row['id'] . "' data-role='qtip'><i class='fa fa-eye'></i></button>

									" . $update . "
									" . $delete . (function_exists('activity_history_link') ? activity_history_link($row['kd_asset']) : '') . "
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
			"recordsAset"		=> intval($totalAset),
			"recordsSusut"		=> intval($totalSusut),
			"recordsSisa"		=> intval($totalSisa)
		);

		echo json_encode($json_data);
	}

	public function queryDataJSON($kdcab, $tgl, $kategori, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where_kdcab = "";
		if (!empty($kdcab)) {
			$where_kdcab = " AND a.kdcab = '" . $kdcab . "' ";
		}

		$where_kategori = "";
		if (!empty($kategori)) {
			$where_kategori = " AND a.category = '" . $kategori . "' ";
		}

		// $where_tgl = "";
		// if(!empty($tgl)){
		// $ArrEx	= explode('-', $tgl);

		// $where_tgl = " AND a.kdcab = '".$tgl."' ";
		// }

		$sql = "
			SELECT
				a.id,
				a.kd_asset,
				a.nm_asset,
				a.category,
				a.nm_category,
				a.nilai_asset,
				a.depresiasi,
				a.tgl_perolehan,
				a.`value`,
				b.sisa_nilai,
				a.lokasi_asset,
				a.kdcab
			FROM
				asset a 
				LEFT JOIN asset_nilai b ON a.kd_asset = b.kd_asset
			WHERE 1=1
				AND a.deleted = 'N'
				AND (
				a.nm_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.kd_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$Query_Sum	= "SELECT
				SUM(a.nilai_asset) AS total_aset,
				SUM(a.`value`) AS total_susut,
				SUM(b.sisa_nilai) AS total_sisa
			FROM
				asset a LEFT JOIN asset_nilai b ON a.kd_asset = b.kd_asset
			WHERE 1=1
				AND a.deleted = 'N'
				" . $where_kdcab . "
				" . $where_kategori . "
				AND (
				a.nm_asset LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )";
		$Total_Aset = $Total_Susut = $Tota_Sisa	= 0;
		$Hasil_SUM		   = $this->db->query($Query_Sum)->result_array();
		if ($Hasil_SUM) {
			$Total_Aset		= $Hasil_SUM[0]['total_aset'];
			$Total_Susut	= $Hasil_SUM[0]['total_susut'];
			$Tota_Sisa		= $Hasil_SUM[0]['total_sisa'];
		}
		$data['totalData'] 	= $this->db->query($sql)->num_rows();
		$data['totalAset'] 	= $Total_Aset;
		$data['totalSusut'] = $Total_Susut;
		$data['totalSisa'] 	= $Tota_Sisa;
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'id',
			1 => 'kd_asset',
			2 => 'nm_asset',
			3 => 'nm_category',
			4 => 'depresiasi',
			5 => 'nilai_asset',
			6 => 'value',
			7 => 'sisa_nilai'

		);

		$sql .= " ORDER BY " . ($columns_order_by[(int) $column_order] ?? reset($columns_order_by)) . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		$sql .= " LIMIT " . (int) $limit_start . " ," . (int) $limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function get_json_category()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);
		$requestData	= $_REQUEST;
		$fetch			= $this->get_query_json_category(
			is_string($requestData['search']['value'] ?? null) ? $requestData['search']['value'] : '',
			(int) ($requestData['order'][0]['column'] ?? 1),
			($requestData['order'][0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc',
			max(0, (int) ($requestData['start'] ?? 0)),
			(int) ($requestData['length'] ?? 10) > 0 ? (int) $requestData['length'] : 10
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = max(0, (int) ($requestData['start'] ?? 0));
			$asc_desc       = ($requestData['order'][0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower((string) $row['nm_category']))) . "</div>";
			$value = "Active";
			$color = "bg-green";
			if ($row['status'] == 'N') {
				$value = "Not Active";
				$color = "bg-red";
			}
			$nestedData[]	= "<div align='center'><span class='badge " . $color . " '>" . $value . "</span></div>";

			$last_create = (!empty($row['updated_by'])) ? $row['updated_by'] : $row['created_by'];
			$nestedData[]	= "<div align='center'>" . html_escape(strtolower((string) $last_create)) . "</div>";

			$last_date = (!empty($row['updated_date'])) ? $row['updated_date'] : $row['created_date'];
			$nestedData[]	= "<div align='center'>" . date('d-m-Y', strtotime($last_date)) . "</div>";

			$detail		= "";
			$edit		= "";
			$delete		= "";

			// if($Arr_Akses['delete']=='1'){
			$delete	= "&nbsp;<button type='button' class='btn btn-sm btn-danger delete' title='Delete data' data-code='" . $row['id'] . "'><i class='fa fa-trash'></i></button>";
			// }

			// if($Arr_Akses['update']=='1'){
			$edit	= "&nbsp;<button type='button' class='btn btn-sm btn-primary edit' data-code='" . $row['id'] . "' title='Edit Data' data-role='qtip'><i class='fa fa-edit'></i></button>";
			// }
			$nestedData[]	= "<div align='left'>
                                    " . $edit . "
                                    " . $delete . (function_exists('activity_history_link') ? activity_history_link($row['kd_asset']) : '') . "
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

		$sql .= " ORDER BY " . ($columns_order_by[(int) $column_order] ?? reset($columns_order_by)) . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		$sql .= " LIMIT " . (int) $limit_start . " ," . (int) $limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}
}
