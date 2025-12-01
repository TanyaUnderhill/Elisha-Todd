<?php
require_once 'config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lookup'])) {
    $booking_reference = $_POST['booking_reference'] ?? '';
    $email = $_POST['email'] ?? '';
    
    try {
        $query = "SELECT a.*, u.first_name, u.last_name 
                 FROM appointments a 
                 JOIN users u ON a.patient_id = u.id 
                 WHERE (a.id = :reference OR u.email = :email) 
                 AND a.status = 'booked' 
                 AND a.appointment_date >= CURDATE()";
        
        $stmt = $pdo->prepare($query);
        $stmt->bindParam(':reference', $booking_reference);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        $appointment = $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Lookup error: " . $e->getMessage());
        $appointment = null;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reschedule Appointment - ClinicConnect</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h2 class="text-center mb-4">Reschedule Appointment</h2>
                        
                        <?php if (!isset($appointment) || !$appointment): ?>
                            <!-- Lookup Form -->
                            <form method="POST">
                                <div class="mb-3">
                                    <label for="booking_reference" class="form-label">Booking Reference</label>
                                    <input type="text" class="form-control" id="booking_reference" name="booking_reference">
                                    <div class="form-text">Enter your booking reference number</div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Or</label>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                    <div class="form-text">Enter the email used for booking</div>
                                </div>
                                
                                <button type="submit" name="lookup" class="btn btn-primary w-100">Find Appointment</button>
                            </form>
                            
                            <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
                                <div class="alert alert-danger mt-3">
                                    No upcoming appointment found. Please check your booking reference or email address.
                                </div>
                            <?php endif; ?>
                            
                        <?php else: ?>
                            <!-- Appointment Found -->
                            <div class="alert alert-success">
                                <h5>Appointment Found</h5>
                                <p><strong>Patient:</strong> <?php echo htmlspecialchars($appointment['first_name'] . ' ' . $appointment['last_name']); ?></p>
                                <p><strong>Current Date:</strong> <?php echo date('F j, Y', strtotime($appointment['appointment_date'])); ?></p>
                                <p><strong>Current Time:</strong> <?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?></p>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <a href="patient/reschedule_appointment.php?id=<?php echo $appointment['id']; ?>" 
                                   class="btn btn-primary">Reschedule Appointment</a>
                                <a href="index.php" class="btn btn-secondary">Back to Home</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>