<?php
// ============================================================
// admin.php — Admin Panel for Appointment Management
// ============================================================
require_once 'db.php';

function stmt_fetch_one_assoc(mysqli_stmt $stmt): ?array {
    $res = $stmt->get_result();
    if ($res instanceof mysqli_result) {
        $row = $res->fetch_assoc();
        return $row ?: null;
    }

    $meta = $stmt->result_metadata();
    if (!$meta) return null;

    $fields = $meta->fetch_fields();
    $row = [];
    $bindArgs = [];
    foreach ($fields as $field) {
        $row[$field->name] = null;
        $bindArgs[] = &$row[$field->name];
    }
    $stmt->bind_result(...$bindArgs);
    if (!$stmt->fetch()) return null;

    $out = [];
    foreach ($row as $k => $v) $out[$k] = $v;
    return $out;
}

function stmt_fetch_all_assoc(mysqli_stmt $stmt): array {
    $res = $stmt->get_result();
    if ($res instanceof mysqli_result) {
        return $res->fetch_all(MYSQLI_ASSOC);
    }

    $meta = $stmt->result_metadata();
    if (!$meta) return [];

    $fields = $meta->fetch_fields();
    $row = [];
    $bindArgs = [];
    foreach ($fields as $field) {
        $row[$field->name] = null;
        $bindArgs[] = &$row[$field->name];
    }
    $stmt->bind_result(...$bindArgs);

    $rows = [];
    while ($stmt->fetch()) {
        $out = [];
        foreach ($row as $k => $v) $out[$k] = $v;
        $rows[] = $out;
    }
    return $rows;
}

// ---- Simple session-based admin auth ----
$loginError = '';

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

// Handle login POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adminLogin'])) {
    // Don't HTML-escape credentials before DB lookup.
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $conn = getDB();
    $stmt = $conn->prepare("SELECT id, password, full_name FROM admin_users WHERE username = ? LIMIT 1");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $admin = stmt_fetch_one_assoc($stmt);
    $stmt->close();

    $isValid = false;
    if ($admin && isset($admin['password'])) {
        $stored = trim((string)$admin['password']);

        // Primary: bcrypt (or any supported password_hash algo)
        $isValid = ($stored !== '' && password_verify($password, $stored));

        // Backward-compat: allow legacy stored passwords (plain / md5 / sha1) and upgrade to bcrypt on success.
        if (!$isValid && $stored !== '') {
            $eq = function (string $a, string $b): bool {
                return function_exists('hash_equals') ? hash_equals($a, $b) : ($a === $b);
            };

            $isValid = $eq($stored, $password)
                || $eq($stored, md5($password))
                || $eq($stored, sha1($password));

            if ($isValid) {
                $newHash = password_hash($password, PASSWORD_BCRYPT);
                $uStmt = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ? LIMIT 1");
                $uStmt->bind_param('si', $newHash, $admin['id']);
                $uStmt->execute();
                $uStmt->close();
            }
        }
    }

    $conn->close();

    if ($isValid) {
        $_SESSION['admin_id']   = $admin['id'];
        $_SESSION['admin_name'] = $admin['full_name'] ?: $username;
        header('Location: admin.php');
        exit;
    } else {
        $loginError = $admin ? 'Invalid username or password.' : 'Admin user not found. Import booking.sql or create an admin user.';
    }
}

// ---- Gate: show login if not authenticated ----
$isLoggedIn = !empty($_SESSION['admin_id']);

