<?php
/**
 * verify.php
 * Official Ticket & Booking Verification Portal.
 * Allows passengers, conductors, and terminal gate staff to authenticate
 * any ticket number (TKT-YYYY-XXXXXX) or booking reference (BT-... / WI-...).
 */
require_once __DIR__ . '/includes/auth.php';

$submittedCode = $_GET['code'] ?? $_POST['code'] ?? '';
$code = is_string($submittedCode) ? trim($submittedCode) : '';
$result = null;
$searched = false;
$verificationHistory = [];
$isStaff = current_user() && in_array(current_user()['role'], ['ADMIN', 'SUPER_ADMIN'], true);

if ($code !== '') {
    $searched = true;
    
    // Search by Ticket Number first
    $stmt = $pdo->prepare(
        "SELECT tk.ticket_id, tk.ticket_number, bs.seat_number, bs.price, bs.seat_status,
                bk.booking_id, bk.booking_reference, bk.status AS booking_status, bk.booking_date,
                r.origin, r.destination, t.departure_time, t.arrival_time,
                b.bus_number, b.bus_type,
                CONCAT(u.first_name, ' ', u.last_name) AS passenger_name,
                (SELECT p.payment_status FROM payments p WHERE p.booking_id = bk.booking_id ORDER BY p.payment_date DESC, p.payment_id DESC LIMIT 1) AS payment_status
         FROM tickets tk
         JOIN booking_seats bs ON bs.booking_seat_id = tk.booking_seat_id
         JOIN bookings bk ON bk.booking_id = bs.booking_id
         JOIN trips t ON t.trip_id = bk.trip_id
         JOIN routes r ON r.route_id = t.route_id
         JOIN buses b ON b.bus_id = t.bus_id
         JOIN users u ON u.user_id = bk.user_id
         WHERE tk.ticket_number = :code"
    );
    $stmt->execute([':code' => $code]);
    $result = $stmt->fetch();

    // If not found by ticket number, search by Booking Reference
    if (!$result) {
        $stmt2 = $pdo->prepare(
            "SELECT bk.booking_id, bk.booking_reference, bk.status AS booking_status, bk.booking_date,
                    r.origin, r.destination, t.departure_time, t.arrival_time,
                    b.bus_number, b.bus_type,
                    CONCAT(u.first_name, ' ', u.last_name) AS passenger_name,
                    (SELECT p.payment_status FROM payments p WHERE p.booking_id = bk.booking_id ORDER BY p.payment_date DESC, p.payment_id DESC LIMIT 1) AS payment_status,
                    (SELECT GROUP_CONCAT(bs.seat_number ORDER BY bs.seat_number SEPARATOR ', ')
                     FROM booking_seats bs WHERE bs.booking_id = bk.booking_id AND bs.seat_status = 'BOOKED') AS seat_numbers,
                    (SELECT COUNT(*) FROM booking_seats bs WHERE bs.booking_id = bk.booking_id AND bs.seat_status = 'BOOKED') AS total_seats,
                    (SELECT COUNT(*) FROM tickets tk
                      JOIN booking_seats bs ON bs.booking_seat_id = tk.booking_seat_id
                      WHERE bs.booking_id = bk.booking_id AND bs.seat_status = 'BOOKED') AS total_tickets
             FROM bookings bk
             JOIN trips t ON t.trip_id = bk.trip_id
             JOIN routes r ON r.route_id = t.route_id
             JOIN buses b ON b.bus_id = t.bus_id
             JOIN users u ON u.user_id = bk.user_id
             WHERE bk.booking_reference = :code"
        );
        $stmt2->execute([':code' => $code]);
        $result = $stmt2->fetch();
        if ($result) {
            $result['is_booking_ref'] = true;
        }
    }

    if ($result && $isStaff) {
        $historyStmt = $pdo->prepare(
            "SELECT tk.ticket_number, bs.seat_number, v.verification_method, v.verification_result,
                    v.verified_at, CONCAT(u.first_name, ' ', u.last_name) AS verifier_name
             FROM ticket_verifications v
             JOIN tickets tk ON tk.ticket_id = v.ticket_id
             JOIN booking_seats bs ON bs.booking_seat_id = tk.booking_seat_id
             LEFT JOIN users u ON u.user_id = v.verified_by
             WHERE bs.booking_id = :booking_id
             ORDER BY v.verified_at DESC, v.verification_id DESC
             LIMIT 100"
        );
        $historyStmt->execute([':booking_id' => (int)$result['booking_id']]);
        $verificationHistory = $historyStmt->fetchAll();
    }
}

