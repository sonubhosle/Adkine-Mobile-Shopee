<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/repair-functions.php';

session_init();
$user = auth_user();
$userId = auth_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid security token.');
        redirect('/repair-book.php');
    }

    $customerName = trim($_POST['customer_name'] ?? '');
    $customerPhone = trim($_POST['customer_phone'] ?? '');
    $customerEmail = trim($_POST['customer_email'] ?? '');
    $deviceBrand = trim($_POST['device_brand'] ?? '');
    $deviceModel = trim($_POST['device_model'] ?? '');
    $issueType = trim($_POST['issue_type'] ?? '');
    $issueDescription = trim($_POST['issue_description'] ?? '');
    $serviceMode = trim($_POST['service_mode'] ?? 'shop_visit');

    if (empty($customerName) || empty($customerPhone) || empty($customerEmail) || empty($deviceBrand) || empty($issueType)) {
        set_flash('error', 'Please fill in all required fields marked with *.');
        redirect('/repair-book.php');
    }

    $images = [];
    if (!empty($_FILES['device_image']['tmp_name'])) {
        $uploadDir = __DIR__ . '/uploads/repairs/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $ext = strtolower(pathinfo($_FILES['device_image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $filename = 'repair_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($_FILES['device_image']['tmp_name'], $uploadDir . $filename)) {
                $images[] = $filename;
            }
        }
    }

    $res = repair_book([
        'customer_name' => $customerName,
        'customer_phone' => $customerPhone,
        'customer_email' => $customerEmail,
        'device_brand' => $deviceBrand,
        'device_model' => $deviceModel,
        'device_imei_serial' => trim($_POST['device_imei_serial'] ?? ''),
        'issue_type' => $issueType,
        'issue_description' => $issueDescription,
        'condition_notes' => trim($_POST['condition_notes'] ?? ''),
        'service_mode' => $serviceMode,
        'pickup_address' => trim($_POST['pickup_address'] ?? ''),
        'priority' => $_POST['priority'] ?? 'normal',
        'device_images' => !empty($images) ? json_encode($images) : null,
    ], $userId);

    set_flash('success', "Repair ticket #{$res['ticket_number']} booked successfully! Our technician team will inspect your device.");
    redirect('/repair-track.php?ticket=' . urlencode($res['ticket_number']) . '&phone=' . urlencode($customerPhone));
}

$brands = db_fetch_all("SELECT name FROM brands WHERE is_active = 1 ORDER BY name ASC");
$popularBrands = ['Apple', 'Samsung', 'OnePlus', 'Xiaomi', 'Google', 'Vivo', 'Realme', 'Oppo'];

$brandNames = array_map(static fn($b) => (string)$b['name'], $brands);
foreach ($popularBrands as $pb) {
    if (!in_array($pb, $brandNames, true)) {
        $brandNames[] = $pb;
    }
}
sort($brandNames, SORT_NATURAL | SORT_FLAG_CASE);

$issueTypes = [
    ['value' => 'screen_damage',       'label' => 'Cracked / Broken Screen',   'icon' => 'smartphone',       'desc' => 'Broken glass, black display, touch not working', 'bgClass' => 'bg-rose-50',    'textClass' => 'text-rose-600'],
    ['value' => 'battery_replacement', 'label' => 'Battery Drains Fast',       'icon' => 'battery-charging', 'desc' => 'Low backup, swollen battery, won\'t hold charge', 'bgClass' => 'bg-emerald-50', 'textClass' => 'text-emerald-600'],
    ['value' => 'charging_port',       'label' => 'Charging Problem',          'icon' => 'zap',              'desc' => 'Loose cable, slow charging, not charging',       'bgClass' => 'bg-amber-50',   'textClass' => 'text-amber-600'],
    ['value' => 'water_damage',        'label' => 'Water / Liquid Damage',     'icon' => 'droplets',         'desc' => 'Phone fell in water or got wet',                 'bgClass' => 'bg-sky-50',     'textClass' => 'text-sky-600'],
    ['value' => 'speaker_mic',         'label' => 'Speaker or Mic Issue',      'icon' => 'volume-2',         'desc' => 'No sound, low volume, caller can\'t hear you',   'bgClass' => 'bg-purple-50',  'textClass' => 'text-purple-600'],
    ['value' => 'camera_issue',        'label' => 'Camera Problem',            'icon' => 'camera',           'desc' => 'Blurry photos, broken lens, camera won\'t open', 'bgClass' => 'bg-indigo-50',  'textClass' => 'text-indigo-600'],
    ['value' => 'software_os',         'label' => 'Software / Won\'t Turn On', 'icon' => 'cpu',              'desc' => 'Stuck on logo, hanging, restarting repeatedly',  'bgClass' => 'bg-teal-50',    'textClass' => 'text-teal-600'],
    ['value' => 'other',               'label' => 'Other / Not Sure',          'icon' => 'help-circle',      'desc' => 'Don\'t know the issue — technician will check',  'bgClass' => 'bg-slate-100',  'textClass' => 'text-slate-600'],
];

