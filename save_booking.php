<?php
// ============================================================
// save_booking.php — Save Appointment to Database
// Receives JSON POST data, validates, prevents double-booking
// ============================================================

header('Content-Type: application/json');
require_once 'db.php';

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// ---- Read JSON body ----
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid request data.']);
    exit;
}

// ---- Sanitize all inputs ----
$name    = clean($data['customerName']  ?? '');
$phone   = clean($data['customerPhone'] ?? '');
$email   = clean($data['customerEmail'] ?? '');
$svcId   = intval($data['serviceId']    ?? 0);
$date    = clean($data['bookingDate']   ?? '');
$time    = clean($data['bookingTime']   ?? '');
$notes   = clean($data['notes']        ?? '');

// ---- Server-side Validation ----
$errors = [];

if (strlen($name) < 2)
    $errors[] = 'Customer name must be at least 2 characters.';

if (!preg_match('/^[\d\s\+\-\(\)]{7,20}$/', $phone))
    $errors[] = 'Please enter a valid phone number.';

if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL))
    $errors[] = 'Please enter a valid email address.';

if ($svcId <= 0)
    $errors[] = 'Please select a service.';

// Validate date range
$minDate = date('Y-m-d', strtotime('+1 day'));
$maxDate = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
if (!$date || $date < $minDate || $date > $maxDate)
    $errors[] = 'Please select a valid date (tomorrow to ' . MAX_ADVANCE_DAYS . ' days ahead).';

// Validate time format
if (!preg_match('/^\d{2}:\d{2}$/', $time))
    $errors[] = 'Please select a valid time slot.';

// Return all validation errors
if ($errors) {
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// ---- Connect to Database ----
$conn = getDB();

// ---- Check service exists ----
$svcStmt = $conn->prepare("SELECT id, name, duration_min, price FROM services WHERE id = ? AND is_active = 1");
$svcStmt->bind_param('i', $svcId);
$svcStmt->execute();
$service = $svcStmt->get_result()->fetch_assoc();
$svcStmt->close();

if (!$service) {
    echo json_encode(['success' => false, 'message' => 'Selected service not found.']);
    $conn->close();
    exit;
}

// ---- Calculate end time ----
$endTime = calcEndTime($time, $service['duration_min']);

// ---- CHECK FOR DOUBLE BOOKING ----
// A slot is considered taken if any existing non-cancelled booking overlaps
$checkStmt = $conn->prepare("
    SELECT id, booking_ref
    FROM bookings
    WHERE booking_date = ?
      AND status NOT IN ('cancelled')
      AND (
          -- New booking overlaps with an existing one
          (? >= booking_time AND ? < end_time)
          OR
          (? > booking_time AND ? <= end_time)
          OR
          (? <= booking_time AND ? >= end_time)
      )
    LIMIT 1
");
$checkStmt->bind_param(
    'sssssss',
    $date,
    $time, $time,
    $endTime, $endTime,
    $time, $endTime
);
$checkStmt->execute();
$conflict = $checkStmt->get_result()->fetch_assoc();
$checkStmt->close();

if ($conflict) {
    echo json_encode([
        'success' => false,
        'message' => 'This time slot is already booked. Please choose a different time.'
    ]);
    $conn->close();
    exit;
}

// ---- Check if slot is blocked by admin ----
$blockStmt = $conn->prepare("
    SELECT id FROM blocked_slots
    WHERE block_date = ?
      AND (block_time IS NULL OR block_time = ?)
    LIMIT 1
");
$blockStmt->bind_param('ss', $date, $time);
$blockStmt->execute();
$blocked = $blockStmt->get_result()->fetch_assoc();
$blockStmt->close();

if ($blocked) {
    echo json_encode([
        'success' => false,
        'message' => 'This date/time is not available. Please choose a different slot.'
    ]);
    $conn->close();
    exit;
}

// ---- Generate booking reference ----
$bookingRef = generateBookingRef($conn);

// ---- Begin transaction ----
$conn->begin_transaction();

try {
    $stmt = $conn->prepare("
        INSERT INTO bookings
            (booking_ref, customer_name, customer_email, customer_phone,
             service_id, booking_date, booking_time, end_time, notes, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
    ");

    $stmt->bind_param(
        'ssssissss',
        $bookingRef, $name, $email, $phone,
        $svcId, $date, $time, $endTime, $notes
    );
    $stmt->execute();
    $stmt->close();
    $conn->commit();

    // Format date nicely for response
    $niceDate = date('l, d F Y', strtotime($date));
    $niceTime = date('g:i A', strtotime($time));

    echo json_encode([
        'success'    => true,
        'message'    => "Your appointment for <strong>{$service['name']}</strong> on <strong>$niceDate</strong> at <strong>$niceTime</strong> has been received. Reference: <strong>$bookingRef</strong>",
        'bookingRef' => $bookingRef,
        'date'       => $niceDate,
        'time'       => $niceTime,
        'service'    => $service['name'],
    ]);

} catch (Exception $e) {
    $conn->rollback();

    // Check for duplicate key (double-booking caught at DB level)
    if ($conn->errno === 1062) {
        echo json_encode([
            'success' => false,
            'message' => 'This time slot was just booked by someone else. Please choose another time.'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Could not save booking. Please try again.'
        ]);
    }
}

$conn->close();
?>
