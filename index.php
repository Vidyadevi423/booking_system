<?php
// ============================================================
// index.php — Public Appointment Booking Form
// ============================================================
require_once 'db.php';
$services  = getServices();
$timeSlots = generateTimeSlots();
$minDate   = date('Y-m-d', strtotime('+1 day'));
$maxDate   = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment — <?= BUSINESS_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<!-- ====== NAVBAR ====== -->
<nav class="navbar">
    <div class="nav-brand">
        <div class="brand-mark">✦</div>
        <span><?= BUSINESS_NAME ?></span>
    </div>
    <a href="admin.php" class="nav-admin-link">Admin Panel →</a>
</nav>

<!-- ====== HERO SECTION ====== -->
<section class="hero">
    <div class="hero-bg-pattern"></div>
    <div class="hero-content">
        <p class="hero-eyebrow">Online Scheduling</p>
        <h1 class="hero-title">Book Your<br><em>Appointment</em></h1>
        <p class="hero-sub">Quick, easy and confirmed instantly</p>
        <!-- Info strips -->
        <div class="hero-strips">
            <div class="strip"><span class="strip-icon">📅</span><?= date('l, d M Y') ?></div>
            <div class="strip"><span class="strip-icon">📞</span><?= BUSINESS_PHONE ?></div>
            <div class="strip"><span class="strip-icon">🕐</span>Open <?= SLOT_START ?> – <?= SLOT_END ?></div>
        </div>
    </div>
    <div class="hero-scroll-hint">
        <span>Fill the form below</span>
        <div class="scroll-arrow">↓</div>
    </div>
</section>

