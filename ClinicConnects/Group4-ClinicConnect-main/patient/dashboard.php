<?php
require_once '../config/database.php';
require_once '../auth_check.php';

AuthCheck::requireRole(['patient']);
$user = AuthCheck::getCurrentUser();

// Fetch patient's appointments
try {
    $upcoming_query = "SELECT a.* FROM appointments a 
                      WHERE a.patient_id = :patient_id 
                      AND a.appointment_date >= CURDATE() 
                      AND a.status = 'booked'
                      ORDER BY a.appointment_date, a.appointment_time";
    
    $upcoming_stmt = $pdo->prepare($upcoming_query);
    $upcoming_stmt->bindParam(':patient_id', $user['id']);
    $upcoming_stmt->execute();
    $upcoming_appointments = $upcoming_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $upcoming_appointments = [];
}
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand" href="#">ClinicConnect</a>
        <div class="navbar-nav ms-auto">
            <span class="navbar-text me-3">
                Welcome, <?php echo $_SESSION['user']['first_name'] ?? 'User'; ?>!
            </span>
            <a class="nav-link" href="../logout.php">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>
</nav>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - ClinicConnect</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="#">ClinicConnect</a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">Welcome, <?php echo $user['first_name']; ?>!</span>
                <a class="nav-link" href="../logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>My Appointments</h2>
        
        <div class="card mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">Upcoming Appointments</h5>
            </div>
            <div class="card-body">
                <?php if (empty($upcoming_appointments)): ?>
                    <p class="text-muted">No upcoming appointments.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($upcoming_appointments as $appointment): ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?></td>
                                        <td><?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?></td>
                                        <td><?php echo htmlspecialchars($appointment['reason_for_visit']); ?></td>
                                        <td><span class="badge bg-success">Booked</span></td>
                                        <td>
                                            <a href="cancel_appointment.php?id=<?php echo $appointment['id']; ?>" 
                                               class="btn btn-sm btn-outline-danger"
                                               onclick="return confirm('Cancel this appointment?')">
                                                Cancel
                                            </a>
                                            <a href="reschedule_appointment.php?id=<?php echo $appointment['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary">
                                                Reschedule
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>