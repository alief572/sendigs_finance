<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Accessories_model extends BF_Model
{

	protected $ENABLE_ADD;
	protected $ENABLE_MANAGE;
	protected $ENABLE_VIEW;
	protected $ENABLE_DELETE;

	protected $accounting;

	public function __construct()
	{
		parent::__construct();

		$this->ENABLE_ADD     = has_permission('Master_Indirect.Add');
		$this->ENABLE_MANAGE  = has_permission('Master_Indirect.Manage');
		$this->ENABLE_VIEW    = has_permission('Master_Indirect.View');
		$this->ENABLE_DELETE  = has_permission('Master_Indirect.Delete');

		$this->accounting = $this->load->database('accounting', true);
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

	public function get_data_group($table, $where_field = '', $where_value = '', $where_group = '')
	{
		if ($where_field != '' && $where_value != '') {
			$query = $this->db->group_by($where_group)->get_where($table, array($where_field => $where_value));
		} else {
			$query = $this->db->get($table);
		}

		return $query->result();
	}

	public function get_json_accessories()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);
		$requestData		= $_REQUEST;
		$fetch					= $this->get_query_json_accessories(
			$requestData['id_category'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData			= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query					= $fetch['query'];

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
			$nestedData[]	= "<div align='left'><span class='item-code-badge'>" . html_escape($row['id_stock']) . "</span></div>";
			$nestedData[]	= "<div align='left' style='font-weight: 500; color: #1e3d36;'>" . html_escape(strtoupper(strtolower($row['stock_name']))) . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower($row['nm_category']))) . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower($row['trade_name']))) . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower($row['brand']))) . "</div>";
			$nestedData[]	= "<div align='left'>" . html_escape(strtoupper(strtolower($row['spec']))) . "</div>";

			$status = ($row['status'] == '1') ? 'Aktif' : 'Non-Aktif';
			$badge_class = ($row['status'] == '1') ? 'active' : 'inactive';

			$nestedData[]	= "<div align='center'><span class='status-badge " . $badge_class . "'>" . $status . "</span></div>";

			$last_create = (!empty($row['updated_by'])) ? $row['updated_by'] : $row['created_by'];
			$nestedData[]	= "<div align='left'><span class='text-muted' style='font-size: 12px;'>" . strtolower(get_name('users', 'username', 'id_user', $last_create)) . "</span></div>";

			$last_date = (!empty($row['updated_date'])) ? $row['updated_date'] : $row['created_date'];
			$nestedData[]	= "<div align='center'><span style='font-size: 12px; color: #64748b;'>" . date('d-M-Y H:i', strtotime($last_date)) . "</span></div>";

			$view	= "";
			$edit	= "";
			$delete	= "";

			$view	= "<a href='" . site_url($this->uri->segment(1)) . '/add/' . $row['id'] . "/view' class='btn btn-warning' title='Detail Data' data-toggle='tooltip'><i class='fa fa-eye'></i></a>";
			if ($this->ENABLE_MANAGE) {
				$edit	= "<a href='" . site_url($this->uri->segment(1)) . '/add/' . $row['id'] . "' class='btn btn-primary' title='Edit Data' data-toggle='tooltip'><i class='fa fa-pencil'></i></a>";
			}
			if ($this->ENABLE_DELETE) {
				$delete	= "<button type='button' class='btn btn-danger delete' title='Delete data' data-id='" . $row['id'] . "' data-toggle='tooltip'><i class='fa fa-trash'></i></button>";
			}
			$nestedData[]	= "<div align='center'><div class='table-action-btns'>" . $view . $edit . $delete . (function_exists('activity_history_link') ? activity_history_link($row['stock_name']) : '') . "</div></div>";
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

	public function get_query_json_accessories($id_category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{
		$binds = array();
		$WHERE = '';
		if ((int) $id_category > 0) {
			$WHERE = "AND a.id_category = ?";
			$binds[] = (int) $id_category;
		}
		$like = '%' . $this->db->escape_like_str((string) $like_value) . '%';
		$sql = "SELECT
					(@row:=@row+1) AS nomor,
					a.*,
					b.code AS sat_packing,
					c.code AS sat_unit,
					d.nm_category AS nm_category
				FROM
					accessories a
					LEFT JOIN ms_satuan b ON a.id_unit_gudang=b.id
					LEFT JOIN ms_satuan c ON a.id_unit=c.id
					LEFT JOIN accessories_category d ON a.id_category = d.id,
					(SELECT @row:=0) r
				WHERE 1=1 AND a.deleted_date IS NULL " . $WHERE . " AND (
					a.stock_name LIKE ?
					OR a.id_stock LIKE ?
					OR a.trade_name LIKE ?
					OR a.brand LIKE ?
					OR a.spec LIKE ?
					OR b.code LIKE ?
					OR c.code LIKE ?
					OR d.nm_category LIKE ?
				)
			";
		for ($i = 0; $i < 8; $i++) {
			$binds[] = $like;
		}

		$data['totalData'] = $this->db->query($sql, $binds)->num_rows();
		$data['totalFiltered'] = $data['totalData'];
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'id_stock',
			2 => 'd.nm_category',
			3 => 'stock_name',
			4 => 'trade_name',
			5 => 'brand',
			6 => 'spec',
			7 => 'status'
		);
		$order_col = isset($columns_order_by[(int) $column_order]) ? $columns_order_by[(int) $column_order] : 'nomor';
		$order_dir = (strtolower((string) $column_dir) === 'desc') ? 'DESC' : 'ASC';

		$sql .= " ORDER BY a.id DESC, " . $order_col . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int) $limit_start . " ," . (int) $limit_length . " ";

		$data['query'] = $this->db->query($sql, $binds);
		return $data;
	}

	public function get_json_unit()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);
		$requestData		= $_REQUEST;
		$fetch					= $this->get_query_json_unit(
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData			= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query					= $fetch['query'];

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
			$nestedData[]	= "<div align='left'>" . strtoupper(strtolower($row['code'])) . "</div>";
			$last_create = (!empty($row['updated_by'])) ? $row['updated_by'] : $row['created_by'];
			$nestedData[]	= "<div align='left'>" . strtolower(get_name('users', 'username', 'id_user', $last_create)) . "</div>";

			$last_date = (!empty($row['updated_date'])) ? $row['updated_date'] : $row['created_date'];
			$nestedData[]	= "<div align='center'>" . date('d-m-Y H:i:s', strtotime($last_date)) . "</div>";
			$edit	= "";
			$delete	= "";
			$print	= "";
			$approve = "";
			$download = "";
			// if(getStatus($row['project_code']) == 'WAITING ESTIMATION PROJECT'){
			// 	if($Arr_Akses['update']=='1'){
			$edit	= "&nbsp;<button data-id='" . $row['id'] . "' class='btn btn-sm btn-primary edit' title='Edit Data' data-role='qtip'><i class='fa fa-edit'></i></button>";
			// 	}
			// 	if($Arr_Akses['approve']=='1'){
			// 		$approve	= "&nbsp;<button type='button' class='btn btn-sm btn-success approve' title='Request Approval' data-project_code='".$row['project_code']."'><i class='fa fa-check'></i></button>";
			// 	}
			// 	if($Arr_Akses['delete']=='1'){
			$delete	= "&nbsp;<button type='button' class='btn btn-sm btn-danger delete' title='Delete data' data-id='" . $row['id'] . "'><i class='fa fa-trash'></i></button>";
			// 	}
			// }
			// if($Arr_Akses['download']=='1'){
			// 	// $print	= "<a href='".site_url($this->uri->segment(1).'/print_bq/'.$row['project_code'])."' class='btn btn-sm btn-success' target='_blank' title='Print Project' data-role='qtip'><i class='fa fa-print'></i></a>";
			// 	$download	= "&nbsp;<a href='".site_url($this->uri->segment(1).'/download_excel/'.$row['project_code'])."' class='btn btn-sm btn-warning' target='_blank' title='Print Project' data-role='qtip'><i class='fa fa-file-excel-o'></i></a>";
			// }
			$nestedData[]	= "<div align='center'>
												" . $edit . "
												" . $print . "
												" . $approve . "
												" . $download . "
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

	public function get_query_json_unit($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$sql = "
			SELECT
      (@row:=@row+1) AS nomor,
				a.*
			FROM
				ms_satuan a,
        (SELECT @row:=0) r
		   WHERE 1=1 AND a.deleted='N' AND (
				a.code LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'code'
		);

		$sql .= " ORDER BY  " . $columns_order_by[$column_order] . " " . $column_dir . " ";
		$sql .= " LIMIT " . $limit_start . " ," . $limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function all_coa()
	{
		$this->accounting->select('a.no_perkiraan, a.nama');
		$this->accounting->from('coa_master a');
		$this->accounting->order_by('a.id', 'desc');
		$coa = $this->accounting->get()->result();

		return $coa;
	}

	public function coa_detail($no_coa)
	{
		$this->accounting->select('a.*');
		$this->accounting->from('coa_master a');
		$this->accounting->where('a.no_perkiraan', $no_coa);
		$get_coa = $this->accounting->get()->row();

		return $get_coa;
	}
}
