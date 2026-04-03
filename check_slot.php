<?php
// ============================================================
// check_slot.php — Returns booked slots for a given date
// Used by JavaScript to show available/taken slots
// ============================================================

header('Content-Type: application/json');
require_once 'db.php';

$date = clean($_GET['date'] ?? '');

// Validate date format
if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['success' => false, 'message' => 'Invalid date.']);
    exit;
}

$conn = getDB();

// Fetch all non-cancelled bookings for the date
$stmt = $conn->prepare("
    SELECT booking_time, end_time
    FROM bookings
    WHERE booking_date = ?
      AND status NOT IN ('cancelled')
");
$stmt->bind_param('s', $date);
$stmt->execute();
$rows  = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Also fetch blocked slots for this date
$blkStmt = $conn->prepare("
    SELECT block_time
    FROM blocked_slots
    WHERE block_date = ?
");
$blkStmt->bind_param('s', $date);
$blkStmt->execute();
$blocked = $blkStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$blkStmt->close();

$conn->close();

// Build array of taken time strings (HH:MM)
$takenSlots = [];
foreach ($rows as $row) {
    $takenSlots[] = substr($row['booking_time'], 0, 5); // '10:00:00' → '10:00'
}

// Add blocked slots
$wholeDay = false;
foreach ($blocked as $blk) {
    if ($blk['block_time'] === null) {
        $wholeDay = true; // Entire day blocked
    } else {
        $takenSlots[] = substr($blk['block_time'], 0, 5);
    }
}

echo json_encode([
    'success'    => true,
    'date'       => $date,
    'takenSlots' => array_unique($takenSlots),
    'wholeDay'   => $wholeDay,
]);
?>
