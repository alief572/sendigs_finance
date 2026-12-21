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

	public function reportPeriod($value)
	{
		return is_string($value) && preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $value)
			? $value : date('Y-m');
	}

	public function reportFilters()
	{
		$filters = [
			'kategori' => [], 'company' => [], 'department' => [], 'location' => [],
			'status' => ['Aktif', 'Hampir Habis', 'Selesai Disusutkan', 'Belum Dimulai', 'Dilepas'],
			'journal' => ['Belum Dijurnal', 'Sebagian', 'Sudah Dijurnal', 'Tidak Ada Beban']
		];
		foreach (['status','journal'] as $key) {
			$filters[$key] = array_combine($filters[$key], $filters[$key]);
		}
		$master = $this->db->query("SELECT DISTINCT a.category, a.nm_category, a.id_company, a.nm_company,
			a.lokasi_asset, d.name AS dept, a.lokasi_fisik FROM asset a
			LEFT JOIN departments d ON d.id=a.lokasi_asset WHERE a.deleted='N'")->result_array();
		foreach ($master as $row) {
			$filters['kategori'][$row['category']] = $row['nm_category'];
			$filters['company'][$row['id_company'] ?: '0'] = self::companyLabel($row);
			$filters['department'][$row['lokasi_asset'] ?: '0'] = self::departmentLabel($row);
			$location = trim((string)$row['lokasi_fisik']);
			$filters['location']['loc:'.$location] = $location === '' ? 'Belum diisi' : $location;
		}
		foreach (['kategori','company','department','location'] as $key) {
			natcasesort($filters[$key]);
		}
		return $filters;
	}

	private static function companyLabel($row)
	{
		return $row['nm_company'] ?: ($row['id_company'] ? 'Company ID '.$row['id_company'] : 'Belum diisi');
	}

	private static function departmentLabel($row)
	{
		return $row['dept'] ?: ($row['lokasi_asset'] ? 'Dept. '.$row['lokasi_asset'] : 'Belum diisi');
	}

	// Both the list and the detail use the same month-end cutoff and posting rules.
	private function reportSql($period)
	{
		$month = $this->db->escape($this->reportPeriod($period));
		$lastDay = "LAST_DAY(CONCAT($month,'-01'))";
		$elapsed = "GREATEST(0, PERIOD_DIFF(DATE_FORMAT($lastDay,'%Y%m'),DATE_FORMAT(a.tgl_perolehan,'%Y%m')) + 1)";
		return "SELECT r.*,
			r.cost - r.posted AS nilai_buku,
			r.cost - LEAST(r.scheduled, r.cost - r.residual) AS scheduled_book,
			CASE WHEN r.released THEN 'Dilepas'
				WHEN r.elapsed=0 THEN 'Belum Dimulai'
				WHEN r.elapsed>=r.months THEN 'Selesai Disusutkan'
				WHEN r.months-r.elapsed<=3 THEN 'Hampir Habis'
				ELSE 'Aktif' END AS life_status,
			CASE WHEN r.pending>0 AND r.posted>0 THEN 'Sebagian'
				WHEN r.pending>0 THEN 'Belum Dijurnal'
				WHEN r.posted>0 THEN 'Sudah Dijurnal'
				ELSE 'Tidak Ada Beban' END AS journal_status
		FROM (
			SELECT a.id, a.kd_asset, a.nm_asset, a.merk, a.category, a.nm_category, a.tgl_perolehan,
				a.kdcab, a.lokasi_asset, d.name AS dept, a.lokasi_fisik, a.id_company, a.nm_company,
				a.depresiasi, a.depresiasi*12 AS months, a.disposal_persen,
				IF(a.tgl_perolehan <= $lastDay, a.nilai_asset, 0) AS cost,
				IF(a.tgl_perolehan <= $lastDay, ROUND(CAST(a.nilai_asset AS DECIMAL(18,0))*a.disposal_persen/100), 0) AS residual,
				LEAST(a.depresiasi*12, $elapsed) AS elapsed,
				(a.deleted_date IS NOT NULL AND DATE(a.deleted_date)<=$lastDay AND g.has_locked=1) AS released,
				COALESCE(g.scheduled,0) AS scheduled, COALESCE(g.posted,0) AS posted,
				COALESCE(g.pending,0) AS pending, COALESCE(g.monthly,0) AS monthly
			FROM asset a LEFT JOIN departments d ON d.id=a.lokasi_asset
			LEFT JOIN (
				SELECT kd_asset, MAX(flag='L') AS has_locked,
					SUM(IF(period <= $month AND flag IN ('Y','N'), nilai_susut, 0)) AS scheduled,
					SUM(IF(period <= $month AND flag='Y', nilai_susut, 0)) AS posted,
					SUM(IF(period <= $month AND flag='N', nilai_susut, 0)) AS pending,
					SUM(IF(period = $month AND flag IN ('Y','N'), nilai_susut, 0)) AS monthly
				FROM (SELECT kd_asset, CONCAT(tahun,'-',LPAD(bulan,2,'0')) AS period, flag, nilai_susut FROM asset_generate) s
				GROUP BY kd_asset
			) g ON g.kd_asset=a.kd_asset
			WHERE a.deleted='N'
		) r";
	}

	public function reportDetail($id, $period)
	{
		return $this->db->query("SELECT * FROM (".$this->reportSql($period).") a WHERE a.id=?", [$id])->row_array();
	}

	public function queryDataJSON($kdcab, $tgl, $kategori, $like_value = '', $column_order = 0, $column_dir = 'asc', $limit_start = 0, $limit_length = 10, $filters = [])
	{
		$where = "1=1";
		if (!empty($kdcab)) $where .= " AND a.kdcab=".$this->db->escape((string)$kdcab);
		$total = $this->db->query("SELECT COUNT(*) AS n FROM asset a WHERE a.deleted='N' AND $where")->row_array();
		if (!empty($kategori)) $where .= " AND a.category=".(int)$kategori;
		$columns = [
			'company'=>"COALESCE(NULLIF(a.id_company,''),'0')",
			'department'=>"COALESCE(NULLIF(a.lokasi_asset,''),'0')",
			'location'=>"CONCAT('loc:',TRIM(COALESCE(a.lokasi_fisik,'')))",
			'status'=>'a.life_status', 'journal'=>'a.journal_status'
		];
		foreach ($columns as $key=>$column) {
			$value = $filters[$key] ?? '';
			if (is_string($value) && $value !== '') $where .= " AND $column=".$this->db->escape($value);
		}
		if (trim((string)$like_value) !== '') {
			$term = $this->db->escape_like_str(trim($like_value));
			$terms = [];
			foreach (['nm_asset','kd_asset','nm_category','category','merk','lokasi_fisik','dept','nm_company'] as $key) {
				$terms[] = "a.$key LIKE '%$term%' ESCAPE '!'";
			}
			$where .= ' AND ('.implode(' OR ', $terms).')';
		}
		$from = "FROM (".$this->reportSql($tgl).") a WHERE $where";
		$summary = $this->db->query("SELECT COUNT(*) AS matched, SUM(cost) AS total_aset,
			SUM(monthly) AS total_susut, SUM(residual) AS total_residu, SUM(posted) AS total_akumulasi,
			SUM(pending) AS total_pending, SUM(nilai_buku) AS total_sisa $from")->row_array();
		$order = ['kd_asset','nm_asset','nm_category','lokasi_fisik','tgl_perolehan','months','cost',
			'residual','monthly','posted','nilai_buku','life_status'];
		$sort = $order[(int)$column_order] ?? 'kd_asset';
		$dir = strtolower($column_dir) === 'desc' ? 'DESC' : 'ASC';
		$limit = max(0,(int)$limit_start).','.max(1,min(150,(int)$limit_length));
		return [
			'totalData'=>(int)$total['n'], 'totalFiltered'=>(int)$summary['matched'],
			'totalAset'=>$summary['total_aset'] ?? 0, 'totalSusut'=>$summary['total_susut'] ?? 0,
			'totalResidu'=>$summary['total_residu'] ?? 0, 'totalAkumulasi'=>$summary['total_akumulasi'] ?? 0,
			'totalPending'=>$summary['total_pending'] ?? 0, 'totalSisa'=>$summary['total_sisa'] ?? 0,
			'query'=>$this->db->query("SELECT a.* $from ORDER BY a.$sort $dir, a.id LIMIT $limit")
		];
	}

	public function getDataJSON()
	{
		$p = $_POST;
		$period = $this->reportPeriod($p['tgl'] ?? '');
		$fetch = $this->queryDataJSON($p['kdcab'] ?? '', $period, $p['kategori'] ?? '', $p['search']['value'] ?? '',
			$p['order'][0]['column'] ?? 0, $p['order'][0]['dir'] ?? 'asc', $p['start'] ?? 0, $p['length'] ?? 10, $p);
		$rows = [];
		foreach ($fetch['query']->result_array() as $row) {
			$rows[] = $this->reportRow($row);
		}
		echo json_encode([
			'draw'=>(int)($p['draw'] ?? 0), 'period'=>$period,
			'recordsTotal'=>$fetch['totalData'], 'recordsFiltered'=>$fetch['totalFiltered'], 'data'=>$rows,
			'recordsAset'=>(int)$fetch['totalAset'], 'recordsSusut'=>(int)$fetch['totalSusut'],
			'recordsAkumulasi'=>(int)$fetch['totalAkumulasi'], 'recordsSisa'=>(int)$fetch['totalSisa'],
			'recordsPending'=>(int)$fetch['totalPending'], 'recordsResidu'=>(int)$fetch['totalResidu']
		]);
	}

	private function reportRow($row)
	{
		$money = function ($value) { return number_format($value, 0, ',', '.'); };
		$line = function ($value) { return '<small>'.html_escape((string)$value).'</small>'; };
		$id = (int)$row['id'];
		$buttons = "<div class='asset-actions'>";
		foreach (['detail'=>['Detail','eye'], 'history'=>['Riwayat penyusutan','history'], 'edit'=>['Edit','pencil']] as $action=>$item) {
			if ($action === 'edit' && !$this->ENABLE_MANAGE) continue;
			$buttons .= "<button type='button' class='btn btn-default btn-sm' data-asset-action='$action' data-id='$id' title='$item[0]' aria-label='$item[0]'><i class='fa fa-$item[1]'></i></button>";
		}
		$months = (int)$row['months'];
		$elapsed = (int)$row['elapsed'];
		$pct = $months ? round(100*$elapsed/$months,1) : 0;
		$life = $row['life_status'];
		$colors = ['Aktif'=>'green','Hampir Habis'=>'amber','Selesai Disusutkan'=>'blue','Belum Dimulai'=>'gray','Dilepas'=>'red'];
		$progress = "<div class='asset-track'><span style='width:$pct%'></span></div>";
		$pending = $money($row['pending']);
		return [
			html_escape($row['kd_asset']),
			'<b>'.html_escape($row['nm_asset']).'</b>'.($row['merk'] ? $line($row['merk']) : ''),
			html_escape($row['nm_category']),
			html_escape($row['lokasi_fisik'] ?: '-').$line(self::departmentLabel($row)),
			$row['tgl_perolehan'] ? date('d/m/Y', strtotime($row['tgl_perolehan'])) : '-',
			(int)$row['depresiasi']." th / $pct%".$progress.$line("$elapsed/$months bln / Sisa ".($months-$elapsed)." bln"),
			$money($row['cost']), $money($row['residual']).$line((float)$row['disposal_persen'].'%'),
			$money($row['monthly']), $money($row['posted']),
			"<strong title='Belum dijurnal Rp $pending'>".$money($row['nilai_buku']).'</strong>',
			"<span class='asset-tag ".$colors[$life]."'>$life</span>".$line($row['journal_status']),
			$buttons.'</div>'
		];
	}

	public function get_json_category()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);
		$requestData	= $_REQUEST;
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
			$nestedData[]	= "<div align='center'><span class='badge " . $color . " '>" . $value . "</span></div>";

			$last_create = (!empty($row['updated_by'])) ? $row['updated_by'] : $row['created_by'];
			$nestedData[]	= "<div align='center'>" . strtolower($last_create) . "</div>";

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

		$sql .= " ORDER BY " . $columns_order_by[$column_order] . " " . $column_dir . " ";
		$sql .= " LIMIT " . $limit_start . " ," . $limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}
}
