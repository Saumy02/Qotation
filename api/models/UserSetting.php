<?php
class UserSetting
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getByUserId($userId)
    {
        $stmt = $this->db->prepare("SELECT * FROM user_settings WHERE user_id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row) {
            // Return defaults
            return [
                'user_id'               => $userId,
                'theme'                 => 'light',
                'default_notes'         => '',
                'default_payment_terms' => '',
                'default_validity_days' => null,
                'default_tax_percent'   => null,
                'sidebar_collapsed'     => 0,
            ];
        }
        return $row;
    }

    public function save($userId, $data)
    {
        $allowedKeys = [
            'theme', 'default_notes', 'default_payment_terms',
            'default_validity_days', 'default_tax_percent', 'sidebar_collapsed'
        ];

        $sets   = [];
        $params = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $data)) {
                $sets[]   = "$key = ?";
                $params[] = $data[$key];
            }
        }

        if (empty($sets)) {
            return false;
        }

        // Upsert
        $existing = $this->db->prepare("SELECT id FROM user_settings WHERE user_id = ?");
        $existing->execute([$userId]);

        if ($existing->fetch()) {
            $sql = "UPDATE user_settings SET " . implode(', ', $sets) . " WHERE user_id = ?";
            $params[] = $userId;
        } else {
            $cols   = array_map(fn($s) => explode(' = ', $s)[0], $sets);
            $sql    = "INSERT INTO user_settings (user_id, " . implode(', ', $cols) . ") VALUES (?, " . implode(', ', array_fill(0, count($cols), '?')) . ")";
            array_unshift($params, $userId);
        }

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }
}
?>
