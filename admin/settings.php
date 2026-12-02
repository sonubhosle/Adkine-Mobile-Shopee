<?php
/**
 * MobileShopFlat — Admin Settings
 */

require_once __DIR__ . '/../includes/admin-header.php';

// ── Load all settings grouped ─────────────────────────────────────────────────
$rows = db_fetch_all(
    "SELECT setting_key AS `key`, setting_value AS `value`, setting_group AS `group`
     FROM settings
     ORDER BY FIELD(setting_group, 'general', 'tax', 'repair', 'payment', 'mail', 'sms', 'email', 'inventory', 'social'), setting_key"
);

$settings = [];
foreach ($rows as $row) {
    $settings[$row['group']][] = $row;
}

// Group display metadata
$groupMeta = [
    'general' => [
        'label' => 'General Store',
        'desc'  => 'Brand identity, contact info, currency & GSTIN',
        'icon'  => 'store',
        'bg'    => '#eef2ff',
        'color' => '#4f46e5',
    ],
    'tax' => [
        'label' => 'Tax & GST',
        'desc'  => 'GST, CGST & SGST rates applied to orders & POS',
        'icon'  => 'percent',
        'bg'    => '#ecfdf5',
        'color' => '#059669',
    ],
    'repair' => [
        'label' => 'Repair Service',
        'desc'  => 'Standard diagnosis & doorstep pickup charges',
        'icon'  => 'wrench',
        'bg'    => '#ecfeff',
        'color' => '#0891b2',
    ],
    'payment' => [
        'label' => 'Payment Gateways',
        'desc'  => 'Razorpay API keys & checkout payment methods',
        'icon'  => 'credit-card',
        'bg'    => '#f0fdf4',
        'color' => '#16a34a',
    ],
    'mail' => [
        'label' => 'Email / SMTP',
        'desc'  => 'Outgoing SMTP server for OTPs & order alerts',
        'icon'  => 'mail',
        'bg'    => '#eff6ff',
        'color' => '#2563eb',
    ],
    'sms' => [
        'label' => 'SMS Gateway',
        'desc'  => 'Fast2SMS / HTTP SMS delivery for OTPs & updates',
        'icon'  => 'message-square',
        'bg'    => '#f5f3ff',
        'color' => '#7c3aed',
    ],
    'email' => [
        'label' => 'Email / SMTP',
        'desc'  => 'Outgoing SMTP server & sender configuration',
        'icon'  => 'mail',
        'bg'    => '#eff6ff',
        'color' => '#2563eb',
    ],
    'inventory' => [
        'label' => 'Inventory',
        'desc'  => 'Stock thresholds & warehouse alerts',
        'icon'  => 'boxes',
        'bg'    => '#fffbeb',
        'color' => '#d97706',
    ],
    'social' => [
        'label' => 'Social Media',
        'desc'  => 'Public storefront social profile links',
        'icon'  => 'share-2',
        'bg'    => '#f5f3ff',
        'color' => '#7c3aed',
    ],
];

$keyDescriptions = [
    'site_name'         => 'Displayed in storefront header, emails, and tax invoices.',
    'site_tagline'      => 'Short subtitle used in page titles and SEO metadata.',
    'site_email'        => 'Primary customer support & store contact email.',
    'site_phone'        => 'Customer care phone number shown on storefront & invoices.',
    'store_address'     => 'Full physical showroom address printed on invoices.',
    'store_gstin'       => '15-character GST Identification Number for tax invoices.',
    'currency_code'     => 'ISO 4217 currency code (e.g. INR).',
    'currency_symbol'   => 'Currency symbol prefixed to all prices (e.g. ₹).',
    'gst_rate_percent'  => 'Total GST percentage applied to taxable items.',
    'cgst_rate_percent' => 'Central GST split percentage.',
    'sgst_rate_percent' => 'State GST split percentage.',
    'diagnosis_fee'     => 'Default device inspection fee in store currency.',
    'pickup_charge'     => 'Doorstep pickup & delivery charge for repair bookings.',
    'razorpay_key_id'         => 'Public Razorpay Key ID (rzp_test_... or rzp_live_...).',
    'razorpay_key_secret'     => 'Private Razorpay Key Secret for payment signature verification.',
    'razorpay_webhook_secret' => 'Webhook signing secret configured in your Razorpay Dashboard.',
    'mail_driver'             => 'Email transport driver (smtp to send live emails).',
    'smtp_host'               => 'Outgoing mail server hostname (e.g. smtp.gmail.com).',
    'smtp_port'               => 'SMTP port (587 for TLS, 465 for SSL).',
    'smtp_encryption'         => 'Transport security protocol used when connecting to SMTP.',
    'smtp_username'           => 'SMTP authentication username or email address.',
    'smtp_password'           => 'SMTP password or Gmail App Password.',
    'smtp_from_email'         => 'Verified From email address used on outgoing messages.',
    'mail_from_name'          => 'Sender display name on outgoing customer emails.',
    'sms_driver'              => 'HTTP sends live SMS; Log writes messages to PHP error log only.',
    'sms_provider'            => 'SMS provider format (Fast2SMS or generic Bearer JSON gateway).',
    'sms_gateway_url'         => 'HTTPS endpoint URL for your SMS gateway API.',
    'sms_api_key'             => 'Secret API key / authorization token for SMS gateway.',
    'sms_sender_id'           => 'Sender ID or store name displayed on SMS alerts.',
];

