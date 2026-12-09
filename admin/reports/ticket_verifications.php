<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role('ADMIN');

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$methodInput = $_GET['method'] ?? '';
$resultInput = $_GET['result'] ?? '';
$pageInput = $_GET['page'] ?? '1';
$pageInput = is_string($pageInput) || is_int($pageInput) ? $pageInput : '1';

$from = is_string($from) ? $from : '';
$to = is_string($to) ? $to : '';
$method = is_string($methodInput) ? $methodInput : '';
$resultFilter = is_string($resultInput) ? $resultInput : '';
$pageValue = filter_var($pageInput, FILTER_VALIDATE_INT);
$page = $pageValue !== false && $pageValue > 0 ? $pageValue : 1;
$perPage = 50;

$isDate = static function (string $value): bool {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
$errors = [];
if (!$isDate($from) || !$isDate($to)) {
    $errors[] = 'Choose valid start and end dates.';
} elseif ($from > $to) {
    $errors[] = 'The start date must be on or before the end date.';
}
if (!is_string($methodInput) || !in_array($method, ['', 'SCAN', 'TERMINAL'], true)) {
    $errors[] = 'Choose a valid verification method.';
}
if (!is_string($resultInput) || !in_array($resultFilter, ['', 'VALID', 'ALREADY_VERIFIED', 'INVALID'], true)) {
    $errors[] = 'Choose a valid verification result.';
}

$summary = [
    'checks' => 0,
    'tickets' => 0,
    'scans' => 0,
    'terminal' => 0,
    'valid' => 0,
    'already_verified' => 0,
    'invalid' => 0,
];
$records = [];
$totalPages = 1;
$totalRecords = 0;

if (!$errors) {
    $conditions = ['v.verified_at >= :start', 'v.verified_at < :end'];
    $params = [
        ':start' => $from . ' 00:00:00',
        ':end' => date('Y-m-d H:i:s', strtotime($to . ' +1 day')),
    ];
    if ($method !== '') {
        $conditions[] = 'v.verification_method = :method';
        $params[':method'] = $method;
    }
    if ($resultFilter !== '') {
        $conditions[] = 'v.verification_result = :result';
        $params[':result'] = $resultFilter;
    }
    $where = implode(' AND ', $conditions);

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS checks,
                COUNT(DISTINCT v.ticket_id) AS tickets,
                COALESCE(SUM(v.verification_method = 'SCAN'), 0) AS scans,
                COALESCE(SUM(v.verification_method = 'TERMINAL'), 0) AS terminal,
                COALESCE(SUM(v.verification_result = 'VALID'), 0) AS valid,
                COALESCE(SUM(v.verification_result = 'ALREADY_VERIFIED'), 0) AS already_verified,
                COALESCE(SUM(v.verification_result = 'INVALID'), 0) AS invalid
         FROM ticket_verifications v
         WHERE {$where}"
    );
    $stmt->execute($params);
    $summary = $stmt->fetch();
    $summary = array_map('intval', $summary);

    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM ticket_verifications v
         WHERE {$where}"
    );
    $stmt->execute($params);
    $totalRecords = (int)$stmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRecords / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT v.verification_id, v.verification_method, v.verification_result, v.verified_at,
                tk.ticket_number, bs.seat_number,
                bk.booking_id, bk.booking_reference,
                CONCAT(passenger.first_name, ' ', passenger.last_name) AS passenger_name,
                r.origin, r.destination, t.departure_time,
                CONCAT(staff.first_name, ' ', staff.last_name) AS verifier_name
         FROM ticket_verifications v
         JOIN tickets tk ON tk.ticket_id = v.ticket_id
         JOIN booking_seats bs ON bs.booking_seat_id = tk.booking_seat_id
         JOIN bookings bk ON bk.booking_id = bs.booking_id
         JOIN users passenger ON passenger.user_id = bk.user_id
         JOIN trips t ON t.trip_id = bk.trip_id
         JOIN routes r ON r.route_id = t.route_id
         LEFT JOIN users staff ON staff.user_id = v.verified_by
         WHERE {$where}
         ORDER BY v.verified_at DESC, v.verification_id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $records = $stmt->fetchAll();
}

$pageTitle = 'Ticket verification history';
$layout = 'admin';
$activePage = 'ticket_verifications';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1 text-dark">Ticket Verification History</h1>
        <p class="text-muted small mb-0">Arrival scans and terminal check-ins recorded by staff.</p>
    </div>
</div>

<form method="get" class="panel bg-white p-3 px-4 rounded-4 border shadow-sm mb-4 d-flex flex-wrap align-items-end gap-3">
    <div>
        <label class="form-label small fw-semibold mb-1" for="from">Start Date</label>
        <input class="form-control form-control-sm" type="date" id="from" name="from" value="<?= e($from) ?>" required>
    </div>
    <div>
        <label class="form-label small fw-semibold mb-1" for="to">End Date</label>
        <input class="form-control form-control-sm" type="date" id="to" name="to" value="<?= e($to) ?>" required>
    </div>
    <div>
        <label class="form-label small fw-semibold mb-1" for="method">Method</label>
        <select class="form-select form-select-sm" id="method" name="method">
            <option value="" <?= $method === '' ? 'selected' : '' ?>>All methods</option>
            <option value="SCAN" <?= $method === 'SCAN' ? 'selected' : '' ?>>Ticket scan</option>
            <option value="TERMINAL" <?= $method === 'TERMINAL' ? 'selected' : '' ?>>Terminal check-in</option>
        </select>
    </div>
    <div>
        <label class="form-label small fw-semibold mb-1" for="result">Result</label>
        <select class="form-select form-select-sm" id="result" name="result">
            <option value="" <?= $resultFilter === '' ? 'selected' : '' ?>>All results</option>
            <option value="VALID" <?= $resultFilter === 'VALID' ? 'selected' : '' ?>>Valid</option>
            <option value="ALREADY_VERIFIED" <?= $resultFilter === 'ALREADY_VERIFIED' ? 'selected' : '' ?>>Already checked in</option>
            <option value="INVALID" <?= $resultFilter === 'INVALID' ? 'selected' : '' ?>>Invalid</option>
        </select>
    </div>
    <button class="btn btn-primary btn-sm rounded-pill shadow-sm px-4" type="submit">
        <i class="bi bi-funnel me-1"></i> Apply Filters
    </button>
    <a class="btn btn-outline-secondary btn-sm rounded-pill px-3" href="<?= url('admin/reports/ticket_verifications.php') ?>">Reset</a>
