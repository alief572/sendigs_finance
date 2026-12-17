-- MENGHAPUS data penghapusan piutang. Hanya untuk membatalkan instalasi sebelum dipakai;
-- saldo invoice dan jurnal dari pengajuan yang sudah disetujui TIDAK dikembalikan.
DELETE up FROM user_permissions up JOIN permissions p ON p.id_permission=up.id_permission
 WHERE p.nm_permission LIKE 'Penghapusan\_Piutang.%' OR p.nm_permission LIKE 'Approval\_Penghapusan\_Piutang.%';
DELETE gp FROM group_permissions gp JOIN permissions p ON p.id_permission=gp.id_permission
 WHERE p.nm_permission LIKE 'Penghapusan\_Piutang.%' OR p.nm_permission LIKE 'Approval\_Penghapusan\_Piutang.%';
DELETE FROM permissions WHERE nm_permission LIKE 'Penghapusan\_Piutang.%' OR nm_permission LIKE 'Approval\_Penghapusan\_Piutang.%';
DELETE FROM menus WHERE link IN ('penghapusan_piutang','penghapusan_piutang/approval');
DROP TABLE IF EXISTS tr_penghapusan_piutang_log, tr_penghapusan_piutang_file, tr_penghapusan_piutang_detail, tr_penghapusan_piutang;
