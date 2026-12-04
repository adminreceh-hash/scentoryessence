<?php
declare(strict_types=1);
/**
 * SCENTORY ESSENCE — DATABASE CONFIGURATION
 * 
 * Untuk deployment di InfinityFree:
 * 1. Buka vPanel InfinityFree -> MySQL Databases
 * 2. Salin MySQL Host, Database Name, dan MySQL Username
 * 3. Isi variabel di bawah ini sesuai informasi dari vPanel Anda
 */

class Database {
    // =========================================================================
    // PENGATURAN KONEKSI DATABASE
    // =========================================================================
    
    private $conn;

    public function getConnection() {
        $this->conn = null;
        
        $host = getenv('DB_HOST') ?: '';
        $db_name = getenv('DB_NAME') ?: '';
        $username = getenv('DB_USER') ?: '';
        $password = getenv('DB_PASS');

        if ($host === '' || $db_name === '' || $username === '' || $password === false) {
            error_log('Database configuration is incomplete. Set DB_HOST, DB_NAME, DB_USER, and DB_PASS.');
            throw new RuntimeException('Konfigurasi layanan belum lengkap.');
        }

        try {
            $this->conn = new PDO(
                "mysql:host=" . $host . ";dbname=" . $db_name . ";charset=utf8mb4",
                $username,
                $password,
                array(
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                )
            );
            $this->conn->exec("set names utf8mb4");
        } catch(PDOException $exception) {
            error_log('Database connection failed: ' . $exception->getMessage());
            throw new RuntimeException('Layanan database tidak tersedia.');
        }
        
        return $this->conn;
    }
}
?>
