<?php
// User Model

class User
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Authenticate user
     */
    public function login($email, $password)
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            return $user;
        }
        return false;
    }

    /**
     * Get all sales users (Admin only)
     */
    public function getSalesUsers()
    {
        $stmt = $this->db->prepare("SELECT id, name, email FROM users WHERE role = 'sales' ORDER BY name ASC");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get all distributor users (Admin only)
     */
    public function getDistributorUsers()
    {
        $stmt = $this->db->prepare("SELECT id, name, email, distributor_company FROM users WHERE role = 'distributor' ORDER BY name ASC");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get user by ID
     */
    public function getById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    // Additional methods for Create, Update, Delete will be added here
}
?>