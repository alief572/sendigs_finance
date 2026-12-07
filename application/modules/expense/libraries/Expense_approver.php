<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Expense dari project Consultant menyimpan approved_by sebagai id_user Consultant, bukan user Finance. */
class Expense_approver
{
    /** Nama approver Consultant; null bila baris ini memakai user Finance seperti biasa. */
    public static function consultant_name($db, $expense)
    {
        $expense = (array) $expense;
        $id = (string) ($expense['approved_by'] ?? '');
        if ((string) ($expense['project_consultant'] ?? '') !== '1' || !ctype_digit($id)) return null;
        $result = $db->query('SELECT nm_lengkap FROM ' . DBCNL . '.users WHERE id_user = ?', array($id));
        $user = $result ? $result->row_array() : null;
        // Tidak jatuh ke user Finance dengan id sama: itu orang lain.
        return !empty($user['nm_lengkap']) ? $user['nm_lengkap'] : 'User Consultant #' . $id;
    }
}
