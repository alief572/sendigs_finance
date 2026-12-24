<?php
class Metode_pembelian_model extends BF_Model
{

	public function __construct()
	{
		parent::__construct();
	}

	public function generate_no_pr_non_po($no, $tipe_data = 'format_direct_payment')
	{
		$no_doc = '';
        $newcode = '';
        $query_data = 'SELECT * FROM ms_generate WHERE tipe = "' . $tipe_data . '";';
        $data = $this->db->query($query_data)->row();
        if ($data !== false) {
            if (stripos($data->info, 'YEAR', 0) !== false) {
                if ($data->info3 != date("Y")) {
                    $years = date("Y");
                    $number = 1;
                    $newnumber = sprintf('%0' . $data->info4 . 'd', $number);
                } else {
                    $years = $data->info3;
                    $number = ($data->info2 + 1);
                    $newnumber = sprintf('%0' . $data->info4 . 'd', $number);
                }
                $newcode = str_ireplace('XXXX', $newnumber, $data->info);
                $newcode = str_ireplace('YEAR', $years, $newcode);
                $newdata = array('info2' => $number, 'info3' => $years);
            } else {
                $number = ($data->info2 + 1);
                $newnumber = sprintf('%0' . $data->info4 . 'd', $number);
                $newcode = str_ireplace('XXXX', $newnumber, $data->info);
                $newdata = array('info2' => $number);
            }

            $this->db->update('ms_generate', $newdata, array('tipe' => $tipe_data));

            $no_doc = $newcode;
        }
        
        return $no_doc;
	}

	//==================================================================================================================
	//=============================================PURCHASE REQUEST=====================================================
	//==================================================================================================================