</form>

<?php if ($errors): ?>
    <div class="alert alert-danger py-2 border-0 shadow-sm small mb-4"><?= e(implode(' ', $errors)) ?></div>
<?php else: ?>
    <div class="row row-cols-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="stat-card-label text-muted small fw-semibold mb-2">Total Checks</div>
                <div class="stat-card-value h3 fw-bold text-dark mb-0"><?= $summary['checks'] ?></div>
                <div class="stat-card-sub text-muted mt-1 small"><?= $summary['tickets'] ?> unique tickets</div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="stat-card-label text-muted small fw-semibold mb-2">Valid</div>
                <div class="stat-card-value h3 fw-bold text-success mb-0"><?= $summary['valid'] ?></div>
                <div class="stat-card-sub text-muted mt-1 small">First valid check-ins</div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="stat-card-label text-muted small fw-semibold mb-2">Already Checked In</div>
                <div class="stat-card-value h3 fw-bold text-warning mb-0"><?= $summary['already_verified'] ?></div>
                <div class="stat-card-sub text-muted mt-1 small">Repeat valid checks</div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="stat-card-label text-muted small fw-semibold mb-2">Invalid</div>
                <div class="stat-card-value h3 fw-bold text-danger mb-0"><?= $summary['invalid'] ?></div>
                <div class="stat-card-sub text-muted mt-1 small">Failed checks</div>
            </div>
        </div>
    </div>

    <div class="panel bg-white rounded-4 border shadow-sm overflow-hidden">
        <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h6 fw-bold mb-0 text-uppercase letter-spacing-1 text-muted">Verification Audit Log</h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-light text-dark border">Scans: <?= $summary['scans'] ?></span>
                <span class="badge bg-light text-dark border">Terminal: <?= $summary['terminal'] ?></span>
                <span class="small text-muted"><?= $totalRecords ?> record<?= $totalRecords === 1 ? '' : 's' ?></span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 custom-modern-table">
                <thead>
                    <tr>
                        <th class="ps-4">Date &amp; Time</th>
                        <th>Ticket / Seat</th>
                        <th>Passenger</th>
                        <th>Trip</th>
                        <th>Method</th>
                        <th>Result</th>
                        <th class="pe-4">Verified By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $record): ?>
                        <?php
                            $resultClass = match ($record['verification_result']) {
                                'VALID' => 'bg-success-subtle text-success',
                                'ALREADY_VERIFIED' => 'bg-warning-subtle text-warning',
                                default => 'bg-danger-subtle text-danger',
                            };
                            $methodLabel = $record['verification_method'] === 'SCAN' ? 'Scan' : 'Terminal';
                        ?>
                        <tr>
                            <td class="ps-4 small text-muted"><?= e(fmt_datetime($record['verified_at'])) ?></td>
                            <td>
                                <a class="font-monospace fw-semibold text-decoration-none" href="<?= e(url('verify.php?code=' . rawurlencode($record['ticket_number']))) ?>"><?= e($record['ticket_number']) ?></a>
                                <div class="small text-muted">Seat <?= (int)$record['seat_number'] ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark"><?= e($record['passenger_name']) ?></div>
                                <a class="small text-muted text-decoration-none" href="<?= e(url('admin/reservations/view.php?id=' . (int)$record['booking_id'])) ?>"><?= e($record['booking_reference']) ?></a>
                            </td>
                            <td>
                                <div class="small fw-semibold text-dark"><?= e($record['origin']) ?> &rarr; <?= e($record['destination']) ?></div>
                                <div class="small text-muted"><?= e(fmt_datetime($record['departure_time'])) ?></div>
                            </td>
                            <td><?= e($methodLabel) ?></td>
                            <td><span class="badge <?= $resultClass ?>"><?= e(str_replace('_', ' ', $record['verification_result'])) ?></span></td>
                            <td class="pe-4"><?= e($record['verifier_name'] ?: 'Staff account unavailable') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$records): ?>
                        <tr><td colspan="7" class="text-center text-muted py-5">No ticket verifications found for these filters.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <?php
                $pageFilters = ['from' => $from, 'to' => $to, 'method' => $method, 'result' => $resultFilter];
                $previousUrl = url('admin/reports/ticket_verifications.php?' . http_build_query($pageFilters + ['page' => $page - 1]));
                $nextUrl = url('admin/reports/ticket_verifications.php?' . http_build_query($pageFilters + ['page' => $page + 1]));
            ?>
            <div class="d-flex justify-content-between align-items-center p-3 px-4 border-top">
                <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
                <div class="d-flex gap-2">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-outline-secondary btn-sm rounded-pill px-3" href="<?= e($previousUrl) ?>">Previous</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <a class="btn btn-outline-primary btn-sm rounded-pill px-3" href="<?= e($nextUrl) ?>">Next</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
