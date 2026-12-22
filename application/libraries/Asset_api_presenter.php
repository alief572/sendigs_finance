<?php if (!defined('BASEPATH') && !defined('ASSET_API_TEST')) {
	exit('No direct script access allowed');
}

require_once __DIR__ . '/Asset_depreciation.php';

/**
 * Pembentuk payload Asset API.
 *
 * Bebas dependensi CodeIgniter dan database supaya bisa diuji langsung.
 * Tugasnya mengubah baris tabel menjadi bentuk yang stabil untuk dikonsumsi
 * ITAM: nama field tetap, tipe data konsisten, tanggal ISO.
 *
 * Setiap jawaban memakai envelope yang sama dengan lima kunci yang SELALU
 * ada — success, schema, data, meta, error — sehingga klien bisa langsung bercabang
 * pada `success` tanpa memeriksa keberadaan field lain. Pada keberhasilan
 * `error` bernilai null; pada kegagalan `data` bernilai null.
 */
class Asset_api_presenter
{
	/** Versi bentuk payload. Naikkan bila ada perubahan yang memutus klien. */
	const SCHEMA_VERSION = 1;

	/** Kode error yang dipaparkan, dipetakan dari status HTTP. */
	private $errorCodes = array(
		400 => 'bad_request',
		401 => 'unauthorized',
		403 => 'forbidden',
		404 => 'not_found',
		500 => 'server_error',
		503 => 'service_unavailable',
	);

	/** Saldo sampai akhir bulan mengikuti Asset_model::reportSql. */
	public function financialData(array $rows, $period, $resource)
	{
		$asset = $rows[0];
		$data = ['kd_asset' => $asset['kd_asset'], 'periode' => $period];
		if ($resource === 'disposals') {
			$date = $this->date($asset, 'deleted_date');
			$locked = in_array('L', array_column($rows, 'flag'), true);
			$status = 'belum_dilepas';
			if ($date !== null && substr($date, 0, 7) <= $period) {
				$status = $locked ? 'dilepas' : 'perlu_verifikasi';
			} elseif ($date === null && $locked) {
				$status = 'perlu_verifikasi';
			}

			return $data + [
				'status_disposal' => $status,
				'tgl_disposal' => $status === 'dilepas' ? $date : null,
			];
		}

		$acquired = $this->date($asset, 'tgl_perolehan');
		$cost = $acquired === null ? null : $this->int($asset, 'nilai_asset');
		if ($acquired !== null && substr($acquired, 0, 7) > $period) {
			$cost = 0;
		}
		$posted = $pending = 0;
		$last = null;
		$history = [];
		foreach ($rows as $row) {
			$month = $row['periode'];
			if (!$month || $month > $period || !in_array($row['flag'], ['Y', 'N'], true)) {
				continue;
			}
			$amount = (int) $row['nilai_susut'];
			$isPosted = $row['flag'] === 'Y';
			if ($isPosted) {
				$posted += $amount;
				$last = $month;
			} else {
				$pending += $amount;
			}
			$history[] = ['periode' => $month, 'nilai_susut' => $amount, 'sudah_dijurnal' => $isPosted];
		}

		return $data + [
			'akumulasi_penyusutan' => $posted,
			'penyusutan_belum_dijurnal' => $pending,
			'nilai_buku' => $cost === null ? null : $cost - $posted,
			'periode_penyusutan_terakhir' => $last,
			'riwayat' => $history,
		];
	}

	/** Bentuk satu baris tabel asset menjadi entri API. */
	public function asset(array $row)
	{
		$cost = $this->int($row, 'nilai_asset');
		$years = $this->int($row, 'depresiasi');
		$daily = $this->int($row, 'utilitas_per_hari');
		$days = $this->int($row, 'hari_per_tahun');
		$percent = $this->text($row, 'disposal_persen');
		if ($percent !== null) {
			try {
				$percent = (float) Asset_depreciation::percent($percent);
			} catch (InvalidArgumentException $e) {
				$percent = null;
			}
		}
		$residual = $cost !== null && $percent !== null
			? Asset_depreciation::residual($cost, $percent) : null;

		return array(
			'kd_asset'         => $this->text($row, 'kd_asset'),
			'nm_asset'         => $this->text($row, 'nm_asset'),
			'category_id'      => $this->int($row, 'category'),
			'nm_category'      => $this->text($row, 'nm_category'),
			'tgl_perolehan'    => $this->date($row, 'tgl_perolehan'),
			'nilai_asset'      => $cost,
			'depresiasi_tahun' => $years,
			'qty'              => $this->int($row, 'qty'),
			'asset_ke'         => $this->int($row, 'asset_ke'),
			'kdcab'            => $this->text($row, 'kdcab'),
			'lokasi_asset'     => $this->text($row, 'lokasi_asset'),
			'cost_center'      => $this->text($row, 'cost_center'),
			'id_company'       => $this->text($row, 'id_company'),
			'nm_company'       => $this->text($row, 'nm_company'),
			'merk'             => $this->text($row, 'merk'),
			'no_seri'          => $this->text($row, 'no_seri'),
			'rentang_ukur'     => $this->text($row, 'rentang_ukur'),
			'resolusi'         => $this->text($row, 'resolusi'),
			'lokasi_fisik'     => $this->text($row, 'lokasi_fisik'),
			'operator_default' => $this->text($row, 'operator_default'),
			'deskripsi_alat'   => $this->text($row, 'deskripsi_alat'),
			'keterangan'       => $this->text($row, 'keterangan'),
			'utilitas_per_hari' => $daily,
			'hari_per_tahun'   => $days,
			'disposal_persen'  => $percent,
			'disposal_rp'      => $residual,
			'target_utilitas'  => $daily !== null && $days !== null && $years !== null
				? $daily * $days * $years : null,
			'dasar_susut'      => $residual !== null ? $cost - $residual : null,
		);
	}

