<?php
// Settings Model

class Setting
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getSettings()
    {
        $stmt = $this->db->query("SELECT * FROM settings WHERE id = 1");
        return $stmt->fetch();
    }

    public function update($data)
    {
        $existingColumns = [];
        try {
            $colStmt = $this->db->query("SHOW COLUMNS FROM settings");
            foreach ($colStmt->fetchAll() as $c) {
                if (!empty($c['Field'])) {
                    $existingColumns[] = $c['Field'];
                }
            }
        } catch (Exception $e) {
            $existingColumns = [];
        }

        $hasColumn = function ($name) use ($existingColumns) {
            return in_array($name, $existingColumns, true);
        };

        $sql = "UPDATE settings SET 
                company_name = ?, 
                company_address = ?, 
                gst_number = ?, 
                pan = ?, 
                cin = ?, 
                bank_details = ?, 
                validity_days = ?, 
                tax_percent = ?";

        $params = [
            $data['company_name'],
            $data['company_address'],
            $data['gst_number'],
            $data['pan'],
            $data['cin'],
            $data['bank_details'],
            $data['validity_days'],
            $data['tax_percent']
        ];

        // New company details fields
        $newFields = [
            'company_phone', 'company_email', 'bank_name', 'bank_account_no', 'bank_branch_ifsc',
            'show_company_phone', 'show_company_email', 'show_bank_details',
            'show_gstin', 'show_pan', 'show_cin', 'quotation_prefix'
        ];

        foreach ($newFields as $field) {
            if (array_key_exists($field, $data) && $hasColumn($field)) {
                $sql .= ", $field = ?";
                $params[] = $data[$field];
            }
        }

        if (isset($data['logo_path']) && $hasColumn('logo_path')) {
            $sql .= ", logo_path = ?";
            $params[] = $data['logo_path'];
        }

        if (isset($data['login_bg_path']) && $hasColumn('login_bg_path')) {
            $sql .= ", login_bg_path = ?";
            $params[] = $data['login_bg_path'];
        }

        if (array_key_exists('login_card_align', $data) && $hasColumn('login_card_align')) {
            $sql .= ", login_card_align = ?";
            $params[] = $data['login_card_align'];
        }

        $sql .= " WHERE id = 1";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }
}
?>