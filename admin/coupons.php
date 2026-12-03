<?php
/**
 * MobileShopFlat — Admin Coupons & Promotions
 */

$pageTitle = 'Coupons & Promotions';
require_once __DIR__ . '/../includes/admin-header.php';

// ── Handle POST actions ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code           = strtoupper(trim($_POST['code'] ?? ''));
        $discount_type  = $_POST['discount_type'] ?? 'percentage';
        $discount_value = (float)($_POST['discount_value'] ?? 0);
        $min_order      = (float)($_POST['min_order_amount'] ?? 0);
        $max_discount   = trim($_POST['max_discount_amount'] ?? '') !== '' ? (float)$_POST['max_discount_amount'] : null;
        $usage_limit    = trim($_POST['usage_limit'] ?? '') !== '' ? (int)$_POST['usage_limit'] : null;
        $valid_from     = trim($_POST['valid_from'] ?? '') !== '' ? $_POST['valid_from'] : null;
        $valid_until    = trim($_POST['valid_until'] ?? '') !== '' ? $_POST['valid_until'] : null;
        $is_active      = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];
        if ($code === '') $errors[] = 'Code is required.';
        if ($discount_value <= 0) $errors[] = 'Discount value must be greater than 0.';
        if ($valid_from && $valid_until && strtotime($valid_from) >= strtotime($valid_until)) {
            $errors[] = 'Valid From must be before Valid Until.';
        }

        if (empty($errors)) {
            $valid_from_db  = $valid_from  ? date('Y-m-d H:i:s', strtotime($valid_from))  : null;
            $valid_until_db = $valid_until ? date('Y-m-d H:i:s', strtotime($valid_until)) : null;

            db_query(
                "INSERT INTO coupons (code, discount_type, discount_value, min_order_amount, max_discount_amount, usage_limit, usage_count, valid_from, valid_until, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, NOW())",
                [$code, $discount_type, $discount_value, $min_order, $max_discount, $usage_limit, $valid_from_db, $valid_until_db, $is_active]
            );
            set_flash('success', 'Coupon created successfully.');
        } else {
            set_flash('error', implode(' ', $errors));
        }
        redirect(url('/admin/coupons.php'));
    }

    if ($action === 'update') {
        $id             = (int)($_POST['id'] ?? 0);
        $code           = strtoupper(trim($_POST['code'] ?? ''));
        $discount_type  = $_POST['discount_type'] ?? 'percentage';
        $discount_value = (float)($_POST['discount_value'] ?? 0);
        $min_order      = (float)($_POST['min_order_amount'] ?? 0);
        $max_discount   = trim($_POST['max_discount_amount'] ?? '') !== '' ? (float)$_POST['max_discount_amount'] : null;
        $usage_limit    = trim($_POST['usage_limit'] ?? '') !== '' ? (int)$_POST['usage_limit'] : null;
        $valid_from     = trim($_POST['valid_from'] ?? '') !== '' ? $_POST['valid_from'] : null;
        $valid_until    = trim($_POST['valid_until'] ?? '') !== '' ? $_POST['valid_until'] : null;
        $is_active      = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];
        if ($code === '') $errors[] = 'Code is required.';
        if ($discount_value <= 0) $errors[] = 'Discount value must be greater than 0.';
        if ($valid_from && $valid_until && strtotime($valid_from) >= strtotime($valid_until)) {
            $errors[] = 'Valid From must be before Valid Until.';
        }

        if (empty($errors)) {
            $valid_from_db  = $valid_from  ? date('Y-m-d H:i:s', strtotime($valid_from))  : null;
            $valid_until_db = $valid_until ? date('Y-m-d H:i:s', strtotime($valid_until)) : null;

            db_query(
                "UPDATE coupons SET code=?, discount_type=?, discount_value=?, min_order_amount=?, max_discount_amount=?, usage_limit=?, valid_from=?, valid_until=?, is_active=? WHERE id=?",
                [$code, $discount_type, $discount_value, $min_order, $max_discount, $usage_limit, $valid_from_db, $valid_until_db, $is_active, $id]
            );
            set_flash('success', 'Coupon updated successfully.');
        } else {
            set_flash('error', implode(' ', $errors));
        }
        redirect(url('/admin/coupons.php'));
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        db_query("UPDATE coupons SET is_active = NOT is_active WHERE id=?", [$id]);
        set_flash('success', 'Coupon status toggled.');
        redirect(url('/admin/coupons.php'));
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db_query("UPDATE coupons SET is_active = 0 WHERE id=?", [$id]);
        set_flash('success', 'Coupon deactivated.');
        redirect(url('/admin/coupons.php'));
    }
}