$pageTitle = 'Verify Ticket & Booking Authenticity';
$layout    = 'public';
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5" style="max-width: 800px;">
    <!-- Headline Card -->
    <div class="text-center mb-4">
        <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-1 fw-semibold small mb-2">
            <i class="bi bi-shield-check me-1"></i> Official Verification System
        </span>
        <h1 class="h3 fw-bold text-dark">Verify Ticket Authenticity</h1>
        <p class="text-muted small mb-0">Scan a ticket QR code or enter its Ticket Number or Booking Reference to check live status.</p>
    </div>

    <!-- Search / Verify Form -->
    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4 bg-white">
        <form method="get" action="<?= url('verify.php') ?>" id="ticket-verification-form" class="row g-2 align-items-center">
            <div class="col-sm-8">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-qr-code"></i></span>
                    <input type="text" id="verification-code-input" name="code" class="form-control form-control-lg border-start-0 font-monospace" placeholder="Ticket number or booking reference" value="<?= e($code) ?>" required autofocus>
                </div>
            </div>
            <div class="col-sm-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-lg w-100 rounded-pill shadow-sm">
                    <i class="bi bi-search me-1"></i> Verify
                </button>
                <button type="button" class="btn btn-outline-primary btn-lg w-100 rounded-pill shadow-sm" id="start-ticket-scanner">
                    <i class="bi bi-camera me-1"></i> Scan QR
                </button>
            </div>
        </form>
        <div id="ticket-scanner-panel" class="ticket-scanner-panel mt-3" hidden>
            <div id="ticket-qr-reader" aria-label="Camera QR code scanner"></div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                <div id="ticket-scanner-status" class="small text-muted" role="status" aria-live="polite">
                    Allow camera access to scan a ticket QR code.
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill" id="stop-ticket-scanner">
                    Stop camera
                </button>
            </div>
        </div>
    </div>

    <?php if ($searched): ?>
        <?php if ($result): ?>
            <?php
                $isConfirmed = ($result['booking_status'] === 'CONFIRMED');
                $isPaid = ($result['payment_status'] === 'PAID');
                $hasBookedSeat = !empty($result['is_booking_ref'])
                    ? (int)$result['total_seats'] > 0 && (int)$result['total_tickets'] > 0
                    : $result['seat_status'] === 'BOOKED';
                $isValid = $isConfirmed && $isPaid && $hasBookedSeat;
            ?>
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="p-4 <?= $isValid ? 'bg-success text-white' : 'bg-warning text-dark' ?> d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi <?= $isValid ? 'bi-patch-check-fill' : 'bi-exclamation-triangle-fill' ?> fs-1"></i>
                        <div>
                            <h2 class="h5 fw-bold mb-0"><?= $isValid ? 'Valid &amp; Authentic Boarding Pass' : 'Ticket Requires Attention' ?></h2>
                            <small class="opacity-75 font-monospace"><?= e($code) ?></small>
                        </div>
                    </div>
                    <div>
                        <span class="badge bg-white <?= $isValid ? 'text-success' : 'text-dark' ?> px-3 py-2 rounded-pill fw-bold">
                            Booking: <?= e($result['booking_status']) ?> &bull; Payment: <?= e($result['payment_status'] ?? 'PENDING') ?>
                        </span>
                    </div>
                </div>

                <div class="card-body p-4 bg-white">
                    <div class="row g-4">
                        <div class="col-sm-6">
                            <span class="text-muted small d-block mb-1">Passenger Name</span>
                            <div class="fw-bold text-dark fs-5"><?= e($result['passenger_name']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted small d-block mb-1">Route</span>
                            <div class="fw-bold text-dark fs-5"><?= e($result['origin']) ?> &rarr; <?= e($result['destination']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted small d-block mb-1">Departure Schedule</span>
                            <div class="fw-semibold text-dark"><?= e(fmt_datetime($result['departure_time'])) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted small d-block mb-1">Assigned Coach &amp; Class</span>
                            <div class="fw-semibold text-dark">Bus <?= e($result['bus_number']) ?> (<?= e($result['bus_type']) ?>)</div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted small d-block mb-1">Seat Assignment</span>
                            <div class="badge bg-primary fs-6 px-3 py-2 rounded-pill">
                                <i class="bi bi-person-fill me-1"></i>
                                <?= !empty($result['is_booking_ref']) ? 'Seats: ' . e($result['seat_numbers']) : 'Seat ' . (int)$result['seat_number'] ?>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted small d-block mb-1">Booking Reference</span>
                            <div class="font-monospace fw-bold text-dark"><?= e($result['booking_reference']) ?></div>
                        </div>
                    </div>
                    <?php if ($isStaff): ?>
                        <form method="post" action="<?= url('actions/record_ticket_verification.php') ?>" class="mt-4 pt-3 border-top">
                            <?= csrf_field() ?>
                            <input type="hidden" name="code" value="<?= e($code) ?>">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="fw-semibold text-dark">Record arrival verification</div>
                                    <div class="small text-muted">Each ticket will be logged with your staff account and the verification time.</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if (empty($result['is_booking_ref'])): ?>
                                        <button type="submit" name="verification_method" value="SCAN" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                            <i class="bi bi-qr-code me-1"></i> Record scan
                                        </button>
                                    <?php endif; ?>
                                    <button type="submit" name="verification_method" value="TERMINAL" class="btn btn-primary btn-sm rounded-pill px-3">
                                        <i class="bi bi-building-check me-1"></i> Terminal check-in
                                    </button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="card-footer bg-light p-3 px-4 d-flex justify-content-between align-items-center">
                    <span class="small text-muted"><i class="bi bi-shield-lock-fill text-success me-1"></i> Digitally Verified against Central Terminal Database</span>
                    <?php if (current_user() && current_user()['role'] !== 'PASSENGER'): ?>
                        <a href="<?= url('admin/reservations/view.php?id=' . (int)$result['booking_id']) ?>" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                            Open in Admin <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($isStaff): ?>
                <section class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4" aria-labelledby="verificationHistoryHeading">
                    <div class="card-header bg-white p-3 px-4 border-bottom">
                        <h2 class="h6 fw-bold mb-0 text-dark" id="verificationHistoryHeading">
                            <i class="bi bi-clock-history text-primary me-1"></i> Arrival Verification History
                        </h2>
                    </div>
                    <?php if ($verificationHistory): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Ticket</th>
                                        <th>Seat</th>
                                        <th>Method</th>
                                        <th>Result</th>
                                        <th>Verified by</th>
                                        <th class="pe-4">Date &amp; time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($verificationHistory as $history): ?>
                                        <?php
                                            $resultClass = match ($history['verification_result']) {
                                                'VALID' => 'bg-success-subtle text-success',
                                                'ALREADY_VERIFIED' => 'bg-warning-subtle text-warning',
                                                default => 'bg-danger-subtle text-danger',
                                            };
                                            $methodLabel = $history['verification_method'] === 'SCAN' ? 'Scan' : 'Terminal';
                                        ?>
                                        <tr>
                                            <td class="ps-4 font-monospace small"><?= e($history['ticket_number']) ?></td>
                                            <td><?= (int)$history['seat_number'] ?></td>
                                            <td><?= e($methodLabel) ?></td>
                                            <td><span class="badge <?= $resultClass ?>"><?= e(str_replace('_', ' ', $history['verification_result'])) ?></span></td>
                                            <td><?= e($history['verifier_name'] ?: 'Staff account unavailable') ?></td>
                                            <td class="pe-4 small text-muted"><?= e(fmt_datetime($history['verified_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="p-4 text-muted small">No arrival verification has been recorded for this booking.</div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white">
                <i class="bi bi-x-circle-fill fs-1 text-danger mb-2"></i>
                <h3 class="h5 fw-bold text-dark">No Record Found</h3>
                <p class="text-muted small mb-0">No active ticket or booking matched code <code><?= e($code) ?></code>. Please verify the numbers on the printed pass.</p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
    (() => {
        const startButton = document.getElementById('start-ticket-scanner');
        const stopButton = document.getElementById('stop-ticket-scanner');
        const panel = document.getElementById('ticket-scanner-panel');
        const status = document.getElementById('ticket-scanner-status');
        const input = document.getElementById('verification-code-input');
        const form = document.getElementById('ticket-verification-form');
        if (!startButton || !stopButton || !panel || !status || !input || !form) return;

        let scanner = null;
        let running = false;
        let scanHandled = false;

        const stopScanner = async () => {
            if (scanner && running) {
                await scanner.stop();
                running = false;
                await scanner.clear();
                scanner = null;
            }
            panel.hidden = true;
            startButton.disabled = false;
        };

        startButton.addEventListener('click', async () => {
            if (typeof Html5Qrcode === 'undefined' || typeof Html5QrcodeSupportedFormats === 'undefined') {
                status.textContent = 'The QR scanner could not load. Check your internet connection and reload.';
                panel.hidden = false;
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                status.textContent = 'Camera access requires HTTPS, or localhost for a same-device demo.';
                panel.hidden = false;
                return;
            }

            panel.hidden = false;
            startButton.disabled = true;
            status.textContent = 'Starting camera. Allow camera access when prompted.';
            scanHandled = false;
            scanner = new Html5Qrcode('ticket-qr-reader', {
                formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE]
            });

            try {
                await scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 230, height: 230 } },
                    async (decodedText) => {
                        if (scanHandled) return;
                        scanHandled = true;

                        let scannedValue = decodedText.trim();
                        try {
                            const scannedUrl = new URL(scannedValue);
                            if (scannedUrl.searchParams.has('code')) {
                                scannedValue = scannedUrl.searchParams.get('code') || '';
                            }
                        } catch {
                            // Ticket QR codes contain the ticket number directly.
                        }

                        if (!scannedValue) {
                            scanHandled = false;
                            status.textContent = 'This QR code does not contain a ticket number. Try another code.';
                            return;
                        }

                        input.value = scannedValue;
                        status.textContent = 'Ticket QR scanned. Looking up the ticket...';
                        try {
                            await stopScanner();
                        } finally {
                            form.requestSubmit();
                        }
                    }
                );
                running = true;
                status.textContent = 'Point the camera at the ticket QR code.';
            } catch (error) {
                scanner = null;
                startButton.disabled = false;
                status.textContent = 'Could not start the camera. Allow camera access and use HTTPS (or localhost).';
                console.error('Ticket QR scanner failed to start:', error);
            }
        });

        stopButton.addEventListener('click', async () => {
            try {
                await stopScanner();
                status.textContent = 'Camera stopped.';
            } catch (error) {
                status.textContent = 'Could not stop the camera. Reload the page to release it.';
                console.error('Ticket QR scanner failed to stop:', error);
            }
        });
    })();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>