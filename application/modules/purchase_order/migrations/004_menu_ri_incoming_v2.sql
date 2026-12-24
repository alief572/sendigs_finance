-- Menu alur versi 2 (grup Purchase). Aman diulang. Hak akses user diatur lewat menu Users.
INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Receive Invoice PO','purchase_order_payment/po_invoice','fa fa-angle-right','sametab',1,161,0,1,4,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='purchase_order_payment/po_invoice');
INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Incoming PO','incoming_po','fa fa-angle-right','sametab',1,161,0,1,5,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='incoming_po');
SET @r = (SELECT id FROM menus WHERE link='purchase_order_payment/po_invoice' ORDER BY id LIMIT 1);
SET @i = (SELECT id FROM menus WHERE link='incoming_po' ORDER BY id LIMIT 1);
INSERT INTO permissions (nm_permission,ket,id_menu,nm_menu,created_on,created_by)
SELECT v.nm, v.ket, v.id_menu, v.nm_menu, NOW(), '7' FROM (
    SELECT 'Po_Invoice.View' nm, 'View' ket, @r id_menu, 'Receive Invoice PO' nm_menu
    UNION ALL SELECT 'Po_Invoice.Manage', 'Manage', @r, 'Receive Invoice PO'
    UNION ALL SELECT 'Incoming_Po.View', 'View', @i, 'Incoming PO'
    UNION ALL SELECT 'Incoming_Po.Add', 'Add', @i, 'Incoming PO'
) v WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = v.nm);
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Po_Invoice.View') WHERE id=@r;
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Incoming_Po.View') WHERE id=@i;
