<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('PASSENGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('passenger/dashboard.php');
}

if (!csrf_verify()) {
    set_flash('danger', 'Your session expired. Please try again.');
    redirect('passenger/dashboard.php');
}

$notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
if (!$notificationId) {
    set_flash('warning', 'That notification could not be opened.');
    redirect('passenger/dashboard.php');
}

$uid = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare(
    'SELECT link FROM notifications WHERE notification_id = :id AND user_id = :uid'
);
$stmt->execute([':id' => $notificationId, ':uid' => $uid]);
$notification = $stmt->fetch();

if (!$notification) {
    set_flash('warning', 'That notification could not be found.');
    redirect('passenger/dashboard.php');
}

$stmt = $pdo->prepare(
    'UPDATE notifications SET read_at = NOW()
     WHERE notification_id = :id AND user_id = :uid AND read_at IS NULL'
);
$stmt->execute([':id' => $notificationId, ':uid' => $uid]);

$link = $notification['link'] ?? '';
if (
    is_string($link)
    && str_starts_with($link, 'passenger/')
    && !str_contains($link, '..')
    && !str_contains($link, '\\')
    && !preg_match('/[\r\n]/', $link)
) {
    redirect($link);
}

redirect('passenger/dashboard.php');