// ── Load edit coupon ──────────────────────────────────────────────────────────
$editing  = null;
$edit_id  = (int)($_GET['edit'] ?? 0);
if ($edit_id > 0) {
    $editing = db_fetch_one("SELECT * FROM coupons WHERE id=?", [$edit_id]);
}

// ── Load all coupons ──────────────────────────────────────────────────────────
$coupons = db_fetch_all("SELECT * FROM coupons ORDER BY created_at DESC");

$total_coupons    = count($coupons);
$active_coupons   = 0;
$total_used       = 0;
$expiring_coupons = 0;
$nowTs            = time();
foreach ($coupons as $c) {
    if (!empty($c['is_active'])) {
        $active_coupons++;
    }
    $total_used += (int)($c['usage_count'] ?? $c['used_count'] ?? 0);
    if (!empty($c['valid_until'])) {
        $untilTs = strtotime($c['valid_until']);
        if ($untilTs > $nowTs && $untilTs <= ($nowTs + 7 * 86400)) {
            $expiring_coupons++;
        }
    }
}

function fmt_dtl(?string $dt): string {
    if (!$dt) return '';
    return date('Y-m-d\TH:i', strtotime($dt));
}

$selDiscountType  = ($editing['discount_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
$selDiscountLabel = $selDiscountType === 'fixed' ? 'Fixed Amount' : 'Percentage (%)';
$selDiscountDot   = $selDiscountType === 'fixed' ? '#10b981' : '#4f46e5';
?>

<style>
    .cpn-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .cpn-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .cpn-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .cpn-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #4f46e5;
        margin-bottom: 4px;
    }
    .cpn-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .cpn-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .cpn-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 1024px) {
        .cpn-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .cpn-kpi-grid { grid-template-columns: 1fr; }
    }
    .cpn-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .cpn-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .cpn-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .cpn-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .cpn-kpi-hero .cpn-kpi-label { color: #94a3b8; }
    .cpn-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .cpn-kpi-hero .cpn-kpi-value { color: #ffffff; }

    .cpn-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .cpn-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
    }
    .cpn-form-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
        padding: 20px;
    }
    @media (max-width: 900px) {
        .cpn-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .cpn-form-grid { grid-template-columns: 1fr; }
    }
    .cpn-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .cpn-input {
        width: 100%;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 13px;
        font-weight: 500;
        color: #0f172a;
        outline: none;
        transition: border-color .15s, box-shadow .15s;
    }
    .cpn-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }

    /* Custom Dropdown */
    .cpn-select { position: relative; width: 100%; }
    .cpn-select-btn {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        cursor: pointer;
        text-align: left;
        transition: border-color .15s, box-shadow .15s;
    }
    .cpn-select-btn:hover { border-color: #94a3b8; }
    .cpn-select.is-open .cpn-select-btn {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .cpn-select-val {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .cpn-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .cpn-chevron {
        width: 15px;
        height: 15px;
        color: #64748b;
        transition: transform .15s;
    }
    .cpn-select.is-open .cpn-chevron { transform: rotate(180deg); }
    .cpn-select-menu {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        right: 0;
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
        padding: 5px;
        display: none;
    }
    .cpn-select.is-open .cpn-select-menu { display: block; }
    .cpn-select-opt {
        width: 100%;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 8px 10px;
        border-radius: 8px;
        border: none;
        background: transparent;
        font-size: 13px;
        font-weight: 500;
        color: #334155;
        cursor: pointer;
        text-align: left;
    }
    .cpn-select-opt:hover { background: #f8fafc; color: #0f172a; }
    .cpn-select-opt.is-selected {
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
    }

    /* Toggle Switch */
    .cpn-switch-wrap {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 8px 12px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        cursor: pointer;
        user-select: none;
    }
    .cpn-btn-primary {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 18px;
        border-radius: 11px;
        border: none;
        background: #4f46e5;
        color: #ffffff;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        transition: background .15s;
    }
    .cpn-btn-primary:hover { background: #4338ca; }
    .cpn-btn-ghost {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 11px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }
    .cpn-btn-ghost:hover { background: #f1f5f9; }
    .cpn-btn-amber {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 11px;
        border-radius: 8px;
        border: 1px solid #fde68a;
        background: #fffbeb;
        color: #b45309;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
    }
    .cpn-btn-amber:hover { background: #fef3c7; }
    .cpn-btn-rose {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 11px;
        border-radius: 8px;
        border: 1px solid #fecdd3;
        background: #fff1f2;
        color: #be123c;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
    }
    .cpn-btn-rose:hover { background: #ffe4e6; }

    /* Table */
    .cpn-table-wrap { overflow-x: auto; }
    .cpn-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .cpn-table th {
        background: #f8fafc;
        padding: 11px 16px;
        text-align: left;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .cpn-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .cpn-table tbody tr:hover { background: #f8fafc; }
    .cpn-table tbody tr:last-child td { border-bottom: none; }
    .cpn-code-pill {
        display: inline-flex;
        align-items: center;
        padding: 4px 10px;
        border-radius: 8px;
        background: #eef2ff;
        border: 1px dashed #a5b4fc;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 12px;
        font-weight: 800;
        color: #3730a3;
        letter-spacing: 0.05em;
    }
    .cpn-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 11px;
        font-weight: 700;
    }
</style>

<div class="cpn-wrap">

  <!-- Header -->
  <div class="cpn-header">
    <div>
      <div class="cpn-eyebrow">
        <i data-lucide="ticket" style="width:14px;height:14px;"></i>
        Promotions &amp; Discounts
      </div>
      <h1 class="cpn-title">Coupons Management</h1>
      <p class="cpn-subtitle">Configure promotional codes, discount caps, validity windows, and usage limits.</p>
    </div>
  </div>

  <!-- Summary KPIs -->
  <div class="cpn-kpi-grid">
    <div class="cpn-card cpn-kpi cpn-kpi-hero">
      <span class="cpn-kpi-icon" style="background:rgba(99,102,241,0.22);color:#a5b4fc;">
        <i data-lucide="ticket" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cpn-kpi-label">Total Coupons</div>
        <div class="cpn-kpi-value"><?= number_format($total_coupons) ?></div>
      </div>
    </div>
    <div class="cpn-card cpn-kpi">
      <span class="cpn-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="check-circle-2" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cpn-kpi-label">Active Now</div>
        <div class="cpn-kpi-value"><?= number_format($active_coupons) ?></div>
      </div>
    </div>
    <div class="cpn-card cpn-kpi">
      <span class="cpn-kpi-icon" style="background:#eef2ff;color:#4f46e5;">
        <i data-lucide="sparkles" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cpn-kpi-label">Total Redemptions</div>
        <div class="cpn-kpi-value"><?= number_format($total_used) ?></div>
      </div>
    </div>
    <div class="cpn-card cpn-kpi">
      <span class="cpn-kpi-icon" style="background:#fffbeb;color:#d97706;">
        <i data-lucide="clock" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cpn-kpi-label">Expiring in 7 Days</div>
        <div class="cpn-kpi-value"><?= number_format($expiring_coupons) ?></div>
      </div>
    </div>
  </div>

  <!-- Create / Edit Form -->
  <div class="cpn-card">
    <div class="cpn-card-head">
      <h2 class="cpn-card-title">
        <i data-lucide="<?= $editing ? 'pencil' : 'plus-circle' ?>" style="width:16px;height:16px;color:#4f46e5;"></i>
        <?= $editing ? 'Edit Coupon: ' . e($editing['code']) : 'Create New Coupon' ?>
      </h2>
      <?php if ($editing): ?>
        <a href="<?= url('admin/coupons.php') ?>" class="cpn-btn-ghost">
          <i data-lucide="x" style="width:13px;height:13px;"></i>
          Cancel Edit
        </a>
      <?php endif; ?>
    </div>

    <form method="POST" action="<?= url('admin/coupons.php') ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
      <?php endif; ?>

      <div class="cpn-form-grid">
        <div>
          <label class="cpn-label">Coupon Code <span style="color:#e11d48;">*</span></label>
          <input type="text" name="code" required value="<?= e($editing['code'] ?? '') ?>"
                 placeholder="SAVE20" class="cpn-input"
                 style="text-transform:uppercase;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:700;">
        </div>

        <div>
          <label class="cpn-label">Discount Type <span style="color:#e11d48;">*</span></label>
          <div class="cpn-select" data-cpn-select>
            <input type="hidden" name="discount_type" value="<?= e($selDiscountType) ?>">
            <button type="button" class="cpn-select-btn" aria-expanded="false">
              <span class="cpn-select-val">
                <span class="cpn-dot" style="background:<?= $selDiscountDot ?>;"></span>
                <span data-cpn-label><?= e($selDiscountLabel) ?></span>
              </span>
              <i data-lucide="chevron-down" class="cpn-chevron"></i>
            </button>
            <div class="cpn-select-menu">
              <button type="button" class="cpn-select-opt <?= $selDiscountType === 'percentage' ? 'is-selected' : '' ?>"
                      data-value="percentage" data-label="Percentage (%)" data-dot="#4f46e5">
                <span class="cpn-dot" style="background:#4f46e5;"></span>
                <span>Percentage (%)</span>
              </button>
              <button type="button" class="cpn-select-opt <?= $selDiscountType === 'fixed' ? 'is-selected' : '' ?>"
                      data-value="fixed" data-label="Fixed Amount" data-dot="#10b981">
                <span class="cpn-dot" style="background:#10b981;"></span>
                <span>Fixed Amount</span>
              </button>
            </div>
          </div>
        </div>

        <div>
          <label class="cpn-label">Discount Value <span style="color:#e11d48;">*</span></label>
          <input type="number" name="discount_value" required min="0.01" step="0.01"
                 value="<?= e($editing['discount_value'] ?? '') ?>" placeholder="10.00" class="cpn-input">
        </div>

        <div>
          <label class="cpn-label">Min Order Amount</label>
          <input type="number" name="min_order_amount" min="0" step="0.01"
                 value="<?= e($editing['min_order_amount'] ?? '0') ?>" placeholder="0.00" class="cpn-input">
        </div>

        <div>
          <label class="cpn-label">Max Discount Amount <span style="font-weight:500;text-transform:none;color:#94a3b8;">(optional)</span></label>
          <input type="number" name="max_discount_amount" min="0" step="0.01"
                 value="<?= e($editing['max_discount_amount'] ?? '') ?>" placeholder="No cap" class="cpn-input">
        </div>

        <div>
          <label class="cpn-label">Usage Limit <span style="font-weight:500;text-transform:none;color:#94a3b8;">(optional)</span></label>
          <input type="number" name="usage_limit" min="1" step="1"
                 value="<?= e($editing['usage_limit'] ?? '') ?>" placeholder="Unlimited" class="cpn-input">
        </div>

        <div>
          <label class="cpn-label">Valid From</label>
          <input type="datetime-local" name="valid_from"
                 value="<?= e(fmt_dtl($editing['valid_from'] ?? null)) ?>" class="cpn-input">
        </div>

        <div>
          <label class="cpn-label">Valid Until</label>
          <input type="datetime-local" name="valid_until"
                 value="<?= e(fmt_dtl($editing['valid_until'] ?? null)) ?>" class="cpn-input">
        </div>

        <div style="display:flex;align-items:flex-end;">
          <label class="cpn-switch-wrap">
            <input type="checkbox" name="is_active" value="1"
                   <?= ($editing ? (int)$editing['is_active'] : 1) ? 'checked' : '' ?>
                   style="width:16px;height:16px;accent-color:#4f46e5;">
            <span style="font-size:13px;font-weight:700;color:#0f172a;">Active &amp; Redeemable</span>
          </label>
        </div>
      </div>

      <div style="padding:0 20px 18px;display:flex;justify-content:flex-end;">
        <button type="submit" class="cpn-btn-primary">
          <i data-lucide="<?= $editing ? 'save' : 'plus' ?>" style="width:15px;height:15px;"></i>
          <?= $editing ? 'Update Coupon' : 'Create Coupon' ?>
        </button>
      </div>
    </form>
  </div>

  <!-- Coupons List -->
  <div class="cpn-card">
    <div class="cpn-card-head">
      <h2 class="cpn-card-title">
        <i data-lucide="list-checks" style="width:16px;height:16px;color:#4f46e5;"></i>
        All Coupons
      </h2>
      <span style="font-size:12px;font-weight:600;color:#64748b;"><?= $total_coupons ?> total</span>
    </div>

    <div class="cpn-table-wrap">
      <table class="cpn-table">
        <thead>
          <tr>
            <th>Code</th>
            <th>Type</th>
            <th style="text-align:right;">Value</th>
            <th style="text-align:right;">Min Order</th>
            <th style="text-align:right;">Max Disc.</th>
            <th style="text-align:right;">Usage</th>
            <th>Validity Window</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($coupons)): ?>
            <tr>
              <td colspan="9" style="padding:44px 16px;text-align:center;color:#94a3b8;">
                No coupons found. Create your first promotional code above.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($coupons as $c): ?>
              <?php
                $usedCount = (int)($c['usage_count'] ?? $c['used_count'] ?? 0);
                $limitStr  = $c['usage_limit'] !== null ? (string)(int)$c['usage_limit'] : '∞';
              ?>
              <tr>
                <td><span class="cpn-code-pill"><?= e($c['code']) ?></span></td>
                <td style="text-transform:capitalize;font-weight:600;color:#475569;">
                  <?= e($c['discount_type']) ?>
                </td>
                <td style="text-align:right;font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?php if ($c['discount_type'] === 'percentage'): ?>
                    <?= e($c['discount_value']) ?>%
                  <?php else: ?>
                    <?= format_currency($c['discount_value']) ?>
                  <?php endif; ?>
                </td>
                <td style="text-align:right;font-variant-numeric:tabular-nums;">
                  <?= format_currency($c['min_order_amount']) ?>
                </td>
                <td style="text-align:right;font-variant-numeric:tabular-nums;color:#64748b;">
                  <?= $c['max_discount_amount'] !== null ? format_currency($c['max_discount_amount']) : '—' ?>
                </td>
                <td style="text-align:right;font-weight:700;font-variant-numeric:tabular-nums;">
                  <?= $usedCount ?> <span style="color:#94a3b8;font-weight:500;">/ <?= $limitStr ?></span>
                </td>
                <td style="font-size:12px;color:#475569;white-space:nowrap;">
                  <div>From: <?= $c['valid_from'] ? e(date('d M Y, H:i', strtotime($c['valid_from']))) : 'Anytime' ?></div>
                  <div style="color:#64748b;">Until: <?= $c['valid_until'] ? e(date('d M Y, H:i', strtotime($c['valid_until']))) : 'No expiry' ?></div>
                </td>
                <td>
                  <?php if ($c['is_active']): ?>
                    <span class="cpn-status-pill" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">
                      <span class="cpn-dot" style="background:#10b981;"></span> Active
                    </span>
                  <?php else: ?>
                    <span class="cpn-status-pill" style="background:#fff1f2;color:#be123c;border-color:#fecdd3;">
                      <span class="cpn-dot" style="background:#f43f5e;"></span> Inactive
                    </span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right;">
                  <div style="display:inline-flex;align-items:center;gap:6px;">
                    <a href="<?= url('admin/coupons.php') ?>?edit=<?= (int)$c['id'] ?>" class="cpn-btn-ghost">
                      <i data-lucide="pencil" style="width:12px;height:12px;"></i> Edit
                    </a>
                    <form method="POST" action="<?= url('admin/coupons.php') ?>" style="display:inline-block;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <button type="submit" class="cpn-btn-amber">
                        <i data-lucide="power" style="width:12px;height:12px;"></i> Toggle
                      </button>
                    </form>
                    <form method="POST" action="<?= url('admin/coupons.php') ?>"
                          onsubmit="return confirm('Deactivate this coupon?')" style="display:inline-block;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <button type="submit" class="cpn-btn-rose">
                        <i data-lucide="ban" style="width:12px;height:12px;"></i> Deactivate
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<script>
(function () {
  var selects = document.querySelectorAll('[data-cpn-select]');
  function closeAll(except) {
    selects.forEach(function (el) {
      if (el !== except) {
        el.classList.remove('is-open');
        var btn = el.querySelector('.cpn-select-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
    });
  }
  selects.forEach(function (el) {
    var btn = el.querySelector('.cpn-select-btn');
    var input = el.querySelector('input[type="hidden"]');
    var labelEl = el.querySelector('[data-cpn-label]');
    var dotEl = btn ? btn.querySelector('.cpn-dot') : null;
    if (!btn) return;

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = !el.classList.contains('is-open');
      closeAll(el);
      el.classList.toggle('is-open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    el.querySelectorAll('.cpn-select-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        var val = opt.getAttribute('data-value') || '';
        var lbl = opt.getAttribute('data-label') || '';
        var dot = opt.getAttribute('data-dot') || '#4f46e5';
        if (input) input.value = val;
        if (labelEl) labelEl.textContent = lbl;
        if (dotEl) dotEl.style.background = dot;
        el.querySelectorAll('.cpn-select-opt').forEach(function (o) {
          o.classList.toggle('is-selected', o === opt);
        });
        closeAll(null);
      });
    });
  });

  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAll(null);
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
