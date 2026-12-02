<?php
/**
 * MobileShopFlat — Admin Staff Create
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

session_init();
require_role('admin', 'manager');

// Load assignable staff roles directly from database (excludes customer)
$availableRoles = db_fetch_all("SELECT id, slug, name, description FROM roles WHERE slug != 'customer' ORDER BY id ASC");
$validRoleSlugs = array_column($availableRoles, 'slug');

$errors  = [];
$preRole = trim((string)($_GET['role'] ?? 'technician'));
if (!in_array($preRole, $validRoleSlugs, true)) {
    $preRole = $validRoleSlugs[0] ?? 'technician';
}
$old = ['name' => '', 'email' => '', 'phone' => '', 'role' => $preRole];

// ── POST: Create staff member ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name     = trim((string)($_POST['name']     ?? ''));
    $email    = strtolower(trim((string)($_POST['email']    ?? '')));
    $phone    = trim((string)($_POST['phone']    ?? ''));
    $role     = trim((string)($_POST['role']     ?? ''));
    $password = (string)($_POST['password']  ?? '');
    $confirm  = (string)($_POST['confirm']   ?? '');

    $old = compact('name', 'email', 'phone', 'role');

    if ($name === '') {
        $errors['name'] = 'Full name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'A valid email address is required.';
    }
    if (!in_array($role, $validRoleSlugs, true)) {
        $errors['role'] = 'Please select a valid role.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters.';
    }
    if ($password !== $confirm) {
        $errors['confirm'] = 'Passwords do not match.';
    }

    if (!isset($errors['email'])) {
        $exists = db_fetch_value("SELECT id FROM users WHERE email = ?", [$email]);
        if ($exists) {
            $errors['email'] = 'This email is already registered.';
        }
    }

    if (empty($errors)) {
        $roleId = (int)db_fetch_value("SELECT id FROM roles WHERE slug = ?", [$role]);
        $hash   = password_hash($password, PASSWORD_DEFAULT);
        db_insert(
            "INSERT INTO users (full_name, email, phone, password_hash, role_id, status, email_verified_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 'active', NOW(), NOW(), NOW())",
            [$name, $email, $phone, $hash, $roleId]
        );

        set_flash('success', "Staff member \"{$name}\" created successfully.");
        redirect(url('/admin/staff.php'));
    }

    set_flash('error', 'Please fix the errors below.');
}

$pageTitle = 'Add Staff Member';
require_once __DIR__ . '/../includes/admin-header.php';

$roleMetaMap = [
    'admin'          => ['dot' => '#7c3aed', 'bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe', 'icon' => 'shield-check'],
    'manager'        => ['dot' => '#2563eb', 'bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'icon' => 'briefcase'],
    'technician'     => ['dot' => '#059669', 'bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'icon' => 'wrench'],
    'delivery_agent' => ['dot' => '#4f46e5', 'bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'icon' => 'truck'],
];

$selectedRoleObj = null;
foreach ($availableRoles as $rObj) {
    if ($rObj['slug'] === $old['role']) {
        $selectedRoleObj = $rObj;
        break;
    }
}
$selectedRoleSlug = $selectedRoleObj['slug'] ?? ($availableRoles[0]['slug'] ?? 'technician');
$selectedRoleName = $selectedRoleObj['name'] ?? ucfirst(str_replace('_', ' ', $selectedRoleSlug));
$selectedRoleMeta = $roleMetaMap[$selectedRoleSlug] ?? ['dot' => '#4f46e5', 'bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'icon' => 'user'];
?>

<style>
    .staff-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .staff-card-header {
        padding: 16px 22px;
        border-bottom: 1px solid #f1f5f9;
        background: #f8fafc;
        border-radius: 16px 16px 0 0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .staff-input {
        width: 100%;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 13px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
        transition: border-color 150ms ease, box-shadow 150ms ease;
    }
    .staff-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .staff-input.is-error {
        border-color: #f43f5e;
        background: #fff1f2;
    }
    .staff-select {
        position: relative;
        width: 100%;
    }
    .staff-select-trigger {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 14px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        text-align: left;
        cursor: pointer;
        transition: border-color 150ms ease, box-shadow 150ms ease, background-color 150ms ease;
    }
    .staff-select-trigger:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .staff-select.is-open .staff-select-trigger,
    .staff-select-trigger:focus-visible {
        outline: none;
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
        background: #ffffff;
    }
    .staff-select-chevron {
        width: 16px;
        height: 16px;
        color: #64748b;
        transition: transform 180ms ease;
        flex-shrink: 0;
    }
    .staff-select.is-open .staff-select-chevron {
        transform: rotate(180deg);
        color: #4f46e5;
    }
    .staff-select-menu {
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 18px 36px -8px rgba(15, 23, 42, 0.18), 0 6px 14px -4px rgba(15, 23, 42, 0.08);
        padding: 6px;
        display: none;
    }
    .staff-select.is-open .staff-select-menu {
        display: block;
    }
    .staff-select-option {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 10px;
        text-align: left;
        background: transparent;
        border: none;
        cursor: pointer;
        transition: background-color 120ms ease;
    }
    .staff-select-option:hover {
        background: #f1f5f9;
    }
    .staff-select-option.is-selected {
        background: #eef2ff;
    }
    .staff-select-check {
        width: 16px;
        height: 16px;
        color: #4f46e5;
        opacity: 0;
        flex-shrink: 0;
    }
    .staff-select-option.is-selected .staff-select-check {
        opacity: 1;
    }
    .role-guide-item {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px;
        transition: border-color 150ms ease, background-color 150ms ease;
    }
    .role-guide-item.is-active {
        border-color: #6366f1;
        background: #eef2ff;
    }
</style>

<div class="mx-auto max-w-5xl space-y-6 pb-8">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <a href="<?= url('/admin/staff.php') ?>" title="Back to Staff"
               class="inline-flex items-center justify-center w-10 h-10 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 shadow-xs transition shrink-0">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <div>
                <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-indigo-600">
                    <span>Administration</span>
                    <span>&bull;</span>
                    <span>Team Access</span>
                </div>
                <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Add Staff Member</h1>
                <p class="text-sm text-slate-500 mt-0.5">Provision an active account with role-based ERP or portal access.</p>
            </div>
        </div>

        <a href="<?= url('/admin/staff.php') ?>"
           class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs transition self-start sm:self-auto">
            <i data-lucide="users" class="w-4 h-4 text-indigo-600"></i>
            <span>View All Staff</span>
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- Main Form (8 cols) -->
        <div class="lg:col-span-8">
            <form method="POST" action="<?= url('/admin/staff-create.php') ?>" class="staff-card">
                <?= csrf_field() ?>
                <input type="hidden" name="role" id="roleHiddenInput" value="<?= e($selectedRoleSlug) ?>">

                <div class="staff-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="user-plus" class="w-4 h-4 text-indigo-600"></i>
                        <span>Account &amp; Role Details</span>
                    </h2>
                    <span class="text-[11px] font-semibold text-slate-500">All <span class="text-rose-500">*</span> fields required</span>
                </div>

                <div class="p-6 space-y-5">
                    <!-- Full Name & Phone -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                Full Name <span class="text-rose-500">*</span>
                            </label>
                            <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" required
                                   placeholder="e.g. Rahul Deshmukh"
                                   class="staff-input <?= isset($errors['name']) ? 'is-error' : '' ?>">
                            <?php if (isset($errors['name'])): ?>
                                <p class="mt-1 text-xs font-medium text-rose-600"><?= e($errors['name']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label for="phone" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                Phone Number
                            </label>
                            <input type="text" id="phone" name="phone" value="<?= e($old['phone']) ?>"
                                   placeholder="+91 9876543210"
                                   class="staff-input">
                        </div>
                    </div>

                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Email Address <span class="text-rose-500">*</span>
                        </label>
                        <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" required
                               placeholder="staff@mobileshop.com"
                               class="staff-input <?= isset($errors['email']) ? 'is-error' : '' ?>">
                        <?php if (isset($errors['email'])): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($errors['email']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Custom Role Dropdown -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Assigned Role <span class="text-rose-500">*</span>
                        </label>

                        <div class="staff-select" id="roleDropdown">
                            <button type="button" class="staff-select-trigger <?= isset($errors['role']) ? 'border-rose-400' : '' ?>" aria-haspopup="listbox" aria-expanded="false">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" data-role-dot style="background:<?= e($selectedRoleMeta['dot']) ?>;"></span>
                                    <span class="truncate" data-role-label><?= e($selectedRoleName) ?></span>
                                </span>
                                <i data-lucide="chevron-down" class="staff-select-chevron"></i>
                            </button>

                            <div class="staff-select-menu" role="listbox">
                                <?php foreach ($availableRoles as $rItem):
                                    $rSlug = $rItem['slug'];
                                    $rMeta = $roleMetaMap[$rSlug] ?? ['dot' => '#4f46e5', 'bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'icon' => 'user'];
                                    $isSel = ($selectedRoleSlug === $rSlug);
                                ?>
                                    <button type="button"
                                            role="option"
                                            aria-selected="<?= $isSel ? 'true' : 'false' ?>"
                                            class="staff-select-option <?= $isSel ? 'is-selected' : '' ?>"
                                            data-value="<?= e($rSlug) ?>"
                                            data-label="<?= e($rItem['name']) ?>"
                                            data-dot="<?= e($rMeta['dot']) ?>">
                                        <span class="flex items-start gap-2.5 min-w-0">
                                            <span class="w-2.5 h-2.5 rounded-full mt-1.5 shrink-0" style="background:<?= e($rMeta['dot']) ?>;"></span>
                                            <span class="min-w-0">
                                                <span class="block text-xs font-bold text-slate-900"><?= e($rItem['name']) ?></span>
                                                <?php if (!empty($rItem['description'])): ?>
                                                    <span class="block text-[11px] text-slate-500"><?= e($rItem['description']) ?></span>
                                                <?php endif; ?>
                                            </span>
                                        </span>
                                        <i data-lucide="check" class="staff-select-check"></i>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if (isset($errors['role'])): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($errors['role']) ?></p>
                        <?php endif; ?>
                    </div>

                    <hr class="border-slate-100">

                    <!-- Password & Confirm -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="password" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                Password <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="password" id="password" name="password" required minlength="8"
                                       placeholder="Min. 8 characters"
                                       class="staff-input pr-10 <?= isset($errors['password']) ? 'is-error' : '' ?>">
                                <button type="button" onclick="toggleStaffPwd('password', this)"
                                        class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-700" aria-label="Toggle password visibility">
                                    <i data-lucide="eye" class="w-4 h-4"></i>
                                </button>
                            </div>
                            <?php if (isset($errors['password'])): ?>
                                <p class="mt-1 text-xs font-medium text-rose-600"><?= e($errors['password']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label for="confirm" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                Confirm Password <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="password" id="confirm" name="confirm" required minlength="8"
                                       placeholder="Re-enter password"
                                       class="staff-input pr-10 <?= isset($errors['confirm']) ? 'is-error' : '' ?>">
                                <button type="button" onclick="toggleStaffPwd('confirm', this)"
                                        class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-700" aria-label="Toggle confirm password visibility">
                                    <i data-lucide="eye" class="w-4 h-4"></i>
                                </button>
                            </div>
                            <?php if (isset($errors['confirm'])): ?>
                                <p class="mt-1 text-xs font-medium text-rose-600"><?= e($errors['confirm']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Footer Actions -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 rounded-b-2xl flex items-center justify-between gap-3">
                    <a href="<?= url('/admin/staff.php') ?>"
                       class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 transition">
                        Cancel
                    </a>
                    <button type="submit"
                            class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold text-white shadow-xs transition">
                        <i data-lucide="user-check" class="w-4 h-4"></i>
                        <span>Create Staff Member</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Right Sidebar: Role Access Guide (4 cols) -->
        <div class="lg:col-span-4 space-y-4">
            <div class="staff-card overflow-hidden">
                <div class="staff-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="shield" class="w-4 h-4 text-indigo-600"></i>
                        <span>Role Access Guide</span>
                    </h2>
                </div>
                <div class="p-4 space-y-3">
                    <?php foreach ($availableRoles as $rItem):
                        $rSlug = $rItem['slug'];
                        $rMeta = $roleMetaMap[$rSlug] ?? ['dot' => '#4f46e5', 'bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'icon' => 'user'];
                        $isSel = ($selectedRoleSlug === $rSlug);
                    ?>
                        <div class="role-guide-item <?= $isSel ? 'is-active' : '' ?>" data-role-guide="<?= e($rSlug) ?>">
                            <div class="flex items-center gap-2.5">
                                <span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0"
                                      style="background:<?= e($rMeta['bg']) ?>; color:<?= e($rMeta['text']) ?>;">
                                    <i data-lucide="<?= e($rMeta['icon']) ?>" class="w-4 h-4"></i>
                                </span>
                                <span class="text-xs font-bold text-slate-900"><?= e($rItem['name']) ?></span>
                            </div>
                            <?php if (!empty($rItem['description'])): ?>
                                <p class="text-[11px] text-slate-600 mt-1.5 leading-relaxed"><?= e($rItem['description']) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function toggleStaffPwd(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    const icon = btn.querySelector('i');
    if (icon) {
        icon.setAttribute('data-lucide', isHidden ? 'eye-off' : 'eye');
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const dropdown = document.getElementById('roleDropdown');
    const hiddenInput = document.getElementById('roleHiddenInput');
    if (dropdown && hiddenInput) {
        const trigger = dropdown.querySelector('.staff-select-trigger');
        const options = dropdown.querySelectorAll('.staff-select-option');
        const guides  = document.querySelectorAll('[data-role-guide]');

        trigger.addEventListener('click', function(e) {
            e.stopPropagation();
            const open = dropdown.classList.toggle('is-open');
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        options.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.stopPropagation();
                const val   = this.getAttribute('data-value');
                const label = this.getAttribute('data-label');
                const dot   = this.getAttribute('data-dot');

                hiddenInput.value = val;
                const labelEl = trigger.querySelector('[data-role-label]');
                const dotEl   = trigger.querySelector('[data-role-dot]');
                if (labelEl) labelEl.textContent = label;
                if (dotEl && dot) dotEl.style.background = dot;

                options.forEach(o => {
                    o.classList.remove('is-selected');
                    o.setAttribute('aria-selected', 'false');
                });
                this.classList.add('is-selected');
                this.setAttribute('aria-selected', 'true');

                guides.forEach(g => {
                    g.classList.toggle('is-active', g.getAttribute('data-role-guide') === val);
                });

                dropdown.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('click', function() {
            dropdown.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                dropdown.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            }
        });
    }

    if (typeof lucide !== 'undefined') lucide.createIcons();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
