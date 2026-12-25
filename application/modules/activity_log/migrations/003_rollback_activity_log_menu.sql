-- Mengembalikan menu ke Audit Trail. Bila sebelum 003 menunya tidak ada, hapus saja barisnya.
-- Ikut kembalikan redirect di Audit_trail::index.
UPDATE menus SET title = 'Audit Trail', link = 'audit_trail',
    permission_id = (SELECT MIN(id_permission) FROM permissions WHERE nm_permission = 'Audit_Trail.View')
WHERE link = 'activity_log' AND EXISTS (SELECT 1 FROM permissions WHERE nm_permission = 'Audit_Trail.View');
