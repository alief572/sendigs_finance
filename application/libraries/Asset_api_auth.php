<?php if (!defined('BASEPATH') && !defined('ASSET_API_TEST')) {
	exit('No direct script access allowed');
}

/**
 * Pemeriksa izin untuk Asset API.
 *
 * Kelas ini sengaja bebas dependensi CodeIgniter dan database supaya bisa
 * diuji langsung lewat skrip di modules/asset_api/tests tanpa menyalakan
 * aplikasi. Semua keputusan diambil dari array yang dikirim pemanggil.
 */
class Asset_api_auth
{
	const TOKEN_MIN_LENGTH = 32;

	/**
	 * @param array $server     Potongan $_SERVER (REMOTE_ADDR, HTTPS, Authorization)
	 * @param array $settings   token, allowed_ip, require_https
	 * @return array            ok, status, error; plus reason saat gagal
	 */
	public function authorize(array $server, array $settings)
	{
		$token = isset($settings['token']) ? (string) $settings['token'] : '';

		// Fail closed: konfigurasi belum diisi berarti layanan belum siap,
		// bukan berarti terbuka untuk semua.
		if ($token === '') {
			return $this->deny(503, 'Asset API belum dikonfigurasi.', 'token_not_set');
		}

		if (strlen($token) < self::TOKEN_MIN_LENGTH) {
			return $this->deny(503, 'Asset API belum dikonfigurasi.', 'token_too_short');
		}

		if (!empty($settings['require_https']) && !$this->isHttps($server)) {
			return $this->deny(403, 'Koneksi harus HTTPS.', 'not_https');
		}

		$allowed = isset($settings['allowed_ip']) ? (array) $settings['allowed_ip'] : array();
		if ($allowed) {
			$ip = isset($server['REMOTE_ADDR']) ? (string) $server['REMOTE_ADDR'] : '';
			if (!in_array($ip, $allowed, true)) {
				return $this->deny(403, 'Alamat IP tidak diizinkan.', 'ip_not_allowed');
			}
		}

		$presented = $this->bearerToken($server);
		if ($presented === null) {
			return $this->deny(401, 'Header Authorization tidak ada atau bukan Bearer.', 'no_bearer');
		}

		// hash_equals supaya perbandingan tidak membocorkan panjang kecocokan
		// lewat selisih waktu eksekusi.
		if (!hash_equals($token, $presented)) {
			return $this->deny(401, 'Token tidak valid.', 'bad_token');
		}

		return array('ok' => true, 'status' => 200, 'error' => null);
	}

	/** Ambil token dari header Authorization: Bearer <token>. */
	public function bearerToken(array $server)
	{
		$header = '';
		foreach (array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION') as $key) {
			if (!empty($server[$key])) {
				$header = (string) $server[$key];
				break;
			}
		}

		if ($header === '' || stripos($header, 'bearer ') !== 0) {
			return null;
		}

		$value = trim(substr($header, 7));

		return $value === '' ? null : $value;
	}

	/**
	 * Hanya membaca HTTPS dan SERVER_PORT. Header X-Forwarded-Proto tidak
	 * dipercaya karena bisa dikirim siapa saja; kalau aplikasi berada di
	 * belakang reverse proxy, terminasi TLS harus dibaca dari konfigurasi
	 * server, bukan dari permintaan.
	 */
	public function isHttps(array $server)
	{
		if (!empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off') {
			return true;
		}

		return isset($server['SERVER_PORT']) && (int) $server['SERVER_PORT'] === 443;
	}

	/**
	 * Ambil satu nilai konfigurasi dari section.
	 *
	 * Tidak memakai config->item() langsung karena CodeIgniter mengembalikan
	 * FALSE untuk kunci yang tidak ada, sehingga tidak bisa dibedakan dari
	 * nilai FALSE yang memang disetel. Opsi seperti require_https justru
	 * bernilai FALSE ketika dinonaktifkan, jadi perbedaan itu menentukan.
	 */
	public function resolve($section, $key, $default)
	{
		if (is_array($section) && array_key_exists($key, $section)) {
			return $section[$key];
		}

		return $default;
	}

	private function deny($status, $message, $reason)
	{
		return array('ok' => false, 'status' => $status, 'error' => $message, 'reason' => $reason);
	}
}
