<?php
/** includes/navbar.php  Top menu for passenger and public pages. */
$user = current_user();
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$initials = 'U';
$unreadNotifCount = 0;
$passengerNotifications = [];

if ($user && !empty($user['name'])) {
    $parts = preg_split('/\s+/', trim($user['name']));
    $initials = strtoupper(substr($parts[0] ?? '', 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
    
    // Check for unread notifications count
    try {
        $notifStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND read_at IS NULL');
        $notifStmt->execute([':uid' => (int)$user['id']]);
        $unreadNotifCount = (int)$notifStmt->fetchColumn();
        if ($user['role'] === 'PASSENGER') {
            $notifStmt = $pdo->prepare(
                'SELECT notification_id, title, message, link, created_at, read_at
                 FROM notifications WHERE user_id = :uid
                 ORDER BY created_at DESC, notification_id DESC LIMIT 8'
            );
            $notifStmt->execute([':uid' => (int)$user['id']]);
            $passengerNotifications = $notifStmt->fetchAll();
        }
    } catch (Throwable) {
        $unreadNotifCount = 0;
        $passengerNotifications = [];
    }
}
?>
<nav class="navbar navbar-expand-lg site-nav sticky-top">
    <div class="container">
        <a class="navbar-brand brand-mark d-flex align-items-center gap-2" href="<?= url('index.php') ?>">
            <span class="brand-icon-wrapper">
                <i class="bi bi-bus-front-fill"></i>
            </span>
            <span class="brand-text">
                <?= e(APP_NAME) ?>
                <span class="brand-tag">Express</span>
            </span>
        </a>
        <button class="navbar-toggler border-0 p-2" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3 gap-lg-1">
                <?php if ($user && $user['role'] === 'PASSENGER'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentScript === 'dashboard.php' ? 'active' : '' ?>" href="<?= url('passenger/dashboard.php') ?>">
                            <i class="bi bi-grid-1x2 me-1 text-muted"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= in_array($currentScript, ['my_bookings.php', 'booking_history.php'], true) ? 'active' : '' ?>" href="<?= url('passenger/my_bookings.php') ?>">
                            <i class="bi bi-ticket-perforated me-1 text-muted"></i> My Bookings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentScript === 'profile.php' ? 'active' : '' ?>" href="<?= url('passenger/profile.php') ?>">
                            <i class="bi bi-person-gear me-1 text-muted"></i> Profile
                        </a>
                    </li>
                <?php elseif ($user && in_array($user['role'], ['ADMIN', 'SUPER_ADMIN'], true)): ?>
                    <li class="nav-item">
                        <a class="nav-link text-primary fw-semibold" href="<?= url('admin/dashboard.php') ?>">
                            <i class="bi bi-speedometer2 me-1"></i> Admin Portal
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentScript === 'index.php' ? 'active' : '' ?>" href="<?= url('index.php') ?>">
                            <i class="bi bi-search me-1 text-muted"></i> Search Trips
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('index.php#how-it-works') ?>">
                            <i class="bi bi-info-circle me-1 text-muted"></i> How It Works
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                <?php if ($user): ?>
                    <?php if ($user['role'] === 'PASSENGER'): ?>
                        <div class="dropdown">
                            <button class="passenger-notification-toggle btn btn-link position-relative p-2 text-decoration-none" id="passengerNotificationsDropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications<?= $unreadNotifCount > 0 ? ', ' . $unreadNotifCount . ' unread' : '' ?>" title="Notifications">
                                <i class="bi bi-bell" aria-hidden="true"></i>
                                <?php if ($unreadNotifCount > 0): ?>
                                    <span class="badge rounded-pill bg-danger passenger-notification-count">
                                        <?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?>
                                    </span>
                                <?php endif; ?>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end passenger-notification-menu shadow-sm border-0" aria-labelledby="passengerNotificationsDropdown">
                                <li class="dropdown-header d-flex align-items-center justify-content-between">
                                    <span class="fw-semibold text-dark">Recent notifications</span>
                                    <?php if ($unreadNotifCount > 0): ?>
                                        <span class="badge bg-danger rounded-pill"><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?> new</span>
                                    <?php endif; ?>
                                </li>
                                <?php if ($passengerNotifications): ?>
                                    <?php foreach ($passengerNotifications as $notification): ?>
                                        <li>
                                            <form method="post" action="<?= url('actions/open_passenger_notification.php') ?>" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="notification_id" value="<?= (int)$notification['notification_id'] ?>">
                                                <button type="submit" class="dropdown-item passenger-notification-item <?= $notification['read_at'] === null ? 'unread' : '' ?>">
                                                    <span class="d-flex align-items-start justify-content-between gap-2">
                                                        <span class="passenger-notification-title"><?= e($notification['title']) ?></span>
                                                        <?php if ($notification['read_at'] === null): ?>
                                                            <span class="passenger-notification-dot" aria-label="Unread"></span>
                                                        <?php endif; ?>
                                                    </span>
                                                    <span class="passenger-notification-message"><?= e($notification['message']) ?></span>
                                                    <span class="passenger-notification-date"><?= e(fmt_datetime($notification['created_at'])) ?></span>
                                                </button>
                                            </form>
                                        </li>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <li class="px-3 py-4 text-center text-muted small">
                                        <i class="bi bi-bell-slash d-block fs-4 mb-2"></i>
                                        You're all caught up.
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <div class="dropdown">
                        <button class="user-pill-btn dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="user-avatar-circle"><?= e($initials) ?></span>
                            <span class="d-none d-sm-inline-block text-start">
                                <span class="d-block fw-semibold text-truncate user-name-label"><?= e($user['name']) ?></span>
                                <span class="d-block text-muted small user-role-label"><?= e(ucfirst(strtolower(str_replace('_', ' ', $user['role'])))) ?></span>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 user-dropdown-menu">
                            <li class="px-3 py-2 border-bottom d-sm-none">
                                <span class="fw-semibold d-block"><?= e($user['name']) ?></span>
                                <span class="text-muted small"><?= e($user['role']) ?></span>
                            </li>
                            <?php if ($user['role'] !== 'PASSENGER'): ?>
                                <li>
                                    <a class="dropdown-item py-2 d-flex align-items-center justify-content-between" href="<?= url('admin/notifications/index.php') ?>">
                                        <span><i class="bi bi-bell me-2 text-primary"></i> Notifications &amp; Alerts</span>
                                        <?php if ($unreadNotifCount > 0): ?>
                                            <span class="badge bg-danger rounded-pill"><?= $unreadNotifCount ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <?php if (!in_array($user['role'] ?? '', ['ADMIN', 'SUPER_ADMIN'], true)): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="post" action="<?= url('auth/logout.php') ?>" class="m-0 px-2 py-1">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger w-100 d-flex align-items-center justify-content-center gap-1">
                                            <i class="bi bi-box-arrow-right"></i> Log out
                                        </button>
                                    </form>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="<?= url('auth/login.php') ?>" class="btn btn-outline-dark btn-sm rounded-pill px-3 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1 text-primary"></i> Sign In
                    </a>
                    <a href="<?= url('auth/register.php') ?>" class="btn btn-primary btn-sm rounded-pill px-3 shadow-sm fw-semibold">
                        <i class="bi bi-person-plus me-1"></i> Register
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
