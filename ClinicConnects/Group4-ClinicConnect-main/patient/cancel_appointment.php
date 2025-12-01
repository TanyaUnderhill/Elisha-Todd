<?php
require_once '../config/database.php';
require_once '../auth_check.php';

AuthCheck::requireRole(['patient']);
$user = AuthCheck::getCurrentUser();

$appointment_id = $_GET['id'] ?? null;

if ($appointment_id) {
    try {
        $query = "UPDATE appointments SET status = 'cancelled' WHERE id = :id AND patient_id = :patient_id";
        $stmt = $pdo->prepare($query);
        $stmt->bindParam(':id', $appointment_id);
        $stmt->bindParam(':patient_id', $user['id']);
        $stmt->execute();
        
        header('Location: dashboard.php?success=cancelled');
        exit();
    } catch (PDOException $e) {
        header('Location: dashboard.php?error=cancellation_failed');
        exit();
    }
} else {
    header('Location: dashboard.php');
    exit();
}
?>