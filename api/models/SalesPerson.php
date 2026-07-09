<?php
// SalesPerson Model

class SalesPerson
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getAll()
    {
        $stmt = $this->db->query("SELECT * FROM sales_persons ORDER BY name ASC");
        return $stmt->fetchAll();
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("INSERT INTO sales_persons (name, email, phone) VALUES (?, ?, ?)");
        return $stmt->execute([$data['name'], $data['email'], $data['phone']]);
    }

    public function update($id, $data)
    {
        $stmt = $this->db->prepare("UPDATE sales_persons SET name=?, email=?, phone=? WHERE id=?");
        return $stmt->execute([$data['name'], $data['email'], $data['phone'], $id]);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM sales_persons WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
?>