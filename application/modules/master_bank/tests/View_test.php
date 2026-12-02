<?php
// Render the real PHP view without application bootstrap or database access.
$allowAdd = true;
function has_permission($permission) { return $GLOBALS['allowAdd']; }
function base_url($path) { return '/' . $path; }
function site_url($path) { return '/' . $path; }
function html_escape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function checkBankView($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function renderBankView()
{
    $list_bank = array((object) array('id' => '1', 'nama_bank' => '<script>alert(1)</script>'));
    $list_coa_bank = array(array('no_perkiraan' => '1101-02-01', 'nama' => 'Bank <script>alert(2)</script>'));
    ob_start();
    require dirname(__DIR__) . '/views/index.php';
    return ob_get_clean();
}
$html = renderBankView();
checkBankView(strpos($html, 'id="bank-add"') !== false, 'Add button missing for permitted user');
checkBankView(strpos($html, '<script>alert(') === false, 'Database labels were rendered as executable HTML');
checkBankView(strpos($html, '&lt;script&gt;') !== false, 'Escaped bank COA label missing');
preg_match_all('/\bid="([^"]+)"/', $html, $matches);
checkBankView(count($matches[1]) === count(array_unique($matches[1])), 'Duplicate DOM ids');
foreach (array('list', 'edit', 'save', 'delete') as $action) {
    checkBankView(strpos($html, 'data-' . $action . '-url=') !== false, 'Missing endpoint: ' . $action);
}
checkBankView(strpos($html, 'aria-labelledby="head_title"') !== false, 'Modal title is not associated');
checkBankView(strpos($html, 'type="text" class="form-control" name="no_rek"') !== false, 'Account number must preserve leading zeros');
echo 'PASS: view renders, labels escaped, unique ids, endpoints and accessible form' . PHP_EOL;
$allowAdd = false;
checkBankView(strpos(renderBankView(), 'id="bank-add"') === false, 'Add button shown without permission');
echo 'PASS: add action respects permission' . PHP_EOL;
