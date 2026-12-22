<?php
define('ASSET_API_TEST', true);
require dirname(__DIR__, 3) . '/libraries/Asset_api_presenter.php';

function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$p = new Asset_api_presenter();

// baris nyata dari register, apa adanya termasuk tipe string dari driver DB
$row = array(
	'kd_asset' => 'AST-100202301-03-00701', 'nm_asset' => 'Laptop Advan 360 Stylush',
	'category' => '3', 'nm_category' => 'PERALATAN KELOMPOK 1',
	'tgl_perolehan' => '2023-01-31', 'nilai_asset' => '6488700', 'depresiasi' => '4',
	'qty' => '1', 'asset_ke' => '1', 'kdcab' => '100', 'lokasi_asset' => '0',
	'cost_center' => null, 'id_company' => '7', 'nm_company' => 'PT Sentral',
);

// --- envelope ---
// Lima kunci harus SELALU ada agar klien bisa bercabang pada success tanpa
// memeriksa keberadaan field lain.
$envelopeKeys = array('success', 'schema', 'data', 'meta', 'error');
$samples = array(
	'daftar'   => $p->assets(array($row), 93, 1, 50),
	'satu'     => $p->single($row),
	'kategori' => $p->categories(array(array('id' => 1, 'nm_category' => 'X', 'tipe' => 'BERGERAK'))),
	'sukses'   => $p->success(array('apa' => 'saja')),
	'gagal'    => $p->error(404, 'Aset tidak ditemukan.'),
);
foreach ($samples as $label => $payload) {
	check(array_keys($payload) === $envelopeKeys, 'susunan kunci envelope tetap: ' . $label);
	check(is_bool($payload['success']), 'success selalu boolean: ' . $label);
	check(is_array($payload['meta']) && $payload['meta'] !== array(), 'meta selalu objek berisi: ' . $label);
	check($payload['schema'] === Asset_api_presenter::SCHEMA_VERSION, 'schema disertakan: ' . $label);
}

// sukses: error null, data terisi
$list = $p->assets(array($row, $row), 93, 2, 50);
check($list['success'] === true && $list['error'] === null, 'sukses: success true dan error null');
check(is_array($list['data']) && count($list['data']) === 2, 'sukses: data terisi');

// gagal: data null, error terisi
$err = $p->error(401, 'Token tidak valid.');
check($err['success'] === false && $err['data'] === null, 'gagal: success false dan data null');
check($err['error'] === array('status' => 401, 'code' => 'unauthorized', 'message' => 'Token tidak valid.'), 'bentuk error benar');

// kode error dipetakan dari status HTTP
$codes = array(400 => 'bad_request', 401 => 'unauthorized', 403 => 'forbidden',
	404 => 'not_found', 500 => 'server_error', 503 => 'service_unavailable');
foreach ($codes as $status => $code) {
	check($p->error($status, 'pesan')['error']['code'] === $code, 'kode untuk status ' . $status);
}
check($p->error(418, 'pesan')['error']['code'] === 'error', 'status tak dikenal pakai kode umum');

// data satu aset berupa objek, daftar berupa array — penting bagi klien bertipe
$single = $p->single($row);
check(substr(json_encode($single['data']), 0, 1) === '{', 'single: data ter-encode sebagai objek JSON');
check(substr(json_encode($list['data']), 0, 1) === '[', 'daftar: data ter-encode sebagai array JSON');
check(array_keys($list['data']) === array(0, 1), 'daftar: array berindeks rapat');

// meta kosong tidak boleh jadi array JSON — harus objek
check(substr(json_encode($p->success('apa pun')['meta']), 0, 1) === '{', 'meta selalu objek JSON, bukan array');

// --- pembentukan entri aset ---
$a = $p->asset($row);
check($a['kd_asset'] === 'AST-100202301-03-00701', 'kd_asset diteruskan apa adanya');
check($a['nilai_asset'] === 6488700 && is_int($a['nilai_asset']), 'nilai_asset jadi integer');
check($a['category_id'] === 3 && $a['depresiasi_tahun'] === 4 && $a['qty'] === 1, 'angka jadi integer');
check($a['tgl_perolehan'] === '2023-01-31', 'tanggal tetap Y-m-d');
check($a['cost_center'] === null, 'kolom kosong jadi null');
check($a['kdcab'] === '100' && is_string($a['kdcab']), 'kdcab tetap string, nol di depan tidak hilang');
check($a['lokasi_asset'] === '0', 'lokasi 0 bukan null — ini nilai, bukan kekosongan');

