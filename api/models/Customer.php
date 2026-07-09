<?php

class Customer
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getAll($userId = null, $includeInactive = false)
    {
        $sql = "SELECT * FROM customers WHERE 1=1 ";
        $params = [];

        if ($userId !== null) {
            $sql .= " AND (user_id = ? OR user_id IS NULL) ";
            $params[] = $userId;
        }

        $sql .= " ORDER BY name ASC ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getById($id, $userId = null)
    {
        $sql = "SELECT * FROM customers WHERE id = ? ";
        $params = [$id];

        if ($userId !== null) {
            $sql .= " AND (user_id = ? OR user_id IS NULL) ";
            $params[] = $userId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    public function getSuggestionsByUserId($userId, $limit = 50)
    {
        $stmt = $this->db->prepare(
            "SELECT name, company_name, address, phone, alt_phone, email, gstin, lead_source, product_phase, follow_up_date, next_action, last_contacted_date
             FROM customers
             WHERE (user_id = ? OR user_id IS NULL)
             ORDER BY name ASC
             LIMIT " . intval($limit)
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function create($data)
    {
        $sql = "INSERT INTO customers (user_id, name, company_name, address, phone, alt_phone, email, gstin, status, lead_source, product_phase, follow_up_date, next_action, last_contacted_date, notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            $data['user_id'] ?? null,
            $data['name'],
            $data['company_name'] ?? null,
            $data['address'] ?? null,
            $data['phone'] ?? null,
            $data['alt_phone'] ?? null,
            $data['email'] ?? null,
            $data['gstin'] ?? null,
            $data['status'] ?? 'active',
            $data['lead_source'] ?? null,
            $data['product_phase'] ?? null,
            $data['follow_up_date'] ?? null,
            $data['next_action'] ?? null,
            $data['last_contacted_date'] ?? null,
            $data['notes'] ?? null
        ]);
    }

    public function findOrCreate($data, $userId)
    {
        // Check if customer with same name exists
        $stmt = $this->db->prepare("SELECT id FROM customers WHERE name = ? AND (user_id = ? OR user_id IS NULL) LIMIT 1");
        $stmt->execute([$data['name'], $userId]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            return $existing['id'];
        }
        
        // Create new customer
        $data['user_id'] = $userId;
        $this->create($data);
        return $this->db->lastInsertId();
    }

    public function update($id, $data, $userId = null)
    {
        $sql = "UPDATE customers SET name = ?, company_name = ?, address = ?, phone = ?, alt_phone = ?, email = ?, gstin = ?, status = ?, lead_source = ?, product_phase = ?, follow_up_date = ?, next_action = ?, last_contacted_date = ?, notes = ? WHERE id = ? ";
        $params = [
            $data['name'],
            $data['company_name'] ?? null,
            $data['address'] ?? null,
            $data['phone'] ?? null,
            $data['alt_phone'] ?? null,
            $data['email'] ?? null,
            $data['gstin'] ?? null,
            $data['status'] ?? 'active',
            $data['lead_source'] ?? null,
            $data['product_phase'] ?? null,
            $data['follow_up_date'] ?? null,
            $data['next_action'] ?? null,
            $data['last_contacted_date'] ?? null,
            $data['notes'] ?? null,
            $id
        ];

        if ($userId !== null) {
            $sql .= " AND (user_id = ? OR user_id IS NULL) ";
            $params[] = $userId;
        }

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($id, $userId = null)
    {
        $sql = "DELETE FROM customers WHERE id = ? ";
        $params = [$id];

        if ($userId !== null) {
            $sql .= " AND (user_id = ? OR user_id IS NULL) ";
            $params[] = $userId;
        }

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function search($query, $userId = null, $limit = 20)
    {
        $sql = "SELECT * FROM customers WHERE (name LIKE ? OR email LIKE ? OR phone LIKE ? OR gstin LIKE ?) AND status = 'active' ";
        $params = ["%$query%", "%$query%", "%$query%", "%$query%"];

        if ($userId !== null) {
            $sql .= " AND (user_id = ? OR user_id IS NULL) ";
            $params[] = $userId;
        }

        $sql .= " ORDER BY name ASC LIMIT " . intval($limit);

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
