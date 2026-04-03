<?php
// ============================================================
// db.php — Database Configuration & Helper Functions
// Appointment Booking System
// ============================================================

// ---- Database credentials (edit these) ----
define('DB_HOST', 'localhost');
define('DB_USER', 'root');      // Your MySQL username
define('DB_PASS', '');          // Your MySQL password
define('DB_NAME', 'booking_db');

// ---- Business configuration (edit these) ----
define('BUSINESS_NAME',    'HealthCare Plus');
define('BUSINESS_TAGLINE', 'Book your appointment online');
define('BUSINESS_PHONE',   '+91 00000 00000');
define('BUSINESS_EMAIL',   'appointments@healthcareplus.com');
define('BUSINESS_ADDRESS', 'Theni, Tamilnadu, India');

// ---- Booking slot settings ----
define('SLOT_START',    '09:00');   // Business opens
define('SLOT_END',      '18:00');   // Business closes
define('SLOT_INTERVAL', 30);        // Minutes between slots
define('MAX_ADVANCE_DAYS', 30);     // How far ahead can be booked

// ---- Database connection ----
function getDB(): mysqli {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        http_response_code(500);
        die(json_encode([
            'success' => false,
            'message' => 'Database error. Please try again later.'
        ]));
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}

// ---- Generate unique booking reference ----
function generateBookingRef(mysqli $conn): string {
    do {
        $ref = 'BK-' . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
        $res = $conn->query("SELECT id FROM bookings WHERE booking_ref = '$ref' LIMIT 1");
    } while ($res->num_rows > 0);
    return $ref;
}

// ---- Calculate end time from start + duration ----
function calcEndTime(string $startTime, int $durationMin): string {
    $start = new DateTime("2000-01-01 $startTime");
    $start->modify("+$durationMin minutes");
    return $start->format('H:i:s');
}

// ---- Sanitize input ----
function clean(string $data): string {
    return htmlspecialchars(strip_tags(trim($data)));
}

// ---- Generate all time slots for a day ----
function generateTimeSlots(): array {
    $slots = [];
    $current = new DateTime('2000-01-01 ' . SLOT_START);
    $end     = new DateTime('2000-01-01 ' . SLOT_END);
    while ($current < $end) {
        $slots[] = $current->format('H:i');
        $current->modify('+' . SLOT_INTERVAL . ' minutes');
    }
    return $slots;
}

// ---- Fetch all active services ----
function getServices(): array {
    $conn     = getDB();
    $result   = $conn->query("SELECT * FROM services WHERE is_active = 1 ORDER BY name");
    $services = $result->fetch_all(MYSQLI_ASSOC);
    $conn->close();
    return $services;
}

// ---- Start session safely ----
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