	public function index_pr()
	{
		$data_Group			=  $this->db->get('groups');
		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> Metode Pembelian',
			'action'			=> 'index',
			'row_group'		=> $data_Group
		);
		history('View Progress PR Asset, Rutin, Non Rutin');
		// $this->load->view('Pembelian/pr',$data);
		$this->template->set($data);
		$this->template->render('pr_new');
	}

	public function get_data_json_progress_pr()
	{
		// $controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_progress_pr(
			$requestData['category'],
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
				$nomor = ($total_data - $start_dari) - $urut2;
			}
			if ($asc_desc == 'desc') {

				$nomor = $urut1 + $start_dari;
			}

			$nestedData 	= array();

			$nestedData[]	= "<div class='prt_" . $nomor . "' align='center'>" . $nomor . "</div><script type='text/javascript'>$('.prt_" . $nomor . "').parent().parent().attr('id','" . $nomor . "');</script></div>";
			$nestedData[]	= "<div align='center'>" . $row['no_pr_group'] . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['tgl_pr'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper($row['nm_dept']) . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#ff1ab3';
			} else {
				$warna = '#1bb885';
			}

			$sts2 = "";

			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}

			if (!empty($row['jenis_pembelian'])) {
				$sts2 = "<br><span class='badge' style='background-color: " . $warna . ";'>PURCHASING " . strtoupper($row['jenis_pembelian']) . "</span>";
			}

			$jns_pm = "";
			$sts = "WAITING PROCESS";
			$warna2 = 'blue';
			if (!empty($row['no_rfq'])) {
				if ($row['jenis_pembelian'] == 'po') {
					$jns_pm = "<br><b>NO RFQ</b><br>" . strtoupper($row['no_rfq']);

					$get_sts = $this->db->query("SELECT sts_ajuan FROM tran_rfq_header WHERE no_rfq='" . $row['no_rfq'] . "' LIMIT 1")->result();

					$sts 	= color_status_purchase($get_sts[0]->sts_ajuan)['status'];
					$warna2 = color_status_purchase($get_sts[0]->sts_ajuan)['color'];
				}
				if ($row['jenis_pembelian'] == 'non po') {
					$jns_pm = "<br><b>NO NON-PO</b><br>" . strtoupper($row['no_rfq']);

					$get_sts = $this->db->query("SELECT app_status FROM tran_non_po_detail WHERE no_non_po='" . $row['no_rfq'] . "' LIMIT 1")->result();
					$stsx = "APV";
					if ($get_sts[0]->app_status == 'Y') {
						$stsx = "CLS";
					}
					$sts 	= color_status_purchase($stsx)['status'];
					$warna2 = color_status_purchase($stsx)['color'];
				}
			}

			$nestedData[]	= "<div align='center'><span class='badge' style='background-color: " . $warna . ";'>" . strtoupper($category) . "</span></div>";
			$nestedData[]	= "<div align='left'>" . strtoupper($row['nm_barang']) . "</div>";
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna2 . "'>" . $sts . "</span>" . $sts2 . "</div>";
			$nestedData[]	= "<div align='center'>
								<button type='button' class='btn btn-sm btn-primary look_hide' title='Look and Hide' data-id='" . $nomor . "'><i class='fa fa-eye'></i></button>
								<button type='button' class='btn btn-sm btn-info view_history' title='View History' data-no_pr='" . $row['no_pr'] . "'><i class='fa fa-history'></i></button>
								</div>";
			$data[] = $nestedData;

			$app_reason = (!empty($row['app_reason'])) ? $row['app_reason'] : 'tidak ada';
			$sts_app = "<b>REASON</b><br>" . ucfirst($app_reason);
			$sts_by = "<b>CREATED BY</b><br>" . ucfirst($row['app_by'] . " (" . date('d-M-Y H:i:s', strtotime($row['app_date'])) . ")");


			$nestedData2 	= array();
			$nestedData2[]	= "<div class='prtCh_" . $nomor . "' align='center'></div><script type='text/javascript'>$('.prtCh_" . $nomor . "').parent().parent().attr('class','child-" . $nomor . "');$('.child-" . $nomor . "').hide()</script>"; //$('.prtCh_".$nomor."').parent().parent().attr('height','200px');
			$nestedData2[]	= "<div align='left'></div>";
			$nestedData2[]	= "<div align='left'></div>";
			$nestedData2[]	= "<div align='right'><b>QTY BARANG</b><br>" . number_format($row['qty']) . "</div>";
			$nestedData2[]	= "<div align='right'><b>NILAI PR</b></br>" . number_format($row['nilai_pr']) . "</div>";
			$nestedData2[]	= "<div align='left'><b>TGL DIBUTUHKAN</b></br>" . date('d F Y', strtotime($row['tgl_dibutuhkan'])) . $jns_pm . "</div>";
			$nestedData2[]	= "<div align='left'>" . $sts_by . "<br>" . $sts_app . "</div>";
			$nestedData2[]	= "<div align='left'></div>";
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

	public function query_data_json_progress_pr($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND a.category='" . $category . "' ";
		}

		$sql = "
			SELECT
				(@row:=@row+1) AS nomor,
				a.*,
				d.nm_dept
			FROM
				tran_pr_detail a
				LEFT JOIN rutin_non_planning_detail c ON a.id_barang=c.id
				LEFT JOIN rutin_non_planning_header e ON c.no_pengajuan=e.no_pengajuan
				LEFT JOIN department d ON e.id_dept=d.id,
				(SELECT @row:=0) r
		    WHERE 1=1 AND a.app_status = 'Y' AND a.no_rfq IS NULL " . $where . " 
				AND (
				a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.id_barang LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_barang LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'no_pr',
			2 => 'tgl_pr',
			3 => 'category',
			4 => 'nm_barang'
		);

		$sql .= " ORDER BY " . $columns_order_by[$column_order] . " " . $column_dir . " ";
		$sql .= " LIMIT " . $limit_start . " ," . $limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function get_data_json_progress_pr_new()
	{
		// $controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_progress_pr_new(
			$requestData['category'],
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
				$nomor = ($total_data - $start_dari) - $urut2;
			}
			if ($asc_desc == 'desc') {

				$nomor = $urut1 + $start_dari;
			}

			$nestedData 	= array();

			$nestedData[]	= "<div class='prt_" . $nomor . "' align='center'>" . $nomor . "</div><script type='text/javascript'>$('.prt_" . $nomor . "').parent().parent().attr('id','" . $nomor . "');</script></div>";
			$nestedData[]	= "<div align='center'>" . htmlspecialchars((string)$row['no_pr'], ENT_QUOTES, 'UTF-8') . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['tgl_pr'])) . "</div>";
			$nestedData[]	= "<div align='left'>" . htmlspecialchars(strtoupper($row['departemen']), ENT_QUOTES, 'UTF-8') . "</div>";
			if ($row['category'] == 'pr material') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'pr stok') {
				$warna = '#ff1ab3';
			} else {
				$warna = '#1bb885';
			}

			$sts2 = "";

			$category = $row['category'];
			if ($category == 'stok') {
				$category = 'stok';
			}

			if ($category == 'departemen') {
				$category = 'departemen';
			}

			if ($row['metode_pembelian'] == '1') {
				$metode_pembelian = '<span class="badge" style="background-color: #ff3300;">PO</span>';
			} else {
				$metode_pembelian = '<span class="badge" style="background-color: #0066ff;">NON PO</span>';

				$check_pr_non_po = $this->db->get_where('tr_pr_non_po', ['no_pr' => $row['no_pr']])->num_rows();
				if ($check_pr_non_po > 0) {
					$metode_pembelian = '<span class="badge" style="background-color: green;">Pembelian Cash</span>';
				}
			}

			$get_tracking = $this->db->select('a.created_at')->from('tr_tracking_pembelian a')->where('a.no_pr', $row['no_pr'])->order_by('a.id', 'DESC')->limit(1)->get()->row();
			if (!empty($get_tracking->created_at)) {
				$tgl_buat = date('d-M-Y H:i:s', strtotime($get_tracking->created_at));
			} else {
				$tgl_buat = date('d-M-Y H:i:s', strtotime($row['tgl_buat']));
			}

			$nestedData[]	= "<div align='center'><span class='badge' style='background-color: " . $warna . ";'>" . htmlspecialchars(strtoupper($category), ENT_QUOTES, 'UTF-8') . "</span></div>";
			$nestedData[]	= "<div align='right'>" . number_format((float) $row['nominal'], 0, ',', '.') . "</div>";
			$nestedData[]	= "<div align='center'>" . $metode_pembelian . "</div>";
			$nestedData[]	= "<div align='center'>" . htmlspecialchars(strtoupper($row['by_name']), ENT_QUOTES, 'UTF-8') . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y H:i:s', strtotime($tgl_buat)) . "</div>";
			$nestedData[]	= "<div align='center'>
								<button type='button' class='btn btn-sm btn-primary detail_pr' title='Detail' data-no_pr_group='" . htmlspecialchars((string)$row['no_pr'], ENT_QUOTES, 'UTF-8') . "' data-tipe_pr='" . htmlspecialchars((string)$row['category'], ENT_QUOTES, 'UTF-8') . "'><i class='fa fa-eye'></i></button>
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
		return count($data);
	}

	public function query_data_json_progress_pr_new($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND a.category='" . $category . "' ";
		}

		// Nominal PR Material/Stok: qty hasil approval (kalau ada) x harga acuan detail.
		// PR Material tidak menyimpan price_ref saat dibuat, jadi memakai harga master sebagai cadangan.
		$nominalMaterial = "SUM(
			COALESCE(c.propose_rev, c.propose_purchase, 0) * COALESCE(
				NULLIF(c.price_ref, 0),
				IF(a.category = 'pr material', (SELECT n.price_ref FROM new_inventory_4 n WHERE n.code_lv4 = c.id_material LIMIT 1), NULL),
				0
			)
		)";

		// Nominal PR Departemen: nilai revisi approval (kalau ada), tanpa item yang ditolak.
		$nominalDepartemen = "(
			SELECT COALESCE(SUM(COALESCE(d.qty_rev, d.qty, 0) * COALESCE(d.harga_rev, d.harga, 0)), 0)
			FROM rutin_non_planning_detail d
			WHERE d.no_pengajuan = a.no_pengajuan AND COALESCE(d.sts_app, 'N') <> 'D'
		)";

		if ($category <> '0') {
			if ($category == 'departemen') {
				$sql = "
					SELECT
						a.no_pr as no_pr,
						a.created_date as tgl_pr,
						b.name as departemen,
						'Department' as category,
						c.nm_lengkap as by_name,
						a.created_date as tgl_buat,
						a.metode_pembelian as metode_pembelian,
						" . $nominalDepartemen . " as nominal
					FROM
						rutin_non_planning_header a
						LEFT JOIN hr_sentral.departments b ON b.id = a.id_dept
						LEFT JOIN users c ON c.id_user = a.created_by
					WHERE
						a.sts_app = 'Y' AND 
						a.metode_pembelian IS NULL AND (
							a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							b.name LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							c.nm_lengkap LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						)
				";
			} else if ($category == 'stok') {
				$sql = "
					SELECT
						a.no_pr as no_pr,
						a.tgl_so as tgl_pr,
						'PPIC' as departemen,
						a.category as category,
						b.nm_lengkap as by_name,
						a.created_date as tgl_buat,
						a.metode_pembelian as metode_pembelian,
						" . $nominalMaterial . " as nominal
					FROM
						material_planning_base_on_produksi a
						LEFT JOIN users b ON b.id_user = a.created_by
						JOIN material_planning_base_on_produksi_detail c ON c.so_number = a.so_number AND c.status_app = 'Y'
					WHERE
						a.category IN ('pr stok') AND
						a.metode_pembelian IS NULL AND (
							a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.tgl_so LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							b.nm_lengkap LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						)
					GROUP BY a.no_pr
				";
			} else {
				$sql = "
					SELECT
						a.no_pr as no_pr,
						a.tgl_so as tgl_pr,
						'PPIC' as departemen,
						a.category as category,
						b.nm_lengkap as by_name,
						a.created_date as tgl_buat,
						a.metode_pembelian as metode_pembelian,
						" . $nominalMaterial . " as nominal
					FROM
						material_planning_base_on_produksi a
						LEFT JOIN users b ON b.id_user = a.created_by
						JOIN material_planning_base_on_produksi_detail c ON c.so_number = a.so_number AND c.status_app = 'Y'
					WHERE
						a.category IN ('pr material') AND
						a.metode_pembelian IS NULL AND (
							a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.tgl_so LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							b.nm_lengkap LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
							a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						)
					GROUP BY a.no_pr
				";
			}
		} else {
			$sql = "
				SELECT
					a.no_pr as no_pr,
					a.tgl_so as tgl_pr,
					'PPIC' as departemen,
					a.category as category,
					b.nm_lengkap as by_name,
					a.created_date as tgl_buat,
					a.metode_pembelian as metode_pembelian,
					" . $nominalMaterial . " as nominal
				FROM
					db_sendigs_ss.material_planning_base_on_produksi a
					LEFT JOIN db_sendigs_ss.users b ON b.id_user = a.created_by
					JOIN db_sendigs_ss.material_planning_base_on_produksi_detail c ON c.so_number = a.so_number AND c.status_app = 'Y'
				WHERE
					a.category IN ('pr material', 'pr stok') AND
					a.metode_pembelian IS NOT NULL AND
					(
						a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						a.tgl_so LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						a.category LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						b.nm_lengkap LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%'
					)
				GROUP BY a.no_pr

				UNION ALL

				SELECT
					a.no_pr as no_pr,
					a.created_date as tgl_pr,
					b.name as departemen,
					'Department' as category,
					c.nm_lengkap as by_name,
					a.created_date as tgl_buat,
					a.metode_pembelian as metode_pembelian,
					" . $nominalDepartemen . " as nominal
				FROM
					db_sendigs_ss.rutin_non_planning_header a
					LEFT JOIN hr_sentral.departments b ON b.id = a.id_dept
					LEFT JOIN db_sendigs_ss.users c ON c.id_user = a.created_by
				WHERE
					a.sts_app = 'Y' AND 
					a.metode_pembelian IS NOT NULL AND (
						a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						b.name LIKE '%" . $this->db->escape_like_str($like_value) . "%' OR
						c.nm_lengkap LIKE '%" . $this->db->escape_like_str($like_value) . "%'
					)
				GROUP BY a.no_pr
			";
		}

		// echo $sql;
		// exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'tgl_pr',
			1 => 'no_pr',
			2 => 'tgl_pr',
			3 => 'category',
			5 => 'nominal'
		);

		// Kolom/arah urut di-whitelist dan LIMIT di-cast (sebelumnya nilai request disambung mentah ke SQL;
		// kolom 0 dulu 'nomor' yang tidak ada di SELECT dan kolom tanpa pemetaan menghasilkan SQL error).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'tgl_pr';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	//==================================================================================================================
	//=============================================REQUEST FOR QUOTATION================================================
	//==================================================================================================================

	public function index_rfq()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			redirect(site_url('dashboard'));
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data_gudang		= $this->db->query("SELECT * FROM warehouse WHERE `status`='Y' ")->result_array();
		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> PO >> Request For Quotation',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'data_gudang'	=> $data_gudang
		);
		history('View RFQ Asset, Rutin, Non Rutin');
		$this->load->view('Pembelian/rfq', $data);
	}

	/** Kode dokumen (no RFQ/PR) dari URL atau POST: huruf, angka, titik, strip, garis bawah, garis miring. */
	private function _valid_code($value)
	{
		return is_scalar($value) && preg_match('/^[A-Za-z0-9_\-\.\/]{1,64}$/', (string)$value) === 1;
	}

	private function _valid_key($value)
	{
		return is_scalar($value) && (string)$value !== '' && strlen((string)$value) <= 64;
	}

	private function _esc($value)
	{
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}

	public function get_data_json_rfq()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/rfq";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_rfq(
			$requestData['category'],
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_rfq_header WHERE no_rfq=? AND deleted='N'", array($row['no_rfq']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->_esc($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			$list_material		= $this->db->query("SELECT nm_barang, qty, tgl_dibutuhkan FROM tran_rfq_detail WHERE no_rfq=? AND deleted='N' GROUP BY id_barang", array($row['no_rfq']))->result_array();
			$arr_mat = array();
			$arr_tgl = array();
			$arr_qty = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->_esc(strtoupper($valx['nm_barang']));
				$arr_qty[$val] = number_format($valx['qty']);
				$arr_tgl[$val] = date('d-M-Y', strtotime($valx['tgl_dibutuhkan']));
			}
			$dt_mat	= implode("<br>", $arr_mat);
			$dt_qty	= implode("<br>", $arr_qty);
			$dt_tgl	= implode("<br>", array_unique($arr_tgl));

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_rfq']) . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}

			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";
			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='center'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='center'>" . $dt_tgl . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['updated_by']) . "</div>";
			$nestedData[]	= "<div align='right'>" . date('d-M-Y H:i:s', strtotime($row['updated_date'])) . "</div>";

			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $this->_esc(color_status_purchase($row['sts_ajuan'])['color']) . "'>" . $this->_esc(color_status_purchase($row['sts_ajuan'])['status']) . "</span></div>";
			$create	= "";
			$edit	= "";
			$edit_rfq	= "";
			$hapus	= "";
			$booking	= "";
			$spk_ambil_mat	= "";
			if ($row['sts_ajuan'] == 'OPN' and $row['sts_process'] == 'N') {
				$edit_rfq	= "<button type='button' class='btn btn-sm btn-primary edit_po' title='Edit RFQ' data-no_rfq='" . $this->_esc($row['no_rfq']) . "'><i class='fa fa-edit'></i></button>";
				$spk_ambil_mat	= "<a href='" . base_url('pembelian/print_rfq/' . rawurlencode($row['no_rfq'])) . "' target='_blank' class='btn btn-sm btn-info' title='Print RFQ' data-role='qtip'><i class='fa fa-print'></i></a>";
				if ($Arr_Akses['update'] == '1') {
					$edit			= "<button type='button' class='btn btn-sm btn-success editMat' title='Edit Material Purchase' data-no_rfq='" . $this->_esc($row['no_rfq']) . "'><i class='fa fa-edit'></i></button>";
				}
				$hapus			= "<button type='button' class='btn btn-sm btn-danger delete_rfq' title='Delete RFQ' data-no_rfq='" . $this->_esc($row['no_rfq']) . "'><i class='fa fa-trash'></i></button>";
			}
			$nestedData[]	= "<div align='left'>
                                    <button type='button' class='btn btn-sm btn-warning detailMat' title='Total Material Purchase' data-no_rfq='" . $this->_esc($row['no_rfq']) . "' data-status='" . $this->_esc($row['sts_ajuan']) . "'><i class='fa fa-eye'></i></button>
                                    " . $create . "
									" . $edit . "
									" . $booking . "
									" . $spk_ambil_mat . "
									" . $edit_rfq . "
									" . $hapus . "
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
		return count($data);
	}

	public function query_data_json_rfq($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND a.category=" . $this->db->escape($category) . " ";
		}

		$sql = "
			SELECT
				(@row:=@row+1) AS nomor,
				a.*
			FROM
				tran_rfq_header a,
				(SELECT @row:=0) r
		    WHERE 1=1 " . $where . " AND a.deleted = 'N' AND  (
				a.no_rfq LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
			GROUP BY a.no_rfq
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'no_rfq',
			2 => 'category'
		);

		// Kolom/arah urut di-whitelist dan LIMIT di-cast; kategori di-escape (sebelumnya semuanya disambung mentah ke SQL).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_rfq';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY a.updated_date DESC, " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function add_rfq()
	{

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		require_once dirname(__DIR__, 2) . '/supplier/libraries/Supplier_rules.php';
		$query = "SELECT kode_supplier AS id_supplier, nama AS nm_supplier FROM new_supplier" . (Supplier_rules::where_aktif($this->db) ? ' WHERE aktif = 1' : '') . " ORDER BY nm_supplier ASC ";
		$restQuery = $this->db->query($query)->result_array();
		$data = array(
			'title'			=> 'Add Group PR',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'supList'		=> $restQuery,
		);
		$this->template->set($data);
		$this->template->render('add_rfq');
		return array('row_count' => count($restQuery));
	}

	public function get_data_json_list_pr()
	{
		// $controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_list_pr(
			$requestData['category'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		// print_r($query);
		// exit;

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

			$username = $this->auth->user_name();

			// $CHECK = ($username == $row['checklist_by'] and $row['checklist'] == '1') ? 'checked' : '';

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'><center><input type='checkbox' name='check[]' class='chk_personal' data-nomor='" . $nomor . "' value='" . $this->_esc($row['no_pr']) . "' ></center><input type='hidden' name='category_" . $this->_esc($row['no_pr']) . "' value='" . $this->_esc($row['category']) . "'></div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_pr']) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['tgl_pr'])) . "</div>";

			$list_barang = '';
			if ($row['category'] == 'material' || $row['category'] == 'stok') {
				if ($row['category'] == 'stok') {
					$this->db->select('b.stock_name as nm_barang, a.propose_purchase as qty');
					$this->db->from('material_planning_base_on_produksi_detail a');
					$this->db->join('accessories b', 'b.id = a.id_material', 'left');
					$this->db->where('a.status_app', 'Y');
					$this->db->where('a.so_number', $row['so_number']);
					$get_list_barang = $this->db->get()->result_array();
				} else {
					$this->db->select('b.nama as nm_barang, a.propose_purchase as qty');
					$this->db->from('material_planning_base_on_produksi_detail a');
					$this->db->join('new_inventory_4 b', 'b.code_lv4 = a.id_material', 'left');
					$this->db->where('a.status_app', 'Y');
					$this->db->where('a.so_number', $row['so_number']);
					$get_list_barang = $this->db->get()->result_array();
				}
			} else {
				if ($row['category'] == 'asset') {
					$this->db->select('a.nama_asset as nm_barang, 1 as qty');
					$this->db->from('asset_planning a');
					$this->db->where('a.status', 'Y');
					$this->db->where('a.no_pr', $row['no_pr']);
					$get_list_barang = $this->db->get()->result_array();
				} else {
					$this->db->select('a.nm_barang as nm_barang, a.qty as qty');
					$this->db->from('rutin_non_planning_detail a');
					$this->db->where('a.sts_app', 'Y');
					$this->db->where('a.no_pr', $row['no_pr']);
					$get_list_barang = $this->db->get()->result_array();
				}
			}

			foreach ($get_list_barang as $barang) :
				$list_barang .= $this->_esc($barang['nm_barang']) . ' x <span style="font-weight: bold;">' . number_format($barang['qty']) . '</span><br>';
			endforeach;

			$nestedData[]	= "<div align='left'>" . $list_barang . "</div>";
			if ($row['category'] == 'material') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'stok') {
				$warna = '#a19012';
			} elseif ($row['category'] == 'asset') {
				$warna = '#66ccff';
			} else {
				$warna = '#1bb885';
			}

			$category = $row['category'];
			if ($category == 'stok') {
				$category = 'stok';
			}

			if ($category == 'departemen') {
				$category = 'departemen';
			}

			$nestedData[]	= "<div align='center'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";
			$nestedData[]	= "<div align='right'>" . number_format((float) $row['nominal'], 0, ',', '.') . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d F Y', strtotime($row['tgl_pr'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc(strtoupper($row['request_by'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y H:i:s', strtotime($row['request_date'])) . "</div>";

			$doc_link = '';
			if ($category == 'departemen') {
				$get_departemen = $this->db->get_where('rutin_non_planning_header', array('no_pr' => $row['no_pr']))->row();

				// Non_rutin menyimpan document sebagai JSON array nama file; data lama berupa string tunggal.
				$doc_raw = isset($get_departemen->document) ? $get_departemen->document : '';
				$docs = json_decode($doc_raw, true);
				$docs = is_array($docs) ? $docs : (empty($doc_raw) ? [] : [$doc_raw]);
				foreach ($docs as $i => $doc_file) {
					$doc_link .= '<a href="' . base_url('assets/pr/' . rawurlencode($doc_file)) . '" class="btn btn-sm btn-primary" style="margin:1px;" title="' . htmlspecialchars($doc_file) . '" target="_blank"><i class="fa fa-download"></i> ' . ($i + 1) . '</a>';
				}
			}
			$nestedData[]	= $doc_link;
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
		return count($data);
	}

	public function query_data_json_list_pr($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND category = '" . $category . "' ";
		}

		// Nominal sama dengan kolom Nominal di index PR (metode_pembelian/pr); asset memakai nilai PR baris.
		$nominal_mat = "(
			SELECT SUM(COALESCE(c.propose_rev, c.propose_purchase, 0) * COALESCE(
				NULLIF(c.price_ref, 0),
				IF(a.category = 'pr material', (SELECT n.price_ref FROM new_inventory_4 n WHERE n.code_lv4 = c.id_material LIMIT 1), NULL),
				0
			))
			FROM material_planning_base_on_produksi_detail c
			WHERE c.so_number = a.so_number AND c.status_app = 'Y'
		)";
		$nominal_dept = "(
			SELECT COALESCE(SUM(COALESCE(d.qty_rev, d.qty, 0) * COALESCE(d.harga_rev, d.harga, 0)), 0)
			FROM rutin_non_planning_detail d
			WHERE d.no_pengajuan = a.no_pengajuan AND COALESCE(d.sts_app, 'N') <> 'D'
		)";
		$nominal_asset = "(SELECT COALESCE(SUM(d.nilai_pr), 0) FROM tran_pr_detail d WHERE d.no_pr = a.no_pr)";

		// $sql = "
		// 	SELECT
		// 		(@row:=@row+1) AS nomor,
		// 		a.*
		// 	FROM
		// 		tran_pr_detail a,
		// 		(SELECT @row:=0) r
		//     WHERE 1=1 AND a.app_status = 'Y' AND no_rfq IS NULL " . $where . "
		// 		AND (
		// 		a.no_pr_group LIKE '%" . $this->db->escape_like_str($like_value) . "%'
		// 		OR a.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%'
		// 		OR a.id_barang LIKE '%" . $this->db->escape_like_str($like_value) . "%'
		// 		OR a.nm_barang LIKE '%" . $this->db->escape_like_str($like_value) . "%'
		// 		OR a.created_date LIKE '%" . $this->db->escape_like_str($like_value) . "%'
		//     )
		// ";


		if ($category <> '0') {
			if ($category == 'departemen') {
				$sql = 'SELECT
					a.no_pr as no_pr,
					a.created_date as tgl_pr,
					b.nm_lengkap as request_by,
					a.created_date as request_date,
					"departemen" as category,
					"" as so_number,
					' . $nominal_dept . ' as nominal
				FROM
					rutin_non_planning_header a
					LEFT JOIN users b ON b.id_user = a.created_by
				WHERE
						a.metode_pembelian IS NULL AND
						a.close_pr IS NULL AND 
						a.no_pr IS NOT NULL
						AND (
							a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
							a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
							b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%"
						)
				';
			} else if ($category == 'asset') {
				$sql = 'SELECT
					a.no_pr as no_pr,
					a.created_date as tgl_pr,
					b.nm_lengkap as request_by,
					a.created_date as request_date,
					"asset" as category,
					"" as so_number,
					' . $nominal_asset . ' as nominal
				FROM
					tran_pr_header a
					LEFT JOIN users b ON b.id_user = a.created_by
				WHERE
						a.metode_pembelian IS NULL AND
						a.app_status_3 = "Y" AND 
						a.close_pr IS NULL
						AND (
							a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
							a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
							b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%"
						)
				';
			} else {
				if ($category == 'stok') {
					$sql = '
						SELECT
							a.no_pr as no_pr,
							a.tgl_so as tgl_pr,
							b.nm_lengkap as request_by,
							a.created_date as request_date,
							IF(a.category = "pr stok", "stok", "material") as category,
							a.so_number as so_number,
							' . $nominal_mat . ' as nominal
						FROM
							material_planning_base_on_produksi a
							LEFT JOIN users b ON b.id_user = a.created_by
						WHERE
							a.category IN ("pr stok") AND
							a.metode_pembelian IS NULL AND
							a.close_pr IS NULL
							AND (
								a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
								a.tgl_so LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
								b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
								a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%"
							)
					';
				} else {
					$sql = '
						SELECT
							a.no_pr as no_pr,
							a.tgl_so as tgl_pr,
							b.nm_lengkap as request_by,
							a.created_date as request_date,
							IF(a.category = "pr stok", "stok", "material") as category,
							a.so_number as so_number,
							' . $nominal_mat . ' as nominal
						FROM
							material_planning_base_on_produksi a
							LEFT JOIN users b ON b.id_user = a.created_by
						WHERE
							a.category IN ("pr material") AND
							a.metode_pembelian IS NULL AND
							a.close_pr IS NULL
							AND (
								a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
								a.tgl_so LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
								b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
								a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%"
							)
					';
				}
			}
		} else {
			$sql = '
				SELECT
					a.no_pr as no_pr,
					a.tgl_so as tgl_pr,
					b.nm_lengkap as request_by,
					a.created_date as request_date,
					IF(a.category = "pr stok", "stok", "material") as category,
					a.so_number as so_number,
					' . $nominal_mat . ' as nominal
				FROM
					material_planning_base_on_produksi a
					LEFT JOIN users b ON b.id_user = a.created_by
				WHERE
					a.category IN ("pr material", "pr stok") AND
					a.close_pr IS NULL AND
					a.metode_pembelian IS NULL AND (
						a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
						a.tgl_so LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
						b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
						a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%"
					)
				
				UNION ALL
	
				SELECT
					a.no_pr as no_pr,
					a.created_date as tgl_pr,
					b.nm_lengkap as request_by,
					a.created_date as request_date,
					"departemen" as category,
					"" as so_number,
					' . $nominal_dept . ' as nominal
				FROM
					rutin_non_planning_header a
					LEFT JOIN users b ON b.id_user = a.created_by
				WHERE
						a.metode_pembelian IS NULL AND
						a.close_pr IS NULL AND
						a.no_pr IS NOT NULL AND
						(
							a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
							a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
							b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%"
						)
				
				UNION ALL

				SELECT
					a.no_pr as no_pr,
					a.created_date as tgl_pr,
					b.nm_lengkap as request_by,
					a.created_date as request_date,
					"asset" as category,
					"" as so_number,
					' . $nominal_asset . ' as nominal
				FROM
					tran_pr_header a
					LEFT JOIN users b ON b.id_user = a.created_by
				WHERE
					a.metode_pembelian IS NULL AND
					a.app_status_3 = "Y" AND
					a.close_pr IS NULL AND
					(
						a.no_pr LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
						a.created_date LIKE "%' . $this->db->escape_like_str($like_value) . '%" OR
						b.nm_lengkap LIKE "%' . $this->db->escape_like_str($like_value) . '%"
					)


			';

			// print_r($sql);
			// exit;
		}

		// echo $sql; exit;	

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'no_pr'
		);

		$sql .= " ORDER BY no_pr DESC";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function save_rfq()
	{
		if (!$this->input->is_ajax_request()) {
			exit('No direct script access allowed');
		}

		$data = $this->input->post();
		$data = is_array($data) ? $data : array();
		$userId = $this->auth->user_id();

		$jenis_pembelian = (isset($data['jenis_pembelian']) && is_scalar($data['jenis_pembelian'])) ? (string)$data['jenis_pembelian'] : '';
		// Mapping kode jenis pembelian
		$map_jenis = ['po' => '1', 'non po' => '2'];
		$kode_jenis_pembelian = isset($map_jenis[$jenis_pembelian]) ? $map_jenis[$jenis_pembelian] : '3';
		$failMsg = ($kode_jenis_pembelian == '1') ? 'PO PR Grouping failed!' : 'Non PO PR Grouping failed!';

		$check = isset($data['check']) ? $data['check'] : null;
		$valid = is_array($check) && !empty($check) && count($check) <= 500;
		if ($valid) {
			foreach ($check as $no_pr) {
				if (!$this->_valid_key($no_pr)) $valid = false;
			}
		}
		if (!$valid) {
			echo json_encode(['pesan' => $failMsg, 'status' => 2]);
			return array('reason' => 'invalid_input');
		}

		// Mulai Transaksi
		if ($this->db->trans_begin() === false) {
			echo json_encode(['pesan' => $failMsg, 'status' => 2]);
			return array('reason' => 'begin_failed');
		}

		$no = 0;
		$processed = 0;
		foreach ($check as $no_pr) {
			$no++;
			$category_pr = (isset($data['category_' . $no_pr]) && is_scalar($data['category_' . $no_pr])) ? $data['category_' . $no_pr] : '';

			// Konfigurasi per kategori (Table mapping)
			$config = $this->_get_category_config($category_pr, $no_pr);

			if (!$config) continue;

			// Jika metode pembelian adalah '3' (asumsi: cash/reimburse/non-po tertentu)
			if ($kode_jenis_pembelian == '3') {
				$this->_process_non_po_insert($config, $no_pr, $userId, $no);
			}

			// Update metode pembelian ke tabel sumber
			$this->db->where('no_pr', $no_pr);
			if ($this->db->update($config['table_header'], ['metode_pembelian' => $kode_jenis_pembelian]) === false) {
				$this->db->trans_rollback();
				echo json_encode(['pesan' => $failMsg, 'status' => 2]);
				return array('reason' => 'write_failed');
			}
			$processed++;
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode(['pesan' => $failMsg, 'status' => 2]);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode(['pesan' => $failMsg, 'status' => 2]);
			return array('reason' => 'commit_failed');
		}

		foreach ($check as $no_pr) {
			$aksi_desc = ($kode_jenis_pembelian == '1') ? 'Grouping PO' : (($kode_jenis_pembelian == '2') ? 'Grouping Non-PO' : 'Grouping PR');
			$this->insert_tracking_pr('PR', $no_pr, $aksi_desc, 'User mengelompokkan PR (metode: ' . $jenis_pembelian . ')');
		}

		$pesan = ($kode_jenis_pembelian == '1') ? 'PO PR Grouping Success!' : 'Non PO PR Grouping Success!';
		echo json_encode(['pesan' => $pesan, 'status' => 1]);
		return array('row_count' => $processed);
	}

	/**
	 * Helper untuk mapping tabel dan jenis PR
	 */
	private function _get_category_config($category, $no_pr)
	{
		$map = [
			'departemen' => [
				'table_header' => 'rutin_non_planning_header',
				'label'        => 'pr departemen'
			],
			'asset' => [
				'table_header' => 'tran_pr_header',
				'label'        => 'pr asset'
			],
			'stok' => [
				'table_header' => 'material_planning_base_on_produksi',
				'label'        => 'pr stok'
			]
		];

		return $map[$category] ?? null;
	}

	/**
	 * Logika perhitungan total dan insert ke tr_pr_non_po
	 */
	private function _process_non_po_insert($config, $no_pr, $userId, $increment)
	{
		$header = $this->db->get_where($config['table_header'], ['no_pr' => $no_pr])->row();
		if (!$header) return;

		$user = $this->db->get_where('users', ['id_user' => $header->created_by])->row();
		$total_pr = 0;

		// Kalkulasi total berdasarkan kategori
		if ($config['label'] == 'pr departemen') {
			$res = $this->db->select('SUM(qty * harga) as ttl')->get_where('rutin_non_planning_detail', ['no_pengajuan' => $header->no_pengajuan])->row();
			$total_pr = $res->ttl ?? 0;
		} elseif ($config['label'] == 'pr asset') {
			$res = $this->db->get_where('tran_pr_detail', ['no_pr' => $no_pr])->row();
			$total_pr = ($res) ? ($res->qty * $res->nilai_pr) : 0;
		} else {
			// pr stok
			$details = $this->db->get_where('material_planning_base_on_produksi_detail', ['so_number' => $header->so_number])->result();
			foreach ($details as $d) {
				$total_pr += ($d->propose_purchase * $d->price_ref);
			}
		}

		$this->db->insert('tr_pr_non_po', [
			'no_non_po'    => $this->generate_no_pr_non_po($increment),
			'id_pr'        => $header->id,
			'no_pr'        => $header->no_pr,
			'jenis_pr'     => $config['label'],
			'id_pic'       => $user->id_user ?? null,
			'nm_pic'       => $user->nm_lengkap ?? 'Unknown',
			'total_pr'     => $total_pr,
			'sts' 		   => '1',
			'created_by'   => $userId,
			'created_date' => date('Y-m-d H:i:s')
		]);
	}

	public function modal_detail_rfq()
	{
		$no_rfq 	= $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}

		$sql 		= "SELECT a.* FROM tran_rfq_detail a WHERE a.no_rfq=? AND a.deleted='N'";
		$result		= $this->db->query($sql, array($no_rfq))->result_array();

		$sql2 		= "SELECT a.* FROM tran_rfq_detail a WHERE a.no_rfq=? AND a.deleted='N' GROUP BY id_supplier";
		$num_rows	= $this->db->query($sql2, array($no_rfq))->num_rows();

		$data = array(
			'result' => $result,
			'num_rows' => $num_rows
		);

		$this->load->view('Pembelian/modal_detail_rfq', $data);
		return array('row_count' => count($result));
	}

	public function modal_edit_rfq_print()
	{
		if ($this->input->post()) {
			$data_session	= $this->session->userdata;
			$data	= $this->input->post();
			$ok		= array('pesan' => 'Save data success. Thanks ...', 'status' => 1);
			$bad	= array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0);

			$no_rfq = isset($data['no_rfq']) ? $data['no_rfq'] : '';
			$fields = array();
			foreach (array('incoterms', 'top', 'remarks') as $key) {
				$value = isset($data[$key]) ? $data[$key] : '';
				if (!is_scalar($value) || strlen((string)$value) > 1000) {
					$no_rfq = '';
				}
				$fields[$key] = strtolower((string)(is_scalar($value) ? $value : ''));
			}
			if (!$this->_valid_code($no_rfq)) {
				echo json_encode($bad);
				return array('reason' => 'invalid_input');
			}
			$exists = $this->db->query("SELECT no_rfq FROM tran_rfq_header WHERE no_rfq=?", array($no_rfq))->result_array();
			if (empty($exists)) {
				echo json_encode($bad);
				return array('reason' => 'not_found');
			}

			$ArrHeader = array(
				'incoterms' 	=> $fields['incoterms'],
				'top' 			=> $fields['top'],
				'remarks' 		=> $fields['remarks'],
				'updated_print_by' 	=> $data_session['ORI_User']['username'],
				'updated_print_date' 	=> date('Y-m-d H:i:s')
			);

			if ($this->db->trans_begin() === false) {
				echo json_encode($bad);
				return array('reason' => 'begin_failed');
			}
			if ($this->db->update('tran_rfq_header', $ArrHeader, array('no_rfq' => $no_rfq)) === false || $this->db->trans_status() === false) {
				$this->db->trans_rollback();
				echo json_encode($bad);
				return array('reason' => 'write_failed');
			}
			if ($this->db->trans_commit() === false) {
				$this->db->trans_rollback();
				echo json_encode($bad);
				return array('reason' => 'commit_failed');
			}
			history('Edit RFQ print custom : ' . $no_rfq);
			echo json_encode($ok);
			return array('id' => (string)$no_rfq, 'row_count' => 1);
		} else {
			$no_rfq 	= $this->uri->segment(3);
			if (!$this->_valid_code($no_rfq)) {
				return array('reason' => 'invalid_input');
			}

			$sql 		= "SELECT a.* FROM tran_rfq_header a WHERE a.no_rfq=?";

			$result		= $this->db->query($sql, array($no_rfq))->result();

			$data = array(
				'data' => $result
			);

			$this->load->view('Pembelian/modal_edit_rfq_print', $data);
			return array('row_count' => count($result));
		}
	}

	public function modal_edit_rfq()
	{
		$no_rfq = $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}
		$result		= $this->db->select('
									a.no_rfq,
									a.id_barang,
									a.qty,
									a.nm_barang,
									UPPER(a.spec) AS spec,
									b.category,
									b.tgl_dibutuhkan,
									b.no_pr,
									b.created_date AS tgl_pr
									')
			->from('tran_rfq_detail a')
			->join('tran_pr_detail b', 'a.no_rfq=b.no_rfq', 'left')
			->where('a.id_barang=b.id_barang')
			->where('a.no_rfq', $no_rfq)
			->where('a.deleted', 'N')
			->group_by('a.id_barang')
			->get()
			->result_array();
		// print_r($result); exit;
		$RestSupplierList 		= $this->db->select('id_supplier, nm_supplier')->order_by('nm_supplier', 'asc')->get_where('supplier', array('sts_aktif' => 'aktif'))->result_array();
		$RestCheckedSupplier 	= $this->db->select('id_supplier')->get_where('tran_rfq_header', array('no_rfq' => $no_rfq, 'deleted' => 'N'))->result_array();

		$ArrSupChecked = '';
		if (!empty($RestCheckedSupplier)) {
			$ArrData1 = array();
			foreach ($RestCheckedSupplier as $vaS => $vaA) {
				$ArrData1[] = $vaA['id_supplier'];
			}
			$ArrData1 		= implode(",", $ArrData1);
			$ArrSupChecked 	= explode(",", $ArrData1);
		}

		$data = array(
			'result' 			=> $result,
			'supplierList' 		=> $RestSupplierList,
			'supplierChecked' 	=> $ArrSupChecked,
			'no_rfq' 			=> $no_rfq
		);

		$this->load->view('Pembelian/modal_edit_rfq', $data);
		return array('row_count' => count($result));
	}

	public function update_rfq()
	{
		$data 			= $this->input->post();
		$data			= is_array($data) ? $data : array();
		$data_session	= $this->session->userdata;
		$ok				= array('pesan' => 'Save process success. Thanks ...', 'status' => 1);
		$bad			= array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0);
		$no_rfq			= isset($data['no_rfq']) ? $data['no_rfq'] : '';
		$category		= isset($data['category']) ? $data['category'] : '';
		$id_supplier	= isset($data['id_supplier']) ? $data['id_supplier'] : null;
		$check			= isset($data['check']) ? $data['check'] : null;
		$dateTime		= date('Y-m-d H:i:s');
		$UserName		= isset($data_session['ORI_User']['username']) ? $data_session['ORI_User']['username'] : '';

		$valid = $this->_valid_code($no_rfq) && is_scalar($category) && strlen((string)$category) <= 32
			&& is_array($id_supplier) && !empty($id_supplier) && count($id_supplier) <= 100
			&& is_array($check) && !empty($check) && count($check) <= 500;
		if ($valid) {
			foreach ($id_supplier as $supx) {
				if (!$this->_valid_key($supx)) $valid = false;
			}
			foreach ($check as $no_pr) {
				if (!$this->_valid_key($no_pr)) $valid = false;
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		// RFQ harus ada dan masih terbuka (UI hanya menampilkan tombol edit untuk OPN/belum diproses).
		$header = $this->db->query("SELECT sts_ajuan, sts_process FROM tran_rfq_header WHERE no_rfq=? AND deleted='N' LIMIT 1", array($no_rfq))->result_array();
		if (empty($header)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ($header[0]['sts_ajuan'] != 'OPN' || $header[0]['sts_process'] != 'N') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}

		$ArrList 		= array();
		foreach ($check as $vaxl) {
			$ArrList[$vaxl] = $vaxl;
		}

		$restListG 	= $this->db->select('id, id_barang, nm_barang, SUM(qty) AS purchase, tgl_dibutuhkan, spec, info')->from('tran_pr_detail')->where_in('no_pr', array_values($ArrList))->group_by('id_barang')->get()->result_array();
		if (empty($restListG)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$ArrDetail = array();
		$ArrHeader = array();
		$no = 0;
		foreach ($id_supplier as $sup => $supx) {
			$restSupplier	= $this->db->limit(1)->get_where('supplier', array('id_supplier' => $supx))->result();
			if (empty($restSupplier)) {
				echo json_encode($bad);
				return array('reason' => 'invalid_input');
			}
			$SUM_MAT 		= 0;

			$no++;
			$num = sprintf('%03s', $no);
			foreach ($restListG as $val => $valx) {
				$SUM_MAT += $valx['purchase'];

				$ArrDetail[$sup . $val]['no_rfq'] 		= $no_rfq;
				$ArrDetail[$sup . $val]['hub_rfq'] 		= $no_rfq . '-' . $num;
				$ArrDetail[$sup . $val]['id_barang'] 		= $valx['id_barang'];
				$ArrDetail[$sup . $val]['nm_barang'] 		= $valx['nm_barang'];
				$ArrDetail[$sup . $val]['spec'] 			= $valx['spec'];
				$ArrDetail[$sup . $val]['info'] 			= $valx['info'];
				$ArrDetail[$sup . $val]['id_supplier'] 	= $supx;
				$ArrDetail[$sup . $val]['nm_supplier'] 	= $restSupplier[0]->nm_supplier;
				$ArrDetail[$sup . $val]['qty'] 		 	= $valx['purchase'];
				$ArrDetail[$sup . $val]['tgl_dibutuhkan'] = $valx['tgl_dibutuhkan'];
				$ArrDetail[$sup . $val]['created_by'] 	= $UserName;
				$ArrDetail[$sup . $val]['created_date'] 	= $dateTime;
			}

			$ArrHeader[$sup]['no_rfq'] 			= $no_rfq;
			$ArrHeader[$sup]['hub_rfq'] 		= $no_rfq . '-' . $num;
			$ArrHeader[$sup]['category'] 		= $category;
			$ArrHeader[$sup]['id_supplier'] 	= $supx;
			$ArrHeader[$sup]['nm_supplier'] 	= $restSupplier[0]->nm_supplier;
			$ArrHeader[$sup]['total_request'] 	= $SUM_MAT;
			$ArrHeader[$sup]['created_by'] 		= $UserName;
			$ArrHeader[$sup]['created_date'] 	= $dateTime;
			$ArrHeader[$sup]['updated_by'] 		= $UserName;
			$ArrHeader[$sup]['updated_date'] 	= $dateTime;
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->delete('tran_rfq_header', array('no_rfq' => $no_rfq)) === false
			|| $this->db->delete('tran_rfq_detail', array('no_rfq' => $no_rfq)) === false
			|| !$this->db->insert_batch('tran_rfq_header', $ArrHeader)
			|| !$this->db->insert_batch('tran_rfq_detail', $ArrDetail)
			|| $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}

		history('Update RFQ ' . $no_rfq);
		$this->insert_tracking_pr('RFQ', $no_rfq, 'Save RFQ / Update RFQ', 'User menyimpan atau mengupdate RFQ');
		echo json_encode($ok);
		return array('id' => (string)$no_rfq, 'row_count' => count($ArrHeader));
	}

	public function cancel_sebagian_rfq()
	{
		$data_session	= $this->session->userdata;
		$no_pr			= $this->uri->segment(3);
		$id_barang	= $this->uri->segment(4);
		$no_rfq			= $this->uri->segment(5);
		$ok = array('pesan' => 'Save process success. Thanks ...', 'status' => 1, 'no_po' => $no_rfq);
		$bad = array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0, 'no_po' => $no_rfq);

		if (!$this->_valid_code($no_pr) || !$this->_valid_key($id_barang) || !$this->_valid_code($no_rfq)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$exists = $this->db->query("SELECT id_barang FROM tran_rfq_detail WHERE no_rfq=? AND id_barang=? AND deleted='N'", array($no_rfq, $id_barang))->result_array();
		if (empty($exists)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}

		$ArrUpdateDetail = array(
			'deleted' => 'Y',
			'deleted_by' => $data_session['ORI_User']['username'],
			'deleted_date' => date('Y-m-d H:i:s')
		);

		$ArrUpdateD = array(
			'no_rfq' => NULL,
			'jenis_pembelian' => NULL
		);

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_rfq', $no_rfq);
		$this->db->where('id_barang', $id_barang);
		$updatedDetail = $this->db->update('tran_rfq_detail', $ArrUpdateDetail);

		$this->db->where('no_rfq', $no_rfq);
		$this->db->where('no_pr', $no_pr);
		$updatedPr = $this->db->update('tran_pr_detail', $ArrUpdateD);

		if ($updatedDetail === false || $updatedPr === false || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}

		history('Cancel Sebagian RFQ ' . $no_rfq . '/' . $id_barang . '/' . $no_pr);
		$this->insert_tracking_pr('RFQ', $no_rfq, 'Cancel Sebagian', 'User membatalkan sebagian RFQ');
		echo json_encode($ok);
		return array('id' => (string)$no_rfq, 'row_count' => 1);
	}

	public function print_rfq()
	{
		$no_rfq		= $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}
		// echo $id_bq; exit;
		$data_session	= $this->session->userdata;
		$printby		= $data_session['ORI_User']['username'];
		$koneksi		= akses_server_side();

		$sroot 		= $_SERVER['DOCUMENT_ROOT'];
		include_once $sroot . "/application/views/Print/print_rfq_ast_rtn.php";

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];
		// $okeH  			= $this->session->userdata("ses_username");

		history('Print Request From Quotation ' . $no_rfq);

		print_rfq($Nama_Beda, $no_rfq, $koneksi, $printby);
		return array('row_count' => 1);
	}

	public function hapus_rfq()
	{
		$data_session	= $this->session->userdata;
		$no_rfq			= $this->uri->segment(3);
		$bad = array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0, 'no_po' => $no_rfq);
		if (!$this->_valid_code($no_rfq)) {
			$bad['no_po'] = '';
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		// RFQ harus ada dan masih terbuka (OPN/belum diproses); UI hanya menampilkan tombol hapus pada kondisi itu.
		$header = $this->db->query("SELECT sts_ajuan, sts_process FROM tran_rfq_header WHERE no_rfq=? AND deleted='N' LIMIT 1", array($no_rfq))->result_array();
		if (empty($header)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ($header[0]['sts_ajuan'] != 'OPN' || $header[0]['sts_process'] != 'N') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}

		$ArrUpdateDetail = array(
			'deleted' => 'Y',
			'deleted_by' => $data_session['ORI_User']['username'],
			'deleted_date' => date('Y-m-d H:i:s')
		);

		$ArrUpdateD = array(
			'no_rfq' => NULL,
			'jenis_pembelian' => NULL,
			'checklist' => NULL,
			'checklist_by' => NULL
		);

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_rfq', $no_rfq);
		$updatedPr = $this->db->update('tran_pr_detail', $ArrUpdateD);

		$this->db->where('no_rfq', $no_rfq);
		$updatedHeader = $this->db->update('tran_rfq_header', $ArrUpdateDetail);

		if ($updatedPr === false || $updatedHeader === false || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}

		history('Delete RFQ ' . $no_rfq);
		$this->insert_tracking_pr('RFQ', $no_rfq, 'Delete RFQ', 'User menghapus RFQ');
		echo json_encode(array('pesan' => 'Save process success. Thanks ...', 'status' => 1, 'no_po' => $no_rfq));
		return array('id' => (string)$no_rfq, 'row_count' => 1);
	}


	//==================================================================================================================
	//=============================================REQUEST FOR QUOTATION================================================
	//==================================================================================================================


	public function index_perbandingan()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			redirect(site_url('dashboard'));
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data_gudang		= $this->db->query("SELECT * FROM warehouse WHERE `status`='Y' ")->result_array();
		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> PO >> Table Perbandingan',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'data_gudang'	=> $data_gudang
		);
		history('View Purchase Order Table Perbandingan');
		$this->load->view('Pembelian/perbandingan', $data);
		return array('row_count' => count($data_gudang));
	}

	public function get_data_json_perbandingan()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/perbandingan";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_perbandingan(
			$requestData['category'],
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_rfq_header WHERE no_rfq=? AND deleted='N'", array($row['no_rfq']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->_esc($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			$list_material		= $this->db->query("SELECT no_pr, nm_barang, qty, price_ref, price_ref_sup, tgl_dibutuhkan FROM tran_rfq_detail WHERE no_rfq=? AND deleted='N' GROUP BY id_barang", array($row['no_rfq']))->result_array();

			$arr_mat = array();
			$arr_qty = array();
			$arr_price = array();
			$arr_tgl = array();
			$arr_pr = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->_esc($valx['nm_barang']);
				$arr_pr[$val] = $this->_esc($valx['no_pr']);
				$arr_qty[$val] = number_format($valx['qty'], 2);
				$arr_price[$val] = number_format($valx['price_ref']);
				$arr_tgl[$val] = date('d-M-Y', strtotime($valx['tgl_dibutuhkan']));
			}
			$dt_mat	= implode("<br>", $arr_mat);
			$dt_qty	= implode("<br>", $arr_qty);
			$dt_price	= implode("<br>", $arr_price);
			$dt_tgl	= implode("<br>", array_unique($arr_tgl));
			$dt_pr	= implode("<br>", array_unique($arr_pr));

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_rfq']) . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_pr . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}

			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";

			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_price . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='center'>" . $dt_tgl . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['updated_by']) . "</div>";
			$nestedData[]	= "<div align='right'>" . date('d-M-Y H:i:s', strtotime($row['updated_date'])) . "</div>";

			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $this->_esc(color_status_purchase($row['sts_ajuan'])['color']) . "'>" . $this->_esc(color_status_purchase($row['sts_ajuan'])['status']) . "</span></div>";
			$create	= "";
			$edit	= "";
			$booking	= "";
			$spk_ambil_mat	= "";
			$ajukan	= "";
			if ($row['sts_ajuan'] == 'OPN' and $row['sts_process'] == 'N') {
				$create	= "&nbsp;<a href='" . base_url('pembelian/add_perbandingan/' . rawurlencode($row['no_rfq'])) . "' target='_blank' class='btn btn-sm btn-info' title='Add Perbandingan' data-role='qtip'><i class='fa fa-plus'></i></a>";
			}
			if ($row['sts_ajuan'] == 'PRS' and $row['sts_process'] == 'Y') {
				if ($Arr_Akses['update'] == '1') {
					$edit = "&nbsp;<a href='" . base_url('pembelian/add_perbandingan/' . rawurlencode($row['no_rfq'])) . "' class='btn btn-sm btn-success editMat' title='Edit Material Purchase' data-no_rfq='" . $this->_esc($row['no_rfq']) . "'><i class='fa fa-edit'></i></a>";
				}
				if ($Arr_Akses['approve'] == '1') {
					$ajukan	= "&nbsp;<button type='button' class='btn btn-sm btn-primary ajukan' title='Ajukan Perbandingan' data-no_rfq='" . $this->_esc($row['no_rfq']) . "'><i class='fa fa-check'></i></button>";
				}
			}
			$nestedData[]	= "<div align='left'>
                                    <button type='button' class='btn btn-sm btn-warning detailMat' title='Detail' data-no_rfq='" . $this->_esc($row['no_rfq']) . "' data-status='" . $this->_esc($row['sts_ajuan']) . "'><i class='fa fa-eye'></i></button>
                                    " . $create . "
									" . $edit . "
									" . $booking . "
									" . $spk_ambil_mat . "
									" . $ajukan . "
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
		return count($data);
	}

	public function query_data_json_perbandingan($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND a.category=" . $this->db->escape($category) . " ";
		}

		$sql = "
			SELECT
				a.*
			FROM
				tran_rfq_header a
				LEFT JOIN tran_rfq_detail b ON a.no_rfq = b.no_rfq
		    WHERE 1=1 " . $where . " AND a.deleted = 'N' AND (
				a.no_rfq LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR b.no_pr LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
			GROUP BY a.no_rfq
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'no_rfq',
			1 => 'no_rfq',
			2 => 'nm_supplier'
		);

		// Kolom/arah urut di-whitelist dan LIMIT di-cast; kategori di-escape (sebelumnya semuanya disambung mentah ke SQL;
		// kolom 0 dulu 'nomor' yang tidak ada di SELECT).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_rfq';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY a.updated_date DESC, " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function modal_detail_perbandingan()
	{
		$no_rfq 	= $this->uri->segment(3);

		$sql 		= "	SELECT 
							a.*,
							b.alamat_supplier,
							b.lokasi,
							b.currency,
							b.kurs
						FROM 
							tran_rfq_detail a 
							LEFT JOIN tran_rfq_header b ON a.no_rfq=b.no_rfq
						WHERE 
							a.no_rfq='" . $no_rfq . "'
							AND a.hub_rfq=b.hub_rfq
							AND a.deleted='N' ORDER BY a.hub_rfq ASC
						";

		$result		= $this->db->query($sql)->result_array();

		$sql2 		= "	SELECT 
							a.*
						FROM 
							tran_rfq_detail a 
						WHERE 
							a.no_rfq='" . $no_rfq . "' 
							AND a.deleted='N' GROUP BY id_supplier
						";

		$num_rows		= $this->db->query($sql2)->num_rows();

		$data = array(
			'result' => $result,
			'num_rows' => $num_rows
		);

		$this->load->view('Pembelian/modal_detail_perbandingan', $data);
	}

	public function modal_detail_perbandingan_new()
	{
		$no_rfq 	= $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}

		$sql 		= "	SELECT
							a.*,
							b.alamat_supplier,
							b.lokasi,
							b.currency,
							b.kurs
						FROM
							tran_rfq_detail a
							LEFT JOIN tran_rfq_header b ON a.no_rfq=b.no_rfq
						WHERE
							a.no_rfq=?
							AND a.hub_rfq=b.hub_rfq
							AND a.deleted='N' ORDER BY a.id_barang,id_supplier ASC
						";

		$result	= $this->db->query($sql, array($no_rfq))->result();

		$sql2	= "	SELECT a.id_supplier,nm_supplier FROM tran_rfq_detail a WHERE a.no_rfq=? AND a.deleted='N' GROUP BY id_supplier,nm_supplier";

		$dt_supplier	= $this->db->query($sql2, array($no_rfq))->result();

		$data = array(
			'result' => $result,
			'dt_supplier' => $dt_supplier
		);

		$this->load->view('Pembelian/modal_detail_perbandingan_by_material', $data);
		return array('row_count' => count($result));
	}

	public function pengajuan_rfq()
	{
		$data_session	= $this->session->userdata;
		$no_rfq			= $this->uri->segment(3);
		$ok		= array('pesan' => 'Save process success. Thanks ...', 'status' => 1);
		$bad	= array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0);
		if (!$this->_valid_code($no_rfq)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		// RFQ harus ada dan berstatus perbandingan (PRS/Y); UI hanya menawarkan tombol Ajukan pada kondisi itu.
		$header = $this->db->query("SELECT sts_ajuan, sts_process FROM tran_rfq_header WHERE no_rfq=? AND deleted='N' LIMIT 1", array($no_rfq))->result_array();
		if (empty($header)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ($header[0]['sts_ajuan'] != 'PRS' || $header[0]['sts_process'] != 'Y') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}

		$ArrUpdateH = array(
			'sts_ajuan' 	=> 'AJU',
			'updated_by' 	=> $data_session['ORI_User']['username'],
			'updated_date' 	=> date('Y-m-d H:i:s')
		);

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_rfq', $no_rfq);
		if ($this->db->update('tran_rfq_header', $ArrUpdateH) === false || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}

		history('Pengajuan Purchasing RFQ ' . $no_rfq);
		$this->insert_tracking_pr('PENGAJUAN', $no_rfq, 'Create Pengajuan', 'User membuat Pengajuan dari RFQ');
		echo json_encode($ok);
		return array('id' => (string)$no_rfq, 'row_count' => 1);
	}

	//==================================================================================================================
	//======================================================PENGAJUAN ==================================================
	//==================================================================================================================

	public function index_pengajuan()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			redirect(site_url('dashboard'));
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data_gudang		= $this->db->query("SELECT * FROM warehouse WHERE `status`='Y' ")->result_array();
		$data = array(
			'title'			=> 'Table Pengajuan',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'data_gudang'	=> $data_gudang
		);
		history('View Table Pengajuan');
		$this->load->view('Pembelian/pengajuan', $data);
		return array('row_count' => count($data_gudang));
	}

	public function get_data_json_pengajuan()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/pengajuan";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_pengajuan(
			$requestData['category'],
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_rfq_header WHERE no_rfq=? AND deleted='N'", array($row['no_rfq']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->_esc($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			$list_material		= $this->db->query("SELECT nm_barang, qty, price_ref, price_ref_sup FROM tran_rfq_detail WHERE no_rfq=? AND deleted='N' GROUP BY id_barang", array($row['no_rfq']))->result_array();
			$arr_mat = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->_esc(strtoupper($valx['nm_barang']));
			}
			$dt_mat	= implode("<br>", $arr_mat);

			$arr_qty = array();
			foreach ($list_material as $val => $valx) {
				$arr_qty[$val] = number_format($valx['qty']);
			}
			$dt_qty	= implode("<br>", $arr_qty);

			$arr_price = array();
			foreach ($list_material as $val => $valx) {
				$arr_price[$val] = number_format($valx['price_ref']);
			}
			$dt_price	= implode("<br>", $arr_price);

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_rfq']) . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}
			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";
			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_price . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['created_by']) . "</div>";
			$nestedData[]	= "<div align='right'>" . date('d F Y', strtotime($row['created_date'])) . "</div>";

			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $this->_esc(color_status_purchase($row['sts_ajuan'])['color']) . "'>" . $this->_esc(color_status_purchase($row['sts_ajuan'])['status']) . "</span></div>";
			$ajukan	= "";
			$print	= "";
			$hasil_ajukan	= "";
			if ($row['sts_ajuan'] == 'AJU' and $row['sts_process'] == 'Y') {

				if ($Arr_Akses['approve'] == '1') {
					$ajukan	= "&nbsp;<button type='button' class='btn btn-sm btn-info ajukan' title='Pemilihan Supplier' data-no_rfq='" . $this->_esc($row['no_rfq']) . "' data-status='" . $this->_esc($row['sts_ajuan']) . "'><i class='fa fa-check'></i></button>";
				}
			}
			if (($row['sts_ajuan'] == 'APV' or $row['sts_ajuan'] == 'CLS') and $row['sts_process'] == 'Y') {
				$ajukan	= "&nbsp;<button type='button' class='btn btn-sm btn-success hasil_ajukan' title='Hasil Perbandingan' data-no_rfq='" . $this->_esc($row['no_rfq']) . "'><i class='fa fa-eye'></i></button>";
				$print	= "&nbsp;<a href='" . base_url('pembelian/print_hasil_pemilihan/' . rawurlencode($row['no_rfq'])) . "' target='_blank' class='btn btn-sm btn-warning' title='Print Hasil Perbandingan'><i class='fa fa-print'></i></a>";
			}
			$nestedData[]	= "<div align='left'>
                                    <button type='button' class='btn btn-sm btn-primary detailMat' title='Total Material Purchase' data-no_rfq='" . $this->_esc($row['no_rfq']) . "' data-status='" . $this->_esc($row['sts_ajuan']) . "'><i class='fa fa-eye'></i></button>
                                   " . $ajukan . "
								   " . $hasil_ajukan . "
								   " . $print . "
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
		return count($data);
	}

	public function query_data_json_pengajuan($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND a.category=" . $this->db->escape($category) . " ";
		}

		$sql = "
			SELECT
				a.*
			FROM
				tran_rfq_header a
		    WHERE  1=1 " . $where . " AND
				(a.sts_ajuan='AJU' OR a.sts_ajuan='CLS' OR a.sts_ajuan='APV') 
			AND (
				a.no_rfq LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
			GROUP BY a.no_rfq
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'no_rfq',
			1 => 'no_rfq',
			2 => 'nm_supplier'
		);

		// Kolom/arah urut di-whitelist dan LIMIT di-cast; kategori di-escape (sebelumnya semuanya disambung mentah ke SQL;
		// kolom 0 dulu 'nomor' yang tidak ada di SELECT).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_rfq';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY a.updated_date DESC, " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function modal_detail_pengajuan()
	{
		$no_rfq 	= $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}

		$sql 		= "	SELECT
							a.*,
							b.alamat_supplier,
							b.lokasi
						FROM
							tran_rfq_detail a
							LEFT JOIN tran_rfq_header b ON a.no_rfq=b.no_rfq
						WHERE
							a.no_rfq=?
							AND a.hub_rfq=b.hub_rfq
							AND a.deleted='N' ORDER BY a.hub_rfq ASC
						";

		$result		= $this->db->query($sql, array($no_rfq))->result_array();

		$sql2 		= "	SELECT
							a.*
						FROM
							tran_rfq_detail a
						WHERE
							a.no_rfq=?
							AND a.deleted='N' GROUP BY id_supplier
						";

		$num_rows		= $this->db->query($sql2, array($no_rfq))->num_rows();

		$data = array(
			'result' => $result,
			'num_rows' => $num_rows
		);

		$this->load->view('Pembelian/modal_detail_pengajuan', $data);
		return array('row_count' => count($result));
	}

	public function print_hasil_pemilihan()
	{
		$no_rfq			= $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}
		$exists = $this->db->query("SELECT no_rfq FROM tran_rfq_header WHERE no_rfq=? LIMIT 1", array($no_rfq))->result_array();
		if (empty($exists)) {
			return array('reason' => 'not_found');
		}
		$data_session	= $this->session->userdata;
		$printby		= $data_session['ORI_User']['username'];

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];

		$data = array(
			'Nama_Beda' => $Nama_Beda,
			'printby' => $printby,
			'no_rfq' => $no_rfq
		);
		history('Print Hasil Pemilihan RFQ ' . $no_rfq);
		$this->load->view('Print/print_pemilihan_non_material', $data);
		return array('id' => (string)$no_rfq, 'row_count' => 1);
	}

	//==================================================================================================================
	//======================================================APPROVAL ==================================================
	//==================================================================================================================

	public function get_data_json_approval()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/approval";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_approval(
			$requestData['category'],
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_rfq_header WHERE no_rfq=? AND deleted='N'", array($row['no_rfq']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->_esc($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			$list_material		= $this->db->query("SELECT nm_barang, qty, price_ref, price_ref_sup FROM tran_rfq_detail WHERE no_rfq=? AND deleted='N' GROUP BY id_barang", array($row['no_rfq']))->result_array();
			$arr_mat = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->_esc(strtoupper($valx['nm_barang']));
			}
			$dt_mat	= implode("<br>", $arr_mat);

			$arr_qty = array();
			foreach ($list_material as $val => $valx) {
				$arr_qty[$val] = number_format($valx['qty']);
			}
			$dt_qty	= implode("<br>", $arr_qty);

			$arr_price = array();
			foreach ($list_material as $val => $valx) {
				$arr_price[$val] = number_format($valx['price_ref']);
			}
			$dt_price	= implode("<br>", $arr_price);

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_rfq']) . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}
			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";
			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_price . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['created_by']) . "</div>";
			$nestedData[]	= "<div align='right'>" . date('d F Y', strtotime($row['created_date'])) . "</div>";

			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $this->_esc(color_status_purchase($row['sts_ajuan'])['color']) . "'>" . $this->_esc(color_status_purchase($row['sts_ajuan'])['status']) . "</span></div>";
			$ajukan	= "";
			if ($row['sts_ajuan'] == 'APV' and $row['sts_process'] == 'Y') {

				if ($Arr_Akses['approve'] == '1') {
					$ajukan	= "&nbsp;<button type='button' class='btn btn-sm btn-info approved' title='Approve' data-no_rfq='" . $this->_esc($row['no_rfq']) . "' data-status='" . $this->_esc($row['sts_ajuan']) . "'><i class='fa fa-check'></i></button>";
				}
			}
			$nestedData[]	= "<div align='left'>
                                    <button type='button' class='btn btn-sm btn-primary detailMat' title='Detail' data-no_rfq='" . $this->_esc($row['no_rfq']) . "' data-status='" . $this->_esc($row['sts_ajuan']) . "'><i class='fa fa-eye'></i></button>
                                   " . $ajukan . "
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
		return count($data);
	}

	public function query_data_json_approval($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($category <> '0') {
			$where = " AND a.category=" . $this->db->escape($category) . " ";
		}

		$sql = "
			SELECT
				a.*
			FROM
				tran_rfq_header a
		    WHERE  1=1 " . $where . " AND
				(a.sts_ajuan='CLS' OR a.sts_ajuan='APV')
			AND (
				a.no_rfq LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
			GROUP BY a.no_rfq
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'no_rfq',
			1 => 'no_rfq',
			2 => 'nm_supplier'
		);

		// Kolom/arah urut di-whitelist dan LIMIT di-cast; kategori di-escape (sebelumnya semuanya disambung mentah ke SQL;
		// kolom 0 dulu 'nomor' yang tidak ada di SELECT).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_rfq';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY a.updated_date DESC, " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function modal_detail_approve()
	{
		$no_rfq 	= $this->uri->segment(3);
		if (!$this->_valid_code($no_rfq)) {
			return array('reason' => 'invalid_input');
		}

		$sql 		= "	SELECT
							a.*,
							b.alamat_supplier,
							b.lokasi
						FROM
							tran_rfq_detail a
							LEFT JOIN tran_rfq_header b ON a.no_rfq=b.no_rfq
						WHERE
							a.no_rfq=?
							AND a.hub_rfq=b.hub_rfq
							AND (a.status='SETUJU' OR a.status='CLOSE')
							AND (b.sts_ajuan = 'APV' OR b.sts_ajuan = 'CLS')
							AND a.deleted='N' ORDER BY a.hub_rfq ASC
						";

		$result		= $this->db->query($sql, array($no_rfq))->result_array();

		$sql2 		= "	SELECT
							a.*
						FROM
							tran_rfq_detail a
							LEFT JOIN tran_rfq_header b ON a.no_rfq=b.no_rfq
						WHERE
							a.no_rfq=?
							AND a.hub_rfq=b.hub_rfq
							AND (b.sts_ajuan = 'APV' OR b.sts_ajuan = 'CLS')
							AND (a.status='SETUJU' OR a.status='CLOSE')
							AND a.deleted='N' GROUP BY id_supplier
						";

		$num_rows		= $this->db->query($sql2, array($no_rfq))->num_rows();

		$data = array(
			'result' => $result,
			'num_rows' => $num_rows
		);

		$this->load->view('Pembelian/modal_detail_approve', $data);
		return array('row_count' => count($result));
	}

	//==================================================================================================================
	//==================================================PURCHASE ORDER==================================================
	//==================================================================================================================

	public function index_purchase_order()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			// Dialihkan ke dashboard oleh pemanggil (controller) setelah penolakan dicatat.
			return array('reason' => 'access_denied');
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> PO >> Monitoring Purchase Order',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses
		);
		history('View purchase order non material');
		$this->load->view('Pembelian/purchase_order', $data);
		return array();
	}

	public function get_data_json_purchase_order()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/purchase_order";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_purchase_order(
			$requestData['category'],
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_po_header WHERE no_po=?", array($row['no_po']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->_esc($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			//NO PR
			$list_pr		= $this->db->select('no_pr')->get_where('tran_rfq_detail', array('no_po' => $row['no_po']))->result_array();
			$arr_pr = array();
			foreach ($list_pr as $val => $valx) {
				$arr_pr[$val] = $valx['no_pr'];
			}
			$arr_pr = array_unique($arr_pr);
			$arr_pr = array_map(array($this, '_esc'), $arr_pr);
			$dt_pr	= implode("<br>", $arr_pr);

			// PO yang berstatus DELETED menampilkan semua baris; selain itu hanya baris yang belum dihapus.
			if ($row['status'] != 'DELETED') {
				$list_material	= $this->db->query("SELECT nm_barang, qty_purchase, price_ref, price_ref_sup, net_price FROM tran_po_detail WHERE no_po=? AND deleted='N' GROUP BY id_barang", array($row['no_po']))->result_array();
			} else {
				$list_material	= $this->db->query("SELECT nm_barang, qty_purchase, price_ref, price_ref_sup, net_price FROM tran_po_detail WHERE no_po=? GROUP BY id_barang", array($row['no_po']))->result_array();
			}

			$arr_mat = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->_esc(strtoupper($valx['nm_barang']));
			}
			$dt_mat	= implode("<br>", $arr_mat);

			$arr_qty = array();
			foreach ($list_material as $val => $valx) {
				$arr_qty[$val] = number_format($valx['qty_purchase'], 2);
			}
			$dt_qty	= implode("<br>", $arr_qty);

			$arr_pur = array();
			foreach ($list_material as $val => $valx) {
				$arr_pur[$val] = number_format($valx['net_price'], 2);
			}
			$dt_pur	= implode("<br>", $arr_pur);

			$no_po_attr = $this->_esc($row['no_po']);
			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $no_po_attr . "</div>";
			$nestedData[]	= "<div align='center'>" . $dt_pr . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}
			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$status_po = $row['status_po'];
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";
			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='right'>" . number_format($row['total_price'], 2) . "</div>";
			$nestedData[]	= "<div align='left'>" . $this->_esc(get_name('users', 'nm_lengkap', 'username', $row['created_by'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['created_date'])) . "</div>";
			if ($row['status'] == 'COMPLETE') {
				$warna = 'bg-green';
				$status = $row['status'];
			} else if ($row['status'] == 'WAITING IN') {
				$warna = 'bg-blue';
				$status = $row['status'];
			} else if ($row['status'] == 'IN PARSIAL') {
				$warna = 'bg-purple';
				$status = $row['status'];
			} else {
				$warna = 'bg-red';
				$status = $row['status'];
			}
			if ($row['status_po'] == 'CLS') {
				$warna = 'bg-red';
				$status = 'CLOSE';
			}
			$span_bg = "<span class='badge " . $warna . "'>" . $this->_esc($status) . "</span>";

			if (($row['status1'] == 'N' or $row['status2'] == 'N') and $row['deleted'] == 'N' and $row['status'] == 'WAITING IN') {
				if ($row['status1'] == 'N') {
					$warna = 'bg-yellow';
					$status = 'Waiting Approval';
				} else {
					$warna = 'bg-green';
					$status = 'Approved 1';
				}

				if ($row['status2'] == 'N') {
					$warna2 = 'bg-yellow';
					$status2 = 'Waiting Approval 2';
				} else {
					$warna2 = 'bg-green';
					$status2 = 'Approved 2';
				}
				// $span_bg = "<span class='badge ".$warna."'>".$status."</span><br><span class='badge ".$warna2."'>".$status2."</span>";
				$span_bg = "<span class='badge " . $warna . "'>" . $status . "</span>";
			}

			$nestedData[]	= "<div align='left'>" . $span_bg . "</div>";
			$edit_print = "";
			$edit_po = "";
			$print_po = "";
			$delete_po = "";
			$repeat_po = "";
			$request_payment = "";
			$close_po = "";
			$request_payment = "&nbsp;<button type='button' class='btn btn-sm btn-primary request_payment' title='Request Payment' data-no_po='" . $no_po_attr . "'><i class='fa fa-money'></i></button>";
			if ($row['status'] == 'IN PARSIAL') {
				$close_po = "&nbsp;<button type='button' class='btn btn-sm btn-danger close_po' title='Close PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-check'></i></button>";
			}
			if ($row['status'] == 'WAITING IN' and $row['status1'] == 'Y' and $row['status2'] == 'Y') {
				$edit_print	= "&nbsp;<button type='button' class='btn btn-sm btn-warning edit_po' title='Edit Print PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-pencil'></i></button>";
				$print_po	= "&nbsp;<a href='" . base_url('pembelian/print_po2/' . rawurlencode($row['no_po'])) . "' target='_blank' class='btn btn-sm btn-info' title='Print PO' data-role='qtip'><i class='fa fa-print'></i></a>";
				$close_po = "&nbsp;<button type='button' class='btn btn-sm btn-danger close_po' title='Close PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-check'></i></button>";
				// $edit_po	= "&nbsp;<button type='button' class='btn btn-sm btn-success edit_po_qty' title='Edit PO' data-no_po='".$row['no_po']."'><i class='fa fa-edit'></i></button>";
				// $delete_po	= "&nbsp;<button type='button' class='btn btn-sm btn-danger delete_po' title='Delete PO' data-no_po='".$row['no_po']."'><i class='fa fa-trash'></i></button>";
			}
			if ($row['status'] == 'WAITING IN' and $row['status1'] == 'N' and $row['status2'] == 'N') {
				$request_payment = "";
				$edit_print	= "&nbsp;<button type='button' class='btn btn-sm btn-warning edit_po' title='Edit Print PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-pencil'></i></button>";
				$print_po	= "&nbsp;<a href='" . base_url('pembelian/print_po2/' . rawurlencode($row['no_po'])) . "' target='_blank' class='btn btn-sm btn-info' title='Print PO' data-role='qtip'><i class='fa fa-print'></i></a>";
				$edit_po	= "&nbsp;<button type='button' class='btn btn-sm btn-success edit_po_qty' title='Edit PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-edit'></i></button>";
				$delete_po	= "&nbsp;<button type='button' class='btn btn-sm btn-danger delete_po' title='Delete PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-trash'></i></button>";
			}

			if (!empty($row['valid_date']) and $row['valid_date'] >= date('Y-m-d')) {
				$repeat_po	= "&nbsp;<button type='button' class='btn btn-sm bg-purple repeat_po' title='Repeat PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-retweet'></i></button>";
				$print_po	= "&nbsp;<a href='" . base_url('pembelian/print_po2/' . rawurlencode($row['no_po'])) . "' target='_blank' class='btn btn-sm btn-info' title='Print PO' data-role='qtip'><i class='fa fa-print'></i></a>";
			}


			$nestedData[]	= "	<div align='left'>
                                    <button type='button' class='btn btn-sm btn-default detailMat' title='Detail PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-eye'></i></button>
									" . $edit_po . "
									" . $edit_print . "
									" . $print_po . "
									" . $delete_po . "
									" . $request_payment . "
									" . $close_po . "
									" . $repeat_po . "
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
		return count($data);
	}

	public function query_data_json_purchase_order($category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{
		$where = "";
		if ($category <> '0') {
			$where = " AND a.category=" . $this->db->escape($category) . " ";
		}

		$sql = "
			SELECT
			(@row:=@row+1) AS nomor,
				a.*
			FROM
				tran_po_detail b
				LEFT JOIN tran_po_header a ON a.no_po=b.no_po,
				(SELECT @row:=0) r
			WHERE 1=1 AND a.repeat_po IS NULL AND a.status_id = '1' " . $where . "
			AND (
				a.no_po LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.created_by LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
			GROUP BY b.no_po
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'no_po',
			2 => 'category',
			3 => 'nm_supplier'
		);

		// Kolom/arah urut di-whitelist, LIMIT di-cast dan kategori di-escape (sebelumnya disambung mentah ke SQL).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_po';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY a.updated_date DESC, " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	public function print_po()
	{
		$no_po		= $this->uri->segment(3);
		$data_session	= $this->session->userdata;
		$printby		= $data_session['ORI_User']['username'];

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];

		$data = array(
			'Nama_Beda' => $Nama_Beda,
			'printby' => $printby,
			'no_po' => $no_po
		);
		history('Print Purchase Order ' . $no_po);
		$this->load->view('Print/print_po_non_material', $data);
	}

	public function print_po2()
	{
		$no_po		= $this->uri->segment(3);
		$data_session	= $this->session->userdata;
		$printby		= $data_session['ORI_User']['username'];

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];

		$data = array(
			'Nama_Beda' => $Nama_Beda,
			'printby' => $printby,
			'no_po' => $no_po
		);
		history('Print Purchase Order ' . $no_po);
		$this->load->view('Print/print_po_non_material_new', $data);
	}

	public function get_add()
	{
		$id 	= $this->uri->segment(3);
		if (!is_scalar($id) || preg_match('/^[0-9]{1,6}$/', (string)$id) !== 1) {
			return array('reason' => 'invalid_input');
		}
		$no 	= 0;

		$payment = $this->db->get_where('list_help', array('group_by' => 'top'))->result_array();

		$d_Header = "";
		$d_Header .= "<tr class='header_" . $id . "'>";
		$d_Header .= "<td align='left'>";
		$d_Header .= "<select name='detail_po[" . $id . "][group_top]' class='form-control text-left chosen_select' value='" . $id . "'>";
		$d_Header .= "<option value='0'>Select Group TOP</option>";
		foreach ($payment as $val => $valx) {
			$d_Header .= "<option value='" . $this->_esc($valx['name']) . "'>" . $this->_esc(strtoupper($valx['name'])) . "</option>";
		}
		$d_Header .= "</select>";
		$d_Header .= "<input type='hidden' name='detail_po[" . $id . "][term]' class='form-control text-center input-md' value='" . $id . "'>";
		$d_Header .= "</td>";
		$d_Header .= "<td align='left'><input type='text' id='progress_" . $id . "' name='detail_po[" . $id . "][progress]' class='form-control input-md text-center maskM progress_term' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero=''></td>";
		$d_Header .= "<td align='left' class='hidden'><input type='text' id='usd_" . $id . "' name='detail_po[" . $id . "][value_usd]' class='form-control input-md text-right maskM sum_tot_usd' tabindex='-1' readonly></td>";
		$d_Header .= "<td align='left'><input type='text' id='idr_" . $id . "' name='detail_po[" . $id . "][value_idr]' class='form-control input-md text-right maskM sum_tot_idr' ></td>";
		$d_Header .= "<td align='left'><input type='text' id='total_harga_" . $id . "' name='detail_po[" . $id . "][keterangan]' class='form-control input-md text-left'></td>";
		$d_Header .= "<td align='left'><input type='text' name='detail_po[" . $id . "][jatuh_tempo]' class='form-control input-md text-center datepicker' readonly></td>";
		$d_Header .= "<td align='left'><input type='text' name='detail_po[" . $id . "][syarat]' class='form-control input-md'></td>";
		$d_Header .= "<td align='center'>";
		$d_Header .= "&nbsp;<button type='button' class='btn btn-sm btn-danger delPart' title='Delete Part'><i class='fa fa-close'></i></button>";
		$d_Header .= "</td>";
		$d_Header .= "</tr>";


		//add part
		$d_Header .= "<tr id='add_" . $id . "'>";
		$d_Header .= "<td align='left'><button type='button' class='btn btn-sm btn-warning addPart' title='Add TOP'><i class='fa fa-plus'></i>&nbsp;&nbsp;Add TOP</button></td>";
		$d_Header .= "<td align='center' colspan='7'></td>";
		$d_Header .= "</tr>";

		echo json_encode(array(
			'header'			=> $d_Header,
		));
		return array('row_count' => count($payment));
	}

	public function get_kurs()
	{
		$id 	= $this->uri->segment(3);
		if (!$this->_valid_code($id)) {
			return array('reason' => 'invalid_input');
		}
		$query	= $this->db->query("SELECT a.kurs FROM kurs a WHERE a.kode_dari=?", array($id))->result();

		echo json_encode(array(
			'kurs'	=> 1, //$query[0]->kurs,
		));
		return array('row_count' => count($query));
	}

	/** Daftar id angka (satu nilai atau array, maks. 1000); null bila bentuknya salah. */
	private function _ids_list($value)
	{
		if (is_scalar($value)) {
			$value = array($value);
		}
		if (!is_array($value) || empty($value) || count($value) > 1000) {
			return null;
		}
		$ids = array();
		foreach ($value as $v) {
			if (!is_scalar($v) || preg_match('/^[0-9]{1,12}$/', (string)$v) !== 1) {
				return null;
			}
			$ids[(string)$v] = (string)$v;
		}
		return array_values($ids);
	}

	/** PO harus ada dan WAITING IN yang belum disetujui (N/N), seperti tombol hapus di daftar. Mengembalikan array(header, reason|null). */
	private function _po_unapproved($no_po)
	{
		$header = $this->db->get_where('tran_po_header', array('no_po' => $no_po))->result();
		if (empty($header)) {
			return array(null, 'not_found');
		}
		if ($header[0]->status != 'WAITING IN' || $header[0]->status1 != 'N' || $header[0]->status2 != 'N') {
			return array($header, 'locked');
		}
		return array($header, null);
	}

	/**
	 * Hapus item PO dan kembalikan ke pengadaan. $mode: 'rfq' = sebagian (PR + RFQ baru), 'pr' = satu item (PR baru), 'all' = seluruh PO (PR baru, header DELETED).
	 * Mengembalikan {id,row_count} atau {reason}; JSON dijawab di sini.
	 */
	private function _delete_po_items($mode)
	{
		$ok		= array('pesan' => 'Save data success. Thanks ...', 'status' => 1);
		$bad	= array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0);
		$data	= $this->input->post();
		$data	= is_array($data) ? $data : array();
		$no_po	= isset($data['no_po']) ? $data['no_po'] : '';
		if ($mode === 'rfq') {
			$ids = $this->_ids_list(isset($data['checked']) ? $data['checked'] : null);
		} elseif ($mode === 'pr') {
			$ids = (isset($data['id']) && is_scalar($data['id'])) ? $this->_ids_list($data['id']) : null;
		} else {
			$ids = array();
		}
		if (!$this->_valid_code($no_po) || $ids === null) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		list($header_po, $reason) = $this->_po_unapproved($no_po);
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		if ($mode === 'all') {
			$detail = $this->db->get_where('tran_po_detail', array('no_po' => $no_po, 'deleted' => 'N'))->result_array();
		} else {
			$detail = $this->db->select('*')->from('tran_po_detail')->where_in('id', $ids)->where('no_po', $no_po)->where('deleted', 'N')->get()->result_array();
			if (count($detail) !== count($ids)) {
				echo json_encode($bad);
				return array('reason' => 'invalid_input');
			}
		}

		$username	= $this->session->userdata['ORI_User']['username'];
		$now		= date('Y-m-d H:i:s');
		$today		= date('Y-m-d');

		//Urutan PR
		$Ym = date('ym');
		$qIPP			= "SELECT MAX(no_pr) as maxP FROM tran_pr_header WHERE no_pr LIKE 'PR" . $Ym . "%' ";
		$resultIPP		= $this->db->query($qIPP)->result_array();
		$urutan2PR		= (int)substr($resultIPP[0]['maxP'], 6, 4);

		//Urutan PR GROUP
		$qIPPX			= "SELECT MAX(no_pr_group) as maxP FROM tran_pr_header WHERE no_pr_group LIKE 'PR" . $Ym . "%' ";
		$resultIPPX		= $this->db->query($qIPPX)->result_array();
		$urutan2X		= (int)substr($resultIPPX[0]['maxP'], 6, 4);
		$urutan2X++;
		$no_pr_group	= "PR" . $Ym . sprintf('%04s', $urutan2X);

		//Urutan RFQ
		$no_rfq = null;
		if ($mode === 'rfq') {
			$srcMtr			= "SELECT MAX(no_rfq) as maxP FROM tran_rfq_header WHERE no_rfq LIKE 'RFQX" . $Ym . "%' ";
			$resultMtr		= $this->db->query($srcMtr)->result_array();
			$urutan2		= (int)substr($resultMtr[0]['maxP'], 8, 4);
			$urutan2++;
			$no_rfq			= "RFQX" . $Ym . sprintf('%04s', $urutan2);
		}

		$ArrEdit = [];
		$ArrAddPRHeader = [];
		$ArrAddPR = [];
		$ArrAddRFQ = [];

		$SUM_MAT = 0;
		foreach ($detail as $val => $valx) {
			$urutan2PR++;
			$no_pr = "PR" . $Ym . sprintf('%04s', $urutan2PR);

			$ArrEdit[$val]['id'] 			= $valx['id'];
			$ArrEdit[$val]['deleted'] 		= 'Y';
			$ArrEdit[$val]['deleted_by'] 	= $username;
			$ArrEdit[$val]['deleted_date'] = $now;

			$SUM_MAT += $valx['qty_purchase'];

			$ArrAddPR[$val]['no_pr'] 			= $no_pr;
			$ArrAddPR[$val]['no_pr_group'] 		= $no_pr_group;
			$ArrAddPR[$val]['tgl_pr'] 			= $today;
			$ArrAddPR[$val]['category'] 		= $header_po[0]->category;
			if ($mode === 'rfq') {
				$ArrAddPR[$val]['jenis_pembelian'] 	= 'po';
				$ArrAddPR[$val]['no_rfq'] 			= $no_rfq;
			}
			$ArrAddPR[$val]['id_barang'] 		= $valx['id_barang'];
			$ArrAddPR[$val]['nm_barang'] 		= $valx['nm_barang'];
			$ArrAddPR[$val]['qty'] 				= $valx['qty_purchase'];
			$ArrAddPR[$val]['tgl_dibutuhkan'] 	= $valx['tgl_dibutuhkan'];
			$ArrAddPR[$val]['created_by'] 		= $username;
			$ArrAddPR[$val]['created_date'] 	= $now;
			if ($mode !== 'rfq') {
				$ArrAddPR[$val]['app_status'] 	= 'Y';
				$ArrAddPR[$val]['app_by'] 		= $username;
				$ArrAddPR[$val]['app_date'] 	= $now;
			}

			$ArrAddPRHeader[$val]['no_pr'] 			= $no_pr;
			$ArrAddPRHeader[$val]['no_pr_group'] 	= $no_pr_group;
			$ArrAddPRHeader[$val]['tgl_pr'] 		= $today;
			$ArrAddPRHeader[$val]['category'] 		= $header_po[0]->category;
			$ArrAddPRHeader[$val]['created_by'] 	= $username;
			$ArrAddPRHeader[$val]['created_date'] 	= $now;
			$ArrAddPRHeader[$val]['app_status'] 	= 'Y';
			$ArrAddPRHeader[$val]['app_by'] 		= $username;
			$ArrAddPRHeader[$val]['app_date'] 		= $now;

			if ($mode === 'rfq') {
				$ArrAddRFQ[$val]['no_rfq'] 		= $no_rfq;
				$ArrAddRFQ[$val]['hub_rfq'] 	= $no_rfq . "-001";
				$ArrAddRFQ[$val]['id_barang'] 	= $valx['id_barang'];
				$ArrAddRFQ[$val]['nm_barang'] 	= $valx['nm_barang'];
				$ArrAddRFQ[$val]['id_supplier'] = $header_po[0]->id_supplier;
				$ArrAddRFQ[$val]['nm_supplier'] = $header_po[0]->nm_supplier;
				$ArrAddRFQ[$val]['qty'] 		= $valx['qty_purchase'];
				$ArrAddRFQ[$val]['moq'] 			= $valx['moq'];
				$ArrAddRFQ[$val]['tgl_dibutuhkan'] 	= $valx['tgl_dibutuhkan'];
				$ArrAddRFQ[$val]['created_by'] 		= $username;
				$ArrAddRFQ[$val]['created_date'] 	= $now;
			}
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$failed = false;
		if ($mode === 'all') {
			$this->db->where('no_po', $no_po);
			$failed = ($this->db->update('tran_po_header', array(
				'status' => 'DELETED',
				'deleted' => 'Y',
				'deleted_by' => $username,
				'deleted_date' => $now
			)) === false);
		}
		if (!$failed && !empty($ArrEdit)) {
			$failed = ($this->db->update_batch('tran_po_detail', $ArrEdit, 'id') === false);
		}
		if (!$failed && !empty($ArrAddPR)) {
			$failed = ($this->db->insert_batch('tran_pr_detail', $ArrAddPR) === false) || ($this->db->insert_batch('tran_pr_header', $ArrAddPRHeader) === false);
		}
		if (!$failed && !empty($ArrAddRFQ)) {
			$ArrAddRFQHeader = [
				'no_rfq' => $no_rfq,
				'hub_rfq' => $no_rfq . "-001",
				'category' => $header_po[0]->category,
				'id_supplier' => $header_po[0]->id_supplier,
				'nm_supplier' => $header_po[0]->nm_supplier,
				'total_request' => $SUM_MAT,
				'created_by' => $username,
				'created_date' => $now,
				'updated_by' => $username,
				'updated_date' => $now
			];
			$failed = ($this->db->insert_batch('tran_rfq_detail', $ArrAddRFQ) === false) || ($this->db->insert('tran_rfq_header', $ArrAddRFQHeader) === false);
		}
		if ($failed || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}

		if ($mode === 'all') {
			history('Delete semua PO : ' . $no_po . ' / ' . $no_pr_group);
			$this->insert_tracking_pr('PO', $no_po, 'Delete PO', 'User menghapus semua PO');
		} else {
			history('Delete sebagian PO : ' . $no_po);
			$this->insert_tracking_pr('PO', $no_po, 'Delete Sebagian', 'User menghapus sebagian PO');
		}
		echo json_encode($ok);
		return array('id' => (string)$no_po, 'row_count' => count($ArrEdit));
	}

	/** Hapus sebagian PO (item dicentang): item kembali sebagai PR baru + RFQ baru. */
	public function delete_sebagian_po()
	{
		return $this->_delete_po_items('rfq');
	}

	/** Hapus satu item PO: item kembali sebagai PR baru. */
	public function delete_sebagian_po_new()
	{
		return $this->_delete_po_items('pr');
	}

	/** Hapus seluruh PO: semua item kembali sebagai PR baru dan header PO menjadi DELETED. */
	public function delete_semua_po()
	{
		return $this->_delete_po_items('all');
	}

	//==================================================================================================================
	//==============================================NON PURCHASE ORDER==================================================
	//==================================================================================================================

	public function approval_non_po()
	{
		$tanda				= $this->uri->segment(3);
		if ($tanda !== null && $tanda !== '' && !$this->_valid_code($tanda)) {
			return array('reason' => 'invalid_input');
		}
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . '/approval_non_po';
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			// Dialihkan ke dashboard oleh pemanggil (controller) setelah penolakan dicatat.
			return array('reason' => 'access_denied');
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		if ($tanda == 'approval') {
			$tandax = 'Approval';
		} elseif ($tanda == 'non_po') {
			$tandax = 'List';
		} else {
			$tandax = 'Pengajuan';
		}
		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> Non-PO >> ' . $tandax . ' Non PO',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'tanda'			=> $tanda
		);
		history('View Data Approval Pengajuan Non PO');
		$this->load->view('Pembelian/approval_non_po', $data);
		return array();
	}

	public function get_data_json_app_non_po()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/approval_non_po";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_app_non_po(
			$requestData['tanda'],
			$requestData['category'],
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

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}
			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$nestedData[]	= "<div align='center'>" . $this->_esc(strtoupper($row['no_non_po'])) . "</div>";
			$nestedData[]	= "<div align='center'><span class='badge' style='background-color: " . $warna . ";'>" . $this->_esc(strtoupper($category)) . "</span></div>";

			$nestedData[]	= "<div align='left'>" . $this->_esc(strtoupper($row['nm_dept'])) . "</div>";

			$list_barang	= $this->db->get_where('tran_non_po_detail', array('no_non_po' => $row['no_non_po']))->result_array();
			$arr_nmbarang = array();
			$arr_qty = array();
			$arr_tanggal = array();
			foreach ($list_barang as $val => $valx) {
				$get_satuan = $this->db->get_where('raw_pieces', array('id_satuan' => $valx['satuan']))->result();
				$nm_satuan = (!empty($get_satuan)) ? strtolower($get_satuan[0]->kode_satuan) : '';
				$arr_nmbarang[$val] = "&bull; " . $this->_esc(strtoupper($valx['nm_barang']));
				$arr_qty[$val] = "&bull; " . number_format($valx['qty']) . ' ' . $this->_esc($nm_satuan);
				$tgl_dibutuhkan = ($valx['tgl_dibutuhkan'] <> '0000-00-00') ? date('d-M-Y', strtotime($valx['tgl_dibutuhkan'])) : 'not set';
				$arr_tanggal[$val] = "&bull; " . $tgl_dibutuhkan;
			}
			$dt_nama_barang	= implode("<br>", $arr_nmbarang);
			$dt_qty	= implode("<br>", $arr_qty);
			$dt_tanggal	= implode("<br>", $arr_tanggal);

			$nestedData[]	= "<div align='left'>" . $dt_nama_barang . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_tanggal . "</div>";

			if ($row['app_status'] == 'N') {
				$warna 	= 'blue';
				$sts 	= 'WAITING APPROVAL';
			} elseif ($row['app_status'] == 'Y') {
				$warna 	= 'green';
				$sts 	= 'WAITING EXPENSE REPORT';
			} else {
				$warna 	= 'red';
				$sts 	= 'REJECTED';
			}

			if (!empty($row['expense_date'])) {
				$warna 	= 'blue';
				$sts 	= 'EXPENSE REPORT';
			}

			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $sts . "</span></div>";
			$code		= rawurlencode($row['no_non_po']);
			$view		= "<a href='" . base_url('pembelian/app_non_po/' . $code . '/view') . "'  class='btn btn-sm btn-warning' title='View' data-role='qtip'><i class='fa fa-eye'></i></a>";
			$edit		= "";
			$approve	= "";
			$cancel		= "";
			$expense		= "";

			if ($tanda <> 'approval') {
				if ($Arr_Akses['update'] == '1') {
					if ($row['app_status'] == 'N') {
						$edit		= "<a href='" . base_url('pembelian/app_non_po/' . $code) . "' class='btn btn-sm btn-primary' title='Edit' data-role='qtip'><i class='fa fa-edit'></i></a>";
					}
					if ($row['app_status'] == 'Y') {
						$expense	= "<a href='" . base_url('pembelian/expense_non_po/' . $code) . "' class='btn btn-sm btn-success' title='Expense Report' data-role='qtip'><i class='fa fa-credit-card'></i></a>";
					}
				}
			}

			if ($tanda == 'approval') {
				$view		= "";
				if ($Arr_Akses['approve'] == '1') {
					if ($row['app_status'] == 'N') {
						$approve	= "<a href='" . base_url('pembelian/app_non_po/' . $code . '/approve') . "' class='btn btn-sm btn-info' title='Approve' data-role='qtip'><i class='fa fa-check'></i></a>";
					}
				}
			}
			$nestedData[]	= "<div align='left'>
									" . $view . "
                                    " . $edit . "
									" . $approve . "
									" . $cancel . "
									" . $expense . "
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
		return count($data);
	}

	public function query_data_json_app_non_po($tanda, $category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where = "";
		if ($tanda == 'approval') {
			$where = "AND a.app_status = 'N' ";
		}
		if ($tanda == 'non_po') {
			$where = "AND a.app_status = 'Y' ";
		}

		$where2 = "";
		if ($category <> '0') {
			$where2 = " AND a.category=" . $this->db->escape($category) . " ";
		}
		$sql = "
			SELECT
				(@row:=@row+1) AS nomor,
				a.*,
				d.nm_dept
			FROM
				tran_non_po_header a
				LEFT JOIN tran_pr_detail b ON a.no_non_po=b.no_rfq
				LEFT JOIN rutin_non_planning_detail c ON b.id_barang=c.id
				LEFT JOIN rutin_non_planning_header e ON c.no_pengajuan=e.no_pengajuan
				LEFT JOIN department d ON e.id_dept=d.id,
				(SELECT @row:=0) r
		    WHERE 1=1 " . $where . " " . $where2 . " AND (
				a.no_non_po LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.pic LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
			GROUP BY a.no_non_po
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'no_non_po'
		);

		// Kolom/arah urut di-whitelist, LIMIT di-cast dan kategori di-escape (sebelumnya disambung mentah ke SQL).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_non_po';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	/** Halaman edit/view/approve pengajuan non PO (GET). Penyimpanan ada di app_non_po_save(). */
	public function app_non_po()
	{
		$id 		= $this->uri->segment(3);
		$approve 	= $this->uri->segment(4);
		$non_po 	= $this->uri->segment(5);
		if (!$this->_valid_code($id) || !in_array($approve, array(null, '', 'view', 'approve'), true) || !($non_po === null || $non_po === '' || $this->_valid_code($non_po))) {
			return array('reason' => 'invalid_input');
		}
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . '/approval_non_po';
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}

		$header 	= $this->db->query("SELECT * FROM tran_non_po_header WHERE no_non_po=?", array($id))->result();
		if (empty($header)) {
			return array('reason' => 'not_found');
		}
		$data_Group	= $this->master_model->getArray('groups', array(), 'id', 'name');
		$detail 	= $this->db->query("SELECT * FROM tran_non_po_detail WHERE no_non_po=?", array($id))->result_array();
		$datacoa 	= $this->db->query("SELECT * FROM coa_category WHERE tipe='NONRUTIN' ")->result_array();
		$satuan		= $this->db->get_where('raw_pieces', array('delete' => 'N'))->result_array();
		$tanda 		= 'Edit';
		if (!empty($approve)) {
			$tanda 		= ($approve == 'view') ? 'View' : 'Approve';
		}
		$data = array(
			'title'				=> $tanda . ' Non PO',
			'action'		=> strtolower($tanda),
			'akses_menu'	=> $Arr_Akses,
			'header'		=> $header,
			'detail'		=> $detail,
			'datacoa'		=> $datacoa,
			'satuan'		=> $satuan,
			'approve'		=> $approve,
			'non_po'		=> $non_po,
			'id'			=> $id
		);

		$this->load->view('Pembelian/app_non_po', $data);
		return array('id' => (string)$id, 'row_count' => count($detail));
	}

	/** Simpan perubahan (edit) atau approval pengajuan non PO (POST). Mengembalikan {id,row_count} atau {reason}; JSON dijawab di sini. */
	public function app_non_po_save()
	{
		$data	= $this->input->post();
		$data	= is_array($data) ? $data : array();
		$bad	= array('pesan' => 'Process data failed. Please try again later ...', 'status' => 0, 'approve' => '');
		$code_plan = isset($data['id']) ? $data['id'] : '';
		$tanda = isset($data['tanda']) ? $data['tanda'] : '';
		$approve = isset($data['approve']) ? $data['approve'] : '';
		$pic = isset($data['pic']) ? $data['pic'] : '';
		$keterangan = isset($data['keterangan']) ? $data['keterangan'] : '';
		$sts_app = !empty($data['sts_app']) ? $data['sts_app'] : '';
		$reason = !empty($data['reason']) ? $data['reason'] : '';
		$detail = isset($data['detail']) ? $data['detail'] : null;
		$username = $this->session->userdata['ORI_User']['username'];
		$dateTime = date('Y-m-d H:i:s');

		$valid = $this->_valid_code($code_plan) && is_scalar($tanda) && strlen((string)$tanda) <= 50 && ($approve === '' || $approve === 'approve')
			&& is_scalar($pic) && strlen((string)$pic) <= 255 && is_scalar($keterangan) && strlen((string)$keterangan) <= 2000
			&& is_scalar($reason) && strlen((string)$reason) <= 1000 && is_array($detail) && !empty($detail) && count($detail) <= 1000;
		if ($approve === 'approve' && !in_array($sts_app, array('Y', 'D'), true)) {
			$valid = false;
		}
		$ids = array();
		if ($valid) {
			foreach ($detail as $valx) {
				if (!is_array($valx) || !isset($valx['id']) || !is_scalar($valx['id']) || preg_match('/^[0-9]{1,12}$/', (string)$valx['id']) !== 1
					|| $this->_decimal(isset($valx['qty']) ? $valx['qty'] : '') === null || $this->_decimal(isset($valx['price_unit']) ? $valx['price_unit'] : '') === null) { $valid = false; break; }
				foreach (array('nm_barang' => 500, 'keterangan' => 500, 'tanggal' => 30, 'satuan' => 20) as $key => $max) {
					if (isset($valx[$key]) && (!is_scalar($valx[$key]) || strlen((string)$valx[$key]) > $max)) $valid = false;
				}
				$ids[(string)$valx['id']] = (string)$valx['id'];
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$bad['approve'] = (string)$approve;

		$header = $this->db->query("SELECT app_status FROM tran_non_po_header WHERE no_non_po=? LIMIT 1", array($code_plan))->row_array();
		if (empty($header)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		// Edit dan approval hanya untuk pengajuan yang menunggu approval (app_status N), sama dengan tombol di daftar.
		if ($header['app_status'] != 'N') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		$own = $this->db->select('id')->from('tran_non_po_detail')->where('no_non_po', $code_plan)->where_in('id', array_values($ids))->get()->result_array();
		if (count($own) !== count($ids)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$SUM_QTY = 0;
		$SUM_HARGA = 0;
		$ArrDetail = array();
		foreach ($detail as $val => $valx) {
			$qty 	= $this->_decimal($valx['qty']);
			$harga 	= $this->_decimal($valx['price_unit']);
			$SUM_QTY 	+= $qty;
			$SUM_HARGA 	+= $harga * $qty;
			$nm_barang = strtolower(isset($valx['nm_barang']) ? (string)$valx['nm_barang'] : '');
			$ket = strtolower(isset($valx['keterangan']) ? (string)$valx['keterangan'] : '');
			$tgl = isset($valx['tanggal']) ? (string)$valx['tanggal'] : '';
			$ArrDetail[$val]['id'] 				= $valx['id'];
			$ArrDetail[$val]['nm_barang'] 		= $nm_barang;
			if ($approve === 'approve') {
				$ArrDetail[$val]['qty_rev'] 		= $qty;
				$ArrDetail[$val]['price_unit_rev'] 	= $harga;
				$ArrDetail[$val]['keterangan'] 		= $ket;
				$ArrDetail[$val]['tgl_dibutuhkan'] 	= $tgl;
				$ArrDetail[$val]['satuan'] 			= isset($valx['satuan']) ? (string)$valx['satuan'] : '';
				$ArrDetail[$val]['created_by'] 		= $username;
				$ArrDetail[$val]['created_date'] 	= $dateTime;
				$ArrDetail[$val]['app_reason'] 		= strtolower((string)$reason);
				$ArrDetail[$val]['app_status'] 		= $sts_app;
				$ArrDetail[$val]['app_by'] 			= $username;
				$ArrDetail[$val]['app_date'] 		= $dateTime;
			} else {
				$ArrDetail[$val]['qty'] 			= $qty;
				$ArrDetail[$val]['price_unit'] 		= $harga;
				$ArrDetail[$val]['keterangan'] 		= $ket;
				$ArrDetail[$val]['tgl_dibutuhkan'] 	= $tgl;
				$ArrDetail[$val]['created_by'] 		= $username;
				$ArrDetail[$val]['created_date'] 	= $dateTime;
			}
		}
		if ($approve === 'approve') {
			$ArrHeader		= array(
				'pic' 			=> strtolower((string)$pic),
				'keterangan' 	=> strtolower((string)$keterangan),
				'qty_rev' 		=> $SUM_QTY,
				'nilai_rev' 	=> $SUM_HARGA,
				'updated_by'	=> $username,
				'updated_date'	=> $dateTime,
				'app_status' 	=> $sts_app,
				'app_by'		=> $username,
				'app_date'		=> $dateTime,
				'app_reason' 	=> strtolower((string)$reason),
			);
		} else {
			$ArrHeader		= array(
				'pic' 			=> strtolower((string)$pic),
				'keterangan' 	=> strtolower((string)$keterangan),
				'qty' 			=> $SUM_QTY,
				'nilai_request' => $SUM_HARGA,
				'updated_by'	=> $username,
				'updated_date'	=> $dateTime
			);
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where(array('no_non_po' => $code_plan));
		if ($this->db->update('tran_non_po_header', $ArrHeader) === false || $this->db->update_batch('tran_non_po_detail', $ArrDetail, 'id') === false || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}
		history($tanda . ' pengajuan budget non rutin ' . $code_plan);
		echo json_encode(array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'approve' => (string)$approve));
		return array('id' => (string)$code_plan, 'row_count' => count($ArrDetail));
	}

	public function get_add_non_po()
	{
		$nomor 	= $this->uri->segment(3);
		if (!is_scalar($nomor) || preg_match('/^[0-9]{1,6}$/', (string)$nomor) !== 1) {
			return array('reason' => 'invalid_input');
		}
		$no 	= 0;

		$d_Header = "";
		$d_Header .= "<tr class='header_" . $nomor . "'>";
		$d_Header .= "<td align='center'>" . $nomor . "</td>";
		$d_Header .= "<td align='left'><input type='text' name='detail[" . $nomor . "][nm_barang]' class='form-control input-md'></td>";
		$d_Header .= "<td align='left'><input type='text' id='qty_" . $nomor . "' name='detail[" . $nomor . "][qty]' class='form-control input-md text-center maskM sum_tot' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero=''></td>";
		$d_Header .= "<td align='left'><input type='text' id='harga_" . $nomor . "' name='detail[" . $nomor . "][price_unit]' class='form-control input-md text-right maskM sum_tot' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero=''></td>";
		$d_Header .= "<td align='left'><input type='text' id='total_harga_" . $nomor . "' name='detail[" . $nomor . "][total_harga]' class='form-control input-md text-right maskM jumlah_all' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero='' readonly></td>";
		$d_Header .= "<td align='left'><input type='text' name='detail[" . $nomor . "][tanggal]' class='form-control input-md datepicker' readonly></td>";
		$d_Header .= "<td align='left'><input type='text' name='detail[" . $nomor . "][keterangan]' class='form-control input-md'></td>";
		$d_Header .= "<td align='center'><button type='button' class='btn btn-sm btn-danger delPart' title='Delete Part'><i class='fa fa-close'></i></button></td>";
		$d_Header .= "</tr>";


		//add part
		$d_Header .= "<tr id='add_" . $nomor . "'>";
		$d_Header .= "<td align='left'><button type='button' class='btn btn-sm btn-warning addPart' title='Add TOP'><i class='fa fa-plus'></i>&nbsp;&nbsp;Add TOP</button></td>";
		$d_Header .= "<td align='center' colspan='7'></td>";
		$d_Header .= "</tr>";

		echo json_encode(array(
			'header'			=> $d_Header,
		));
		return array('row_count' => 1);
	}

	//NEW
	public function modal_po()
	{
		$query 		= "	SELECT
								a.id_supplier,
								b.nm_supplier
							FROM
								tran_rfq_detail a
								LEFT JOIN supplier b ON a.id_supplier = b.id_supplier
							WHERE
								a.status_apv = 'SETUJU'
								AND a.qty_po < a.qty
							GROUP BY
								a.id_supplier
							ORDER BY
								b.nm_supplier ASC ";
		$restQuery = $this->db->query($query)->result_array();
		$data = array(
			'supList' => $restQuery
		);
		$this->load->view('Pembelian/modal_po', $data);
		return array('row_count' => count($restQuery));
	}

	/** Angka dari form: koma dihapus, kosong dianggap 0; null bila bukan angka. */
	private function _decimal($value)
	{
		if (!is_scalar($value)) {
			return null;
		}
		$number = str_replace(',', '', (string)$value);
		if ($number === '') {
			return '0';
		}
		return is_numeric($number) ? $number : null;
	}

	/** Membuat PO dari baris RFQ yang dicentang (POST). Mengembalikan {id,row_count} atau {reason}; JSON dijawab di sini. */
	public function modal_po_save()
	{
		$data			= $this->input->post();
		$data			= is_array($data) ? $data : array();
		$ok				= array('pesan' => 'Insert data success. Thanks ...', 'status' => 1);
		$bad			= array('pesan' => 'Insert data failed. Please try again later ...', 'status' => 0);
		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		$category 		= isset($data['category2']) ? $data['category2'] : null;

		$valid = in_array($category, array('asset', 'rutin', 'non rutin'), true) && isset($data['check']) && is_array($data['check']) && !empty($data['check']) && count($data['check']) <= 1000
			&& isset($data['tanggal_dibutuhkan']) && is_scalar($data['tanggal_dibutuhkan']) && strtotime((string)$data['tanggal_dibutuhkan']) !== false
			&& (empty($data['valid_date']) || (is_scalar($data['valid_date']) && strtotime((string)$data['valid_date']) !== false));
		$num = array();
		foreach (array('total_po', 'discount', 'net_price', 'tax', 'net_plus_tax', 'delivery_cost', 'grand_total') as $key) {
			$num[$key] = $this->_decimal(isset($data[$key]) ? $data[$key] : '');
			if ($num[$key] === null) $valid = false;
		}
		$ids = array();
		if ($valid) {
			foreach ($data['check'] as $vaxl) {
				if (!is_scalar($vaxl) || preg_match('/^[0-9]{1,12}$/', (string)$vaxl) !== 1) { $valid = false; break; }
				$id = (string)$vaxl;
				$ids[$id] = $id;
				foreach (array('purchase_', 'harga_idr_', 'total_harga_') as $prefix) {
					if ($this->_decimal(isset($data[$prefix . $id]) ? $data[$prefix . $id] : '') === null) $valid = false;
				}
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$detail 	= $this->db->from('tran_rfq_detail')->where_in('id', array_values($ids))->get()->result_array();
		if (count($detail) !== count($ids)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		// Hanya baris RFQ yang sudah disetujui dan masih punya sisa qty, dari satu supplier (UI memilih satu supplier per PO).
		$suppliers = array();
		foreach ($detail as $row) {
			if ($row['status_apv'] != 'SETUJU' || !($row['qty_po'] < $row['qty'])) {
				echo json_encode($bad);
				return array('reason' => 'locked');
			}
			$suppliers[$row['id_supplier']] = true;
		}
		if (count($suppliers) !== 1) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$Ym = date('ym');
		//pengurutan kode
		$srcMtr			= "SELECT MAX(no_po) as maxP FROM tran_po_header WHERE no_po LIKE 'POX" . $Ym . "%' ";
		$resultMtr		= $this->db->query($srcMtr)->result_array();
		$angkaUrut2		= $resultMtr[0]['maxP'];
		$urutan2		= (int)substr($angkaUrut2, 7, 4);
		$urutan2++;
		$urut2			= sprintf('%04s', $urutan2);
		$no_po			= "POX" . $Ym . $urut2;

		$tgl_dibutuhkan	= date('Y-m-d', strtotime($data['tanggal_dibutuhkan']));
		$valid_date		= (!empty($data['valid_date'])) ? date('Y-m-d', strtotime($data['valid_date'])) : NULL;

		$hub_rfq 	= $detail[0]['hub_rfq'];
		$headerRFQ	= $this->db->get_where('tran_rfq_header', array('hub_rfq' => $hub_rfq))->result();

		$ArrHeader = array();
		$ArrDetail = array();
		$ArrUpdate = array();

		$SUM_MAT = 0;
		foreach ($detail as $val2 => $valx22) {
			$qty_po = $this->_decimal($data['purchase_' . $valx22['id']]);
			$net_pricedtl = $this->_decimal($data['harga_idr_' . $valx22['id']]);
			$total_price = $this->_decimal($data['total_harga_' . $valx22['id']]);

			$SUM_MAT += $qty_po;

			$ArrDetail[$val2]['no_po'] 			= $no_po;
			$ArrDetail[$val2]['id_barang'] 		= $valx22['id_barang'];
			$ArrDetail[$val2]['nm_barang'] 		= $valx22['nm_barang'];
			$ArrDetail[$val2]['qty_purchase'] 	= $qty_po;
			$ArrDetail[$val2]['qty_po'] 		= $qty_po;
			$ArrDetail[$val2]['net_price'] 		= $net_pricedtl;
			$ArrDetail[$val2]['total_price'] 	= $total_price;
			$ArrDetail[$val2]['price_ref'] 		= $valx22['price_ref'];
			$ArrDetail[$val2]['price_ref_sup'] 	= $valx22['price_ref_sup'];
			$ArrDetail[$val2]['moq'] 			= $valx22['moq'];
			$ArrDetail[$val2]['tgl_dibutuhkan'] = $valx22['tgl_dibutuhkan'];
			$ArrDetail[$val2]['lead_time'] 		= $valx22['lead_time'];
			$ArrDetail[$val2]['top'] 			= $valx22['top'];
			$ArrDetail[$val2]['satuan'] 		= (($valx22['satuan'] == "") ? '21' : $valx22['satuan']);
			$ArrDetail[$val2]['created_by'] 	= $Username;
			$ArrDetail[$val2]['created_date'] 	= $dateTime;

			$ArrUpdate[$val2]['id'] 			= $valx22['id'];
			$ArrUpdate[$val2]['no_po'] 			= $no_po;
			$ArrUpdate[$val2]['qty_po'] 		= $valx22['qty_po'] + $qty_po;
		}

		$ArrHeader['no_po'] 			= $no_po;
		$ArrHeader['category'] 			= $category;
		$ArrHeader['id_supplier'] 		= $valx22['id_supplier'];
		$ArrHeader['nm_supplier'] 		= get_name('supplier', 'nm_supplier', 'id_supplier', $valx22['id_supplier']);
		$ArrHeader['total_material'] 	= $SUM_MAT;
		$ArrHeader['total_price'] 		= $num['grand_total'];
		$ArrHeader['tax'] 				= $num['tax'];
		$ArrHeader['total_po'] 			= $num['total_po'];
		$ArrHeader['discount'] 			= $num['discount'];
		$ArrHeader['net_price'] 		= $num['net_price'];
		$ArrHeader['net_plus_tax'] 		= $num['net_plus_tax'];
		$ArrHeader['delivery_cost'] 	= $num['delivery_cost'];
		$ArrHeader['tgl_dibutuhkan'] 	= $tgl_dibutuhkan;
		$ArrHeader['mata_uang'] 		= (!empty($headerRFQ[0]->currency)) ? $headerRFQ[0]->currency : NULL;
		$ArrHeader['valid_date'] 		= $valid_date;
		$ArrHeader['npwp'] 		= '01.081.598.3-431.000';
		$ArrHeader['phone'] 	= '021-8972193';
		$ArrHeader['created_by'] 		= $Username;
		$ArrHeader['created_date'] 		= $dateTime;
		$ArrHeader['updated_by'] 		= $Username;
		$ArrHeader['updated_date'] 		= $dateTime;

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->insert('tran_po_header', $ArrHeader) === false
			|| $this->db->insert_batch('tran_po_detail', $ArrDetail) === false
			|| $this->db->update_batch('tran_rfq_detail', $ArrUpdate, 'id') === false || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}

		history('Create PO ' . $no_po . '/' . $valx22['hub_rfq'] . '/' . $valx22['id']);
		$this->insert_tracking_pr('PO', $no_po, 'Create PO', 'User membuat PO');
		echo json_encode($ok);
		return array('id' => (string)$no_po, 'row_count' => count($ArrDetail));
	}

	public function get_data_json_list_rfq()
	{
		// $controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_list_rfq(
			$requestData['id_supplier'],
			$requestData['category'],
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

			$rid = $this->_esc($row['id']);
			$nestedData 	= array();
			$nestedData[]	= "<div align='center'><input type='checkbox' name='check[" . $rid . "]' class='chk_personal check_pr' data-nomor='" . $rid . "' value='" . $rid . "'></div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_rfq']) . "
									<input type='hidden' name='harga_idr_" . $rid . "' value='" . $this->_esc($row['harga_idr']) . "' class='harga_idr_val'>
									<input type='hidden' name='total_harga_" . $rid . "' value='" . $this->_esc($row['total_harga']) . "' class='total_harga_val'></div>";
			$nestedData[]	= "<div align='left'>" . $this->_esc(strtoupper($row['nm_barang'])) . "</div>";
			$nestedData[]	= "<div align='right'>" . number_format($row['qty'], 2) . "</div>";
			$nestedData[]	= "<div align='right'>" . number_format($row['qty_po'], 2) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['tgl_dibutuhkan'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['created_by']) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['created_date'])) . "</div>";
			$nestedData[]	= "<div align='right' class='harga_idr'>" . number_format($row['harga_idr'], 2) . "</div>";
			$nestedData[]	= "<div align='left'><span class='text-primary text-bold'>" . $this->_esc($row['currency']) . "</span></div>";
			$nestedData[]	= "<div align='center'>
									<input type='text' name='purchase_" . $rid . "' id='purchase_" . $rid . "' value='" . $this->_esc($row['qty']) . "' class='form-control input-md text-right maskM qty_po' style='width:100%;'>
								</div><script type='text/javascript'>$('.maskM').autoNumeric('init', {mDec: '2', aPad: false});</script>";
			$nestedData[]	= "<div align='right' class='total_harga'>" . number_format($row['total_harga'], 2) . "</div>";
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
		return count($data);
	}

	public function query_data_json_list_rfq($id_supplier, $category, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{
		$where = "";
		if ($id_supplier <> '0') {
			$where = " AND a.id_supplier = " . $this->db->escape($id_supplier);
		}

		$where2 = "";
		if ($category <> '0') {
			$where2 = " AND b.category=" . $this->db->escape($category) . " ";
		}
		$sql = "
			SELECT
			(@row:=@row+1) AS nomor,
				a.*,
				b.category,
				b.currency
			FROM
				tran_rfq_detail a
				LEFT JOIN tran_rfq_header b ON a.hub_rfq=b.hub_rfq,
				(SELECT @row:=0) r
		    WHERE 1=1 " . $where . " " . $where2 . "
				AND a.status_apv = 'SETUJU'
				AND a.qty_po < a.qty
			AND (
				a.no_rfq LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_barang LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'no_rfq',
			2 => 'close_date',
			3 => 'nm_barang'
		);

		// Kolom/arah urut di-whitelist, LIMIT di-cast, supplier dan kategori di-escape (sebelumnya disambung mentah ke SQL).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_rfq';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY  " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	//approve
	public function get_data_json_purchase_order_approve()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/approval_po";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->query_data_json_purchase_order_apporve(
			$requestData['id'],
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

		$ID = $requestData['id'];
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_po_header WHERE no_po=?", array($row['no_po']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->_esc($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			// PO yang berstatus DELETED menampilkan semua baris; selain itu hanya baris yang belum dihapus.
			if ($row['status'] != 'DELETED') {
				$list_material	= $this->db->query("SELECT nm_barang, qty_purchase, price_ref, price_ref_sup, net_price, total_price FROM tran_po_detail WHERE no_po=? AND deleted='N' GROUP BY id_barang", array($row['no_po']))->result_array();
			} else {
				$list_material	= $this->db->query("SELECT nm_barang, qty_purchase, price_ref, price_ref_sup, net_price, total_price FROM tran_po_detail WHERE no_po=? GROUP BY id_barang", array($row['no_po']))->result_array();
			}
			$arr_mat = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->_esc(strtoupper($valx['nm_barang']));
			}
			$dt_mat	= implode("<br>", $arr_mat);

			$arr_qty = array();
			foreach ($list_material as $val => $valx) {
				$arr_qty[$val] = number_format($valx['qty_purchase']);
			}
			$dt_qty	= implode("<br>", $arr_qty);

			$arr_pur = array();
			foreach ($list_material as $val => $valx) {
				$arr_pur[$val] = number_format($valx['net_price']);
			}
			$dt_pur	= implode("<br>", $arr_pur);

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $this->_esc($row['no_po']) . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_pur . "</div>";
			$nestedData[]	= "<div align='right'>" . number_format($row['total_price'], 2) . "</div>";

			$app1 = "<button type='button' class='btn btn-sm btn-success approved' title='Approval' data-id='" . $this->_esc($ID) . "' data-no_po='" . $this->_esc($row['no_po']) . "'><i class='fa fa-check'></i></button>";

			$nestedData[]	= "	<div align='center'>
                                    " . $app1 . "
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
		return count($data);
	}

	public function query_data_json_purchase_order_apporve($id, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		// Tahap approval hanya 1 atau 2 (nama kolom status1/status2); nilai lain (mis. kosong) menghasilkan daftar kosong seperti sebelumnya.
		$id = is_scalar($id) ? (string)$id : '';
		$WHERE = "";
		if ($id === '1' || $id === '2') {
			$WHERE = "AND status" . $id . " = 'N'";
			if ($id === '2') {
				$WHERE .= " AND (a.total_price * 14000) > 50000000";
			}
		} else {
			$WHERE = "AND 1 = 0";
		}

		$sql = "SELECT
					a.*
				FROM
					tran_po_header a
				WHERE 1=1
					" . $WHERE . "
					AND a.deleted = 'N'
					AND (
						a.no_po LIKE '%" . $this->db->escape_like_str($like_value) . "%'
						OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
					)
				";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		// Kolom 0 dulu 'nomor' yang tidak ada di SELECT; diganti no_po. Kolom/arah urut di-whitelist dan LIMIT di-cast.
		$columns_order_by = array(
			0 => 'no_po',
			1 => 'no_po',
			2 => 'nm_supplier'
		);

		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_po';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}
	function po_top()
	{
		$no_po 		= $this->uri->segment(3);
		if (!$this->_valid_code($no_po)) {
			return array('reason' => 'invalid_input');
		}
		$result		= $this->db->get_where('tran_po_header', array('no_po' => $no_po))->result();
		if (empty($result)) {
			return array('reason' => 'not_found');
		}
		$data_kurs 	= $this->db->limit(1)->get_where('kurs', array('kode_dari' => 'USD'))->result();
		$get_RFQ = get_name('tran_rfq_detail', 'no_rfq', 'no_po', $no_po);
		$result_RFQ	= $this->db->get_where('tran_rfq_header', array('no_rfq' => $get_RFQ))->result();

		$sql_detail = "SELECT a.*, b.nm_supplier FROM tran_po_detail a LEFT JOIN tran_po_header b ON a.no_po=b.no_po WHERE a.no_po=?";

		if ($result[0]->status != 'DELETED') {
			$sql_detail = "SELECT a.*, b.nm_supplier FROM tran_po_detail a LEFT JOIN tran_po_header b ON a.no_po=b.no_po WHERE a.no_po=? AND a.deleted='N'";
		}
		$result_det		= $this->db->query($sql_detail, array($no_po))->result_array();

		$data_top		= $this->db->get_where('billing_top', array('no_po' => $no_po))->result_array();

		$payment = $this->db->get_where('list_help', array('group_by' => 'top'))->result_array();

		$data = array(
			'data' 		=> $result,
			'data_rfq' 	=> $result_RFQ,
			'data_kurs' => $data_kurs,
			'data_top' => $data_top,
			'payment' => $payment,
			'result' => $result_det
		);

		$this->load->view('Pembelian/form_top', $data);
		return array('row_count' => count($result_det));
	}

	/** Simpan TOP PO (POST). Mengembalikan {id,row_count} atau {reason}; JSON dijawab di sini. */
	function save_po_top()
	{
		$ok		= array('pesan' => 'Save data success. Thanks ...', 'status' => 1);
		$bad	= array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0);
		$data	= $this->input->post();
		$data	= is_array($data) ? $data : array();
		$no_po	= isset($data['no_po']) ? $data['no_po'] : '';
		$detail_po = !empty($data['detail_po']) ? $data['detail_po'] : array();
		$username = $this->session->userdata['ORI_User']['username'];

		$valid = $this->_valid_code($no_po) && is_array($detail_po) && count($detail_po) <= 200;
		if ($valid) {
			foreach ($detail_po as $valx) {
				if (!is_array($valx)) { $valid = false; break; }
				if (empty($valx['progress'])) continue;
				foreach (array('progress', 'value_usd', 'value_idr') as $key) {
					if ($this->_decimal(isset($valx[$key]) ? $valx[$key] : '') === null) $valid = false;
				}
				foreach (array('group_top', 'keterangan', 'jatuh_tempo', 'syarat') as $key) {
					if (isset($valx[$key]) && (!is_scalar($valx[$key]) || strlen((string)$valx[$key]) > 500)) $valid = false;
				}
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		// PO harus ada dan belum dihapus.
		$po = $this->db->query("SELECT status FROM tran_po_header WHERE no_po=? LIMIT 1", array($no_po))->result_array();
		if (empty($po)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ($po[0]['status'] == 'DELETED') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}

		$ArrEditPO = array();
		$no = 0;
		foreach ($detail_po as $val => $valx) {
			$no++;
			if (!empty($valx['progress'])) {
				$ArrEditPO[$val]['no_po'] 		= $no_po;
				$ArrEditPO[$val]['category'] 	= 'pembelian material';
				$ArrEditPO[$val]['term'] 		= $no;
				$ArrEditPO[$val]['group_top'] 	= isset($valx['group_top']) ? (string)$valx['group_top'] : '';
				$ArrEditPO[$val]['progress'] 	= $this->_decimal($valx['progress']);
				$ArrEditPO[$val]['value_usd'] 	= $this->_decimal(isset($valx['value_usd']) ? $valx['value_usd'] : '');
				$ArrEditPO[$val]['value_idr'] 	= $this->_decimal(isset($valx['value_idr']) ? $valx['value_idr'] : '');
				$ArrEditPO[$val]['keterangan'] 	= strtolower(isset($valx['keterangan']) ? (string)$valx['keterangan'] : '');
				$ArrEditPO[$val]['jatuh_tempo'] = isset($valx['jatuh_tempo']) ? (string)$valx['jatuh_tempo'] : '';
				$ArrEditPO[$val]['syarat'] 		= strtolower(isset($valx['syarat']) ? (string)$valx['syarat'] : '');
				$ArrEditPO[$val]['created_by'] 	= $username;
				$ArrEditPO[$val]['created_date'] = date('Y-m-d H:i:s');
			}
		}

		$hist_top 		= $this->db->query("SELECT * FROM billing_top WHERE no_po=?", array($no_po))->result_array();
		$ArrEditPOHist 	= array();
		foreach ($hist_top as $val => $valx) {
			$ArrEditPOHist[$val]['no_po'] 		= $valx['no_po'];
			$ArrEditPOHist[$val]['category'] 	= $valx['category'];
			$ArrEditPOHist[$val]['term'] 		= $valx['term'];
			$ArrEditPOHist[$val]['progress'] 	= $valx['progress'];
			$ArrEditPOHist[$val]['value_usd'] 	= $valx['value_usd'];
			$ArrEditPOHist[$val]['value_idr'] 	= $valx['value_idr'];
			$ArrEditPOHist[$val]['keterangan'] 	= $valx['keterangan'];
			$ArrEditPOHist[$val]['jatuh_tempo'] = $valx['jatuh_tempo'];
			$ArrEditPOHist[$val]['syarat'] 		= $valx['syarat'];
			$ArrEditPOHist[$val]['created_by'] 	= $valx['created_by'];
			$ArrEditPOHist[$val]['created_date'] = $valx['created_date'];
			$ArrEditPOHist[$val]['hist_by'] 	= $username;
			$ArrEditPOHist[$val]['hist_date']	= date('Y-m-d H:i:s');
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_po', $no_po);
		$this->db->where('proses_inv', '0');
		$this->db->where('invoice_total', '0');
		$failed = ($this->db->delete('billing_top') === false);
		if (!$failed && !empty($ArrEditPO)) {
			$failed = ($this->db->insert_batch('billing_top', $ArrEditPO) === false);
		}
		if (!$failed && !empty($ArrEditPOHist)) {
			$failed = ($this->db->insert_batch('hist_billing_top', $ArrEditPOHist) === false);
		}
		if ($failed || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}
		history('Edit PO custom TOP : ' . $no_po);
		echo json_encode($ok);
		return array('id' => (string)$no_po, 'row_count' => count($ArrEditPO));
	}

	public function insert_tracking_pr($tipe_dokumen, $no_dokumen, $aksi, $keterangan = '')
	{
		$created_by = $this->auth->user_name();
		
		// $list_pr = [];
		// if ($tipe_dokumen == 'PR') {
		// 	$list_pr[] = $no_dokumen;
		// } elseif ($tipe_dokumen == 'RFQ' || $tipe_dokumen == 'PERBANDINGAN' || $tipe_dokumen == 'PENGAJUAN' || $tipe_dokumen == 'APPROVAL') {
		// 	$this->db->select('no_pr');
		// 	$this->db->group_by('no_pr');
		// 	$res = $this->db->get_where('tran_rfq_detail', ['no_rfq' => $no_dokumen])->result();
		// 	foreach ($res as $r) { $list_pr[] = $r->no_pr; }
		// } elseif ($tipe_dokumen == 'PO') {
		// 	$this->db->select('no_pr');
		// 	$this->db->group_by('no_pr');
		// 	$res = $this->db->get_where('tran_po_detail', ['no_po' => $no_dokumen])->result();
		// 	foreach ($res as $r) { $list_pr[] = $r->no_pr; }
		// }
		$list_pr[] = $no_dokumen;

		if (!empty($list_pr)) {
			$insert_data = [];
			foreach ($list_pr as $pr) {
				if(!empty($pr)){
					$insert_data[] = [
						'no_pr' => $pr,
						'tipe_dokumen' => $tipe_dokumen,
						'no_dokumen' => $no_dokumen,
						'aksi' => $aksi,
						'keterangan' => $keterangan,
						'created_by' => $created_by,
						'created_at' => date('Y-m-d H:i:s')
					];
				}
			}
			if (!empty($insert_data)) {
				$this->db->insert_batch('tr_tracking_pembelian', $insert_data);
			}
		}
	}
}
