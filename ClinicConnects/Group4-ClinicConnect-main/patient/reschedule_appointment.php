<?php
require_once '../config/database.php';
require_once '../auth_check.php';

AuthCheck::requireRole(['patient']);
$user = AuthCheck::getCurrentUser();

// Get appointment details
$appointment_id = $_GET['id'] ?? null;

if (!$appointment_id) {
    header('Location: dashboard.php?error=invalid_appointment');
    exit();
}

try {
    // Fetch current appointment details
    $appointment_query = "SELECT a.*, u.first_name, u.last_name 
                         FROM appointments a 
                         JOIN users u ON a.patient_id = u.id 
                         WHERE a.id = :id AND a.patient_id = :patient_id 
                         AND a.status = 'booked' 
                         AND a.appointment_date >= CURDATE()";
    
    $appointment_stmt = $pdo->prepare($appointment_query);
    $appointment_stmt->bindParam(':id', $appointment_id);
    $appointment_stmt->bindParam(':patient_id', $user['id']);
    $appointment_stmt->execute();
    
    $current_appointment = $appointment_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$current_appointment) {
        header('Location: dashboard.php?error=appointment_not_found');
        exit();
    }
    
    // Fetch available slots for the next 7 days
    $available_slots = getAvailableSlots($pdo, $current_appointment['appointment_date']);
    
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    header('Location: dashboard.php?error=system_error');
    exit();
}

function getAvailableSlots($pdo, $current_date) {
    $slots = [];
    $days_to_show = 7;
    
    // Get clinic schedule
    $schedule_query = "SELECT day_of_week, start_time, end_time, break_start, break_end 
                      FROM clinic_schedule 
                      WHERE is_active = 1";
    $schedule_stmt = $pdo->query($schedule_query);
    $clinic_schedule = $schedule_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Convert schedule to usable format
    $schedule_by_day = [];
    foreach ($clinic_schedule as $day) {
        $schedule_by_day[$day['day_of_week']] = $day;
    }
    
    // Generate slots for next 7 days
    for ($i = 0; $i < $days_to_show; $i++) {
        $date = date('Y-m-d', strtotime($current_date . " + $i days"));
        $day_of_week = strtolower(date('l', strtotime($date)));
        
        if (!isset($schedule_by_day[$day_of_week])) {
            continue; // Clinic closed this day
        }
        
        $day_schedule = $schedule_by_day[$day_of_week];
        $slots[$date] = generateTimeSlots($pdo, $date, $day_schedule);
    }
    
    return $slots;
}

