<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

require_once 'vendor/autoload.php';

use Mpdf\Mpdf;
/*
 * @author harboens
 * @copyright Copyright (c) 2021, Harboens
 *
 * This is controller for Budget
 */

$listtahun = array();
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Budget_coa extends Admin_Controller
{
    use Document_activity_hook;


	protected $viewPermission   = "Budget.View";
	protected $addPermission    = "Budget.Add";
	protected $managePermission = "Budget.Manage";
	protected $deletePermission = "Budget.Delete";

	const COA_FILTER = "(b.no_perkiraan like '1106-01-0%' or b.no_perkiraan like '2103-01-0%' or b.no_perkiraan like '4%' or b.no_perkiraan like '5%' or b.no_perkiraan like '6%' or b.no_perkiraan like '7%' or b.no_perkiraan like '8%')";

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('Budget_coa/Budget_coa_model', 'jurnal_nomor/Acc_model', 'All/All_model'));
		$this->template->title('Manage Data Budget');
		$this->template->page_icon('fa fa-table');
		date_default_timezone_set("Asia/Bangkok");
		$list_tahun = array();
		for ($i = 2020; $i <= (date("Y") + 1); $i++) {
			$list_tahun[] = $i;
		}

		$this->listtahun = $list_tahun;
		$this->datakategori = $this->All_model->GetCategory();
	}

    //============================================= AUDIT TRAIL =============================================

    private $auditReason = null;
    private $auditData = array();

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null) + $this->activityContext($status, $data + $this->auditData));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('budget_coa', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome', 'tahun', 'kategori', 'divisi'))) {
                $this->startActivity('budget_coa', $method, $args);
            }
        }
        if ($capture) ob_start();
        try {
            call_user_func_array(array($this, $run), $args);
        } catch (Throwable $e) {
            if ($capture) ob_end_clean();
            $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        echo $capture ? ob_get_clean() : '';
        if ($this->auditReason !== null) {
            $this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason, 'outcome' => 'rejected'));
            return;
        }
        $this->completeAudit($label, 1, array('outcome' => 'success'));
    }

    /** Lolos bila punya salah satu izin. */
    private function requirePermission($permissions)
    {
        $permissions = (array) $permissions;
        foreach ($permissions as $permission) {
            if (has_permission($permission)) return;
        }
        $this->completeAudit('Akses budget COA ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function isYear($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^20[0-9]{2}$/D', (string) $value) === 1;
    }

    private function isCoa($value)
    {
        return is_string($value) && preg_match('/^[0-9][0-9.\-]{1,29}$/D', $value) === 1;
    }

    private function isLabel($value)
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9 _\-]{0,40}$/D', $value) === 1;
    }

    private function rejectSave($reason, $key = 'save')
    {
        $this->auditReason = $reason;
        echo json_encode(array($key => 0));
    }

    private function invalidPage($reason = 'invalid_input')
    {
        $this->auditReason = $reason;
        echo 'Data tidak ditemukan.';
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($reason)
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan budget ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        $this->template->set_message("Invalid Budget", 'error');
        redirect('budget_coa');
    }

    /** Baris ke-$i dari field form berbentuk array; $default bila kosong. */
    private function cell($values, $i, $default = 0)
    {
        return is_array($values) && isset($values[$i]) && is_scalar($values[$i]) && $values[$i] !== '' ? $values[$i] : $default;
    }

    /** Semua kolom harus array sejajar berisi skalar; null bila tidak. */
    private function columns(array $names, $count)
    {
        $data = array();
        foreach ($names as $name) {
            $values = $this->input->post($name);
            if (!is_array($values)) return null;
            for ($i = 0; $i < $count; $i++) {
                if (!isset($values[$i]) || !is_scalar($values[$i])) return null;
            }
            $data[$name] = $values;
        }
        return $data;
    }

    private function months()
    {
        $names = array();
        for ($i = 1; $i <= 12; $i++) $names[] = 'bulan_' . $i;
        return $names;
    }

    private function updateBudget(array $data, array $where)
    {
        return (bool) $this->db->update('ms_budget', $data, $where);
    }

    /** Kunci tahun, divisi, kategori dari POST; null bila tidak valid. */
    private function dataset($prefix = '')
    {
        $tahun = $this->input->post($prefix . 'tahun');
        $divisi = (string) $this->input->post($prefix . 'divisi');
        $kategori = $this->input->post($prefix . 'kategori');
        if (!$this->isYear($tahun) || !$this->isLabel($divisi) || !$this->isLabel($kategori) || $kategori === '') return null;
        $this->auditData += array('tahun' => (string) $tahun, 'divisi' => $divisi, 'kategori' => $kategori);
        return array('tahun' => (string) $tahun, 'divisi' => $divisi, 'kategori' => $kategori);
    }

    /** $work mengembalikan null bila semua tulis berhasil, selain itu kode alasan. */
    private function transaction($work)
    {
        $this->db->trans_begin();
        try {
            $reason = $work();
            if ($reason === null && ($this->db->trans_status() === FALSE || !$this->db->trans_commit())) {
                $reason = 'commit_failed';
            }
            if ($reason !== null) $this->db->trans_rollback();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
        return $reason;
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka master budget', 'runIndex');
    }

    public function create()
    {
        $this->audited(__FUNCTION__, 'Membuka form budget baru', 'runCreate');
    }

    public function detail($tahun)
    {
        $this->audited(__FUNCTION__, 'Membuka detail budget', 'runDetail', array($tahun));
    }

    public function detail_bulan()
    {
        $this->audited(__FUNCTION__, 'Membuka detail budget bulanan', 'runDetailBulan');
    }

    public function edit($tahun)
    {
        $this->audited(__FUNCTION__, 'Membuka form edit budget', 'runEdit', array($tahun));
    }

    public function save_data()
    {
        $this->audited(__FUNCTION__, 'Menyimpan budget tahunan', 'runSaveData');
    }

    public function approve_data($tahun)
    {
        $this->audited(__FUNCTION__, 'Menyetujui budget tahunan', 'runApproveData', array($tahun));
    }

    public function hapus_data($tahun)
    {
        $this->audited(__FUNCTION__, 'Menghapus budget tahunan', 'runHapusData', array($tahun));
    }

    public function search_old($coa, $tgl, $dtl = '')
    {
        $this->audited(__FUNCTION__, 'Mencari sisa budget (lama)', 'runSearchOld', array($coa, $tgl, $dtl));
    }

    public function search($coa, $tgl, $dtl = '')
    {
        $this->audited(__FUNCTION__, 'Mencari sisa budget', 'runSearch', array($coa, $tgl, $dtl));
    }

    public function budget_umum()
    {
        $this->audited(__FUNCTION__, 'Membuka budget umum', 'runBudgetUmum');
    }

    public function create_budget_umum()
    {
        $this->audited(__FUNCTION__, 'Membuka form budget umum', 'runCreateBudgetUmum');
    }

    public function save_data_umum()
    {
        $this->audited(__FUNCTION__, 'Menyimpan budget umum', 'runSaveDataUmum');
    }

    public function approve_data_umum()
    {
        $this->audited(__FUNCTION__, 'Menyetujui budget umum', 'runApproveDataUmum');
    }

    public function revisi_data_umum()
    {
        $this->audited(__FUNCTION__, 'Meminta revisi budget umum', 'runRevisiDataUmum');
    }

    public function print_budget_umum()
    {
        $this->audited(__FUNCTION__, 'Mencetak budget umum', 'runPrintBudgetUmum');
    }

    public function budget_expense()
    {
        $this->audited(__FUNCTION__, 'Membuka budget expense', 'runBudgetExpense');
    }

    public function budget_nr()
    {
        $this->audited(__FUNCTION__, 'Membuka budget non rutin', 'runBudgetNr');
    }

    public function approve_data_category()
    {
        $this->audited(__FUNCTION__, 'Menyetujui budget kategori', 'runApproveDataCategory');
    }

    public function revisi_data_category()
    {
        $this->audited(__FUNCTION__, 'Meminta revisi budget kategori', 'runRevisiDataCategory');
    }

    public function print_budget_category()
    {
        $this->audited(__FUNCTION__, 'Mencetak budget kategori', 'runPrintBudgetCategory');
    }

    public function create_budget_category()
    {
        $this->audited(__FUNCTION__, 'Membuka form budget kategori', 'runCreateBudgetCategory');
    }

    public function save_data_category()
    {
        $this->audited(__FUNCTION__, 'Menyimpan budget kategori', 'runSaveDataCategory');
    }

    public function proses_budget_umum()
    {
        $this->audited(__FUNCTION__, 'Menghitung ulang budget umum', 'runProsesBudgetUmum');
    }

    //============================================= BUDGET TAHUNAN =============================================

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        $tahun = $this->input->get("tahun");
        if ($tahun == '') $tahun = date("Y");
        if (!$this->isYear($tahun)) return $this->invalidPage();
        $this->auditData['tahun'] = (string) $tahun;
        $this->template->set('results', $this->Budget_coa_model->GetBudget($tahun));
        $this->template->set('tahun', $tahun);
        $this->template->set('listtahun', $this->listtahun);
        $this->template->title('Master Budget');
        $this->template->render('list');
    }

    private function runCreate()
    {
        $this->requirePermission($this->addPermission);
        $this->template->set('datakategori', $this->datakategori);
        $this->template->set('type', 'add');
        $this->template->set('data', $this->Budget_coa_model->GetCoa('5'));
        $this->template->set('datadept', $this->All_model->GetDeptCombo());
        $this->template->title('Input Budget');
        $this->template->render('budget_form');
    }

    private function budgetOfYear($tahun)
    {
        if (!$this->isYear($tahun)) return $this->failRedirect('invalid_input');
        $this->auditData['tahun'] = (string) $tahun;
        $data = $this->Budget_coa_model->GetBudget($tahun, 'all', self::COA_FILTER);
        return $data ? $data : $this->failRedirect('not_found');
    }

    private function runDetail($tahun)
    {
        $this->requirePermission($this->viewPermission);
        $data = $this->budgetOfYear($tahun);
        if (!$data) return;
        $this->template->set('type', 'edit');
        $this->template->set('data', $data);
        $this->template->title('Detail Budget');
        $this->template->render('budget_detail_form');
    }

    private function runDetailBulan()
    {
        $this->requirePermission($this->viewPermission);
        $bulan = $this->input->post("bulan");
        $tahun = $this->input->post("tahun");
        if ($bulan !== null && !preg_match('/^[0-9]{0,2}$/D', (string) $bulan)) return $this->failRedirect('invalid_input');
        $data = $this->budgetOfYear($tahun);
        if (!$data) return;
        $this->template->set('type', 'edit');
        $this->template->set('data', $data);
        $this->template->set('bulan', $bulan);
        $this->template->set('tahun', $tahun);
        $this->template->title('Detail Budget');
        $this->template->render('budget_detail_bulan_form');
    }

    private function runEdit($tahun)
    {
        $this->requirePermission($this->managePermission);
        $data = $this->budgetOfYear($tahun);
        if (!$data) return;
        $this->template->set('datakategori', $this->datakategori);
        $this->template->set('datadept', $this->All_model->GetDeptCombo());
        $this->template->set('type', 'edit');
        $this->template->set('data', $data);
        $this->template->title('Edit Budget');
        $this->template->render('budget_form');
    }

    private function runSaveData()
    {
        $edit = $this->input->post('type') === 'edit';
        $this->requirePermission($edit ? $this->managePermission : $this->addPermission);
        $this->auditData['action'] = $edit ? 'update' : 'insert';

        $tahun = $this->input->post('tahun');
        $coa = $this->input->post('coa');
        if (!in_array($this->input->post('type'), array('add', 'edit'), true) || !$this->isYear($tahun) || !is_array($coa) || !$coa) return $this->rejectSave('invalid_input');
        $this->auditData['tahun'] = (string) $tahun;

        // Tiap baris dibaca dari array aslinya; dulu variabel array tertimpa setelah baris pertama.
        $field = array();
        foreach (array('id', 'info', 'divisi', 'kategori', 'definisi', 'finance_bulan', 'finance_tahun') as $name) {
            $field[$name] = $this->input->post($name);
        }
        $rows = array();
        foreach (array_keys($coa) as $x) {
            $id = $this->cell($field['id'], $x, '');
            if (!is_scalar($coa[$x]) || ($id !== '' && !$this->isId($id))) return $this->rejectSave('invalid_input');
            $rows[] = array($edit ? $id : '', array(
                'tahun' => $tahun,
                'coa' => $coa[$x] !== '' ? $coa[$x] : 0,
                'info' => $this->cell($field['info'], $x),
                'divisi' => $this->cell($field['divisi'], $x),
                'kategori' => $this->cell($field['kategori'], $x),
                'definisi' => $this->cell($field['definisi'], $x),
                'finance_bulan' => $this->cell($field['finance_bulan'], $x),
                'finance_tahun' => $this->cell($field['finance_tahun'], $x)
            ));
        }
        $this->auditData['row_count'] = count($rows);

        $sql = '';
        $reason = $this->transaction(function () use ($rows, &$sql) {
            foreach ($rows as list($id, $data)) {
                if ($id !== '') {
                    if ($this->Budget_coa_model->update_batch(array(array('id' => $id) + $data), 'id') === false) return 'write_failed';
                } elseif ($this->Budget_coa_model->insert($data) === false) {
                    return 'write_failed';
                }
            }
            $sql = (string) $this->db->last_query();
            return null;
        });
        if ($reason !== null) return $this->rejectSave($reason);

        simpan_aktifitas($edit ? $this->managePermission : $this->addPermission, $edit ? $tahun : 'NewData',
            ($edit ? "SUKSES, Edit data " : "SUKSES, tambah data ") . $tahun, count($rows), $sql, 1);
        echo json_encode(array('save' => true));
    }

    /** Ubah atau hapus seluruh budget satu tahun. */
    private function yearAction($tahun, $action, $permission, $work, $label)
    {
        $this->requirePermission($permission);
        $this->auditData['action'] = $action;
        if ($this->input->method() !== 'post') return $this->rejectSave('method_not_allowed', 'delete');
        if (!$this->isYear($tahun)) return $this->rejectSave('invalid_input', 'delete');
        $this->auditData['tahun'] = (string) $tahun;
        if (!$this->db->get_where('ms_budget', array('tahun' => $tahun))->num_rows()) return $this->rejectSave('not_found', 'delete');

        $sql = '';
        $reason = $this->transaction(function () use ($work, $tahun, &$sql) {
            if (!$work($tahun)) return 'write_failed';
            $sql = (string) $this->db->last_query();
            return null;
        });
        if ($reason !== null) return $this->rejectSave($reason, 'delete');

        simpan_aktifitas($permission, $tahun, "SUKSES, " . $label . " data Budget " . $tahun, 1, $sql, 1);
        echo json_encode(array('delete' => 1, 'idx' => $tahun));
    }

    private function runApproveData($tahun)
    {
        $this->yearAction($tahun, 'approve', $this->managePermission, function ($year) {
            return $this->updateBudget(array('status' => '1'), array('tahun' => $year));
        }, 'Approve');
    }

    private function runHapusData($tahun)
    {
        $this->yearAction($tahun, 'delete', $this->deletePermission, function ($year) {
            return (bool) $this->db->delete('ms_budget', array('tahun' => $year));
        }, 'Delete');
    }

	private function runSearchOld($coa, $tgl, $dtl = '')
	{
		$this->requirePermission($this->viewPermission);
		if (!$this->isCoa($coa) || !is_string($tgl) || strtotime($tgl) === false) return $this->rejectSave('invalid_input');
		$this->auditData['tahun'] = date('Y', strtotime($tgl));
		$tahun = date("Y", strtotime($tgl));
		$data = $this->Budget_coa_model->SearchBudget($coa, $tahun);
		$param = array();
		if ($data !== false) {
			if ($dtl == '') {
				$bulan = date("n", strtotime($tgl));
				$budget = $data->{"bulan_" . $bulan};
				$sisa = ($data->{"bulan_" . $bulan} - $data->{"terpakai_bulan_" . $bulan});
				$param = array(
					'budget' => $budget,
					'sisa' => $sisa,
					'tipe' => $data->tipe_pr,
				);
			} else {
				$param = $data;
			}
		} else {
			if ($dtl == '') {
				$param = array(
					'budget' => 0,
					'sisa' => 0,
					'tipe' => '',
				);
			}
		}
		echo json_encode($param);
	}

	private function runSearch($coa, $tgl, $dtl = '')
	{
		$this->requirePermission($this->viewPermission);
		if (!$this->isCoa($coa) || !is_string($tgl) || strtotime($tgl) === false) return $this->rejectSave('invalid_input');
		$this->auditData['tahun'] = date('Y', strtotime($tgl));
		$tahun = date("Y", strtotime($tgl));
		$data = $this->Budget_coa_model->SearchBudget($coa, $tahun);
		$param = array();
		if ($data !== false) {
			if ($dtl == '') {
				$bulannow = date("n");
				$bulan = date("n", strtotime($tgl));
				$budget = 0;
				$terpakai = 0;
				for ($i = 1; $i <= $bulannow; $i++) {
					$budget = ($budget + $data->{"bulan_" . $i});
					$terpakai = ($terpakai + $data->{"terpakai_bulan_" . $i});
				}
				$sisa = ($budget - $terpakai);
				$param = array(
					'budget' => $budget,
					'terpakai' => $terpakai,
					'sisa' => $sisa,
					'tipe' => $data->tipe_pr,
				);
			} else {
				$param = $data;
			}
		} else {
			if ($dtl == '') {
				$param = array(
					'budget' => 0,
					'terpakai' => 0,
					'sisa' => 0,
					'tipe' => '',
				);
			}
		}
		echo json_encode($param);
	}

    //============================================= BUDGET UMUM DAN KATEGORI =============================================

    private function listPage($kategori, $title, $view, $tipek = null)
    {
        $this->requirePermission($this->viewPermission);
        $data = $this->Budget_coa_model->GetListBudgetDept($kategori);
        $this->auditData['row_count'] = $data ? count($data) : 0;
        $this->template->set('results', $data);
        $this->template->set('datakategori', $this->datakategori);
        $this->template->set('listtahun', $this->listtahun);
        $this->template->set('datadept', $this->All_model->GetDeptCombo());
        if ($tipek !== null) $this->template->set('tipek', $tipek);
        $this->template->title($title);
        $this->template->render($view);
    }

    private function runBudgetUmum()
    {
        $this->listPage('UMUM', 'Daftar Budget Umum', 'list_umum');
    }

    private function runBudgetExpense()
    {
        $this->listPage('EXPENSE', 'Daftar Budget Expense', 'list_nr', 'EXPENSE');
    }

    private function runBudgetNr()
    {
        $this->listPage('NON RUTIN', 'Daftar Budget Non Rutin', 'list_nr', 'NON RUTIN');
    }

    /** Form detail budget satu departemen; $view menentukan umum atau kategori. */
    private function detailForm($view, $withCoa)
    {
        $this->requirePermission(array($this->addPermission, $this->managePermission));
        $dataset = $this->dataset();
        if ($dataset === null) return $this->invalidPage();
        $datcoa = $this->Budget_coa_model->GetBudgetCategory($dataset);
        if (empty($datcoa)) {
            $this->auditReason = 'not_found';
            echo 'Data tidak ditemukan <a href="' . base_url('budget_coa/budget_nr') . '">Kembali</a>';
            return;
        }
        if ($withCoa) {
            $this->template->set('datacoa', $this->All_model->GetCoaCombo());
            $this->template->set('datajenis', $this->All_model->GetJenis());
        }
        $this->template->set('dataset', $dataset);
        $this->template->set('data', $datcoa);
        $this->template->set('datakategori', $this->datakategori);
        $this->template->set('datadept', $this->All_model->GetDeptCombo());
        $this->template->title('Input Budget Detail');
        $this->template->render($view);
    }

    private function runCreateBudgetUmum()
    {
        $this->detailForm('budget_form_umum', true);
    }

    private function runCreateBudgetCategory()
    {
        $this->detailForm('budget_form_category', false);
    }

    private function printPage($view)
    {
        $this->requirePermission($this->viewPermission);
        $dataset = $this->dataset('f');
        if ($dataset === null) return $this->invalidPage();
        $datcoa = $this->Budget_coa_model->GetBudgetCategory($dataset);
        if (empty($datcoa)) return $this->invalidPage('not_found');
        $this->template->set('dataset', $dataset);
        $this->template->set('data', $datcoa);
        $dataprint = $this->template->render($view);
        // Library mpdf tidak dimuat controller ini; cetak sudah gagal sejak sebelum Fase 16.
        $this->mpdf->AddPage('P', '', '', '', '', 15, 15, 30, 15, 7, 3);
        $this->mpdf->WriteHTML($dataprint);
        $this->mpdf->Output();
    }

    private function runPrintBudgetUmum()
    {
        $this->printPage('budget_print_umum');
    }

    private function runPrintBudgetCategory()
    {
        $this->printPage('budget_print_category');
    }

    /** Approve atau revisi satu dataset budget. */
    private function decide($action, $data, $label)
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = $action;
        if ($this->input->method() !== 'post') return $this->rejectSave('method_not_allowed');
        $dataset = $this->dataset();
        if ($dataset === null) return $this->rejectSave('invalid_input');
        if (!$this->db->get_where('ms_budget', $dataset)->num_rows()) return $this->rejectSave('not_found');

        $sql = '';
        $reason = $this->transaction(function () use ($data, $dataset, &$sql) {
            if (!$this->updateBudget($data, $dataset)) return 'write_failed';
            $sql = (string) $this->db->last_query();
            return null;
        });
        if ($reason !== null) return $this->rejectSave($reason);

        simpan_aktifitas($this->managePermission, $dataset['tahun'], $label, 1, $sql, 1);
        echo json_encode(array('save' => 1));
    }

    private function approval()
    {
        $this->decide('approve', array('status' => '3', 'created_by_dept' => $this->auth->user_id(), 'created_on_dept' => date('Y-m-d H:i:s')), "SUKSES, Approve data budget");
    }

    private function revision()
    {
        $revisi = (int) $this->input->post('revisi');
        $this->decide('revise', array('status' => '2', 'revisi' => $revisi + 1, 'revision_by' => $this->auth->user_id(), 'revision_on' => date('Y-m-d H:i:s')), "Revisi data budget");
    }

    private function runApproveDataUmum()
    {
        $this->approval();
    }

    private function runApproveDataCategory()
    {
        $this->approval();
    }

    private function runRevisiDataUmum()
    {
        $this->revision();
    }

    private function runRevisiDataCategory()
    {
        $this->revision();
    }

    /** Simpan banyak baris hasil form edit, seluruhnya dalam satu transaksi. */
    private function saveRows(array $updates)
    {
        $this->auditData['row_count'] = count($updates);
        $sql = '';
        $reason = $this->transaction(function () use ($updates, &$sql) {
            foreach ($updates as list($id, $data)) {
                if (!$this->updateBudget($data, array('id' => $id))) return 'write_failed';
            }
            $sql = (string) $this->db->last_query();
            return null;
        });
        if ($reason !== null) return $this->rejectSave($reason);

        $tahun = $this->input->post('tahun');
        simpan_aktifitas($this->managePermission, $this->isYear($tahun) ? $tahun : 'UpdateData', "SUKSES, Simpan data ", count($updates), $sql, 1);
        echo json_encode(array('save' => true));
    }

    private function runSaveDataUmum()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $id = $this->input->post('id');
        if ($this->input->post('type') !== 'edit' || !is_array($id) || !$id) return $this->rejectSave('invalid_input');
        $jenis = $this->input->post('jenis');

        $updates = array();
        foreach (array_keys($id) as $x) {
            if (!$this->isId($id[$x]) || !is_array($jenis) || !isset($jenis[$x]) || !is_string($jenis[$x])) return $this->rejectSave('invalid_input');
            $data = array('jenis' => $jenis[$x], 'status' => '2', 'created_by_dept' => $this->auth->user_id(), 'created_on_dept' => date('Y-m-d H:i:s'));
            if ($jenis[$x] == 'FIX COST BULANAN') {
                $data += array('nilai' => 0, 'variabel_coa' => '');
                foreach (array_merge($this->months(), array('total')) as $name) {
                    $values = $this->input->post($name);
                    if (!is_array($values) || !isset($values[$x]) || !is_scalar($values[$x])) return $this->rejectSave('invalid_input');
                    $data[$name] = $values[$x];
                }
            } else {
                foreach (array('nilai', 'variabel_coa') as $name) {
                    $values = $this->input->post($name);
                    if (!is_array($values) || !isset($values[$x]) || !is_scalar($values[$x])) return $this->rejectSave('invalid_input');
                    $data[$name] = $values[$x];
                }
            }
            $updates[] = array($id[$x], $data);
        }
        $this->saveRows($updates);
    }

    private function runSaveDataCategory()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $coa = $this->input->post('coa');
        if ($this->input->post('type') !== 'edit' || !is_array($coa) || !$coa) return $this->rejectSave('invalid_input');
        $count = count($coa);
        $columns = $this->columns(array_merge(array('total', 'id'), $this->months()), $count);
        if ($columns === null) return $this->rejectSave('invalid_input');

        $updates = array();
        for ($x = 0; $x < $count; $x++) {
            if (!($columns['total'][$x] > 0) || $columns['id'][$x] === '') continue;
            if (!$this->isId($columns['id'][$x])) return $this->rejectSave('invalid_input');
            $data = array('total' => $columns['total'][$x], 'status' => '2', 'created_by_dept' => $this->auth->user_id(), 'created_on_dept' => date('Y-m-d H:i:s'));
            foreach ($this->months() as $month) $data[$month] = $columns[$month][$x];
            $updates[] = array($columns['id'][$x], $data);
        }
        $this->saveRows($updates);
    }

    /** Sebaran bulanan satu baris budget umum; null bila acuan VARIABLE tidak ditemukan. */
    private function monthlyShare($record, $tahun)
    {
        $months = array_fill(1, 12, 0);
        $total = 0;
        if ($record->jenis == 'FIX COST BULANAN') {
            for ($bln = 1; $bln <= 12; $bln++) {
                $months[$bln] = $record->{"bulan_" . $bln};
                $total += (float) $months[$bln];
            }
        } elseif ($record->jenis == 'FIX COST TAHUNAN') {
            $total = $record->nilai;
            for ($bln = 1; $bln <= 12; $bln++) $months[$bln] = round((float) $record->nilai / 12);
        } elseif ($record->jenis == 'VARIABLE') {
            $source = $this->db->query("SELECT * from ms_budget WHERE kategori='UMUM' and tahun=? and coa=? limit 1", array($tahun, $record->variabel_coa))->row();
            if (!$source) return null;
            $percent = (float) $record->nilai;
            if ($source->jenis == 'FIX COST BULANAN') {
                for ($bln = 1; $bln <= 12; $bln++) {
                    $months[$bln] = (float) $source->{"bulan_" . $bln} * $percent / 100;
                    $total += $months[$bln];
                }
            } elseif ($source->jenis == 'FIX COST TAHUNAN') {
                for ($bln = 1; $bln <= 12; $bln++) $months[$bln] = round(((float) $source->nilai / 12) * $percent / 100);
                $total = round((float) $source->nilai * $percent / 100);
            }
        }
        $data = array('total' => $total);
        for ($bln = 1; $bln <= 12; $bln++) $data['bulan_' . $bln] = $months[$bln];
        return $data;
    }

    private function runProsesBudgetUmum()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'recalculate';
        if ($this->input->method() !== 'post') return $this->rejectSave('method_not_allowed');
        $tahun = date('Y');
        $this->auditData += array('tahun' => $tahun, 'kategori' => 'UMUM');
        $records = $this->db->query("SELECT * from ms_budget WHERE kategori='UMUM' and tahun=? order by jenis,coa", array($tahun))->result();

        $count = 0;
        $reason = $this->transaction(function () use ($records, $tahun, &$count) {
            foreach ($records as $record) {
                $data = $this->monthlyShare($record, $tahun);
                if ($data === null) return 'missing_reference';
                if (!$this->updateBudget($data, array('id' => $record->id))) return 'write_failed';
                $count++;
            }
            return null;
        });
        if ($reason !== null) return $this->rejectSave($reason);

        $this->auditData['row_count'] = $count;
        history('Proses budget umum ' . $tahun);
        echo json_encode(array('save' => 1));
    }
}