// nama field entri dikunci: perubahannya memutus klien ITAM
$entryKeys = array('kd_asset','nm_asset','category_id','nm_category','tgl_perolehan',
	'nilai_asset','depresiasi_tahun','qty','asset_ke','kdcab','lokasi_asset','cost_center',
	'id_company','nm_company','merk','no_seri','rentang_ukur','resolusi','lokasi_fisik',
	'operator_default','deskripsi_alat','keterangan','utilitas_per_hari','hari_per_tahun',
	'disposal_persen','disposal_rp','target_utilitas','dasar_susut');
check(array_keys($a) === $entryKeys, 'susunan field entri tidak berubah');
check($a['disposal_rp'] === null && $a['dasar_susut'] === null && $a['target_utilitas'] === null,
	'hasil hitung null bila input belum tersedia');
$details = array(
	'merk' => 'ABC', 'no_seri' => '00012', 'rentang_ukur' => '1-10', 'resolusi' => '0.5',
	'lokasi_fisik' => 'Lab', 'operator_default' => 'Analis', 'deskripsi_alat' => 'Alat ukur',
	'keterangan' => 'Baru',
);
$unit = $details + array('utilitas_per_hari' => '12', 'hari_per_tahun' => '250',
	'disposal_persen' => '12.50', 'nilai_asset' => '1004') + $row;
$item = $p->single($unit)['data'];
check($item === $p->assets(array($unit), 1, 1, 50)['data'][0], 'daftar dan detail identik');
foreach ($details as $key => $value) {
	check($item[$key] === $value, 'teks tetap utuh: ' . $key);
}
check($item['utilitas_per_hari'] === 12 && $item['hari_per_tahun'] === 250
	&& $item['target_utilitas'] === 12000, 'target selama masa manfaat');
check($item['disposal_persen'] === 12.5 && $item['disposal_rp'] === 126
	&& $item['dasar_susut'] === 878, 'residu dibulatkan per unit');
$zero = $p->asset(array('disposal_persen' => '0.00', 'utilitas_per_hari' => '0') + $unit);
check($zero['disposal_rp'] === 0 && $zero['target_utilitas'] === 0, 'nol tetap nol');

// nilai besar tetap utuh — gedung Rp 1,82 miliar
check($p->asset(array('nilai_asset' => '1819371940'))['nilai_asset'] === 1819371940, 'nilai miliaran tidak terpotong');

// tanggal tidak sah jadi null, bukan tanggal palsu
foreach (array('0000-00-00', '', null, 'bukan tanggal', '2023-1-5') as $bad) {
	check($p->asset(array('tgl_perolehan' => $bad))['tgl_perolehan'] === null, 'tanggal tidak sah jadi null');
}
check($p->asset(array('tgl_perolehan' => '2023-01-31 00:00:00'))['tgl_perolehan'] === '2023-01-31', 'datetime dipotong ke tanggal');

// angka tidak sah jadi null, bukan 0 — 0 akan terbaca sebagai aset tanpa nilai
foreach (array('', null, 'abc') as $bad) {
	check($p->asset(array('nilai_asset' => $bad))['nilai_asset'] === null, 'angka tidak sah jadi null, bukan 0');
}

// baris kosong tidak boleh melempar error
$emptyRow = $p->asset(array());
check($emptyRow === array_fill_keys($entryKeys, null), 'baris kosong tetap menghasilkan bentuk lengkap');

// --- informasi halaman ---
check($list['meta'] === array('total' => 93, 'page' => 2, 'per_page' => 50, 'last_page' => 2, 'count' => 2), 'meta halaman benar');
check($p->assets(array(), 0, 1, 50)['meta']['last_page'] === 1, 'register kosong tetap last_page 1');
check($p->assets(array(), 93, 1, 10)['meta']['last_page'] === 10, 'last_page dibulatkan ke atas');
check($p->assets(array(), 0, 1, 50)['success'] === true, 'daftar kosong tetap sukses, bukan error');