// ---- Fetch data only when logged in ----
if ($isLoggedIn) {
    $conn = getDB();

    // Filters
    $filterStatus = $_GET['status'] ?? 'all';
    $filterDate   = $_GET['date']   ?? '';
    $search       = clean($_GET['q'] ?? '');
    $page         = max(1, intval($_GET['page'] ?? 1));
    $perPage      = 12;
    $offset       = ($page - 1) * $perPage;

    $where  = "WHERE 1=1";
    $params = [];
    $types  = '';

    if ($filterStatus !== 'all') {
        $where   .= " AND b.status = ?";
        $params[] = $filterStatus;
        $types   .= 's';
    }
    if ($filterDate) {
        $where   .= " AND b.booking_date = ?";
        $params[] = $filterDate;
        $types   .= 's';
    }
    if ($search) {
        $s        = '%' . $search . '%';
        $where   .= " AND (b.customer_name LIKE ? OR b.customer_phone LIKE ? OR b.booking_ref LIKE ?)";
        $params[] = $s; $params[] = $s; $params[] = $s;
        $types   .= 'sss';
    }

    // Total count
    $cntStmt = $conn->prepare("SELECT COUNT(*) AS c FROM bookings b $where");
    if ($params) $cntStmt->bind_param($types, ...$params);
    $cntStmt->execute();
    $cntRow    = stmt_fetch_one_assoc($cntStmt);
    $totalRows = intval($cntRow['c'] ?? 0);
    $totalPages = ceil($totalRows / $perPage);
    $cntStmt->close();

    // Fetch bookings
    $sql  = "SELECT b.*, s.name AS service_name, s.price AS service_price
             FROM bookings b
             JOIN services s ON s.id = b.service_id
             $where
             ORDER BY b.booking_date ASC, b.booking_time ASC
             LIMIT $perPage OFFSET $offset";
    $bStmt = $conn->prepare($sql);
    if ($params) $bStmt->bind_param($types, ...$params);
    $bStmt->execute();
    $bookings = stmt_fetch_all_assoc($bStmt);
    $bStmt->close();

    // Summary stats
    $stats = $conn->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status='pending'   THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status='approved'  THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
            SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN booking_date = CURDATE() THEN 1 ELSE 0 END) AS today
        FROM bookings
    ")->fetch_assoc();

    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel — <?= BUSINESS_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="admin-page">

<!-- ====== NAVBAR ====== -->
<nav class="navbar navbar-admin">
    <div class="nav-brand">
        <div class="brand-mark">✦</div>
        <span><?= BUSINESS_NAME ?></span>
    </div>
    <?php if ($isLoggedIn): ?>
    <div class="nav-admin-info">
        <span class="admin-greeting">Welcome, <?= htmlspecialchars($_SESSION['admin_name']) ?></span>
        <a href="admin.php?logout=1" class="nav-logout">Log Out</a>
        <a href="index.php" class="nav-admin-link">Public Booking →</a>
    </div>
    <?php endif; ?>
</nav>

<?php if (!$isLoggedIn): ?>
<!-- ====== LOGIN FORM ====== -->
<div class="login-screen">
    <div class="login-card">
        <div class="login-logo">✦</div>
        <h1 class="login-title">Admin Login</h1>
        <p class="login-sub">Sign in to manage appointments</p>

        <?php if ($loginError): ?>
        <div class="alert alert-error" style="margin-bottom:16px;">
            <div class="alert-icon">⚠️</div>
            <div><?= htmlspecialchars($loginError) ?></div>
        </div>
        <?php endif; ?>

        <form method="POST" class="login-form">
            <input type="hidden" name="adminLogin" value="1">
            <div class="field-group">
                <label>Username</label>
                <div class="input-wrap">
                    <span class="input-icon">👤</span>
                    <input type="text" name="username" placeholder="admin" required autocomplete="username">
                </div>
            </div>
            <div class="field-group">
                <label>Password</label>
                <div class="input-wrap">
                    <span class="input-icon">🔒</span>
                    <input type="password" name="password" placeholder="••••••••" required autocomplete="current-password">
                </div>
            </div>
            <button type="submit" class="btn-book" style="width:100%; margin-top:8px;">
                <span class="btn-text">Sign In</span>
                <span class="btn-icon">→</span>
            </button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ====== ADMIN DASHBOARD ====== -->