function isSensitiveSetting(string $key): bool
{
    return (bool)preg_match('/secret|password|pass|token|api[_-]?key/i', $key);
}

function humanizeSettingKey(string $key): string
{
    $custom = [
        'store_gstin'       => 'Store GSTIN',
        'gst_rate_percent'  => 'GST Rate (%)',
        'cgst_rate_percent' => 'CGST Rate (%)',
        'sgst_rate_percent' => 'SGST Rate (%)',
        'smtp_host'         => 'SMTP Host',
        'smtp_port'         => 'SMTP Port',
        'smtp_encryption'   => 'SMTP Encryption',
        'smtp_username'     => 'SMTP Username',
        'smtp_password'     => 'SMTP Password',
        'razorpay_key_id'         => 'Razorpay Key ID',
        'razorpay_key_secret'     => 'Razorpay Key Secret',
        'razorpay_webhook_secret' => 'Razorpay Webhook Secret',
        'smtp_from_email'         => 'SMTP From Email',
        'sms_driver'              => 'SMS Driver',
        'sms_provider'            => 'SMS Provider',
        'sms_gateway_url'         => 'SMS Gateway URL',
        'sms_api_key'             => 'SMS API Key',
        'sms_sender_id'           => 'SMS Sender ID',
    ];
    return $custom[$key] ?? ucwords(str_replace(['_', '-'], ' ', $key));
}

$activeGroup = (string)($_GET['tab'] ?? array_key_first($settings) ?? 'general');
if (!isset($settings[$activeGroup]) && !empty($settings)) {
    $activeGroup = (string)array_key_first($settings);
}
$activeMeta = $groupMeta[$activeGroup] ?? [
    'label' => ucfirst($activeGroup),
    'desc'  => 'Configuration values for ' . ucfirst($activeGroup),
    'icon'  => 'sliders',
    'bg'    => '#eef2ff',
    'color' => '#4f46e5',
];
?>

