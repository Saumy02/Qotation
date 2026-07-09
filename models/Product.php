<?php
// Product Model

class Product
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getAll()
    {
        $stmt = $this->db->query("SELECT * FROM products ORDER BY id DESC");
        return $stmt->fetchAll();
    }

    public function getById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function create($data)
    {
        $sql = "INSERT INTO products (code, hsn, description, price, type, warranty, suggested_users, default_notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            $data['code'],
            $data['hsn'],
            $data['description'],
            $data['price'],
            $data['type'] ?? 'Hardware',
            $data['warranty'],
            $data['suggested_users'],
            $data['default_notes']
        ]);
    }

    public function update($id, $data)
    {
        $sql = "UPDATE products SET code=?, hsn=?, description=?, price=?, type=?, warranty=?, suggested_users=?, default_notes=? WHERE id=?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            $data['code'],
            $data['hsn'],
            $data['description'],
            $data['price'],
            $data['type'] ?? 'Hardware',
            $data['warranty'],
            $data['suggested_users'],
            $data['default_notes'],
            $id
        ]);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM products WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
?>