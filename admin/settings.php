<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('ADMIN');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = :id AND role IN ('ADMIN', 'SUPER_ADMIN')");
        $stmt->execute([':id' => $_SESSION['user_id']]);
        $hash = $stmt->fetchColumn();
        if (!$hash || !password_verify($current, $hash)) {
            $errors[] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $errors[] = 'New password must be at least 8 characters with a letter and a number.';
        }
        if ($new !== $confirm) {
            $errors[] = 'The new passwords do not match.';
        }
        if (!$errors) {
            $stmt = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE user_id = :id AND role IN ('ADMIN', 'SUPER_ADMIN')");
            $stmt->execute([':hash' => password_hash($new, PASSWORD_DEFAULT), ':id' => $_SESSION['user_id']]);
            session_regenerate_id(true);
            set_flash('success', 'Administrator password changed.');
            redirect('admin/settings.php');
        }
    }
}

$pageTitle = 'Account settings';
$layout = 'admin';
$activePage = 'settings';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <h1 class="h3 fw-bold mb-1 text-dark">Account Settings</h1>
    <p class="text-muted small mb-0">Update your administrator security credentials and sign-in password.</p>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger py-2 border-0 shadow-sm small mb-4">
        <ul class="mb-0 ps-3"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="row g-4 align-items-start">
    <div class="col-lg-7">
        <form method="post" class="panel bg-white p-4 rounded-4 border shadow-sm" novalidate>
            <?= csrf_field() ?>
            <div class="d-flex align-items-center gap-2 mb-3 pb-2 border-bottom">
                <span class="stat-icon-wrapper bg-primary-subtle text-primary"><i class="bi bi-shield-lock"></i></span>
                <h2 class="h5 fw-bold mb-0 text-dark">Change Password</h2>
            </div>

            <div class="mb-3">
                <label for="current_password" class="form-label small fw-semibold">Current password</label>
                <div class="input-group">
                    <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    <button class="btn btn-outline-secondary" type="button" data-password-toggle="current_password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
            </div>

            <div class="mb-3">
                <label for="new_password" class="form-label small fw-semibold">New password</label>
                <div class="input-group">
                    <input class="form-control" type="password" id="new_password" name="new_password" autocomplete="new-password" required>
                    <button class="btn btn-outline-secondary" type="button" data-password-toggle="new_password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
                <div class="form-text" style="font-size:0.75rem;">At least 8 characters, with a letter and a number.</div>
            </div>

            <div class="mb-4">
                <label for="confirm_password" class="form-label small fw-semibold">Confirm new password</label>
                <div class="input-group">
                    <input class="form-control" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                    <button class="btn btn-outline-secondary" type="button" data-password-toggle="confirm_password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
            </div>

            <button class="btn btn-primary rounded-pill shadow-sm px-4" type="submit">
                <i class="bi bi-check2 me-1"></i> Update Password
            </button>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="panel bg-white p-4 rounded-4 border shadow-sm">
            <div class="d-flex align-items-center gap-2 mb-3 pb-2 border-bottom">
                <span class="stat-icon-wrapper bg-success-subtle text-success"><i class="bi bi-person-badge"></i></span>
                <h2 class="h5 fw-bold mb-0 text-dark">Admin Profile</h2>
            </div>
            <div class="d-flex flex-column gap-2 small mb-3">
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="text-muted">Signed in as</span>
                    <strong class="text-dark"><?= e($_SESSION['full_name'] ?? 'Administrator') ?></strong>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="text-muted">Role</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill"><?= e($_SESSION['role'] ?? 'ADMIN') ?></span>
                </div>
            </div>
            <div class="p-3 bg-light rounded-3 border small text-muted">
                <div class="fw-semibold text-dark mb-1"><i class="bi bi-info-circle text-primary me-1"></i> Password Guidelines</div>
                <ul class="mb-0 ps-3">
                    <li>Use at least 8 characters.</li>
                    <li>Include both letters and numbers.</li>
                    <li>Avoid reusing passwords from other sites.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
