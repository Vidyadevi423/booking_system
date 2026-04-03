<?php
// ============================================================
// update_booking.php — Admin: Approve / Cancel / Complete
// ============================================================

header('Content-Type: application/json');
require_once 'db.php';

// Admin check — must be logged in
if (empty($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please log in.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method.']);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

$bookingId  = intval($data['id']        ?? 0);
$newStatus  = clean($data['status']     ?? '');
$adminNote  = clean($data['adminNote']  ?? '');

$allowedStatuses = ['approved', 'cancelled', 'completed', 'pending'];
if (!$bookingId || !in_array($newStatus, $allowedStatuses)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
    exit;
}

$conn = getDB();

$stmt = $conn->prepare("
    UPDATE bookings
    SET status = ?, admin_note = ?, updated_at = NOW()
    WHERE id = ?
");
$stmt->bind_param('ssi', $newStatus, $adminNote, $bookingId);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo json_encode([
        'success' => true,
        'message' => 'Booking status updated to ' . ucfirst($newStatus) . '.',
        'status'  => $newStatus,
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Booking not found or no change.']);
}

$stmt->close();
$conn->close();
?>
