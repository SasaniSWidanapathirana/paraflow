<?php
class Database {

    private $host = "127.0.0.1";   // FORCE TCP
    private $port = 3307;          // WAMP MySQL 8.4
    private $db_name = "paraqum_approval";
    private $username = "root";
    private $password = "";

    public $conn;

    public function connect() {
        $this->conn = null;
        $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->db_name};charset=utf8mb4";

        try {
            $this->conn = new PDO($dsn, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            // Log the real reason privately; never show credentials or SQL details to users
            error_log("Database connection error: " . $e->getMessage());
            throw new RuntimeException("Database connection failed.");
        }

        return $this->conn;
    }
}
