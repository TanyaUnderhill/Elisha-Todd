<?php
// auth_check.php
session_start();

class AuthCheck {
    public static function requireLogin() {
        if (!isset($_SESSION['user'])) {
            header('Location: ../login.php'); // Adjust path based on location
            exit();
        }
    }
    
    public static function requireRole($allowedRoles) {
        self::requireLogin();
        
        $userRole = $_SESSION['user']['role'] ?? '';
        if (!in_array($userRole, (array)$allowedRoles)) {
            header('Location: ../unauthorized.php');
            exit();
        }
    }
    
    public static function getCurrentUser() {
        return $_SESSION['user'] ?? null;
    }
}
?>