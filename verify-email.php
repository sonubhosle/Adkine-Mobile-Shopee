<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notification-service.php';

session_init();

$pendingUserId = (int) ($_SESSION['pending_email_verification_user_id'] ?? 0);
if ($pendingUserId < 1) {
    redirect('/login.php');
}

$user = db_fetch_one(
    "SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.status = 'pending_otp' LIMIT 1",
    [$pendingUserId]
);
if (!$user) {
    unset($_SESSION['pending_email_verification_user_id']);
    set_flash('error', 'Your email verification session is no longer available. Please sign in again.');
    redirect('/login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid security token. Please try again.');
        redirect('/verify-email.php');
    }

    $action = $_POST['action'] ?? 'verify';
    if ($action === 'resend') {
        $recentOtp = db_fetch_one(
            "SELECT id FROM user_otps WHERE user_id = ? AND type = 'registration' AND is_used = 0 AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) ORDER BY id DESC LIMIT 1",
            [$pendingUserId]
        );
        if ($recentOtp) {
            set_flash('error', 'Please wait a minute before requesting another code.');
            redirect('/verify-email.php');
        }

        $code = (string) random_int(100000, 999999);
        db_query("UPDATE user_otps SET is_used = 1 WHERE user_id = ? AND type = 'registration' AND is_used = 0", [$pendingUserId]);
        $registrationOtpId = db_insert(
            "INSERT INTO user_otps (user_id, email, otp_code, type, expires_at) VALUES (?, ?, ?, 'registration', DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            [$pendingUserId, $user['email'], password_hash($code, PASSWORD_DEFAULT), OTP_EXPIRY_MINUTES]
        );

        try {
            deliver_security_otp($user, 'registration', $code, current_language(), false);
            set_flash('success', 'A new verification code has been sent to your email.');
        } catch (RuntimeException $exception) {
            error_log('Registration verification resend failed: ' . $exception->getMessage());
            db_query('UPDATE user_otps SET is_used = 1 WHERE id = ?', [$registrationOtpId]);
            set_flash('error', 'We could not send a new code. Please try again later.');
        }
        redirect('/verify-email.php');
    }

    $code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
    $otp = db_fetch_one(
        "SELECT * FROM user_otps WHERE user_id = ? AND type = 'registration' AND is_used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1",
        [$pendingUserId]
    );
    if (!$otp || (int) $otp['attempts'] >= OTP_MAX_ATTEMPTS) {
        set_flash('error', 'Your verification code expired. Request a new one below.');
        redirect('/verify-email.php');
    }

    if (strlen($code) !== 6 || !password_verify($code, $otp['otp_code'])) {
        db_query('UPDATE user_otps SET attempts = attempts + 1 WHERE id = ?', [(int) $otp['id']]);
        set_flash('error', 'Invalid verification code. Please try again.');
        redirect('/verify-email.php');
    }

    db_transaction(static function () use ($pendingUserId, $otp): void {
        db_query('UPDATE user_otps SET is_used = 1 WHERE id = ?', [(int) $otp['id']]);
        db_query("UPDATE users SET status = 'active', email_verified_at = NOW(), updated_at = NOW() WHERE id = ? AND status = 'pending_otp'", [$pendingUserId]);
    });
    $verifiedUser = db_fetch_one("SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.status = 'active' LIMIT 1", [$pendingUserId]);
    unset($_SESSION['pending_email_verification_user_id']);

    if (!$verifiedUser) {
        set_flash('error', 'We could not verify your account. Please sign in again.');
        redirect('/login.php');
    }

    login_user($verifiedUser);
    set_flash('success', 'Your email has been verified. Welcome to ' . setting('site_name', 'Adkine Mobile Shopee') . '.');
    redirect('/index.php');
}

$pageTitle = 'Verify Email';
$minimal = true;
require_once __DIR__ . '/includes/auth-header.php';
?>
<div class="space-y-5">
    <div class="text-center">
        <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700"><i data-lucide="mail-check" class="h-6 w-6"></i></div>
        <h2 class="text-2xl font-bold tracking-tight text-slate-900">Verify your email</h2>
        <p class="mt-2 text-sm leading-6 text-slate-500">Enter the 6-digit code sent to</p>
        <p class="mt-1 break-all text-sm font-semibold text-slate-700"><?= e($user['email']) ?></p>
    </div>

    <form action="<?= url('/verify-email.php') ?>" method="POST" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verify">
        <div>
            <label for="code" class="mb-2 block text-center text-xs font-bold uppercase tracking-wider text-slate-600">Verification code</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus class="auth-input mx-auto block w-52 rounded-xl border border-slate-200 bg-white px-4 py-3 text-center text-2xl font-bold tracking-[0.45em] text-slate-900" placeholder="000000">
        </div>
        <p class="text-center text-xs text-slate-400">The code expires in <?= (int) OTP_EXPIRY_MINUTES ?> minutes.</p>
        <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-blue-500/25">Verify email</button>
    </form>

    <form action="<?= url('/verify-email.php') ?>" method="POST" class="text-center">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="text-xs font-semibold text-blue-600 hover:underline">Didn't receive a code? Resend it</button>
    </form>
    <p class="text-center text-xs text-slate-500"><a href="<?= url('/login.php') ?>" class="font-semibold text-blue-600 hover:underline">Back to sign in</a></p>
</div>
<?php require_once __DIR__ . '/includes/auth-footer.php'; ?>