<div class="admin-container">

    <!-- Page header -->
    <div class="admin-page-header">
        <div>
            <h1 class="admin-title">Appointments</h1>
            <p class="admin-sub">Manage all bookings · <?= date('l, d F Y') ?></p>
        </div>
        <a href="index.php" class="btn-outline">+ New Booking</a>
    </div>

    <!-- STAT CARDS -->
    <div class="admin-stats">
        <?php
        $statCards = [
            ['icon' => '📋', 'val' => $stats['total'],     'label' => 'Total',     'color' => 'sage'],
            ['icon' => '⏳', 'val' => $stats['pending'],   'label' => 'Pending',   'color' => 'amber'],
            ['icon' => '✅', 'val' => $stats['approved'],  'label' => 'Approved',  'color' => 'green'],
            ['icon' => '📅', 'val' => $stats['today'],     'label' => 'Today',     'color' => 'blue'],
            ['icon' => '❌', 'val' => $stats['cancelled'], 'label' => 'Cancelled', 'color' => 'red'],
        ];
        foreach ($statCards as $card): ?>
        <div class="stat-card stat-<?= $card['color'] ?>">
            <span class="stat-icon"><?= $card['icon'] ?></span>
            <span class="stat-val"><?= number_format($card['val']) ?></span>
            <span class="stat-lbl"><?= $card['label'] ?></span>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- FILTERS & SEARCH -->
    <div class="admin-toolbar">
        <form method="GET" class="toolbar-form">
            <div class="input-wrap search-wrap">
                <span class="input-icon">🔍</span>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Search name, phone, ref..." class="search-input">
            </div>
            <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>"
                   class="date-filter" title="Filter by date">
            <select name="status" class="status-filter">
                <option value="all"       <?= $filterStatus === 'all'       ? 'selected' : '' ?>>All Status</option>
                <option value="pending"   <?= $filterStatus === 'pending'   ? 'selected' : '' ?>>Pending</option>
                <option value="approved"  <?= $filterStatus === 'approved'  ? 'selected' : '' ?>>Approved</option>
                <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                <option value="cancelled" <?= $filterStatus === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
            <button type="submit" class="btn-filter">Filter</button>
            <?php if ($search || $filterStatus !== 'all' || $filterDate): ?>
            <a href="admin.php" class="btn-clear-filter">Clear ✕</a>
            <?php endif; ?>
        </form>
        <span class="result-count"><?= $totalRows ?> booking<?= $totalRows !== 1 ? 's' : '' ?></span>
    </div>

    <!-- BOOKINGS TABLE -->
    <?php if (empty($bookings)): ?>
    <div class="empty-admin">
        <span class="empty-icon">📭</span>
        <p>No bookings found. <a href="index.php">Create a test booking →</a></p>
    </div>
    <?php else: ?>
    <div class="bookings-grid">
        <?php foreach ($bookings as $bk):
            $sc = [
                'pending'   => ['bg' => '#fef3c7', 'color' => '#92400e', 'icon' => '⏳'],
                'approved'  => ['bg' => '#d1fae5', 'color' => '#065f46', 'icon' => '✅'],
                'cancelled' => ['bg' => '#fee2e2', 'color' => '#991b1b', 'icon' => '❌'],
                'completed' => ['bg' => '#dbeafe', 'color' => '#1e40af', 'icon' => '🏁'],
            ][$bk['status']] ?? ['bg' => '#f3f4f6', 'color' => '#6b7280', 'icon' => '?'];
        ?>
        <div class="booking-card" id="bk-<?= $bk['id'] ?>">
            <!-- Card top: ref + status -->
            <div class="bk-top">
                <span class="bk-ref"><?= htmlspecialchars($bk['booking_ref']) ?></span>
                <span class="bk-badge"
                      style="background:<?= $sc['bg'] ?>; color:<?= $sc['color'] ?>;">
                    <?= $sc['icon'] ?> <?= ucfirst($bk['status']) ?>
                </span>
            </div>

            <!-- Customer info -->
            <div class="bk-customer">
                <span class="bk-name"><?= htmlspecialchars($bk['customer_name']) ?></span>
                <span class="bk-phone"><?= htmlspecialchars($bk['customer_phone']) ?></span>
                <?php if ($bk['customer_email']): ?>
                <span class="bk-email"><?= htmlspecialchars($bk['customer_email']) ?></span>
                <?php endif; ?>
            </div>

            <!-- Appointment details -->
            <div class="bk-details">
                <div class="bk-detail-item">
                    <span class="bk-detail-icon">🩺</span>
                    <span><?= htmlspecialchars($bk['service_name']) ?></span>
                </div>
                <div class="bk-detail-item">
                    <span class="bk-detail-icon">📅</span>
                    <span><?= date('D, d M Y', strtotime($bk['booking_date'])) ?></span>
                </div>
                <div class="bk-detail-item">
                    <span class="bk-detail-icon">🕐</span>
                    <span><?= date('g:i A', strtotime($bk['booking_time'])) ?>
                          – <?= date('g:i A', strtotime($bk['end_time'])) ?></span>
                </div>
                <?php if ($bk['notes']): ?>
                <div class="bk-detail-item bk-notes">
                    <span class="bk-detail-icon">📝</span>
                    <span><?= htmlspecialchars($bk['notes']) ?></span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($bk['admin_note']): ?>
            <div class="bk-admin-note">
                <strong>Admin note:</strong> <?= htmlspecialchars($bk['admin_note']) ?>
            </div>
            <?php endif; ?>

            <!-- Action buttons -->
            <div class="bk-actions" id="bk-actions-<?= $bk['id'] ?>">
                <?php if ($bk['status'] === 'pending'): ?>
                <button class="btn-approve" onclick="updateStatus(<?= $bk['id'] ?>, 'approved')">
                    ✅ Approve
                </button>
                <button class="btn-cancel" onclick="updateStatus(<?= $bk['id'] ?>, 'cancelled')">
                    ❌ Cancel
                </button>
                <?php elseif ($bk['status'] === 'approved'): ?>
                <button class="btn-complete" onclick="updateStatus(<?= $bk['id'] ?>, 'completed')">
                    🏁 Mark Complete
                </button>
                <button class="btn-cancel" onclick="updateStatus(<?= $bk['id'] ?>, 'cancelled')">
                    ❌ Cancel
                </button>
                <?php elseif ($bk['status'] === 'cancelled'): ?>
                <button class="btn-approve" onclick="updateStatus(<?= $bk['id'] ?>, 'pending')">
                    ↩ Restore to Pending
                </button>
                <?php else: ?>
                <span class="bk-done-label">Appointment completed</span>
                <?php endif; ?>
            </div>

            <div class="bk-created">Booked on: <?= date('d M Y, g:i A', strtotime($bk['created_at'])) ?></div>
        </div>
        <?php endforeach; ?>
    </div><!-- /bookings-grid -->

    <!-- PAGINATION -->
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a href="?page=<?= $p ?>&status=<?= urlencode($filterStatus) ?>&q=<?= urlencode($search) ?>&date=<?= urlencode($filterDate) ?>"
           class="page-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>

</div><!-- /admin-container -->

<!-- Note modal -->
<div class="modal-overlay" id="noteModal" style="display:none">
    <div class="modal-box">
        <h3 class="modal-title">Add Admin Note</h3>
        <p class="modal-sub">Optional: add a note for this status change</p>
        <textarea id="adminNoteInput" class="modal-textarea"
                  rows="3" placeholder="e.g. Patient rescheduled via phone call..."></textarea>
        <div class="modal-actions">
            <button class="btn-outline" onclick="closeModal()">Cancel</button>
            <button class="btn-book" id="modalConfirmBtn">
                <span class="btn-text">Confirm</span>
                <span class="btn-icon">→</span>
            </button>
        </div>
    </div>
</div>

<script src="js/admin.js"></script>
<?php endif; ?>

<!-- FOOTER -->
<footer class="footer">
    <p>© <?= date('Y') ?> <?= BUSINESS_NAME ?> Admin Panel · TechForge Solutions</p>
</footer>

</body>
</html>
