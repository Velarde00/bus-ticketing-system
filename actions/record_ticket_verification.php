<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('ADMIN');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('verify.php');
}

if (!csrf_verify()) {
    set_flash('danger', 'Your session expired. Please try again.');
    redirect('verify.php');
}

$code = trim(is_string($_POST['code'] ?? null) ? $_POST['code'] : '');
$method = $_POST['verification_method'] ?? '';
if ($code === '' || strlen($code) > 100 || !in_array($method, ['SCAN', 'TERMINAL'], true)) {
    set_flash('warning', 'Enter a ticket number or booking reference and choose a verification method.');
    redirect('verify.php');
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT tk.ticket_id, tk.ticket_number, bs.seat_status,
                bk.status AS booking_status,
                (SELECT p.payment_status
                 FROM payments p
                 WHERE p.booking_id = bk.booking_id
                 ORDER BY p.payment_date DESC, p.payment_id DESC
                 LIMIT 1) AS payment_status
         FROM tickets tk
         JOIN booking_seats bs ON bs.booking_seat_id = tk.booking_seat_id
         JOIN bookings bk ON bk.booking_id = bs.booking_id
         WHERE tk.ticket_number = :ticket_code
            OR bk.booking_reference = :booking_code
         ORDER BY tk.ticket_id
         FOR UPDATE"
    );
    $stmt->execute([':ticket_code' => $code, ':booking_code' => $code]);
    $tickets = $stmt->fetchAll();

    if (!$tickets) {
        $pdo->rollBack();
        set_flash('warning', 'No issued tickets were found for that ticket number or booking reference.');
        redirect('verify.php?code=' . rawurlencode($code));
    }

    $previousCheckStmt = $pdo->prepare(
        "SELECT verification_id
         FROM ticket_verifications
         WHERE ticket_id = :ticket_id
           AND verification_result IN ('VALID', 'ALREADY_VERIFIED')
         LIMIT 1"
    );
    $insertStmt = $pdo->prepare(
        'INSERT INTO ticket_verifications
            (ticket_id, verified_by, verification_method, verification_result)
         VALUES (:ticket_id, :verified_by, :method, :result)'
    );
    $counts = ['VALID' => 0, 'ALREADY_VERIFIED' => 0, 'INVALID' => 0];
    foreach ($tickets as $ticket) {
        $isValid = $ticket['booking_status'] === 'CONFIRMED'
            && $ticket['payment_status'] === 'PAID'
            && $ticket['seat_status'] === 'BOOKED';

        if (!$isValid) {
            $result = 'INVALID';
        } else {
            $previousCheckStmt->execute([':ticket_id' => (int)$ticket['ticket_id']]);
            $result = $previousCheckStmt->fetchColumn() ? 'ALREADY_VERIFIED' : 'VALID';
        }

        $insertStmt->execute([
            ':ticket_id' => (int)$ticket['ticket_id'],
            ':verified_by' => (int)$_SESSION['user_id'],
            ':method' => $method,
            ':result' => $result,
        ]);
        $counts[$result]++;
    }
    $pdo->commit();

    $methodLabel = $method === 'SCAN' ? 'Ticket scan' : 'Terminal check-in';
    set_flash(
        $counts['INVALID'] > 0 ? 'warning' : 'success',
        $methodLabel . ' recorded for ' . count($tickets) . ' ticket(s): '
            . $counts['VALID'] . ' valid, '
            . $counts['ALREADY_VERIFIED'] . ' already checked in, '
            . $counts['INVALID'] . ' invalid.'
    );
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('record ticket verification: ' . $e->getMessage());
    set_flash('danger', 'Could not save the ticket verification history. Please try again.');
}

redirect('verify.php?code=' . rawurlencode($code));