function generateTimeSlots($pdo, $date, $schedule) {
    $time_slots = [];
    $slot_duration = 30; // minutes
    
    $start_time = strtotime($schedule['start_time']);
    $end_time = strtotime($schedule['end_time']);
    $break_start = $schedule['break_start'] ? strtotime($schedule['break_start']) : null;
    $break_end = $schedule['break_end'] ? strtotime($schedule['break_end']) : null;
    
    // Get booked appointments for this date
    $booked_query = "SELECT appointment_time FROM appointments 
                    WHERE appointment_date = :date 
                    AND status = 'booked'";
    $booked_stmt = $pdo->prepare($booked_query);
    $booked_stmt->bindParam(':date', $date);
    $booked_stmt->execute();
    $booked_times = $booked_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $current_time = $start_time;
    
    while ($current_time < $end_time) {
        // Skip break times
        if ($break_start && $break_end && 
            $current_time >= $break_start && $current_time < $break_end) {
            $current_time = $break_end;
            continue;
        }
        
        $time_slot = date('H:i:s', $current_time);
        $formatted_time = date('g:i A', $current_time);
        
        // Check if slot is available
        $is_available = !in_array($time_slot, $booked_times);
        
        $time_slots[] = [
            'time' => $time_slot,
            'formatted_time' => $formatted_time,
            'available' => $is_available
        ];
        
        $current_time += $slot_duration * 60; // Add slot duration in seconds
    }
    
    return $time_slots;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reschedule Appointment - ClinicConnect</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .reschedule-container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 2rem;
            border: 1px solid #dee2e6;
            border-radius: 10px;
        }
        .current-appointment {
            background-color: #e7f3ff;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            border-left: 4px solid #0d6efd;
        }
        .time-slot {
            padding: 0.75rem 1rem;
            margin: 0.25rem;
            border: 2px solid #dee2e6;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .time-slot.available:hover {
            border-color: #0d6efd;
            background-color: #e7f3ff;
        }
        .time-slot.available {
            background-color: #f8f9fa;
        }
        .time-slot.unavailable {
            background-color: #f8d7da;
            color: #721c24;
            cursor: not-allowed;
        }
        .time-slot.selected {
            background-color: #0d6efd;
            color: white;
            border-color: #0d6efd;
        }
        .date-tab {
            cursor: pointer;
            padding: 0.5rem 1rem;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            margin: 0.25rem;
        }
        .date-tab.active {
            background-color: #0d6efd;
            color: white;
            border-color: #0d6efd;
        }
    </style>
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

    <div class="container">
        <div class="reschedule-container">
            <h2 class="text-center mb-4">Reschedule Appointment</h2>
            
            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php 
                    $errors = [
                        'no_slot_selected' => 'Please select a new time slot.',
                        'slot_unavailable' => 'The selected time slot is no longer available.',
                        'reschedule_failed' => 'Failed to reschedule appointment. Please try again.',
                        'same_slot' => 'Please select a different time slot than your current appointment.'
                    ];
                    echo $errors[$_GET['error']] ?? 'An error occurred.';
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Current Appointment Details -->
            <div class="current-appointment">
                <h5>Current Appointment Details</h5>
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Date:</strong> <?php echo date('F j, Y', strtotime($current_appointment['appointment_date'])); ?></p>
                        <p><strong>Time:</strong> <?php echo date('g:i A', strtotime($current_appointment['appointment_time'])); ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Reason for Visit:</strong> <?php echo htmlspecialchars($current_appointment['reason_for_visit']); ?></p>
                        <p><strong>Status:</strong> <span class="badge bg-success">Booked</span></p>
                    </div>
                </div>
            </div>

            <!-- Available Time Slots -->
            <div class="available-slots">
                <h5 class="mb-3">Select New Appointment Time</h5>
                
                <!-- Date Selection Tabs -->
                <div class="date-tabs mb-4">
                    <div class="d-flex flex-wrap">
                        <?php 
                        $first_date = true;
                        foreach ($available_slots as $date => $slots): 
                        ?>
                            <div class="date-tab <?php echo $first_date ? 'active' : ''; ?>" 
                                 data-date="<?php echo $date; ?>">
                                <?php echo date('D, M j', strtotime($date)); ?>
                            </div>
                            <?php $first_date = false; ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Time Slots Grid -->
                <form action="process_reschedule.php" method="POST" id="rescheduleForm">
                    <input type="hidden" name="appointment_id" value="<?php echo $current_appointment['id']; ?>">
                    <input type="hidden" name="new_date" id="newDate">
                    <input type="hidden" name="new_time" id="newTime">
                    
                    <?php foreach ($available_slots as $date => $slots): ?>
                        <div class="date-slots" id="slots-<?php echo $date; ?>" 
                             style="display: <?php echo $first_date ? 'block' : 'none'; ?>;">
                            <h6 class="mb-3">Available times for <?php echo date('F j, Y', strtotime($date)); ?></h6>
                            
                            <?php if (empty($slots)): ?>
                                <p class="text-muted">No available slots for this date.</p>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach ($slots as $slot): ?>
                                        <div class="col-md-3 mb-2">
                                            <div class="time-slot <?php echo $slot['available'] ? 'available' : 'unavailable'; ?>"
                                                 data-date="<?php echo $date; ?>"
                                                 data-time="<?php echo $slot['time']; ?>"
                                                 onclick="<?php echo $slot['available'] ? 'selectTimeSlot(this)' : ''; ?>">
                                                <?php echo $slot['formatted_time']; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary" id="rescheduleBtn" disabled>
                            Confirm Reschedule
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Date tab selection
        document.querySelectorAll('.date-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                // Remove active class from all tabs
                document.querySelectorAll('.date-tab').forEach(t => t.classList.remove('active'));
                // Add active class to clicked tab
                this.classList.add('active');
                
                // Hide all date slots
                document.querySelectorAll('.date-slots').forEach(slots => {
                    slots.style.display = 'none';
                });
                
                // Show selected date slots
                const date = this.getAttribute('data-date');
                document.getElementById('slots-' + date).style.display = 'block';
                
                // Clear selection when changing dates
                clearSelection();
            });
        });

        let selectedSlot = null;

        function selectTimeSlot(element) {
            // Remove selected class from all slots
            document.querySelectorAll('.time-slot').forEach(slot => {
                slot.classList.remove('selected');
            });
            
            // Add selected class to clicked slot
            element.classList.add('selected');
            selectedSlot = element;
            
            // Enable reschedule button
            document.getElementById('rescheduleBtn').disabled = false;
            
            // Set hidden form values
            document.getElementById('newDate').value = element.getAttribute('data-date');
            document.getElementById('newTime').value = element.getAttribute('data-time');
        }

        function clearSelection() {
            selectedSlot = null;
            document.getElementById('rescheduleBtn').disabled = true;
            document.getElementById('newDate').value = '';
            document.getElementById('newTime').value = '';
            document.querySelectorAll('.time-slot').forEach(slot => {
                slot.classList.remove('selected');
            });
        }

        // Form submission confirmation
        document.getElementById('rescheduleForm').addEventListener('submit', function(e) {
            if (!confirm('Are you sure you want to reschedule this appointment?')) {
                e.preventDefault();
            }
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>