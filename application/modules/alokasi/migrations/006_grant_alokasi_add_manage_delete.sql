-- AUDIT TRAIL FASE 6 BATCH 1: PERMISSION ADD UNTUK MODUL ALOKASI
-- Endpoint upload_rekening_koran, save_manual_alokasi, dan save_alokasi kini wajib Alokasi.Add
-- (sebelumnya tidak ada pengecekan izin sama sekali). Agar pengguna yang saat ini memakai fitur itu
-- tidak terkunci, Alokasi.Add diberikan kepada setiap user/grup yang sudah punya Alokasi.View.
-- Alokasi.Manage dan Alokasi.Delete dibuat sekarang (dipakai batch berikutnya) tetapi TIDAK diberikan
-- ke siapa pun; atur lewat halaman permission. Admin mengikuti akses otomatis.
--
-- Jalankan manual pada database ERP yang dipilih pengguna, bukan database accounting/GL.
-- Backup permissions, group_permissions dan user_permissions lebih dulu. Gunakan klien SQL yang
-- BERHENTI saat error. Idempoten: pengulangan tidak menduplikasi permission atau grant.
-- BELUM dijalankan dan belum diuji pada database apa pun; periksa hasil query verifikasi di akhir.
SET @al_view = (SELECT id_permission FROM permissions WHERE nm_permission = 'Alokasi.View' ORDER BY id_permission LIMIT 1);
SET @al_menu = (SELECT id_menu FROM permissions WHERE id_permission = @al_view);
SET @al_nm_menu = (SELECT nm_menu FROM permissions WHERE id_permission = @al_view);

-- Berhenti sebelum menulis apa pun bila referensi View tidak ditemukan.
CREATE TEMPORARY TABLE al_reference_guard (id INT PRIMARY KEY);
INSERT INTO al_reference_guard VALUES (1);
INSERT INTO al_reference_guard SELECT 1 WHERE @al_view IS NULL;
DROP TEMPORARY TABLE al_reference_guard;

START TRANSACTION;
INSERT INTO permissions (nm_permission, ket, id_menu, nm_menu, created_on)
SELECT t.nm, t.ket, @al_menu, @al_nm_menu, NOW()
FROM (SELECT 'Alokasi.Add' AS nm, 'Add' AS ket UNION ALL SELECT 'Alokasi.Manage', 'Manage' UNION ALL SELECT 'Alokasi.Delete', 'Delete') t
WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = t.nm);

SET @al_add = (SELECT id_permission FROM permissions WHERE nm_permission = 'Alokasi.Add' ORDER BY id_permission LIMIT 1);

INSERT INTO group_permissions (id_group, id_permission)
SELECT DISTINCT gp.id_group, @al_add FROM group_permissions gp
WHERE gp.id_permission = @al_view
  AND NOT EXISTS (SELECT 1 FROM group_permissions old WHERE old.id_group = gp.id_group AND old.id_permission = @al_add);

INSERT INTO user_permissions (id_user, id_permission)
SELECT DISTINCT up.id_user, @al_add FROM user_permissions up
WHERE up.id_permission = @al_view
  AND NOT EXISTS (SELECT 1 FROM user_permissions old WHERE old.id_user = up.id_user AND old.id_permission = @al_add)
  AND NOT EXISTS (SELECT 1 FROM user_groups ug JOIN group_permissions gp ON gp.id_group = ug.id_group
                  WHERE ug.id_user = up.id_user AND gp.id_permission = @al_add);
COMMIT;

-- VERIFIKASI: tiga permission ada; jumlah grant Add sama dengan jumlah grant View (grup dan user).
SELECT p.nm_permission,
       (SELECT COUNT(*) FROM group_permissions g WHERE g.id_permission = p.id_permission) AS grup,
       (SELECT COUNT(*) FROM user_permissions u WHERE u.id_permission = p.id_permission) AS user_langsung
FROM permissions p
WHERE p.nm_permission IN ('Alokasi.View', 'Alokasi.Add', 'Alokasi.Manage', 'Alokasi.Delete')
ORDER BY p.id_permission;
