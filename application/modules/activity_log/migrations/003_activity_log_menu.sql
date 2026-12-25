-- Akhir Tahap 1: menu Settings > Activity Log menggantikan Audit Trail. Jalankan setelah 001 dan 002.
-- Idempoten. Baris menu Audit Trail diubah di tempat; bila belum pernah dipasang, dibuat setelah Permissions.
-- Permission Audit_Trail.View tidak dihapus. Pemegangnya TIDAK otomatis mendapat Activity_Log.View (FR-11).
START TRANSACTION;
SET @al_permission = (SELECT MIN(id_permission) FROM permissions WHERE nm_permission = 'Activity_Log.View');

UPDATE menus SET title = 'Activity Log', link = 'activity_log', icon = 'fa fa-history', permission_id = @al_permission, status = 1
WHERE link IN ('audit_trail', 'audit_trail/index') AND @al_permission IS NOT NULL;

SET @al_menu = (SELECT MIN(id) FROM menus WHERE link IN ('activity_log', 'activity_log/index'));
SET @al_parent = NULL, @al_group = NULL, @al_order = NULL;
SELECT p.parent_id, p.group_menu, COALESCE(p.`order`, 0) + 1
INTO @al_parent, @al_group, @al_order
FROM menus p JOIN menus s ON s.id = p.parent_id
WHERE s.title = 'Settings' AND p.link IN ('permissions', 'permissions/index')
ORDER BY p.id LIMIT 1;

UPDATE menus SET `order` = `order` + 1
WHERE parent_id = @al_parent AND group_menu = @al_group AND `order` >= @al_order
AND @al_menu IS NULL AND @al_permission IS NOT NULL;

INSERT INTO menus (title, link, icon, target, group_menu, parent_id, permission_id, status, `order`, created_on, pusat)
SELECT 'Activity Log', 'activity_log', 'fa fa-history', 'sametab', @al_group, @al_parent, @al_permission, 1, @al_order, NOW(), 0
FROM DUAL WHERE @al_menu IS NULL AND @al_parent IS NOT NULL AND @al_permission IS NOT NULL;

SET @al_menu = (SELECT MIN(id) FROM menus WHERE link IN ('activity_log', 'activity_log/index'));
UPDATE permissions SET id_menu = @al_menu, nm_menu = 'Activity Log'
WHERE id_permission = @al_permission AND @al_menu IS NOT NULL;
COMMIT;
SELECT IF(@al_menu IS NULL, 'SKIPPED: jalankan 002 dulu, atau menu Settings / Permissions tidak ada', 'Activity Log menu registered') AS result;