$selectedBrand = trim((string)($_POST['device_brand'] ?? ''));
$selectedIssue = trim((string)($_POST['issue_type'] ?? ($_GET['issue'] ?? '')));
$selectedMode  = trim((string)($_POST['service_mode'] ?? ($_GET['mode'] ?? 'shop_visit')));
if (!in_array($selectedMode, ['shop_visit', 'pickup'], true)) {
    $selectedMode = 'shop_visit';
}
$selectedPriority = trim((string)($_POST['priority'] ?? 'normal'));
if (!in_array($selectedPriority, ['normal', 'urgent'], true)) {
    $selectedPriority = 'normal';
}

$selectedIssueMeta = null;
foreach ($issueTypes as $it) {
    if ($it['value'] === $selectedIssue) {
        $selectedIssueMeta = $it;
        break;
    }
}

$pageTitle = 'Book Phone Repair';
$metaDescription = 'Book a quick phone repair in 2 minutes. Choose your brand, select the problem, and get a free inspection before you pay.';
$canonicalUrl = absolute_url('/repair-book.php');

$pageSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'Service',
    'name' => 'Certified Mobile Phone Repair & Screen Replacement',
    'serviceType' => 'Electronics Repair Service',
    'provider' => [
        '@type' => 'LocalBusiness',
        'name' => setting('site_name', 'Adkine Mobile Shopee'),
        'telephone' => setting('site_phone', '+91 98765 43210'),
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => setting('store_address', 'Electronics City Tech Park'),
            'addressCountry' => 'IN'
        ]
    ],
    'areaServed' => 'India',
    'description' => 'Fast smartphone screen replacement, battery replacement, water damage recovery, and motherboard repair with original OEM parts.'
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="bg-slate-50 min-h-screen py-7 px-4 sm:px-6 pb-16">
  <div class="">

    <!-- Page Heading -->
    <div class="mb-5">
      <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 text-xs font-extrabold uppercase tracking-wider mb-2.5">
        <i data-lucide="wrench" class="w-3.5 h-3.5"></i>
        <span>Free Inspection &bull; 90-Day Warranty</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Book Your Phone Repair</h1>
      <p class="text-sm text-slate-500 mt-1">Takes less than 1 minute. Tell us your phone problem — no payment needed now.</p>
    </div>

    <!-- Simple 3-Step Guide -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6 bg-white border border-slate-200 rounded-2xl p-3.5 shadow-sm">
      <div class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50">
        <span class="w-8 h-8 rounded-lg bg-indigo-600 text-white text-sm font-black flex items-center justify-center shrink-0">1</span>
        <div>
          <div class="text-xs font-extrabold text-slate-900">Fill this short form</div>
          <div class="text-[11px] text-slate-500">Your name, phone, brand &amp; issue</div>
        </div>
      </div>
      <div class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50">
        <span class="w-8 h-8 rounded-lg bg-indigo-600 text-white text-sm font-black flex items-center justify-center shrink-0">2</span>
        <div>
          <div class="text-xs font-extrabold text-slate-900">Free check &amp; price quote</div>
          <div class="text-[11px] text-slate-500">We tell you the exact cost first</div>
        </div>
      </div>
      <div class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50">
        <span class="w-8 h-8 rounded-lg bg-indigo-600 text-white text-sm font-black flex items-center justify-center shrink-0">3</span>
        <div>
          <div class="text-xs font-extrabold text-slate-900">Repair &amp; pay after done</div>
          <div class="text-[11px] text-slate-500">Genuine parts with 90-day warranty</div>
        </div>
      </div>
    </div>

    <form method="POST" action="<?= url('/repair-book.php') ?>" enctype="multipart/form-data" id="repairBookingForm" class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
      <?= csrf_field() ?>

      <!-- LEFT COLUMN: Step 1 + Step 3 -->
      <div class="space-y-5 min-w-0">

        <!-- STEP 1: Your Details & Phone -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm">
          <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 bg-slate-50/70 rounded-t-2xl">
            <div class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                <i data-lucide="smartphone" class="w-4 h-4"></i>
              </span>
              <div>
                <h2 class="text-sm font-extrabold text-slate-900">1. Your Details &amp; Phone</h2>
                <p class="text-xs text-slate-500">So we can contact you with your repair update and price</p>
              </div>
            </div>
            <span class="text-[11px] font-bold text-indigo-700 bg-indigo-50 px-2.5 py-1 rounded-full shrink-0">Step 1 of 3</span>
          </div>

          <div class="p-5 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5" for="customer_name">
                  Your Full Name <span class="text-rose-500">*</span>
                </label>
                <div class="relative">
                  <i data-lucide="user" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                  <input type="text" id="customer_name" name="customer_name" required maxlength="150"
                         placeholder="e.g. Rahul Sharma"
                         value="<?= e($_POST['customer_name'] ?? ($user['full_name'] ?? '')) ?>"
                         class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
                </div>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5" for="customer_phone">
                  Mobile Number <span class="text-rose-500">*</span>
                </label>
                <div class="relative">
                  <i data-lucide="phone" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                  <input type="tel" id="customer_phone" name="customer_phone" required maxlength="20"
                         placeholder="e.g. 9876543210"
                         value="<?= e($_POST['customer_phone'] ?? ($user['phone'] ?? '')) ?>"
                         class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
                </div>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5" for="customer_email">
                Email Address <span class="text-rose-500">*</span>
              </label>
              <div class="relative">
                <i data-lucide="mail" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="email" id="customer_email" name="customer_email" required maxlength="191"
                       placeholder="e.g. rahul@example.com"
                       value="<?= e($_POST['customer_email'] ?? ($user['email'] ?? '')) ?>"
                       class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
              </div>
              <p class="text-[11px] text-slate-500 mt-1">We send your ticket number and "Phone Ready" message here.</p>
            </div>

            <!-- Custom Brand Dropdown -->
            <div class="pt-3 border-t border-slate-100">
              <label class="block text-xs font-bold text-slate-700 mb-2">
                Device Brand <span class="text-rose-500">*</span>
              </label>

              <div class="flex flex-wrap gap-1.5 mb-2.5">
                <?php foreach ($popularBrands as $pBrand): ?>
                  <?php $isChipActive = strcasecmp($selectedBrand, $pBrand) === 0; ?>
                  <button type="button" data-brand-chip="<?= e($pBrand) ?>"
                          class="px-3 py-1 rounded-full text-xs font-bold border transition <?= $isChipActive ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700' ?>">
                    <?= e($pBrand) ?>
                  </button>
                <?php endforeach; ?>
              </div>

              <div class="relative w-full" id="brandSelectWrap" data-rb-select="brand">
                <input type="hidden" name="device_brand" id="device_brand" value="<?= e($selectedBrand) ?>">
                <button type="button" aria-expanded="false"
                        class="rb-trigger w-full flex items-center justify-between gap-2.5 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-900 text-left hover:border-slate-300 focus:outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
                  <span class="flex items-center gap-2.5 min-w-0 truncate">
                    <span class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                      <i data-lucide="smartphone" class="w-3.5 h-3.5"></i>
                    </span>
                    <span id="brandSelectLabel" class="truncate <?= $selectedBrand === '' ? 'text-slate-400 font-normal' : 'text-slate-900 font-semibold' ?>">
                      <?= $selectedBrand !== '' ? e($selectedBrand) : 'Select your phone brand…' ?>
                    </span>
                  </span>
                  <i data-lucide="chevron-down" class="rb-chevron w-4 h-4 text-slate-400 shrink-0 transition-transform duration-150"></i>
                </button>

                <div class="rb-menu hidden absolute left-0 right-0 top-full mt-1.5 z-40 bg-white border border-slate-200 rounded-2xl shadow-xl p-1.5 max-h-64 overflow-y-auto">
                  <input type="text" data-rb-search placeholder="Search brand (e.g. Apple, Samsung)…"
                         class="w-full px-3 py-2 mb-1.5 rounded-lg border border-slate-200 bg-slate-50 text-xs text-slate-900 outline-none focus:bg-white focus:border-indigo-600">
                  <?php foreach ($brandNames as $bName): ?>
                    <?php $isBrandSel = strcasecmp($selectedBrand, $bName) === 0; ?>
                    <button type="button" data-value="<?= e($bName) ?>" data-label="<?= e($bName) ?>"
                            class="rb-opt w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-left text-sm transition <?= $isBrandSel ? 'bg-indigo-50 text-indigo-700 font-bold' : 'text-slate-700 font-medium hover:bg-slate-50' ?>">
                      <span><?= e($bName) ?></span>
                      <i data-lucide="check" class="rb-check w-4 h-4 text-indigo-600 shrink-0 <?= $isBrandSel ? '' : 'hidden' ?>"></i>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
              <p id="brandError" class="hidden text-xs font-bold text-rose-600 mt-1.5">Please select your phone brand.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5" for="device_model">
                  Phone Model Name <span class="text-slate-400 font-normal">(Optional)</span>
                </label>
                <input type="text" id="device_model" name="device_model" oninput="updateSummary()"
                       placeholder="e.g. iPhone 15 Pro, Redmi Note 13"
                       value="<?= e($_POST['device_model'] ?? '') ?>"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5" for="device_imei_serial">
                  IMEI / Serial Number <span class="text-slate-400 font-normal">(Optional)</span>
                </label>
                <input type="text" id="device_imei_serial" name="device_imei_serial" maxlength="100"
                       placeholder="Optional — dial *#06# to check"
                       value="<?= e($_POST['device_imei_serial'] ?? '') ?>"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
              </div>
            </div>
          </div>
        </div>

        <!-- STEP 3: Service Speed & Handover -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm">
          <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 bg-slate-50/70 rounded-t-2xl">
            <div class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <i data-lucide="truck" class="w-4 h-4"></i>
              </span>
              <div>
                <h2 class="text-sm font-extrabold text-slate-900">3. How Should We Collect Your Phone?</h2>
                <p class="text-xs text-slate-500">Visit our shop or request doorstep pickup</p>
              </div>
            </div>
            <span class="text-[11px] font-bold text-indigo-700 bg-indigo-50 px-2.5 py-1 rounded-full shrink-0">Step 3 of 3</span>
          </div>

          <div class="p-5 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <label class="relative block cursor-pointer select-none" data-rb-radio-group="mode">
                <input type="radio" name="service_mode" value="shop_visit" class="sr-only"
                       <?= $selectedMode === 'shop_visit' ? 'checked' : '' ?>>
                <div class="rb-choice p-3.5 rounded-xl border-2 transition <?= $selectedMode === 'shop_visit' ? 'border-indigo-600 bg-indigo-50' : 'border-slate-200 bg-white hover:border-slate-300' ?>">
                  <div class="flex items-center justify-between mb-1.5">
                    <span class="text-xs font-extrabold text-slate-900 inline-flex items-center gap-1.5">
                      <i data-lucide="store" class="w-4 h-4 text-indigo-600"></i>
                      Visit Our Shop
                    </span>
                    <span class="text-[10px] font-extrabold text-indigo-700 bg-indigo-100 px-2 py-0.5 rounded-full">FREE</span>
                  </div>
                  <p class="text-[11px] text-slate-600">Bring your phone directly to our shop for quick checking.</p>
                </div>
              </label>

              <label class="relative block cursor-pointer select-none" data-rb-radio-group="mode">
                <input type="radio" name="service_mode" value="pickup" class="sr-only"
                       <?= $selectedMode === 'pickup' ? 'checked' : '' ?>>
                <div class="rb-choice p-3.5 rounded-xl border-2 transition <?= $selectedMode === 'pickup' ? 'border-indigo-600 bg-indigo-50' : 'border-slate-200 bg-white hover:border-slate-300' ?>">
                  <div class="flex items-center justify-between mb-1.5">
                    <span class="text-xs font-extrabold text-slate-900 inline-flex items-center gap-1.5">
                      <i data-lucide="truck" class="w-4 h-4 text-emerald-600"></i>
                      Home Pickup &amp; Drop
                    </span>
                    <span class="text-[10px] font-extrabold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full">EASY</span>
                  </div>
                  <p class="text-[11px] text-slate-600">Our team picks up the phone from your home or office.</p>
                </div>
              </label>
            </div>

            <div id="pickupSection" class="<?= $selectedMode === 'pickup' ? '' : 'hidden' ?>">
              <label class="block text-xs font-bold text-slate-700 mb-1.5" for="pickup_address">Your Pickup Address</label>
              <textarea id="pickup_address" name="pickup_address" rows="2"
                        placeholder="House/Flat no., street, landmark, city, pincode…"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none resize-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition"><?= e($_POST['pickup_address'] ?? '') ?></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100">
              <label class="block text-xs font-bold text-slate-700 mb-2">Repair Speed</label>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="relative block cursor-pointer select-none" data-rb-radio-group="priority">
                  <input type="radio" name="priority" value="normal" class="sr-only"
                         <?= $selectedPriority === 'normal' ? 'checked' : '' ?>>
                  <div class="rb-choice px-3.5 py-3 rounded-xl border-2 flex items-center justify-between transition <?= $selectedPriority === 'normal' ? 'border-indigo-600 bg-indigo-50' : 'border-slate-200 bg-white hover:border-slate-300' ?>">
                    <span class="text-xs font-bold text-slate-900 inline-flex items-center gap-1.5">
                      <i data-lucide="clock" class="w-4 h-4 text-indigo-600"></i>
                      Standard (24–48 Hrs)
                    </span>
                    <span class="text-[11px] font-bold text-emerald-600">Normal</span>
                  </div>
                </label>

                <label class="relative block cursor-pointer select-none" data-rb-radio-group="priority">
                  <input type="radio" name="priority" value="urgent" class="sr-only"
                         <?= $selectedPriority === 'urgent' ? 'checked' : '' ?>>
                  <div class="rb-choice px-3.5 py-3 rounded-xl border-2 flex items-center justify-between transition <?= $selectedPriority === 'urgent' ? 'border-indigo-600 bg-indigo-50' : 'border-slate-200 bg-white hover:border-slate-300' ?>">
                    <span class="text-xs font-bold text-slate-900 inline-flex items-center gap-1.5">
                      <i data-lucide="zap" class="w-4 h-4 text-amber-500"></i>
                      Express (Same Day)
                    </span>
                    <span class="text-[11px] font-bold text-amber-600">Urgent</span>
                  </div>
                </label>
              </div>
            </div>
          </div>
        </div>

      </div>

      <!-- RIGHT COLUMN: Step 2 + Booking Summary below it -->
      <div class="space-y-5 min-w-0">

        <!-- STEP 2: What's Wrong With Your Phone? -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm">
          <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 bg-slate-50/70 rounded-t-2xl">
            <div class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                <i data-lucide="wrench" class="w-4 h-4"></i>
              </span>
              <div>
                <h2 class="text-sm font-extrabold text-slate-900">2. What's Wrong With Your Phone?</h2>
                <p class="text-xs text-slate-500">Choose the main problem from the dropdown below</p>
              </div>
            </div>
            <span class="text-[11px] font-bold text-indigo-700 bg-indigo-50 px-2.5 py-1 rounded-full shrink-0">Step 2 of 3</span>
          </div>

          <div class="p-5 space-y-4">
            <!-- Custom Issue Dropdown -->
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Select Primary Issue <span class="text-rose-500">*</span>
              </label>

              <div class="relative w-full" id="issueSelectWrap" data-rb-select="issue">
                <input type="hidden" name="issue_type" id="issue_type" value="<?= e($selectedIssue) ?>">
                <button type="button" aria-expanded="false"
                        class="rb-trigger w-full flex items-center justify-between gap-2.5 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-left hover:border-slate-300 focus:outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition">
                  <span class="flex items-center gap-2.5 min-w-0">
                    <span id="issueSelectIconBox" class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 <?= $selectedIssueMeta ? $selectedIssueMeta['bgClass'] . ' ' . $selectedIssueMeta['textClass'] : 'bg-slate-100 text-slate-500' ?>">
                      <i data-lucide="<?= $selectedIssueMeta ? $selectedIssueMeta['icon'] : 'wrench' ?>" class="w-4 h-4"></i>
                    </span>
                    <span class="min-w-0">
                      <span id="issueSelectLabel" class="block truncate <?= $selectedIssueMeta ? 'text-slate-900 font-bold' : 'text-slate-400 font-normal' ?>">
                        <?= $selectedIssueMeta ? e($selectedIssueMeta['label']) : 'Choose the problem (e.g. Cracked Screen)…' ?>
                      </span>
                      <span id="issueSelectSub" class="text-[11px] text-slate-500 truncate <?= $selectedIssueMeta ? 'block' : 'hidden' ?>">
                        <?= $selectedIssueMeta ? e($selectedIssueMeta['desc']) : '' ?>
                      </span>
                    </span>
                  </span>
                  <i data-lucide="chevron-down" class="rb-chevron w-4 h-4 text-slate-400 shrink-0 transition-transform duration-150"></i>
                </button>

                <div class="rb-menu hidden absolute left-0 right-0 top-full mt-1.5 z-40 bg-white border border-slate-200 rounded-2xl shadow-xl p-1.5 max-h-72 overflow-y-auto">
                  <?php foreach ($issueTypes as $issue): ?>
                    <?php $isIssueSel = $selectedIssue === $issue['value']; ?>
                    <button type="button"
                            data-value="<?= e($issue['value']) ?>"
                            data-label="<?= e($issue['label']) ?>"
                            data-desc="<?= e($issue['desc']) ?>"
                            data-icon="<?= e($issue['icon']) ?>"
                            data-bg="<?= e($issue['bgClass']) ?>"
                            data-text="<?= e($issue['textClass']) ?>"
                            class="rb-opt w-full flex items-center justify-between gap-2.5 px-2.5 py-2 rounded-xl text-left transition <?= $isIssueSel ? 'bg-indigo-50' : 'hover:bg-slate-50' ?>">
                      <span class="flex items-center gap-2.5 min-w-0">
                        <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 <?= $issue['bgClass'] ?> <?= $issue['textClass'] ?>">
                          <i data-lucide="<?= $issue['icon'] ?>" class="w-4 h-4"></i>
                        </span>
                        <span class="min-w-0">
                          <span class="rb-opt-label block text-xs font-bold truncate <?= $isIssueSel ? 'text-indigo-700' : 'text-slate-900' ?>"><?= e($issue['label']) ?></span>
                          <span class="block text-[11px] text-slate-500 truncate"><?= e($issue['desc']) ?></span>
                        </span>
                      </span>
                      <i data-lucide="check" class="rb-check w-4 h-4 text-indigo-600 shrink-0 <?= $isIssueSel ? '' : 'hidden' ?>"></i>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
              <p id="issueError" class="hidden text-xs font-bold text-rose-600 mt-1.5">Please select what's wrong with your phone.</p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5" for="issue_description">
                Tell Us Briefly What Happened <span class="text-slate-400 font-normal">(Optional)</span>
              </label>
              <textarea id="issue_description" name="issue_description" rows="3"
                        placeholder="Example: My phone fell down yesterday and the screen cracked. Touch is not working properly."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-900 placeholder-slate-400 outline-none resize-y focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100 transition"><?= e($_POST['issue_description'] ?? '') ?></textarea>
              <p class="text-[11px] text-slate-500 mt-1">Optional — add any extra details if you like.</p>
            </div>

            <!-- Compact Photo Upload -->
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Add a Photo of Damage <span class="text-slate-400 font-normal">(Optional)</span>
              </label>
              <div id="rbDropzone" class="flex flex-wrap items-center gap-3 p-3 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 hover:border-indigo-400 hover:bg-indigo-50/40 cursor-pointer transition">
                <div class="w-12 h-12 rounded-lg border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                  <i data-lucide="camera" id="rbThumbIcon" class="w-5 h-5 text-slate-400"></i>
                  <img id="rbThumbImg" src="" alt="Preview" class="hidden w-full h-full object-cover">
                </div>
                <div class="flex-1 min-w-[140px]">
                  <p id="rbFileTitle" class="text-xs font-bold text-slate-800 truncate">Click to upload a photo</p>
                  <p id="rbFileMeta" class="text-[11px] text-slate-500">JPG, PNG or WEBP &bull; Max 5 MB</p>
                </div>
                <div class="flex items-center gap-2">
                  <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-700 whitespace-nowrap">
                    <i data-lucide="upload" class="w-3.5 h-3.5 text-indigo-600"></i>
                    Choose Photo
                  </span>
                  <button type="button" id="rbClearPhoto" class="hidden inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 text-xs font-bold text-rose-700 hover:bg-rose-100">
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    Remove
                  </button>
                </div>
                <input type="file" id="device_image" name="device_image" accept="image/jpeg,image/png,image/webp" class="hidden">
              </div>
            </div>
          </div>
        </div>

        <!-- Booking Summary (below Step 2) -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5 space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <h3 class="text-sm font-extrabold text-slate-900">Your Booking Summary</h3>
            <span class="text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">Free Check</span>
          </div>

          <div class="divide-y divide-slate-100 text-xs">
            <div class="flex justify-between items-center py-2.5 gap-3">
              <span class="text-slate-500">Phone</span>
              <span id="summaryDevice" class="font-bold text-slate-900 text-right"><?= $selectedBrand !== '' ? e($selectedBrand) : 'Not selected yet' ?></span>
            </div>
            <div class="flex justify-between items-center py-2.5 gap-3">
              <span class="text-slate-500">Issue</span>
              <span id="summaryIssue" class="font-bold text-indigo-600 text-right"><?= $selectedIssueMeta ? e($selectedIssueMeta['label']) : 'Not selected yet' ?></span>
            </div>
            <div class="flex justify-between items-center py-2.5 gap-3">
              <span class="text-slate-500">Service Mode</span>
              <span id="summaryMode" class="font-bold text-slate-900"><?= $selectedMode === 'pickup' ? 'Home Pickup' : 'Visit Our Shop' ?></span>
            </div>
            <div class="flex justify-between items-center py-2.5 gap-3">
              <span class="text-slate-500">Inspection Fee</span>
              <span class="font-extrabold text-emerald-600">₹0 (FREE)</span>
            </div>
            <div class="flex justify-between items-center py-2.5 gap-3">
              <span class="text-slate-500">Warranty</span>
              <span class="font-bold text-slate-900">90 Days</span>
            </div>
          </div>

          <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2 text-xs text-slate-600">
            <div class="flex items-center gap-2">
              <i data-lucide="shield-check" class="w-4 h-4 text-emerald-600 shrink-0"></i>
              <span>Original quality spare parts</span>
            </div>
            <div class="flex items-center gap-2">
              <i data-lucide="lock" class="w-4 h-4 text-indigo-600 shrink-0"></i>
              <span>Your phone data stays safe</span>
            </div>
            <div class="flex items-center gap-2">
              <i data-lucide="bell" class="w-4 h-4 text-amber-500 shrink-0"></i>
              <span>SMS &amp; Email alert when ready</span>
            </div>
          </div>

          <a href="<?= url('/repair-track.php') ?>"
             class="w-full py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold flex items-center justify-center gap-2 transition">
            <i data-lucide="search" class="w-4 h-4 text-slate-400"></i>
            <span>Already Booked? Track Repair</span>
          </a>
        </div>

      </div>

      <!-- Full-width Submit Bar -->
      <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl shadow-sm px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <div class="text-sm font-extrabold text-slate-900">All set? Submit your repair request</div>
          <div class="text-xs text-slate-500">₹0 upfront payment &bull; You pay only after approving the price.</div>
        </div>
        <button type="submit"
                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-7 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-extrabold shadow-md transition">
          <i data-lucide="check-circle" class="w-4 h-4"></i>
          <span>Book Repair Now</span>
        </button>
      </div>

    </form>
  </div>
