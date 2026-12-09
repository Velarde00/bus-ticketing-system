<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role('ADMIN');

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
if (!is_string($from)) {
    $from = '';
}
if (!is_string($to)) {
    $to = '';
}
$isDate = static function ($value): bool {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
$errors = [];
if (!$isDate($from) || !$isDate($to)) {
    $errors[] = 'Choose valid start and end dates.';
} elseif ($from > $to) {
    $errors[] = 'The start date must be on or before the end date.';
}

$totals = ['transactions' => 0, 'paid' => 0, 'pending' => 0, 'refunded' => 0];
$byDay = [];
$byMethod = [];
$ridershipByDay = [];
$ticketVerifications = [];
$verifySummary = ['total' => 0, 'verified' => 0, 'pending' => 0];
$chartLabels = [];
$chartSales = [];
$chartBookings = [];
$chartInterval = 'day';
if (!$errors) {
    $start = $from . ' 00:00:00';
    $end = date('Y-m-d H:i:s', strtotime($to . ' +1 day'));
    $fromDate = new DateTimeImmutable($from);
    $toDate = new DateTimeImmutable($to);
    $chartInterval = $fromDate->diff($toDate)->days + 1 > 90 ? 'month' : 'day';

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS transactions,
                COALESCE(SUM(payment_status = 'PAID'), 0) AS paid,
                COALESCE(SUM(payment_status = 'PENDING'), 0) AS pending,
                COALESCE(SUM(payment_status = 'REFUNDED'), 0) AS refunded,
                COALESCE(SUM(CASE WHEN payment_status = 'PAID' THEN amount ELSE 0 END), 0) AS sales
         FROM payments WHERE payment_date >= :start AND payment_date < :end"
    );
    $stmt->execute([':start' => $start, ':end' => $end]);
    $totals = $stmt->fetch();
    $stmt = $pdo->prepare(
        "SELECT DATE(payment_date) AS day, COUNT(*) AS transactions,
                COALESCE(SUM(CASE WHEN payment_status = 'PAID' THEN amount ELSE 0 END), 0) AS sales
         FROM payments WHERE payment_date >= :start AND payment_date < :end
         GROUP BY DATE(payment_date) ORDER BY day DESC"
    );
    $stmt->execute([':start' => $start, ':end' => $end]);
    $byDay = $stmt->fetchAll();

    $salesByPeriod = [];
    if ($chartInterval === 'month') {
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(payment_date, '%Y-%m-01') AS period,
                    COALESCE(SUM(CASE WHEN payment_status = 'PAID' THEN amount ELSE 0 END), 0) AS sales
             FROM payments WHERE payment_date >= :start AND payment_date < :end
             GROUP BY period ORDER BY period"
        );
        $stmt->execute([':start' => $start, ':end' => $end]);
        foreach ($stmt->fetchAll() as $row) {
            $salesByPeriod[$row['period']] = (float)$row['sales'];
        }
    } else {
        foreach ($byDay as $row) {
            $salesByPeriod[$row['day']] = (float)$row['sales'];
        }
    }

    $bookingPeriodExpression = $chartInterval === 'month'
        ? "DATE_FORMAT(booking_date, '%Y-%m-01')"
        : 'DATE(booking_date)';
    $stmt = $pdo->prepare(
        "SELECT {$bookingPeriodExpression} AS period, COUNT(*) AS bookings
         FROM bookings WHERE booking_date >= :start AND booking_date < :end
         GROUP BY period ORDER BY period"
    );
    $stmt->execute([':start' => $start, ':end' => $end]);
    $bookingsByPeriod = [];
    foreach ($stmt->fetchAll() as $row) {
        $bookingsByPeriod[$row['period']] = (int)$row['bookings'];
    }

    $chartCursor = $chartInterval === 'month'
        ? $fromDate->modify('first day of this month')
        : $fromDate;
    while ($chartCursor <= $toDate) {
        $period = $chartCursor->format('Y-m-d');
        $chartLabels[] = $chartInterval === 'month'
            ? $chartCursor->format('M Y')
            : $chartCursor->format('M j');
        $chartSales[] = $salesByPeriod[$period] ?? 0;
        $chartBookings[] = $bookingsByPeriod[$period] ?? 0;
        $chartCursor = $chartInterval === 'month'
            ? $chartCursor->modify('first day of next month')
            : $chartCursor->modify('+1 day');
    }

    $stmt = $pdo->prepare(
        "SELECT payment_method, COUNT(*) AS transactions,
                COALESCE(SUM(CASE WHEN payment_status = 'PAID' THEN amount ELSE 0 END), 0) AS sales
         FROM payments WHERE payment_date >= :start AND payment_date < :end
         GROUP BY payment_method ORDER BY sales DESC"
    );
    $stmt->execute([':start' => $start, ':end' => $end]);
    $byMethod = $stmt->fetchAll();

    // Daily passenger ridership report (how many passengers rode on each day)
    $stmt = $pdo->prepare(
        "SELECT DATE(t.departure_time) AS travel_day,
                COUNT(DISTINCT t.trip_id) AS trip_count,
                COUNT(bs.seat_number) AS passengers_rode,
                COALESCE(SUM(CASE WHEN bk.status = 'CONFIRMED' AND p.payment_status = 'PAID' THEN 1 ELSE 0 END), 0) AS verified_tickets
         FROM trips t
         JOIN bookings bk ON bk.trip_id = t.trip_id AND bk.status = 'CONFIRMED'
         JOIN booking_seats bs ON bs.booking_id = bk.booking_id AND bs.seat_status = 'BOOKED'
         LEFT JOIN payments p ON p.payment_id = (
             SELECT p2.payment_id FROM payments p2 WHERE p2.booking_id = bk.booking_id
             ORDER BY p2.payment_date DESC, p2.payment_id DESC LIMIT 1
         )
         WHERE t.departure_time >= :start AND t.departure_time < :end
         GROUP BY DATE(t.departure_time)
         ORDER BY travel_day DESC"
    );
    $stmt->execute([':start' => $start, ':end' => $end]);
    $ridershipByDay = $stmt->fetchAll();

    // Ticket verification status list & summary
    $stmt = $pdo->prepare(
        "SELECT bk.booking_id, bk.booking_reference, bk.status AS booking_status,
                CONCAT(u.first_name, ' ', u.last_name) AS passenger_name,
                r.origin, r.destination, t.departure_time,
                COUNT(bs.seat_number) AS seat_count,
                COALESCE(p.payment_status, 'PENDING') AS payment_status
         FROM bookings bk
         JOIN users u ON u.user_id = bk.user_id
         JOIN trips t ON t.trip_id = bk.trip_id
         JOIN routes r ON r.route_id = t.route_id
         LEFT JOIN booking_seats bs ON bs.booking_id = bk.booking_id AND bs.seat_status = 'BOOKED'
         LEFT JOIN payments p ON p.payment_id = (
             SELECT p2.payment_id FROM payments p2 WHERE p2.booking_id = bk.booking_id
             ORDER BY p2.payment_date DESC, p2.payment_id DESC LIMIT 1
         )
         WHERE t.departure_time >= :start AND t.departure_time < :end
         GROUP BY bk.booking_id
         ORDER BY t.departure_time DESC, bk.booking_id DESC
         LIMIT 50"
    );
    $stmt->execute([':start' => $start, ':end' => $end]);
    $ticketVerifications = $stmt->fetchAll();

    foreach ($ticketVerifications as $tv) {
        $verifySummary['total']++;
        if ($tv['booking_status'] === 'CONFIRMED' && $tv['payment_status'] === 'PAID') {
            $verifySummary['verified']++;
        } elseif ($tv['booking_status'] !== 'CANCELLED') {
            $verifySummary['pending']++;
        }
    }
}

