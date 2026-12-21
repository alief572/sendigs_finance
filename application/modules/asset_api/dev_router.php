<?php
// Router untuk `php -S`, meniru rewrite .htaccess ke index.php.
// Dipakai hanya untuk pengembangan dan uji coba lokal.

$docroot = $_SERVER['DOCUMENT_ROOT'];
$path    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path !== '/' && is_file($docroot . $path)) {
    return false; // berkas statis dilayani langsung oleh server
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';

chdir($docroot);
require $docroot . '/index.php';