<!-- ====== BOOKING FORM SECTION ====== -->
<section class="booking-section">
    <div class="booking-wrapper">

        <!-- LEFT: Form -->
        <div class="form-card">
            <div class="form-card-header">
                <h2>Your Details</h2>
                <p>All fields marked <span class="req">*</span> are required</p>
            </div>

            <!-- Success / Error messages (shown after submit) -->
            <div class="alert alert-success" id="alertSuccess" style="display:none">
                <div class="alert-icon">✅</div>
                <div>
                    <strong>Appointment Booked!</strong>
                    <p id="alertSuccessMsg"></p>
                </div>
            </div>
            <div class="alert alert-error" id="alertError" style="display:none">
                <div class="alert-icon">❌</div>
                <div>
                    <strong>Booking Failed</strong>
                    <p id="alertErrorMsg"></p>
                </div>
            </div>

            <form id="bookingForm" novalidate autocomplete="off">

                <!-- STEP 1: Personal Info -->
                <div class="form-step" id="step1">
                    <div class="step-label">
                        <span class="step-num">1</span>
                        <span class="step-text">Personal Information</span>
                    </div>

                    <div class="field-group">
                        <label for="customerName">Full Name <span class="req">*</span></label>
                        <div class="input-wrap">
                            <span class="input-icon">👤</span>
                            <input type="text" id="customerName" name="customerName"
                                   placeholder="e.g. Priya Sharma" maxlength="150" autocomplete="name">
                        </div>
                        <span class="field-err" id="err-name"></span>
                    </div>

                    <div class="field-row">
                        <div class="field-group">
                            <label for="customerPhone">Phone Number <span class="req">*</span></label>
                            <div class="input-wrap">
                                <span class="input-icon">📱</span>
                                <input type="tel" id="customerPhone" name="customerPhone"
                                       placeholder="+91 98765 43210" maxlength="20" autocomplete="tel">
                            </div>
                            <span class="field-err" id="err-phone"></span>
                        </div>
                        <div class="field-group">
                            <label for="customerEmail">Email Address</label>
                            <div class="input-wrap">
                                <span class="input-icon">✉️</span>
                                <input type="email" id="customerEmail" name="customerEmail"
                                       placeholder="your@email.com" autocomplete="email">
                            </div>
                            <span class="field-err" id="err-email"></span>
                        </div>
                    </div>
                </div>

                <!-- STEP 2: Service Selection -->
                <div class="form-step" id="step2">
                    <div class="step-label">
                        <span class="step-num">2</span>
                        <span class="step-text">Choose a Service</span>
                    </div>

                    <div class="service-cards" id="serviceCards">
                        <?php foreach ($services as $svc): ?>
                        <label class="service-card" for="svc-<?= $svc['id'] ?>">
                            <input type="radio" name="serviceId"
                                   id="svc-<?= $svc['id'] ?>"
                                   value="<?= $svc['id'] ?>"
                                   data-duration="<?= $svc['duration_min'] ?>"
                                   data-price="<?= $svc['price'] ?>">
                            <div class="service-card-body">
                                <span class="svc-name"><?= htmlspecialchars($svc['name']) ?></span>
                                <span class="svc-meta">
                                    <?= $svc['duration_min'] ?> min
                                    <?php if ($svc['price'] > 0): ?>
                                    · ₹<?= number_format($svc['price'], 0) ?>
                                    <?php endif; ?>
                                </span>
                                <?php if ($svc['description']): ?>
                                <span class="svc-desc"><?= htmlspecialchars($svc['description']) ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="svc-check">✓</span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <span class="field-err" id="err-service"></span>
                </div>

                <!-- STEP 3: Date & Time -->
                <div class="form-step" id="step3">
                    <div class="step-label">
                        <span class="step-num">3</span>
                        <span class="step-text">Pick Date & Time</span>
                    </div>

                    <div class="field-row">
                        <div class="field-group">
                            <label for="bookingDate">Preferred Date <span class="req">*</span></label>
                            <div class="input-wrap">
                                <span class="input-icon">📅</span>
                                <input type="date" id="bookingDate" name="bookingDate"
                                       min="<?= $minDate ?>" max="<?= $maxDate ?>">
                            </div>
                            <span class="field-err" id="err-date"></span>
                        </div>
                        <div class="field-group">
                            <label for="bookingTime">Preferred Time <span class="req">*</span></label>
                            <div class="input-wrap">
                                <span class="input-icon">🕐</span>
                                <select id="bookingTime" name="bookingTime">
                                    <option value="">— Pick a date first —</option>
                                </select>
                            </div>
                            <span class="field-err" id="err-time"></span>
                        </div>
                    </div>

                    <!-- Slot availability indicator -->
                    <div class="slot-status" id="slotStatus" style="display:none"></div>

                    <!-- Available slots visual grid -->
                    <div class="slot-grid-wrap" id="slotGridWrap" style="display:none">
                        <p class="slot-grid-label">Available slots on <strong id="slotGridDate"></strong></p>
                        <div class="slot-grid" id="slotGrid"></div>
                        <p class="slot-legend">
                            <span class="leg-dot leg-free"></span>Available &nbsp;
                            <span class="leg-dot leg-taken"></span>Booked &nbsp;
                            <span class="leg-dot leg-selected"></span>Your Choice
                        </p>
                    </div>
                </div>

                <!-- STEP 4: Notes -->
                <div class="form-step" id="step4">
                    <div class="step-label">
                        <span class="step-num">4</span>
                        <span class="step-text">Additional Notes <em>(optional)</em></span>
                    </div>
                    <div class="field-group">
                        <div class="input-wrap">
                            <textarea id="notes" name="notes" rows="3"
                                      placeholder="Describe your concern, symptoms, or any special requirements..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- SUBMIT -->
                <div class="form-submit">
                    <button type="submit" class="btn-book" id="btnBook">
                        <span class="btn-text">Confirm Appointment</span>
                        <span class="btn-icon">→</span>
                    </button>
                    <p class="submit-note">
                        You'll receive a confirmation once the appointment is approved.
                    </p>
                </div>

            </form>
        </div>

        <!-- RIGHT: Info Sidebar -->
        <aside class="info-sidebar">

            <!-- Booking Summary (live) -->
            <div class="summary-card" id="summaryCard">
                <div class="summary-header">
                    <span class="summary-icon">📋</span>
                    <h3>Booking Summary</h3>
                </div>
                <div class="summary-body" id="summaryBody">
                    <p class="summary-empty">Fill in the form to see your booking summary here.</p>
                </div>
            </div>

            <!-- Business Info -->
            <div class="info-card">
                <h4 class="info-card-title">Visit Us</h4>
                <div class="info-list">
                    <div class="info-item">
                        <span class="info-icon">📍</span>
                        <span><?= BUSINESS_ADDRESS ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-icon">📞</span>
                        <span><?= BUSINESS_PHONE ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-icon">✉️</span>
                        <span><?= BUSINESS_EMAIL ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-icon">🕐</span>
                        <span><?= SLOT_START ?> – <?= SLOT_END ?>, Mon–Sat</span>
                    </div>
                </div>
            </div>

            <!-- Quick Tips -->
            <div class="tips-card">
                <h4 class="tips-title">✦ Booking Tips</h4>
                <ul class="tips-list">
                    <li>Arrive 10 minutes before your slot</li>
                    <li>Bring a valid ID for verification</li>
                    <li>Cancel at least 24 hours in advance</li>
                    <li>Online booking available up to <?= MAX_ADVANCE_DAYS ?> days ahead</li>
                </ul>
            </div>

        </aside>

    </div>
</section>

<!-- ====== FOOTER ====== -->
<footer class="footer">
    <p>© <?= date('Y') ?> <?= BUSINESS_NAME ?> · Built by TechForge Solutions</p>
</footer>

<!-- Pass PHP data to JavaScript -->
<script>
const APP = {
    timeSlots:    <?= json_encode($timeSlots) ?>,
    minDate:      '<?= $minDate ?>',
    maxDate:      '<?= $maxDate ?>',
    slotInterval: <?= SLOT_INTERVAL ?>,
};
</script>
<script src="js/booking.js"></script>
</body>
</html>
