<?php
define('ASSET_API_TEST', true);
require dirname(__DIR__, 3) . '/libraries/Asset_api_auth.php';

function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$auth  = new Asset_api_auth();
$token = str_repeat('k', 40);

$settings = function (array $over = array()) use ($token) {
	return array_merge(array(
		'token'         => $token,
		'allowed_ip'    => array('203.0.113.10'),
		'require_https' => true,
	), $over);
};
$server = function (array $over = array()) use ($token) {
	return array_merge(array(
		'REMOTE_ADDR'        => '203.0.113.10',
		'HTTPS'              => 'on',
		'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
	), $over);
};

// jalur normal
$ok = $auth->authorize($server(), $settings());
check($ok['ok'] === true && $ok['status'] === 200, 'permintaan sah harus diterima');

// fail closed saat konfigurasi belum diisi
foreach (array('' => 'token_not_set', 'pendek' => 'token_too_short') as $bad => $reason) {
	$r = $auth->authorize($server(), $settings(array('token' => $bad)));
	check($r['ok'] === false && $r['status'] === 503 && $r['reason'] === $reason, 'token belum siap: ' . $reason);
}

// token salah tapi panjangnya sah
$r = $auth->authorize($server(array('HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('x', 40))), $settings());
check($r['status'] === 401 && $r['reason'] === 'bad_token', 'token salah harus 401');

// header tidak ada atau bentuknya bukan Bearer
foreach (array('', 'Basic abc', 'Bearer', 'Bearer    ') as $header) {
	$r = $auth->authorize($server(array('HTTP_AUTHORIZATION' => $header)), $settings());
	check($r['status'] === 401 && $r['reason'] === 'no_bearer', 'header tidak sah: ' . var_export($header, true));
}
$s = $server(); unset($s['HTTP_AUTHORIZATION']);
check($auth->authorize($s, $settings())['reason'] === 'no_bearer', 'tanpa header Authorization');

// Bearer tidak peka huruf besar-kecil, sesuai RFC 7235
$r = $auth->authorize($server(array('HTTP_AUTHORIZATION' => 'bEaReR ' . $token)), $settings());
check($r['ok'] === true, 'skema Bearer tidak peka huruf');

// fallback header ketika Apache memindahkannya
$s = $server(); unset($s['HTTP_AUTHORIZATION']);
$s['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
check($auth->authorize($s, $settings())['ok'] === true, 'REDIRECT_HTTP_AUTHORIZATION dipakai sebagai cadangan');

// HTTPS wajib
foreach (array(array('HTTPS' => 'off'), array('HTTPS' => '')) as $over) {
	$s = $server($over); unset($s['SERVER_PORT']);
	$r = $auth->authorize($s, $settings());
	check($r['status'] === 403 && $r['reason'] === 'not_https', 'HTTP biasa harus ditolak');
}
$s = $server(array('HTTPS' => 'off')); $s['SERVER_PORT'] = 443;
check($auth->authorize($s, $settings())['ok'] === true, 'port 443 dianggap HTTPS');
$s = $server(array('HTTPS' => 'off')); unset($s['SERVER_PORT']);
check($auth->authorize($s, $settings(array('require_https' => false)))['ok'] === true, 'HTTPS bisa dinonaktifkan');

// header X-Forwarded-Proto tidak boleh dipercaya
$s = $server(array('HTTPS' => 'off', 'HTTP_X_FORWARDED_PROTO' => 'https')); unset($s['SERVER_PORT']);
check($auth->authorize($s, $settings())['reason'] === 'not_https', 'X-Forwarded-Proto tidak boleh dipercaya');

// pembatasan IP
$r = $auth->authorize($server(array('REMOTE_ADDR' => '198.51.100.7')), $settings());
check($r['status'] === 403 && $r['reason'] === 'ip_not_allowed', 'IP di luar daftar harus ditolak');
check($auth->authorize($server(array('REMOTE_ADDR' => '198.51.100.7')), $settings(array('allowed_ip' => array())))['ok'] === true,
	'daftar IP kosong berarti tidak dibatasi');

// X-Forwarded-For tidak boleh menembus pembatasan IP
$r = $auth->authorize($server(array('REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.10')), $settings());
check($r['reason'] === 'ip_not_allowed', 'X-Forwarded-For tidak boleh menembus daftar IP');

// urutan pemeriksaan: konfigurasi, lalu transport, lalu identitas
$s = $server(array('HTTPS' => 'off', 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_AUTHORIZATION' => 'nonsense'));
unset($s['SERVER_PORT']);
check($auth->authorize($s, $settings(array('token' => '')))['reason'] === 'token_not_set', 'konfigurasi diperiksa lebih dulu');
check($auth->authorize($s, $settings())['reason'] === 'not_https', 'transport diperiksa sebelum identitas');

// pesan error tidak boleh membocorkan token
foreach (array('', 'pendek') as $bad) {
	$r = $auth->authorize($server(), $settings(array('token' => $bad)));
	check(strpos($r['error'], $bad === '' ? 'tidakmungkinada' : $bad) === false, 'pesan error tidak memuat token');
}
$r = $auth->authorize($server(array('HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('x', 40))), $settings());
check(strpos($r['error'], $token) === false && strpos($r['error'], str_repeat('x', 40)) === false,
	'pesan 401 tidak memuat token apa pun');


// --- resolve(): pembacaan nilai konfigurasi ---
// FALSE yang disetel sengaja tidak boleh tertukar dengan "tidak ada". Bug ini
// pernah terjadi: require_https=FALSE terbaca TRUE sehingga semua permintaan
// HTTP ditolak 403.
$section = array('a' => 'nilai', 'kosong' => '', 'nol' => 0, 'salah' => false, 'nihil' => null);
check($auth->resolve($section, 'salah', true) === false, 'FALSE yang disetel harus dihormati, bukan jadi default');
check($auth->resolve($section, 'nol', 99) === 0, 'angka 0 yang disetel harus dihormati');
check($auth->resolve($section, 'kosong', 'bawaan') === '', 'string kosong yang disetel harus dihormati');
check($auth->resolve($section, 'nihil', 'bawaan') === null, 'null yang disetel harus dihormati');
check($auth->resolve($section, 'a', 'bawaan') === 'nilai', 'nilai biasa terbaca');
check($auth->resolve($section, 'tidak_ada', 'bawaan') === 'bawaan', 'kunci tidak ada pakai default');
check($auth->resolve(false, 'apa pun', 'bawaan') === 'bawaan', 'section belum dimuat pakai default');
check($auth->resolve(null, 'apa pun', 'bawaan') === 'bawaan', 'section null pakai default');
check($auth->resolve(array(), 'apa pun', 'bawaan') === 'bawaan', 'section kosong pakai default');

// rangkaian nyata: require_https FALSE harus membuat permintaan http lolos
$httpOnly = $server(array('HTTPS' => 'off')); unset($httpOnly['SERVER_PORT']);
$cfg = array('asset_api_token' => $token, 'asset_api_allowed_ip' => array(), 'asset_api_require_https' => false);
$r = $auth->authorize($httpOnly, array(
	'token'         => $auth->resolve($cfg, 'asset_api_token', ''),
	'allowed_ip'    => $auth->resolve($cfg, 'asset_api_allowed_ip', array()),
	'require_https' => $auth->resolve($cfg, 'asset_api_require_https', true),
));
check($r['ok'] === true, 'require_https FALSE dari konfigurasi harus meloloskan http');

echo "Asset API auth OK\n";
