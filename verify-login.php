<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

session_init();
$pendingUserId = (int) ($_SESSION['pending_2fa_user_id'] ?? 0);
if ($pendingUserId < 1) {
    redirect('/login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid security token. Please try again.');
        redirect('/verify-login.php');
    }
    $code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
    $otp = db_fetch_one("SELECT * FROM user_otps WHERE user_id = ? AND type = 'login' AND is_used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1", [$pendingUserId]);
    if (!$otp || (int) $otp['attempts'] >= OTP_MAX_ATTEMPTS) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_return']);
        set_flash('error', 'Your verification session expired. Please sign in again.');
        redirect('/login.php');
    }
    if (strlen($code) !== 6 || !password_verify($code, $otp['otp_code'])) {
        db_query('UPDATE user_otps SET attempts = attempts + 1 WHERE id = ?', [(int) $otp['id']]);
        set_flash('error', 'Invalid verification code. Please try again.');
        redirect('/verify-login.php');
    }
    db_query('UPDATE user_otps SET is_used = 1 WHERE id = ?', [(int) $otp['id']]);
    $user = db_fetch_one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.status = \'active\' LIMIT 1', [$pendingUserId]);
    if (!$user) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_return']);
        set_flash('error', 'Your account is no longer active.');
        redirect('/login.php');
    }
    $returnUrl = $_SESSION['pending_2fa_return'] ?? '';
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_return']);
    login_user($user);
    if (is_string($returnUrl) && str_starts_with($returnUrl, '/')) {
        redirect($returnUrl);
    }
    if (in_array($user['role_slug'], ['admin', 'manager'], true)) {
        redirect('/admin/index.php');
    }
    if ($user['role_slug'] === 'technician') {
        redirect('/technician/index.php');
    }
    redirect('/index.php');
}

$pageTitle = 'Verify Sign In';
$minimal = true;
require_once __DIR__ . '/includes/auth-header.php';
?>
<div class="space-y-5">
    <div class="text-center">
        <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700"><i data-lucide="shield-check" class="h-6 w-6"></i></div>
        <h2 class="text-2xl font-bold tracking-tight text-slate-900">Verify your sign-in</h2>
        <p class="mt-2 text-sm leading-6 text-slate-500">Enter the 6-digit code sent to your email. If SMS is enabled, it was also sent to your mobile number.</p>
    </div>
    <form action="<?= url('/verify-login.php') ?>" method="POST" class="space-y-4">
        <?= csrf_field() ?>
        <div><label for="code" class="block text-center text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Verification code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus class="auth-input mx-auto block w-52 rounded-xl border border-slate-200 bg-white px-4 py-3 text-center text-2xl font-bold tracking-[0.45em] text-slate-900" placeholder="000000"></div>
        <p class="text-center text-xs text-slate-400">The code expires in <?= (int) OTP_EXPIRY_MINUTES ?> minutes.</p>
        <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-blue-500/25">Verify and sign in</button>
    </form>
    <p class="text-center text-xs text-slate-500"><a href="<?= url('/login.php') ?>" class="font-semibold text-blue-600 hover:underline">Use a different account</a></p>
</div>
<?php require_once __DIR__ . '/includes/auth-footer.php'; ?>