	/** Daftar aset beserta informasi halaman. `data` berupa array. */
	public function assets(array $rows, $total, $page, $perPage)
	{
		$data = array();
		foreach ($rows as $row) {
			$data[] = $this->asset((array) $row);
		}

		$total   = max(0, (int) $total);
		$perPage = max(1, (int) $perPage);

		return $this->success($data, array(
			'total'     => $total,
			'page'      => (int) $page,
			'per_page'  => $perPage,
			'last_page' => (int) max(1, (int) ceil($total / $perPage)),
			'count'     => count($data),
		));
	}

	/** Satu aset. `data` berupa objek, bukan array. */
	public function single(array $row)
	{
		return $this->success($this->asset($row), array('count' => 1));
	}

	/** Kategori, untuk dipetakan ke kategori operasional di ITAM. */
	public function categories(array $rows)
	{
		$data = array();
		foreach ($rows as $row) {
			$row    = (array) $row;
			$data[] = array(
				'id'          => $this->int($row, 'id'),
				'nm_category' => $this->text($row, 'nm_category'),
				'tipe'        => $this->text($row, 'tipe'),
			);
		}

		return $this->success($data, array('count' => count($data)));
	}

	/** Jawaban sembarang yang berhasil, misalnya ringkasan endpoint. */
	public function success($data, array $meta = array())
	{
		return array(
			'success' => true,
			'schema'  => self::SCHEMA_VERSION,
			'data'    => $data,
			'meta'    => $meta ? $meta : array('count' => 0),
			'error'   => null,
		);
	}

	/**
	 * Jawaban gagal. `code` dipetakan dari status HTTP dan sengaja kasar —
	 * tidak menyebut pemeriksaan mana yang gagal, supaya tidak memberi
	 * petunjuk kepada pemanggil yang tidak berhak. Rincian lengkap dicatat
	 * di log server.
	 */
	public function error($status, $message)
	{
		$status = (int) $status;

		return array(
			'success' => false,
			'schema'  => self::SCHEMA_VERSION,
			'data'    => null,
			'meta'    => array('count' => 0),
			'error'   => array(
				'status'  => $status,
				'code'    => isset($this->errorCodes[$status]) ? $this->errorCodes[$status] : 'error',
				'message' => (string) $message,
			),
		);
	}

	/**
	 * Bersihkan page dan per_page dari input mentah. Nilai tidak masuk akal
	 * dikembalikan ke default alih-alih menimbulkan error, supaya klien yang
	 * salah kirim tetap mendapat halaman pertama.
	 */
	public function paging($page, $perPage, $default, $max)
	{
		$default = max(1, (int) $default);
		$max     = max(1, (int) $max);

		$page = is_numeric($page) ? (int) $page : 1;
		if ($page < 1) {
			$page = 1;
		}

		$perPage = is_numeric($perPage) ? (int) $perPage : $default;
		if ($perPage < 1) {
			$perPage = $default;
		}
		if ($perPage > $max) {
			$perPage = $max;
		}

		return array(
			'page'     => $page,
			'per_page' => $perPage,
			'offset'   => ($page - 1) * $perPage,
		);
	}

	private function text(array $row, $key)
	{
		if (!isset($row[$key]) || $row[$key] === '') {
			return null;
		}

		return (string) $row[$key];
	}

	private function int(array $row, $key)
	{
		if (!isset($row[$key]) || $row[$key] === '' || !is_numeric($row[$key])) {
			return null;
		}

		return (int) $row[$key];
	}

	/** Tanggal selalu Y-m-d; nilai kosong atau 0000-00-00 jadi null. */
	private function date(array $row, $key)
	{
		if (empty($row[$key])) {
			return null;
		}

		$value = substr((string) $row[$key], 0, 10);

		return preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value) && $value !== '0000-00-00'
			? $value
			: null;
	}
}
