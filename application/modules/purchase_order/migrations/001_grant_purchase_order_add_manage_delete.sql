-- AUDIT TRAIL FASE 8 BATCH 8: PERMISSION ADD/MANAGE/DELETE UNTUK MODUL PURCHASE ORDER
-- Endpoint tulis kini mewajibkan izin yang sama dengan tombolnya di halaman PO:
--   po_input_notes, add_checked_pr, del_checked_pr, clear_checked_pr = Purchase_Order.Manage
--   close_po = Purchase_Order.Delete
--
-- PENTING: halaman PO sudah menampilkan tombol berdasarkan izin ini. Karena itu, secara bawaan skrip HANYA
-- mewariskan (dari Purchase_Order.View) izin yang SAMA SEKALI belum diberikan ke grup/user mana pun.
-- Izin yang sudah punya pemegang tidak disentuh, agar semua pemilik View tidak mendadak bisa menutup atau
-- membuat PO. Bila memang ingin mewariskan ketiganya ke seluruh pemegang View, set @warisi_semua = 1.
--
-- Jalankan manual pada database ERP, bukan database accounting/GL. Backup permissions, group_permissions
-- dan user_permissions lebih dulu. Gunakan klien SQL yang BERHENTI saat error. Idempoten.
-- BELUM dijalankan dan belum diuji pada database apa pun.

-- PERIKSA DULU (hanya baca): berapa pemegang tiap izin saat ini.
SELECT p.nm_permission,
       (SELECT COUNT(*) FROM group_permissions g WHERE g.id_permission = p.id_permission) AS grup,
       (SELECT COUNT(*) FROM user_permissions u WHERE u.id_permission = p.id_permission) AS user_langsung
FROM permissions p
WHERE p.nm_permission IN ('Purchase_Order.View', 'Purchase_Order.Add', 'Purchase_Order.Manage', 'Purchase_Order.Delete')
ORDER BY p.id_permission;

SET @warisi_semua = 0;
SET @po_view = (SELECT id_permission FROM permissions WHERE nm_permission = 'Purchase_Order.View' ORDER BY id_permission LIMIT 1);
SET @po_menu = (SELECT id_menu FROM permissions WHERE id_permission = @po_view);
SET @po_nm_menu = (SELECT nm_menu FROM permissions WHERE id_permission = @po_view);

-- Berhenti sebelum menulis apa pun bila referensi View tidak ditemukan.
CREATE TEMPORARY TABLE po_reference_guard (id INT PRIMARY KEY);
INSERT INTO po_reference_guard VALUES (1);
INSERT INTO po_reference_guard SELECT 1 WHERE @po_view IS NULL;
DROP TEMPORARY TABLE po_reference_guard;

START TRANSACTION;
INSERT INTO permissions (nm_permission, ket, id_menu, nm_menu, created_on)
SELECT t.nm, t.ket, @po_menu, @po_nm_menu, NOW()
FROM (SELECT 'Purchase_Order.Add' AS nm, 'Add' AS ket UNION ALL SELECT 'Purchase_Order.Manage', 'Manage'
      UNION ALL SELECT 'Purchase_Order.Delete', 'Delete') t
WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = t.nm);

CREATE TEMPORARY TABLE po_target (id_permission INT PRIMARY KEY);
INSERT INTO po_target
SELECT p.id_permission FROM permissions p
WHERE p.nm_permission IN ('Purchase_Order.Add', 'Purchase_Order.Manage', 'Purchase_Order.Delete')
  AND (@warisi_semua = 1
       OR (NOT EXISTS (SELECT 1 FROM group_permissions g WHERE g.id_permission = p.id_permission)
           AND NOT EXISTS (SELECT 1 FROM user_permissions u WHERE u.id_permission = p.id_permission)));

INSERT INTO group_permissions (id_group, id_permission)
SELECT DISTINCT gp.id_group, t.id_permission FROM group_permissions gp CROSS JOIN po_target t
WHERE gp.id_permission = @po_view
  AND NOT EXISTS (SELECT 1 FROM group_permissions old WHERE old.id_group = gp.id_group AND old.id_permission = t.id_permission);

INSERT INTO user_permissions (id_user, id_permission)
SELECT DISTINCT up.id_user, t.id_permission FROM user_permissions up CROSS JOIN po_target t
WHERE up.id_permission = @po_view
  AND NOT EXISTS (SELECT 1 FROM user_permissions old WHERE old.id_user = up.id_user AND old.id_permission = t.id_permission)
  AND NOT EXISTS (SELECT 1 FROM user_groups ug JOIN group_permissions gp ON gp.id_group = ug.id_group
                  WHERE ug.id_user = up.id_user AND gp.id_permission = t.id_permission);
COMMIT;
DROP TEMPORARY TABLE po_target;

-- VERIFIKASI: keempat permission ada; bandingkan jumlah pemegang dengan hasil "PERIKSA DULU".
SELECT p.nm_permission,
       (SELECT COUNT(*) FROM group_permissions g WHERE g.id_permission = p.id_permission) AS grup,
       (SELECT COUNT(*) FROM user_permissions u WHERE u.id_permission = p.id_permission) AS user_langsung
FROM permissions p
WHERE p.nm_permission IN ('Purchase_Order.View', 'Purchase_Order.Add', 'Purchase_Order.Manage', 'Purchase_Order.Delete')
ORDER BY p.id_permission;
