<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__) . '/libraries/Po_posting.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

/** Endpoint posting jurnal PO, dipanggil Jurnal All (Jurnal_all_dispatcher). */
class Jurnal_po extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    public function save_posting_jurnal()
    {
        return $this->endpointAudit('jurnal_all', 'po_post', 'Posting jurnal PO', 'runPost', array(), 'write');
    }

    protected function runPost()
    {
        if ($this->input->method() !== 'post' || !has_permission('Jurnal_All.Manage')) {
            echo json_encode(array('save' => 0, 'status' => 0, 'msg' => 'Anda tidak memiliki hak untuk memposting jurnal.'));
            return;
        }
        $id = $this->input->post('id');
        echo json_encode((new Po_posting($this))->post(is_scalar($id) ? (int)$id : 0, (string)$this->auth->user_id()));
    }
}
