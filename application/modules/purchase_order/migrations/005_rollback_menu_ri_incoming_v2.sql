DELETE FROM permissions WHERE nm_permission IN ('Po_Invoice.View','Po_Invoice.Manage','Incoming_Po.View','Incoming_Po.Add');
DELETE FROM menus WHERE link IN ('purchase_order_payment/po_invoice','incoming_po');