<style>
    .stg-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .stg-tabs-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        padding: 8px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .stg-nav-item {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        padding: 9px 14px;
        border-radius: 11px;
        border: 1px solid transparent;
        text-decoration: none;
        transition: background-color 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
    }
    .stg-nav-item:hover {
        background: #f8fafc;
    }
    .stg-nav-item.is-active {
        background: #eef2ff;
        border-color: #c7d2fe;
        box-shadow: 0 1px 2px rgba(79, 70, 229, 0.08);
    }
    .stg-input {
        width: 100%;
        box-sizing: border-box;
        display: block;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 13px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
        transition: border-color 150ms ease, box-shadow 150ms ease;
    }
    .stg-row {
        padding: 20px 24px;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
        align-items: start;
    }
    @media (min-width: 640px) {
        .stg-row {
            grid-template-columns: minmax(220px, 5fr) minmax(0, 7fr);
            gap: 24px;
        }
    }
    .stg-row-control {
        min-width: 0;
        width: 100%;
    }
    .stg-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .stg-select {
        position: relative;
        width: 100%;
    }
    .stg-select-trigger {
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
    }
    .stg-select.is-open .stg-select-trigger {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .stg-select-menu {
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 18px 36px -8px rgba(15, 23, 42, 0.18);
        padding: 6px;
        display: none;
    }
    .stg-select.is-open .stg-select-menu {
        display: block;
    }
    .stg-select-opt {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 9px 12px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        background: transparent;
        border: none;
        cursor: pointer;
        text-align: left;
    }
    .stg-select-opt:hover { background: #f1f5f9; }
    .stg-select-opt.is-selected { background: #eef2ff; color: #4338ca; }
    .stg-select-opt svg { opacity: 0; }
    .stg-select-opt.is-selected svg { opacity: 1; }
</style>

<div class="mx-auto max-w-6xl space-y-6 pb-8">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-indigo-600 mb-1">
                <span>Administration</span>
                <span>&bull;</span>
                <span>System Configuration</span>
            </div>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Store Settings</h1>
            <p class="text-sm text-slate-500 mt-0.5">Manage store profile, tax rates, repair charges, payment keys, and SMTP mail.</p>
        </div>
        <span class="inline-flex items-center gap-2 self-start sm:self-auto rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>File Cache Auto-Synced</span>
        </span>
    </div>

    <?php if (empty($settings)): ?>
        <div class="stg-card p-10 text-center text-sm text-slate-500">
            No settings found in the database.
        </div>
    <?php else: ?>
        <div class="space-y-6">

            <!-- Top Horizontal Category Navigation -->
            <nav aria-label="Settings categories" class="stg-tabs-bar">
                <?php foreach ($settings as $group => $groupRows):
                    $meta = $groupMeta[$group] ?? [
                        'label' => ucfirst($group),
                        'desc'  => '',
                        'icon'  => 'sliders',
                        'bg'    => '#f1f5f9',
                        'color' => '#475569',
                    ];
                    $isActive = ($activeGroup === $group);
                ?>
                    <a href="?tab=<?= e($group) ?>" class="stg-nav-item <?= $isActive ? 'is-active' : '' ?>">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0"
                              style="background:<?= e($meta['bg']) ?>; color:<?= e($meta['color']) ?>;">
                            <i data-lucide="<?= e($meta['icon']) ?>" class="w-3.5 h-3.5"></i>
                        </span>
                        <span class="text-xs font-bold <?= $isActive ? 'text-indigo-900' : 'text-slate-700' ?>">
                            <?= e($meta['label']) ?>
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 <?= $isActive ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600' ?>">
                            <?= count($groupRows) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Full-Width Settings Form Panel Below -->
            <div>
                <?php $groupRows = $settings[$activeGroup] ?? []; ?>
                <form method="POST" action="<?= url('/admin/actions/settings-update.php') ?>" class="stg-card overflow-hidden">
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect_tab" value="<?= e($activeGroup) ?>">

                    <!-- Panel Header -->
                    <div class="px-6 py-5 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                                  style="background:<?= e($activeMeta['bg']) ?>; color:<?= e($activeMeta['color']) ?>;">
                                <i data-lucide="<?= e($activeMeta['icon']) ?>" class="w-5 h-5"></i>
                            </span>
                            <div>
                                <h2 class="text-base font-extrabold text-slate-900"><?= e($activeMeta['label']) ?> Settings</h2>
                                <p class="text-xs text-slate-500 mt-0.5"><?= e($activeMeta['desc']) ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Settings Fields -->
                    <div class="divide-y divide-slate-100">
                        <?php foreach ($groupRows as $row):
                            $k         = $row['key'];
                            $val       = (string)($row['value'] ?? '');
                            $sensitive = isSensitiveSetting($k);
                            $desc      = $keyDescriptions[$k] ?? '';
                        ?>
                            <div class="stg-row">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label for="setting_<?= e($k) ?>" class="text-xs font-bold text-slate-800 uppercase tracking-wider">
                                            <?= e(humanizeSettingKey($k)) ?>
                                        </label>
                                        <?php if ($sensitive): ?>
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold">
                                                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Secret
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($desc !== ''): ?>
                                        <p class="mt-1 text-xs text-slate-500 leading-relaxed"><?= e($desc) ?></p>
                                    <?php endif; ?>
                                    <p class="mt-1 text-[10px] text-slate-400 font-mono"><?= e($k) ?></p>
                                </div>

                                <div class="stg-row-control">
                                    <?php if ($sensitive): ?>
                                        <div class="relative">
                                            <input type="password"
                                                   id="setting_<?= e($k) ?>"
                                                   name="settings[<?= e($k) ?>]"
                                                   placeholder="Leave blank to keep current secret"
                                                   autocomplete="new-password"
                                                   class="stg-input pr-10 font-mono">
                                            <button type="button" onclick="toggleSecretField('setting_<?= e($k) ?>', this)"
                                                    class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-700"
                                                    aria-label="Toggle secret visibility">
                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                            </button>
                                        </div>
                                        <p class="mt-1.5 text-[11px] text-amber-700 flex items-center gap-1">
                                            <i data-lucide="shield-alert" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Hidden for security. Enter a new value only if you want to replace it.</span>
                                        </p>

                                    <?php elseif (in_array($k, ['smtp_encryption', 'mail_driver', 'sms_driver', 'sms_provider'], true)): ?>
                                        <?php
                                            $selectOptionSets = [
                                                'smtp_encryption' => ['tls' => 'TLS (Recommended · Port 587)', 'ssl' => 'SSL (Port 465)', 'none' => 'None (Unencrypted)'],
                                                'mail_driver'     => ['smtp' => 'SMTP (Live Email Delivery)', 'disabled' => 'Disabled'],
                                                'sms_driver'      => ['http' => 'HTTP Gateway (Live SMS)', 'log' => 'Log Only (Testing / No SMS)'],
                                                'sms_provider'    => ['fast2sms' => 'Fast2SMS (India)', 'custom' => 'Generic Bearer JSON Gateway'],
                                            ];
                                            $optSet = $selectOptionSets[$k];
                                            $curOpt = strtolower($val);
                                            if (!isset($optSet[$curOpt])) {
                                                $curOpt = (string)array_key_first($optSet);
                                            }
                                        ?>
                                        <input type="hidden" name="settings[<?= e($k) ?>]" id="hidden_<?= e($k) ?>" value="<?= e($curOpt) ?>">
                                        <div class="stg-select" data-stg-select="hidden_<?= e($k) ?>">
                                            <button type="button" class="stg-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                                                <span data-stg-label><?= e($optSet[$curOpt]) ?></span>
                                                <i data-lucide="chevron-down" class="w-4 h-4 text-slate-500"></i>
                                            </button>
                                            <div class="stg-select-menu" role="listbox">
                                                <?php foreach ($optSet as $optVal => $optLabel): ?>
                                                    <button type="button" role="option"
                                                            class="stg-select-opt <?= $curOpt === $optVal ? 'is-selected' : '' ?>"
                                                            data-value="<?= e($optVal) ?>" data-label="<?= e($optLabel) ?>">
                                                        <span><?= e($optLabel) ?></span>
                                                        <i data-lucide="check" class="w-4 h-4 text-indigo-600"></i>
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>

                                    <?php elseif ($k === 'store_address'): ?>
                                        <textarea id="setting_<?= e($k) ?>"
                                                  name="settings[<?= e($k) ?>]"
                                                  rows="2"
                                                  class="stg-input resize-none"><?= e($val) ?></textarea>

                                    <?php elseif (str_ends_with($k, '_percent') || in_array($k, ['diagnosis_fee', 'pickup_charge', 'smtp_port'], true)): ?>
                                        <div class="relative">
                                            <input type="number"
                                                   step="<?= str_ends_with($k, '_percent') || in_array($k, ['diagnosis_fee', 'pickup_charge'], true) ? '0.01' : '1' ?>"
                                                   id="setting_<?= e($k) ?>"
                                                   name="settings[<?= e($k) ?>]"
                                                   value="<?= e($val) ?>"
                                                   class="stg-input pr-12">
                                            <span class="absolute inset-y-0 right-0 px-3 flex items-center text-xs font-bold text-slate-400 pointer-events-none">
                                                <?= str_ends_with($k, '_percent') ? '%' : ($k === 'smtp_port' ? 'Port' : '₹') ?>
                                            </span>
                                        </div>

                                    <?php else: ?>
                                        <input type="<?= $k === 'site_email' ? 'email' : 'text' ?>"
                                               id="setting_<?= e($k) ?>"
                                               name="settings[<?= e($k) ?>]"
                                               value="<?= e($val) ?>"
                                               class="stg-input">
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Footer Bar -->
                    <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-500">
                            Showing <strong><?= count($groupRows) ?></strong> setting<?= count($groupRows) !== 1 ? 's' : '' ?> in <strong><?= e($activeMeta['label']) ?></strong>
                        </p>
                        <button type="submit"
                                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold text-white shadow-xs transition">
                            <i data-lucide="save" class="w-4 h-4"></i>
                            <span>Save <?= e($activeMeta['label']) ?> Settings</span>
                        </button>
                    </div>
                </form>
            </div>

        </div>
    <?php endif; ?>

</div>

<script>
function toggleSecretField(inputId, btn) {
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
    document.querySelectorAll('[data-stg-select]').forEach(function(selectBox) {
        const hiddenId = selectBox.getAttribute('data-stg-select');
        const hiddenInput = hiddenId ? document.getElementById(hiddenId) : null;
        const trigger = selectBox.querySelector('.stg-select-trigger');
        const opts = selectBox.querySelectorAll('.stg-select-opt');
        if (!trigger || !hiddenInput) return;

        trigger.addEventListener('click', function(e) {
            e.stopPropagation();
            const willOpen = !selectBox.classList.contains('is-open');
            document.querySelectorAll('.stg-select.is-open').forEach(el => {
                el.classList.remove('is-open');
                const t = el.querySelector('.stg-select-trigger');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
            selectBox.classList.toggle('is-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });

        opts.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.stopPropagation();
                hiddenInput.value = this.getAttribute('data-value');
                trigger.querySelector('[data-stg-label]').textContent = this.getAttribute('data-label');
                opts.forEach(o => o.classList.remove('is-selected'));
                this.classList.add('is-selected');
                selectBox.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            });
        });
    });

    document.addEventListener('click', function() {
        document.querySelectorAll('.stg-select.is-open').forEach(el => {
            el.classList.remove('is-open');
            const t = el.querySelector('.stg-select-trigger');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    });

    if (typeof lucide !== 'undefined') lucide.createIcons();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