$pageTitle = 'Sales reports';
$layout = 'admin';
$activePage = 'reports';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1 text-dark">Financial &amp; Sales Reports</h1>
        <p class="text-muted small mb-0">Paid revenue metrics calculated from confirmed payment records in the selected date range.</p>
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
    <button class="btn btn-primary btn-sm rounded-pill shadow-sm px-4" type="submit">
        <i class="bi bi-funnel me-1"></i> Filter Date Range
    </button>
</form>

<?php if ($errors): ?>
    <div class="alert alert-danger py-2 border-0 shadow-sm small mb-4"><?= e(implode(' ', $errors)) ?></div>
<?php else: ?>
    <div class="row row-cols-2 row-cols-xl-4 g-3 mb-4">
        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-dark text-white border-0 shadow-sm h-100 stat-sales-banner">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-label text-white-50 small fw-semibold">Paid Sales</span>
                    <span class="stat-icon-wrapper bg-white bg-opacity-10 text-warning"><i class="bi bi-cash-stack"></i></span>
                </div>
                <div class="stat-card-value h3 fw-bold text-signal mb-0"><?= money($totals['sales']) ?></div>
                <div class="stat-card-sub text-white-50 mt-1 small">Total revenue generated</div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-label text-muted small fw-semibold">Transactions</span>
                    <span class="stat-icon-wrapper bg-light text-dark"><i class="bi bi-receipt"></i></span>
                </div>
                <div class="stat-card-value h3 fw-bold text-dark mb-0"><?= (int)$totals['transactions'] ?></div>
                <div class="stat-card-sub text-muted mt-1 small">Total records</div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-label text-muted small fw-semibold">Paid Count</span>
                    <span class="stat-icon-wrapper bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i></span>
                </div>
                <div class="stat-card-value h3 fw-bold text-success mb-0"><?= (int)$totals['paid'] ?></div>
                <div class="stat-card-sub text-muted mt-1 small">Successful payments</div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card-modern p-3 rounded-4 bg-white border shadow-sm h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-label text-muted small fw-semibold">Pending / Refunded</span>
                    <span class="stat-icon-wrapper bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></span>
                </div>
                <div class="stat-card-value h3 fw-bold text-warning mb-0"><?= (int)$totals['pending'] ?> <span class="fs-6 text-muted">/ <?= (int)$totals['refunded'] ?></span></div>
                <div class="stat-card-sub text-muted mt-1 small">Awaiting or returned</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <section class="panel bg-white rounded-4 border shadow-sm overflow-hidden h-100" aria-labelledby="revenueChartTitle">
                <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50">
                    <h2 class="h6 fw-bold mb-1 text-uppercase letter-spacing-1 text-muted" id="revenueChartTitle">Revenue Over Time</h2>
                    <p class="small text-muted mb-0">Paid revenue by <?= $chartInterval === 'month' ? 'month' : 'day' ?></p>
                </div>
                <div class="p-3">
                    <div style="position: relative; height: 280px;">
                        <canvas id="revenueTrendChart" role="img" aria-label="Paid revenue trend for the selected date range"></canvas>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="panel bg-white rounded-4 border shadow-sm overflow-hidden h-100" aria-labelledby="bookingChartTitle">
                <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50">
                    <h2 class="h6 fw-bold mb-1 text-uppercase letter-spacing-1 text-muted" id="bookingChartTitle">Bookings Over Time</h2>
                    <p class="small text-muted mb-0">New bookings by <?= $chartInterval === 'month' ? 'month' : 'day' ?></p>
                </div>
                <div class="p-3">
                    <div style="position: relative; height: 280px;">
                        <canvas id="bookingTrendChart" role="img" aria-label="Booking count trend for the selected date range"></canvas>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="panel bg-white rounded-4 border shadow-sm overflow-hidden">
                <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50">
                    <h2 class="h6 fw-bold mb-0 text-uppercase letter-spacing-1 text-muted">Daily Sales Summary</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 custom-modern-table">
                        <thead><tr><th class="ps-4">Date</th><th>Transactions</th><th class="pe-4 text-end">Paid Sales</th></tr></thead>
                        <tbody>
                            <?php foreach ($byDay as $row): ?>
                                <tr>
                                    <td class="ps-4 fw-semibold text-dark"><?= e(fmt_date($row['day'])) ?></td>
                                    <td><span class="badge bg-light text-dark border px-2 py-1 rounded-pill"><?= (int)$row['transactions'] ?></span></td>
                                    <td class="pe-4 text-end fw-bold text-primary"><?= money($row['sales']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$byDay): ?><tr><td colspan="3" class="text-center text-muted py-5">No payments found in this date range.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel bg-white rounded-4 border shadow-sm overflow-hidden">
                <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50">
                    <h2 class="h6 fw-bold mb-0 text-uppercase letter-spacing-1 text-muted">Sales by Payment Channel</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 custom-modern-table">
                        <thead><tr><th class="ps-4">Channel</th><th>Transactions</th><th class="pe-4 text-end">Volume</th></tr></thead>
                        <tbody>
                            <?php foreach ($byMethod as $row): ?>
                                <tr>
                                    <td class="ps-4 fw-semibold text-dark"><i class="bi bi-wallet2 me-1 text-primary"></i> <?= e(str_replace('_', ' ', $row['payment_method'])) ?></td>
                                    <td><span class="badge bg-light text-dark border px-2 py-1 rounded-pill"><?= (int)$row['transactions'] ?></span></td>
                                    <td class="pe-4 text-end fw-bold text-primary"><?= money($row['sales']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$byMethod): ?><tr><td colspan="3" class="text-center text-muted py-5">No payment methods recorded.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Daily Passenger Ridership & Ticket Verification Reports -->
    <div class="row g-4 mt-2">
        <div class="col-lg-5">
            <div class="panel bg-white rounded-4 border shadow-sm overflow-hidden">
                <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50">
                    <h2 class="h6 fw-bold mb-0 text-uppercase letter-spacing-1 text-muted">Daily Passenger Ridership</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 custom-modern-table">
                        <thead>
                            <tr>
                                <th class="ps-4">Travel Date</th>
                                <th>Trips</th>
                                <th>Passengers Rode</th>
                                <th class="pe-4 text-end">Verified</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ridershipByDay as $row): ?>
                                <tr>
                                    <td class="ps-4 fw-semibold text-dark"><?= e(fmt_date($row['travel_day'])) ?></td>
                                    <td><span class="badge bg-light text-dark border px-2 py-1 rounded-pill"><?= (int)$row['trip_count'] ?></span></td>
                                    <td class="fw-bold text-primary"><?= (int)$row['passengers_rode'] ?></td>
                                    <td class="pe-4 text-end"><span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill"><?= (int)$row['verified_tickets'] ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$ridershipByDay): ?>
                                <tr><td colspan="4" class="text-center text-muted py-5">No passenger trips recorded in this date range.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="panel bg-white rounded-4 border shadow-sm overflow-hidden">
                <div class="panel-head p-3 px-4 border-bottom bg-light bg-opacity-50 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="h6 fw-bold mb-0 text-uppercase letter-spacing-1 text-muted">Ticket Verification Status</h2>
                    <div class="d-flex gap-2">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill small">
                            <i class="bi bi-patch-check-fill me-1"></i> <?= (int)$verifySummary['verified'] ?> Verified
                        </span>
                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 rounded-pill small">
                            <i class="bi bi-clock-history me-1"></i> <?= (int)$verifySummary['pending'] ?> Unverified
                        </span>
                    </div>
                </div>
                <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                    <table class="table table-hover align-middle mb-0 custom-modern-table">
                        <thead>
                            <tr>
                                <th class="ps-4">Booking Ref</th>
                                <th>Passenger</th>
                                <th>Route &amp; Date</th>
                                <th>Seats</th>
                                <th class="pe-4 text-end">Verification</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ticketVerifications as $tv): ?>
                                <?php $isVerified = ($tv['booking_status'] === 'CONFIRMED' && $tv['payment_status'] === 'PAID'); ?>
                                <tr>
                                    <td class="ps-4 font-monospace small fw-semibold text-dark"><?= e($tv['booking_reference']) ?></td>
                                    <td class="small fw-medium text-dark"><?= e($tv['passenger_name']) ?></td>
                                    <td class="small text-muted">
                                        <?= e($tv['origin']) ?> &rarr; <?= e($tv['destination']) ?><br>
                                        <span style="font-size: 0.72rem;"><?= e(fmt_datetime($tv['departure_time'])) ?></span>
                                    </td>
                                    <td><span class="badge bg-light text-dark border rounded-pill"><?= (int)$tv['seat_count'] ?></span></td>
                                    <td class="pe-4 text-end">
                                        <?php if ($isVerified): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill small">
                                                <i class="bi bi-patch-check-fill me-1"></i> Verified
                                            </span>
                                        <?php elseif ($tv['booking_status'] === 'CANCELLED'): ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 rounded-pill small">Cancelled</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 rounded-pill small">
                                                <i class="bi bi-hourglass-split me-1"></i> Unverified
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$ticketVerifications): ?>
                                <tr><td colspan="5" class="text-center text-muted py-5">No ticket records found in this date range.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php if (!$errors): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script>
        const chartLabels = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const chartSales = <?= json_encode($chartSales, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const chartBookings = <?= json_encode($chartBookings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const chartFont = "'Plus Jakarta Sans', sans-serif";

        Chart.defaults.font.family = chartFont;
        new Chart(document.getElementById('revenueTrendChart'), {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [{
                    label: 'Paid revenue',
                    data: chartSales,
                    borderColor: '#0E7C66',
                    backgroundColor: 'rgba(14, 124, 102, 0.12)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 3,
                    pointHoverRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return ' ₱' + Number(context.parsed.y).toLocaleString('en-PH', { minimumFractionDigits: 2 });
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (value) {
                                return '₱' + Number(value).toLocaleString('en-PH');
                            }
                        }
                    }
                }
            }
        });

        new Chart(document.getElementById('bookingTrendChart'), {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [{
                    label: 'Bookings',
                    data: chartBookings,
                    borderColor: '#2563EB',
                    backgroundColor: 'rgba(37, 99, 235, 0.12)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 3,
                    pointHoverRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