</div>

<script>
function updateSummary() {
  var b = (document.getElementById('device_brand').value || '').trim();
  var m = (document.getElementById('device_model').value || '').trim();
  document.getElementById('summaryDevice').textContent = (b || m) ? (b + ' ' + m).trim() : 'Not selected yet';
}

(function () {
  var allSelects = document.querySelectorAll('[data-rb-select]');

  function closeAll(except) {
    allSelects.forEach(function (el) {
      if (el !== except) {
        var m = el.querySelector('.rb-menu');
        var b = el.querySelector('.rb-trigger');
        var c = el.querySelector('.rb-chevron');
        if (m) m.classList.add('hidden');
        if (b) b.setAttribute('aria-expanded', 'false');
        if (c) c.classList.remove('rotate-180');
      }
    });
  }

  function setBrandChipActive(brandVal) {
    document.querySelectorAll('[data-brand-chip]').forEach(function (ch) {
      var active = ch.getAttribute('data-brand-chip').toLowerCase() === brandVal.toLowerCase();
      ch.classList.toggle('bg-indigo-600', active);
      ch.classList.toggle('border-indigo-600', active);
      ch.classList.toggle('text-white', active);
      ch.classList.toggle('bg-slate-50', !active);
      ch.classList.toggle('border-slate-200', !active);
      ch.classList.toggle('text-slate-700', !active);
    });
  }

  allSelects.forEach(function (el) {
    var kind = el.getAttribute('data-rb-select');
    var btn = el.querySelector('.rb-trigger');
    var menu = el.querySelector('.rb-menu');
    var chev = el.querySelector('.rb-chevron');
    var input = el.querySelector('input[type="hidden"]');
    var searchInput = el.querySelector('[data-rb-search]');

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = menu.classList.contains('hidden');
      closeAll(el);
      menu.classList.toggle('hidden', !willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (chev) chev.classList.toggle('rotate-180', willOpen);
      if (willOpen && searchInput) {
        setTimeout(function () { searchInput.focus(); }, 20);
      }
    });

    if (searchInput) {
      searchInput.addEventListener('click', function (e) { e.stopPropagation(); });
      searchInput.addEventListener('input', function () {
        var q = searchInput.value.trim().toLowerCase();
        el.querySelectorAll('.rb-opt').forEach(function (opt) {
          var txt = (opt.getAttribute('data-label') || '').toLowerCase();
          opt.classList.toggle('hidden', !!q && txt.indexOf(q) === -1);
        });
      });
    }

    el.querySelectorAll('.rb-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        var val = opt.getAttribute('data-value') || '';
        var lbl = opt.getAttribute('data-label') || '';
        input.value = val;

        el.querySelectorAll('.rb-opt').forEach(function (o) {
          var sel = o === opt;
          o.classList.toggle('bg-indigo-50', sel);
          var chk = o.querySelector('.rb-check');
          if (chk) chk.classList.toggle('hidden', !sel);
          if (kind === 'brand') {
            o.classList.toggle('text-indigo-700', sel);
            o.classList.toggle('font-bold', sel);
            o.classList.toggle('text-slate-700', !sel);
            o.classList.toggle('font-medium', !sel);
          } else {
            var oLbl = o.querySelector('.rb-opt-label');
            if (oLbl) {
              oLbl.classList.toggle('text-indigo-700', sel);
              oLbl.classList.toggle('text-slate-900', !sel);
            }
          }
        });

        btn.classList.remove('border-rose-500');

        if (kind === 'brand') {
          var lblEl = document.getElementById('brandSelectLabel');
          lblEl.textContent = lbl;
          lblEl.classList.remove('text-slate-400', 'font-normal');
          lblEl.classList.add('text-slate-900', 'font-semibold');
          document.getElementById('brandError').classList.add('hidden');
          setBrandChipActive(val);
          updateSummary();
        } else if (kind === 'issue') {
          var iLbl = document.getElementById('issueSelectLabel');
          var iSub = document.getElementById('issueSelectSub');
          var iBox = document.getElementById('issueSelectIconBox');
          iLbl.textContent = lbl;
          iLbl.classList.remove('text-slate-400', 'font-normal');
          iLbl.classList.add('text-slate-900', 'font-bold');
          iSub.textContent = opt.getAttribute('data-desc') || '';
          iSub.classList.remove('hidden');
          iSub.classList.add('block');
          var bgCls = opt.getAttribute('data-bg') || 'bg-indigo-50';
          var txCls = opt.getAttribute('data-text') || 'text-indigo-600';
          iBox.className = 'w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ' + bgCls + ' ' + txCls;
          iBox.innerHTML = '<i data-lucide="' + (opt.getAttribute('data-icon') || 'wrench') + '" class="w-4 h-4"></i>';
          if (window.lucide) lucide.createIcons();
          document.getElementById('issueError').classList.add('hidden');
          document.getElementById('summaryIssue').textContent = lbl;
        }
        closeAll(null);
      });
    });
  });

  // Quick Brand Chips
  document.querySelectorAll('[data-brand-chip]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var brand = chip.getAttribute('data-brand-chip');
      document.getElementById('device_brand').value = brand;
      var lblEl = document.getElementById('brandSelectLabel');
      lblEl.textContent = brand;
      lblEl.classList.remove('text-slate-400', 'font-normal');
      lblEl.classList.add('text-slate-900', 'font-semibold');
      document.getElementById('brandError').classList.add('hidden');
      document.querySelector('#brandSelectWrap .rb-trigger').classList.remove('border-rose-500');
      setBrandChipActive(brand);

      document.querySelectorAll('#brandSelectWrap .rb-opt').forEach(function (o) {
        var sel = (o.getAttribute('data-value') || '').toLowerCase() === brand.toLowerCase();
        o.classList.toggle('bg-indigo-50', sel);
        o.classList.toggle('text-indigo-700', sel);
        o.classList.toggle('font-bold', sel);
        o.classList.toggle('text-slate-700', !sel);
        o.classList.toggle('font-medium', !sel);
        var chk = o.querySelector('.rb-check');
        if (chk) chk.classList.toggle('hidden', !sel);
      });
      updateSummary();
    });
  });

  // Radio Cards (Service Mode & Priority)
  document.querySelectorAll('[data-rb-radio-group]').forEach(function (card) {
    var group = card.getAttribute('data-rb-radio-group');
    var radio = card.querySelector('input[type="radio"]');
    if (!radio) return;
    radio.addEventListener('change', function () {
      document.querySelectorAll('[data-rb-radio-group="' + group + '"]').forEach(function (other) {
        var r = other.querySelector('input[type="radio"]');
        var box = other.querySelector('.rb-choice');
        var checked = !!(r && r.checked);
        if (box) {
          box.classList.toggle('border-indigo-600', checked);
          box.classList.toggle('bg-indigo-50', checked);
          box.classList.toggle('border-slate-200', !checked);
          box.classList.toggle('bg-white', !checked);
        }
      });
      if (group === 'mode') {
        var isPickup = radio.value === 'pickup';
        document.getElementById('pickupSection').classList.toggle('hidden', !isPickup);
        document.getElementById('summaryMode').textContent = isPickup ? 'Home Pickup' : 'Visit Our Shop';
      }
    });
  });

  // Compact Photo Upload
  var dropzone = document.getElementById('rbDropzone');
  var fileInput = document.getElementById('device_image');
  var thumbImg = document.getElementById('rbThumbImg');
  var thumbIcon = document.getElementById('rbThumbIcon');
  var fileTitle = document.getElementById('rbFileTitle');
  var fileMeta = document.getElementById('rbFileMeta');
  var clearBtn = document.getElementById('rbClearPhoto');

  function showFile(file) {
    if (!file) {
      thumbImg.src = '';
      thumbImg.classList.add('hidden');
      thumbIcon.classList.remove('hidden');
      fileTitle.textContent = 'Click to upload a photo';
      fileMeta.textContent = 'JPG, PNG or WEBP • Max 5 MB';
      clearBtn.classList.add('hidden');
      return;
    }
    var kb = Math.round(file.size / 1024);
    fileTitle.textContent = file.name;
    fileMeta.textContent = (kb >= 1024 ? (kb / 1024).toFixed(2) + ' MB' : kb + ' KB') + ' • Attached';
    clearBtn.classList.remove('hidden');
    var reader = new FileReader();
    reader.onload = function (e) {
      thumbImg.src = e.target.result;
      thumbImg.classList.remove('hidden');
      thumbIcon.classList.add('hidden');
    };
    reader.readAsDataURL(file);
  }

  if (dropzone && fileInput) {
    dropzone.addEventListener('click', function (e) {
      if (e.target.closest('#rbClearPhoto')) return;
      fileInput.click();
    });
    fileInput.addEventListener('change', function () {
      showFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
    });
    dropzone.addEventListener('dragover', function (e) {
      e.preventDefault();
      dropzone.classList.add('border-indigo-500', 'bg-indigo-50');
    });
    dropzone.addEventListener('dragleave', function () {
      dropzone.classList.remove('border-indigo-500', 'bg-indigo-50');
    });
    dropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      dropzone.classList.remove('border-indigo-500', 'bg-indigo-50');
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
        fileInput.files = e.dataTransfer.files;
        showFile(e.dataTransfer.files[0]);
      }
    });
    clearBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      fileInput.value = '';
      showFile(null);
    });
  }

  // Validate required custom dropdowns before submit
  document.getElementById('repairBookingForm').addEventListener('submit', function (e) {
    var hasErr = false;
    if (!document.getElementById('device_brand').value.trim()) {
      document.querySelector('#brandSelectWrap .rb-trigger').classList.add('border-rose-500');
      document.getElementById('brandError').classList.remove('hidden');
      if (!hasErr) document.getElementById('brandSelectWrap').scrollIntoView({ behavior: 'smooth', block: 'center' });
      hasErr = true;
    }
    if (!document.getElementById('issue_type').value.trim()) {
      document.querySelector('#issueSelectWrap .rb-trigger').classList.add('border-rose-500');
      document.getElementById('issueError').classList.remove('hidden');
      if (!hasErr) document.getElementById('issueSelectWrap').scrollIntoView({ behavior: 'smooth', block: 'center' });
      hasErr = true;
    }
    if (hasErr) e.preventDefault();
  });

  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(null); });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