// --- pembersihan input halaman ---
check($p->paging(1, 50, 50, 200) === array('page' => 1, 'per_page' => 50, 'offset' => 0), 'paging normal');
check($p->paging(3, 20, 50, 200)['offset'] === 40, 'offset dihitung dari page dan per_page');
check($p->paging(0, 50, 50, 200)['page'] === 1, 'page 0 dikembalikan ke 1');
check($p->paging(-5, 50, 50, 200)['page'] === 1, 'page negatif dikembalikan ke 1');
check($p->paging('abc', 'xyz', 50, 200) === array('page' => 1, 'per_page' => 50, 'offset' => 0), 'input bukan angka pakai default');
check($p->paging(1, 9999, 50, 200)['per_page'] === 200, 'per_page dibatasi maksimum');
check($p->paging(1, 0, 50, 200)['per_page'] === 50, 'per_page 0 pakai default');
check($p->paging(1, null, 50, 200)['per_page'] === 50, 'per_page null pakai default');
$injection = '2; DROP TABLE asset;--';
check($p->paging($injection, 10, 50, 200)['page'] === 1, 'input berbahaya jadi angka aman');

// --- kategori ---
$cats = $p->categories(array(
	array('id' => '1', 'nm_category' => 'GEDUNG PERMANEN', 'tipe' => 'TIDAK BERGERAK'),
	array('id' => '2', 'nm_category' => 'KENDARAAN', 'tipe' => 'TIDAK BERGERAK'),
));
check($cats['data'][0] === array('id' => 1, 'nm_category' => 'GEDUNG PERMANEN', 'tipe' => 'TIDAK BERGERAK'), 'bentuk kategori benar');
check($cats['meta']['count'] === 2, 'jumlah kategori benar');

// Saldo jurnal dan status pelepasan per akhir bulan.
$ledger = [
	['kd_asset'=>'A', 'tgl_perolehan'=>'2025-01-15', 'nilai_asset'=>1000, 'deleted_date'=>'2025-04-15 12:00:00',
		'periode'=>'2025-01', 'flag'=>'Y', 'nilai_susut'=>100],
	['periode'=>'2025-02', 'flag'=>'N', 'nilai_susut'=>110],
	['periode'=>'2025-03', 'flag'=>'Y', 'nilai_susut'=>120],
	['periode'=>'2025-05', 'flag'=>'L', 'nilai_susut'=>130],
];
$balance = $p->financialData($ledger, '2025-02', 'depreciation');
check($balance['nilai_buku'] === 900 && $balance['akumulasi_penyusutan'] === 100, 'hanya jurnal sampai periode');
check($balance['penyusutan_belum_dijurnal'] === 110 && count($balance['riwayat']) === 2, 'pisahkan jadwal');
check($balance['periode_penyusutan_terakhir'] === '2025-01', 'periode jurnal terakhir');
check($p->financialData($ledger, '2024-12', 'depreciation')['nilai_buku'] === 0, 'sebelum perolehan');
check($p->financialData($ledger, '2025-06', 'depreciation')['nilai_buku'] === 780, 'abaikan L');
check($p->financialData($ledger, '2025-03', 'disposals')['status_disposal'] === 'belum_dilepas', 'sebelum pelepasan');
$released = $p->financialData($ledger, '2025-04', 'disposals');
check($released['status_disposal'] === 'dilepas' && $released['tgl_disposal'] === '2025-04-15', 'tanggal dan L');
check($p->financialData([$ledger[0]], '2025-04', 'disposals')['status_disposal'] === 'perlu_verifikasi', 'tanggal tanpa L');
$ledger[0]['deleted_date'] = null;
check($p->financialData($ledger, '2025-04', 'disposals')['status_disposal'] === 'perlu_verifikasi', 'L tanpa tanggal');
$ledger[0]['flag'] = null;
$ledger[0]['periode'] = null;
check($p->financialData([$ledger[0]], '2025-04', 'depreciation')['riwayat'] === [], 'tanpa jadwal');

// --- JSON ---
foreach (array($list, $cats, $single, $err) as $i => $payload) {
	check(json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE) !== false, 'payload ' . $i . ' bisa di-encode JSON');
}
$broken = $p->asset(array('nm_asset' => "Laptop \xB1 rusak"));
check(json_encode(array($broken), JSON_INVALID_UTF8_SUBSTITUTE) !== false, 'byte tidak sah tetap aman di-encode');

echo "Asset API presenter OK\n";
