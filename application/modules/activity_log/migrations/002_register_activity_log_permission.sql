-- Izin saja. Menu dibuat di akhir Tahap 1, saat menggantikan Audit Trail. Idempoten.
-- Administrator (group 1) lolos otomatis; group lain diberi lewat Settings > Permissions.
INSERT INTO permissions (nm_permission, ket, nm_menu, created_on)
SELECT 'Activity_Log.View', 'View', 'Activity Log', NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE nm_permission = 'Activity_Log.View');
