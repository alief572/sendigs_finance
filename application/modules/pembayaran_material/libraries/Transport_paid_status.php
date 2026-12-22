<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Status pengajuan transport (tr_transport_req) menjadi 2 = Selesai saat pembayarannya benar-benar dilakukan.
 * Dipanggil di dalam transaksi pembayaran, setelah payment_approve ditandai status 2.
 */
class Transport_paid_status
{
	public static function mark($db, array $approvalIds)
	{
		if (!$approvalIds) {
			return true;
		}
		$marks = implode(',', array_fill(0, count($approvalIds), '?'));

		// Hanya dari status 1 (Disetujui), supaya status lain (ditolak/selesai) tidak tertimpa.
		return (bool) $db->query(
			"UPDATE tr_transport_req SET status = 2 WHERE status = 1 AND no_doc IN (
				SELECT no_doc FROM payment_approve
				WHERE id IN ($marks) AND status = 2 AND tipe IN ('transport', 'transportasi'))",
			array_values($approvalIds)
		);
	}
}
