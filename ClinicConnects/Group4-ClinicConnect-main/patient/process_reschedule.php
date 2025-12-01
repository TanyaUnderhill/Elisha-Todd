<?php
require_once '../config/database.php';
require_once '../auth_check.php';

AuthCheck::requireRole(['patient']);
$user = AuthCheck::getCurrentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = $_POST['appointment_id'] ?? null;
    $new_date = $_POST['new_date'] ?? null;
    $new_time = $_POST['new_time'] ?? null;
    
    // Validate inputs
    if (!$appointment_id || !$new_date || !$new_time) {
        header('Location: reschedule_appointment.php?id=' . $appointment_id . '&error=no_slot_selected');
        exit();
    }
    
    try {
        // Start transaction
        $pdo->beginTransaction();
        
        // Verify current appointment belongs to patient and is still active
        $verify_query = "SELECT * FROM appointments 
                        WHERE id = :id AND patient_id = :patient_id 
                        AND status = 'booked' AND appointment_date >= CURDATE()";
        $verify_stmt = $pdo->prepare($verify_query);
        $verify_stmt->bindParam(':id', $appointment_id);
        $verify_stmt->bindParam(':patient_id', $user['id']);
        $verify_stmt->execute();
        
        $current_appointment = $verify_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$current_appointment) {
            throw new Exception('Appointment not found or cannot be rescheduled');
        }
        
        // Check if new slot is the same as current slot
        if ($current_appointment['appointment_date'] === $new_date && 
            $current_appointment['appointment_time'] === $new_time) {
            header('Location: reschedule_appointment.php?id=' . $appointment_id . '&error=same_slot');
            exit();
        }
        
        // Verify new slot is available
        $availability_query = "SELECT id FROM appointments 
                              WHERE appointment_date = :date 
                              AND appointment_time = :time 
                              AND status = 'booked'";
        $availability_stmt = $pdo->prepare($availability_query);
        $availability_stmt->bindParam(':date', $new_date);
        $availability_stmt->bindParam(':time', $new_time);
        $availability_stmt->execute();
        
        if ($availability_stmt->rowCount() > 0) {
            header('Location: reschedule_appointment.php?id=' . $appointment_id . '&error=slot_unavailable');
            exit();
        }
        
        // Create audit trail record
        $audit_query = "INSERT INTO appointment_audit_trail 
                       (appointment_id, action, old_date, new_date, old_time, new_time, changed_by) 
                       VALUES (:appointment_id, 'rescheduled', :old_date, :new_date, :old_time, :new_time, :changed_by)";
        $audit_stmt = $pdo->prepare($audit_query);
        $audit_stmt->bindParam(':appointment_id', $appointment_id);
        $audit_stmt->bindParam(':old_date', $current_appointment['appointment_date']);
        $audit_stmt->bindParam(':new_date', $new_date);
        $audit_stmt->bindParam(':old_time', $current_appointment['appointment_time']);
        $audit_stmt->bindParam(':new_time', $new_time);
        $audit_stmt->bindParam(':changed_by', $user['id']);
        $audit_stmt->execute();
        
        // Update appointment with new date/time
        $update_query = "UPDATE appointments 
                        SET appointment_date = :new_date, 
                            appointment_time = :new_time,
                            reschedule_count = reschedule_count + 1,
                            updated_at = NOW()
                        WHERE id = :id";
        
        $update_stmt = $pdo->prepare($update_query);
        $update_stmt->bindParam(':new_date', $new_date);
        $update_stmt->bindParam(':new_time', $new_time);
        $update_stmt->bindParam(':id', $appointment_id);
        $update_stmt->execute();
        
        // Commit transaction
        $pdo->commit();
        
        // Send confirmation notification
        sendRescheduleConfirmation($appointment_id, $current_appointment, $new_date, $new_time);
        
        header('Location: dashboard.php?success=rescheduled');
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Reschedule error: " . $e->getMessage());
        header('Location: reschedule_appointment.php?id=' . $appointment_id . '&error=reschedule_failed');
        exit();
    }
} else {
    header('Location: dashboard.php');
    exit();
}

function sendRescheduleConfirmation($appointment_id, $old_appointment, $new_date, $new_time) {
    // This function would integrate with your email/SMS service
    error_log("Reschedule confirmation should be sent for appointment: " . $appointment_id);
    
    // Example integration:
    /*
    global $pdo;
    $query = "SELECT u.email, u.phone, u.first_name 
              FROM appointments a 
              JOIN users u ON a.patient_id = u.id 
              WHERE a.id = :id";
    $stmt = $pdo->prepare($query);
    $stmt->bindParam(':id', $appointment_id);
    $stmt->execute();
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Send email via SendGrid
    $email_data = [
        'to' => $patient['email'],
        'subject' => 'Appointment Rescheduled Confirmation',
        'message' => "Dear {$patient['first_name']}, your appointment has been rescheduled from " .
                     date('F j, Y g:i A', strtotime($old_appointment['appointment_date'] . ' ' . $old_appointment['appointment_time'])) .
                     " to " . date('F j, Y g:i A', strtotime($new_date . ' ' . $new_time)) .
                     ". Thank you for using ClinicConnect."
    ];
    // sendEmail($email_data);
    
    // Send SMS via Twilio
    if ($patient['phone']) {
        $sms_data = [
            'to' => $patient['phone'],
            'message' => "Appointment rescheduled to " . date('M j, g:i A', strtotime($new_date . ' ' . $new_time)) . ". ClinicConnect"
        ];
        // sendSMS($sms_data);
    }
    */
}
?>