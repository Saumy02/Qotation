<?php
class WebsiteQuery {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function getAll($filters = []) {
        $sql = "SELECT q.*, u.name as assigned_to_name 
                FROM website_queries q 
                LEFT JOIN users u ON q.assigned_to = u.id 
                WHERE 1=1";
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= " AND q.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['assigned_to'])) {
            $sql .= " AND q.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (q.customer_name LIKE ? OR q.email LIKE ? OR q.subject LIKE ?)";
            $search = "%" . $filters['search'] . "%";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= " ORDER BY q.created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getById($id) {
        $stmt = $this->pdo->prepare("SELECT q.*, u.name as assigned_to_name 
                                    FROM website_queries q 
                                    LEFT JOIN users u ON q.assigned_to = u.id 
                                    WHERE q.id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function create($data) {
        $sql = "INSERT INTO website_queries (customer_name, email, phone, subject, message, status, assigned_to) 
                VALUES (:customer_name, :email, :phone, :subject, :message, :status, :assigned_to)";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            'customer_name' => $data['customer_name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'subject' => $data['subject'] ?? null,
            'message' => $data['message'] ?? null,
            'status' => $data['status'] ?? 'New',
            'assigned_to' => $data['assigned_to'] ?? null
        ]);
    }

    public function updateStatus($id, $status) {
        $stmt = $this->pdo->prepare("UPDATE website_queries SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $id]);
    }

    public function assignTo($id, $userId) {
        $stmt = $this->pdo->prepare("UPDATE website_queries SET assigned_to = ? WHERE id = ?");
        return $stmt->execute([$userId, $id]);
    }

    public function delete($id) {
        $stmt = $this->pdo->prepare("DELETE FROM website_queries WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getStats() {
        return $this->pdo->query("SELECT status, count(*) as count FROM website_queries GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
?>
