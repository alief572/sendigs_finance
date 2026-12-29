<?php defined('BASEPATH') or exit('No direct script access allowed'); /* Gaya bersama form Create, Edit, View, dan Approval PO. */ ?>
<style>
	.po-sec { border: 1px solid #d2d6de; border-radius: 3px; margin-bottom: 15px; }
	.po-h { padding: 8px 12px; background: #f4f4f4; border-bottom: 1px solid #d2d6de; display: flex; gap: 8px; align-items: center; }
	.po-n { background: #3c8dbc; color: #fff; border-radius: 50%; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; }
	.po-b { padding: 12px 12px 0; }
	#data-form .chosen-container { width: 100% !important; }
	#data-form .chosen-container-single .chosen-single { height: 30px; line-height: 28px; }
	#data-form .chosen-container-multi .chosen-choices { min-height: 30px; }
	#poLamaItems { min-width: 1180px; }
	#poLamaItems th { vertical-align: middle; }
	#poLamaItems .input-group + .input-group, #poLamaItems select + .input-group { margin-top: 4px; }
	#poLamaItems .input-group-addon, #poLamaTotal .input-group-addon { min-width: 46px; }
</style>
