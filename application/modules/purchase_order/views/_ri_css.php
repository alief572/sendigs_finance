<?php defined('BASEPATH') or exit('No direct script access allowed'); /* Gaya bersama Receive Invoice dan Incoming PO (mockup specs/docs/po). */
$this->load->view('purchase_order/_form_css'); ?>
<style>
	.ri-langkah { display: flex; flex-wrap: wrap; gap: 6px 10px; margin-bottom: 12px; font-size: 12.5px; }
	.ri-langkah span { background: #f4f6f8; border: 1px solid #e3e7eb; border-radius: 14px; padding: 3px 12px 3px 5px; }
	.ri-langkah b { display: inline-block; width: 18px; height: 18px; line-height: 18px; border-radius: 50%; background: #3c8dbc; color: #fff; text-align: center; font-size: 11px; margin-right: 5px; }
	.ri-kartu { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
	.ri-kartu > div { flex: 1 1 150px; border: 1px solid #dfe3e8; border-radius: 3px; background: #f9fafb; padding: 7px 10px; }
	.ri-kartu small { display: block; color: #666; }
	.ri-kartu b { font-size: 15px; }
	.ri-kartu .utama { background: #e8f4fb; border-color: #b9dcf0; }
	.ri-kartu .utama b { color: #1f6a93; font-size: 18px; }
	.ri-kartu .tepi { background: #fff; border-left-width: 4px; }
	.ri-tag { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; background: #eef0f2; color: #555; }
	.ri-tag.tunggu { background: #fdf1d9; color: #8a5809; }
	.ri-tag.proses { background: #e3f0fa; color: #1f5f8b; }
	.ri-tag.ok { background: #e2f6ea; color: #1f7a45; }
	.ri-sub { display: block; font-size: 12px; color: #777; }
	.ri-bar { height: 5px; border-radius: 3px; background: #e6ecf2; margin-top: 3px; }
	.ri-bar i { display: block; height: 100%; border-radius: 3px; background: #1f7a45; }
	.ri-petunjuk { background: #f4f8fb; border: 1px solid #d6e4ef; border-radius: 3px; padding: 7px 12px; margin-bottom: 12px; color: #31708f; }
	tr.po-sel > td { background: #eaf4fb; }
	#riJenis { display: flex; flex-wrap: wrap; gap: 10px; }
	#riJenis:before, #riJenis:after { display: none; }
	#riJenis > li { flex: 1 1 300px; float: none; margin: 0; }
	#riJenis > li > a { border: 1px solid #d2d6de; background: #fff; color: #333; height: 100%; }
	#riJenis > li.active > a { border-color: #3c8dbc; background: #f3f9fd; color: #1f6a93; }
	#riJenis .ri-tag { float: right; }
</style>
