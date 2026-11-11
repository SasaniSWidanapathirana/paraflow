
<?php
class User {

    private $conn;
    private $table = "users";

    public function __construct($db) {
        $this->conn = $db;
    }

    // Fetch all users
    public function getAllUsers() {
        $query = "SELECT 
                    user_id,
                    employee_code,
                    full_name,
                    email,
                    role_id,
                    department_id,
                    is_active,
                    created_at
                  FROM " . $this->table . "
                  ORDER BY user_id";

        $stmt = $this->conn->prepare($query);
        $stmt->execute();

        return $stmt;
    }

    // Insert a new user
    public function insertUser(
        $employeeCode,
        $fullName,
        $email,
        $passwordHash,
        $roleId,
        $departmentId,
        $isActive = 1
    ) {
        $query = "INSERT INTO " . $this->table . "
                  (employee_code, full_name, email, password_hash,
                   role_id, department_id, is_active)
                  VALUES
                  (:employee_code, :full_name, :email, :password_hash,
                   :role_id, :department_id, :is_active)";

        $stmt = $this->conn->prepare($query);

        return $stmt->execute([
            'employee_code' => $employeeCode,
            'full_name' => $fullName,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role_id' => $roleId,
            'department_id' => $departmentId,
            'is_active' => $isActive
        ]);
    }

    // Find user by email for login
    public function findByEmail($email) {

        $query = "SELECT
                    user_id,
                    employee_code,
                    full_name,
                    email,
                    password_hash AS password,
                    role_id,
                    is_active AS status
                  FROM " . $this->table . "
                  WHERE email = :email
                  LIMIT 1";

        $stmt = $this->conn->prepare($query);
        $stmt->execute(['email' => $email]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Update password after successful legacy login
    public function updatePassword($userId, $hash) {

        $query = "UPDATE " . $this->table . "
                  SET password_hash = :password_hash
                  WHERE user_id = :id";

        $stmt = $this->conn->prepare($query);

        return $stmt->execute([
            'password_hash' => $hash,
            'id' => $userId
        ]);
    }
}
?>
