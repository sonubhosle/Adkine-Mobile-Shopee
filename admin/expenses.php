<?php
/**
 * MobileShopFlat — Admin Expenses Management
 */

$pageTitle = 'Expenses Management';
require_once __DIR__ . '/../includes/admin-header.php';

// ── Handle POST actions ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $title            = trim($_POST['title'] ?? '');
        $category         = $_POST['category'] ?? 'other';
        $amount           = (float)($_POST['amount'] ?? 0);
        $expense_date     = trim($_POST['expense_date'] ?? '');
        $payment_method   = $_POST['payment_method'] ?? 'cash';
        $reference_number = trim($_POST['reference_number'] ?? '');
        $notes            = trim($_POST['notes'] ?? '');

        $errors = [];
        if ($title === '') $errors[] = 'Title is required.';
        if ($amount <= 0)  $errors[] = 'Amount must be greater than 0.';
        if ($expense_date === '' || !strtotime($expense_date)) $errors[] = 'A valid expense date is required.';

        if (empty($errors)) {
            db_query(
                "INSERT INTO expenses (title, category, amount, expense_date, payment_method, reference_number, notes, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$title, $category, $amount, $expense_date, $payment_method,
                 $reference_number ?: null, $notes ?: null, auth_id()]
            );
            set_flash('success', 'Expense recorded successfully.');
        } else {
            set_flash('error', implode(' ', $errors));
        }
        redirect(url('admin/expenses.php'));
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db_query("DELETE FROM expenses WHERE id=?", [$id]);
        set_flash('success', 'Expense deleted.');
        redirect(url('admin/expenses.php'));
    }
}

// ── Filters & Pagination ──────────────────────────────────────────────────────
$page       = max(1, (int)($_GET['page'] ?? 1));
$per_page   = 20;
$offset     = ($page - 1) * $per_page;

$filter_category  = trim($_GET['category'] ?? '');
$filter_date_from = trim($_GET['date_from'] ?? '');
$filter_date_to   = trim($_GET['date_to'] ?? '');
$filter_search    = trim($_GET['search'] ?? '');

$where  = [];
$params = [];

if ($filter_category !== '') {
    $where[]  = 'e.category = ?';
    $params[] = $filter_category;
}
if ($filter_date_from !== '') {
    $where[]  = 'e.expense_date >= ?';
    $params[] = $filter_date_from;
}
if ($filter_date_to !== '') {
    $where[]  = 'e.expense_date <= ?';
    $params[] = $filter_date_to;
}
if ($filter_search !== '') {
    $where[]  = 'e.title LIKE ?';
    $params[] = '%' . $filter_search . '%';
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total_rows  = (int)db_fetch_value("SELECT COUNT(*) FROM expenses e $where_sql", $params);
$total_pages = max(1, (int)ceil($total_rows / $per_page));

$expenses = db_fetch_all(
    "SELECT e.*, u.full_name AS creator_name
       FROM expenses e
  LEFT JOIN users u ON u.id = e.created_by
     $where_sql
  ORDER BY e.expense_date DESC, e.created_at DESC
     LIMIT $per_page OFFSET $offset",
    $params
);

// ── Summary Stats ─────────────────────────────────────────────────────────────
$month_total = (float)db_fetch_value(
    "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE MONTH(expense_date)=MONTH(NOW()) AND YEAR(expense_date)=YEAR(NOW())"
);
$year_total = (float)db_fetch_value(
    "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE YEAR(expense_date)=YEAR(NOW())"
);
$all_time_total = (float)db_fetch_value("SELECT COALESCE(SUM(amount),0) FROM expenses");

$categories      = ['operations', 'marketing', 'utilities', 'maintenance', 'repairs', 'salary', 'other'];
$payment_methods = [
    'cash'          => ['label' => 'Cash',          'dot' => '#10b981'],
    'bank_transfer' => ['label' => 'Bank Transfer', 'dot' => '#3b82f6'],
    'upi'           => ['label' => 'UPI',           'dot' => '#8b5cf6'],
    'card'          => ['label' => 'Card',          'dot' => '#f59e0b'],
];
$categoryDots = [
    'operations'  => '#3b82f6',
    'marketing'   => '#8b5cf6',
    'utilities'   => '#f59e0b',
    'maintenance' => '#10b981',
    'repairs'     => '#f97316',
    'salary'      => '#4f46e5',
    'other'       => '#64748b',
];

function expCategoryBadge(string $cat): string {
    $styles = [
        'operations'  => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
        'marketing'   => ['bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe'],
        'utilities'   => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a'],
        'maintenance' => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0'],
        'repairs'     => ['bg' => '#fff7ed', 'text' => '#c2410c', 'border' => '#fed7aa'],
        'salary'      => ['bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe'],
        'other'       => ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0'],
    ];
    $s = $styles[$cat] ?? $styles['other'];
    return '<span class="exp-badge" style="background:' . $s['bg'] . ';color:' . $s['text'] . ';border-color:' . $s['border'] . ';">'
         . htmlspecialchars(ucfirst($cat), ENT_QUOTES) . '</span>';
}

$selFilterCatLabel = $filter_category !== '' ? ucfirst($filter_category) : 'All Categories';
$selFilterCatDot   = $categoryDots[$filter_category] ?? '#94a3b8';
?>

<style>
    .exp-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .exp-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .exp-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .exp-eyebrow {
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
    .exp-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .exp-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .exp-count-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 14px;
        border-radius: 9999px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        font-size: 12px;
        font-weight: 700;
        color: #475569;
    }

    /* KPI Grid */
    .exp-kpi-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 768px) {
        .exp-kpi-grid { grid-template-columns: 1fr; }
    }
    .exp-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .exp-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .exp-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .exp-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .exp-kpi-hero .exp-kpi-label { color: #94a3b8; }
    .exp-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .exp-kpi-hero .exp-kpi-value { color: #ffffff; }

    /* Form & Filter Controls */
    .exp-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .exp-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
    }
    .exp-form-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
        padding: 20px;
    }
    @media (max-width: 900px) {
        .exp-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .exp-form-grid { grid-template-columns: 1fr; }
    }
    .exp-span-2 { grid-column: span 2 / span 2; }
    @media (max-width: 600px) {
        .exp-span-2 { grid-column: span 1 / span 1; }
    }
    .exp-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .exp-input,
    .exp-textarea {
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
    .exp-input:focus,
    .exp-textarea:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .exp-textarea { resize: vertical; min-height: 40px; }

    /* Custom Dropdown */
    .exp-select { position: relative; width: 100%; }
    .exp-select-btn {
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
    .exp-select-btn:hover { border-color: #94a3b8; }
    .exp-select.is-open .exp-select-btn {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .exp-select-val {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .exp-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .exp-chevron {
        width: 15px;
        height: 15px;
        color: #64748b;
        flex-shrink: 0;
        transition: transform .15s;
    }
    .exp-select.is-open .exp-chevron { transform: rotate(180deg); }
    .exp-select-menu {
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
        max-height: 240px;
        overflow-y: auto;
    }
    .exp-select.is-open .exp-select-menu { display: block; }
    .exp-select-opt {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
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
    .exp-select-opt:hover { background: #f8fafc; color: #0f172a; }
    .exp-select-opt.is-selected {
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
    }

    /* Buttons */
    .exp-btn-primary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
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
        transition: background .15s, transform .1s;
    }
    .exp-btn-primary:hover { background: #4338ca; }
    .exp-btn-secondary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 9px 15px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        transition: background .15s;
    }
    .exp-btn-secondary:hover { background: #f1f5f9; }
    .exp-btn-danger-sm {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid #fecdd3;
        background: #fff1f2;
        color: #be123c;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: background .15s;
    }
    .exp-btn-danger-sm:hover { background: #ffe4e6; }

    /* Filter Bar */
    .exp-filter-bar {
        padding: 16px 20px;
        display: grid;
        grid-template-columns: 1.5fr 1fr 0.9fr 0.9fr auto;
        gap: 12px;
        align-items: end;
    }
    @media (max-width: 1024px) {
        .exp-filter-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .exp-filter-bar { grid-template-columns: 1fr; }
    }

    /* Table */
    .exp-table-wrap { overflow-x: auto; }
    .exp-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .exp-table th {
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
    .exp-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .exp-table tbody tr:hover { background: #f8fafc; }
    .exp-table tbody tr:last-child td { border-bottom: none; }
    .exp-badge {
        display: inline-flex;
        align-items: center;
        padding: 3px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .exp-method-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 9px;
        border-radius: 8px;
        background: #f1f5f9;
        color: #334155;
        font-size: 11px;
        font-weight: 700;
        text-transform: capitalize;
        white-space: nowrap;
    }
    .exp-pagination {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 20px;
        border-top: 1px solid #f1f5f9;
        background: #fafafa;
        border-bottom-left-radius: 16px;
        border-bottom-right-radius: 16px;
    }
    .exp-page-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 34px;
        height: 34px;
        padding: 0 10px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        transition: all .15s;
    }
    .exp-page-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
    .exp-page-btn.is-active {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }
</style>

<div class="exp-wrap">

  <!-- Header -->
  <div class="exp-header">
    <div>
      <div class="exp-eyebrow">
        <i data-lucide="wallet" style="width:14px;height:14px;"></i>
        Financial Ledger
      </div>
      <h1 class="exp-title">Expenses Management</h1>
      <p class="exp-subtitle">Track operational costs, store overheads, salaries, and supplier payouts.</p>
    </div>
    <span class="exp-count-pill">
      <i data-lucide="layers" style="width:14px;height:14px;color:#4f46e5;"></i>
      <?= number_format($total_rows) ?> matching records
    </span>
  </div>

  <!-- Summary KPIs -->
  <div class="exp-kpi-grid">
    <div class="exp-card exp-kpi exp-kpi-hero">
      <span class="exp-kpi-icon" style="background:rgba(99,102,241,0.22);color:#a5b4fc;">
        <i data-lucide="calendar" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="exp-kpi-label">This Month</div>
        <div class="exp-kpi-value"><?= format_currency($month_total) ?></div>
      </div>
    </div>
    <div class="exp-card exp-kpi">
      <span class="exp-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="trending-up" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="exp-kpi-label">This Year</div>
        <div class="exp-kpi-value"><?= format_currency($year_total) ?></div>
      </div>
    </div>
    <div class="exp-card exp-kpi">
      <span class="exp-kpi-icon" style="background:#fffbeb;color:#d97706;">
        <i data-lucide="landmark" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="exp-kpi-label">All Time Total</div>
        <div class="exp-kpi-value"><?= format_currency($all_time_total) ?></div>
      </div>
    </div>
  </div>

  <!-- Record New Expense -->
  <div class="exp-card">
    <div class="exp-card-head">
      <h2 class="exp-card-title">
        <i data-lucide="plus-circle" style="width:16px;height:16px;color:#4f46e5;"></i>
        Record New Expense
      </h2>
      <span style="font-size:12px;color:#64748b;">Fields marked * are required</span>
    </div>
    <form method="POST" action="<?= url('admin/expenses.php') ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">

      <div class="exp-form-grid">
        <div class="exp-span-2">
          <label class="exp-label">Expense Title <span style="color:#e11d48;">*</span></label>
          <input type="text" name="title" required placeholder="e.g. Monthly shop rent or electricity bill" class="exp-input">
        </div>

        <div>
          <label class="exp-label">Category <span style="color:#e11d48;">*</span></label>
          <div class="exp-select" data-exp-select>
            <input type="hidden" name="category" value="operations">
            <button type="button" class="exp-select-btn" aria-expanded="false">
              <span class="exp-select-val">
                <span class="exp-dot" style="background:#3b82f6;"></span>
                <span data-exp-label>Operations</span>
              </span>
              <i data-lucide="chevron-down" class="exp-chevron"></i>
            </button>
            <div class="exp-select-menu">
              <?php foreach ($categories as $cat): ?>
                <button type="button" class="exp-select-opt <?= $cat === 'operations' ? 'is-selected' : '' ?>"
                        data-value="<?= e($cat) ?>" data-label="<?= e(ucfirst($cat)) ?>" data-dot="<?= $categoryDots[$cat] ?? '#64748b' ?>">
                  <span class="exp-select-val">
                    <span class="exp-dot" style="background:<?= $categoryDots[$cat] ?? '#64748b' ?>;"></span>
                    <span><?= e(ucfirst($cat)) ?></span>
                  </span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div>
          <label class="exp-label">Amount <span style="color:#e11d48;">*</span></label>
          <input type="number" name="amount" required min="0.01" step="0.01" placeholder="0.00" class="exp-input" style="font-variant-numeric:tabular-nums;">
        </div>

        <div>
          <label class="exp-label">Expense Date <span style="color:#e11d48;">*</span></label>
          <input type="date" name="expense_date" required value="<?= date('Y-m-d') ?>" class="exp-input">
        </div>

        <div>
          <label class="exp-label">Payment Method</label>
          <div class="exp-select" data-exp-select>
            <input type="hidden" name="payment_method" value="cash">
            <button type="button" class="exp-select-btn" aria-expanded="false">
              <span class="exp-select-val">
                <span class="exp-dot" style="background:#10b981;"></span>
                <span data-exp-label>Cash</span>
              </span>
              <i data-lucide="chevron-down" class="exp-chevron"></i>
            </button>
            <div class="exp-select-menu">
              <?php foreach ($payment_methods as $pmKey => $pmMeta): ?>
                <button type="button" class="exp-select-opt <?= $pmKey === 'cash' ? 'is-selected' : '' ?>"
                        data-value="<?= e($pmKey) ?>" data-label="<?= e($pmMeta['label']) ?>" data-dot="<?= $pmMeta['dot'] ?>">
                  <span class="exp-select-val">
                    <span class="exp-dot" style="background:<?= $pmMeta['dot'] ?>;"></span>
                    <span><?= e($pmMeta['label']) ?></span>
                  </span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div>
          <label class="exp-label">Reference # <span style="font-weight:500;text-transform:none;color:#94a3b8;">(optional)</span></label>
          <input type="text" name="reference_number" placeholder="Receipt / Transaction ID" class="exp-input">
        </div>

        <div class="exp-span-2">
          <label class="exp-label">Notes <span style="font-weight:500;text-transform:none;color:#94a3b8;">(optional)</span></label>
          <textarea name="notes" rows="1" placeholder="Additional details or vendor remarks…" class="exp-textarea"></textarea>
        </div>
      </div>

      <div style="padding:0 20px 18px;display:flex;justify-content:flex-end;">
        <button type="submit" class="exp-btn-primary">
          <i data-lucide="plus" style="width:15px;height:15px;"></i>
          Record Expense
        </button>
      </div>
    </form>
  </div>

  <!-- Filter & Ledger Card -->
  <div class="exp-card">
    <form method="GET" action="<?= url('admin/expenses.php') ?>" class="exp-filter-bar" style="border-bottom:1px solid #f1f5f9;">
      <div>
        <label class="exp-label">Search Title</label>
        <input type="text" name="search" value="<?= e($filter_search) ?>" placeholder="Search by expense title…" class="exp-input">
      </div>
      <div>
        <label class="exp-label">Category</label>
        <div class="exp-select" data-exp-select>
          <input type="hidden" name="category" value="<?= e($filter_category) ?>">
          <button type="button" class="exp-select-btn" aria-expanded="false">
            <span class="exp-select-val">
              <span class="exp-dot" style="background:<?= $selFilterCatDot ?>;"></span>
              <span data-exp-label><?= e($selFilterCatLabel) ?></span>
            </span>
            <i data-lucide="chevron-down" class="exp-chevron"></i>
          </button>
          <div class="exp-select-menu">
            <button type="button" class="exp-select-opt <?= $filter_category === '' ? 'is-selected' : '' ?>"
                    data-value="" data-label="All Categories" data-dot="#94a3b8">
              <span class="exp-select-val">
                <span class="exp-dot" style="background:#94a3b8;"></span>
                <span>All Categories</span>
              </span>
            </button>
            <?php foreach ($categories as $cat): ?>
              <button type="button" class="exp-select-opt <?= $filter_category === $cat ? 'is-selected' : '' ?>"
                      data-value="<?= e($cat) ?>" data-label="<?= e(ucfirst($cat)) ?>" data-dot="<?= $categoryDots[$cat] ?? '#64748b' ?>">
                <span class="exp-select-val">
                  <span class="exp-dot" style="background:<?= $categoryDots[$cat] ?? '#64748b' ?>;"></span>
                  <span><?= e(ucfirst($cat)) ?></span>
                </span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div>
        <label class="exp-label">Date From</label>
        <input type="date" name="date_from" value="<?= e($filter_date_from) ?>" class="exp-input">
      </div>
      <div>
        <label class="exp-label">Date To</label>
        <input type="date" name="date_to" value="<?= e($filter_date_to) ?>" class="exp-input">
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="exp-btn-primary">
          <i data-lucide="search" style="width:14px;height:14px;"></i>
          Filter
        </button>
        <a href="<?= url('admin/expenses.php') ?>" class="exp-btn-secondary">
          <i data-lucide="rotate-ccw" style="width:14px;height:14px;"></i>
          Clear
        </a>
      </div>
    </form>

    <div class="exp-table-wrap">
      <table class="exp-table">
        <thead>
          <tr>
            <th>Title &amp; Notes</th>
            <th>Category</th>
            <th style="text-align:right;">Amount</th>
            <th>Date</th>
            <th>Payment Method</th>
            <th>Reference #</th>
            <th>Created By</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($expenses)): ?>
            <tr>
              <td colspan="8" style="padding:44px 16px;text-align:center;color:#94a3b8;">
                <i data-lucide="receipt" style="width:28px;height:28px;margin:0 auto 8px;display:block;opacity:.5;"></i>
                No expense records match your filters.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($expenses as $exp): ?>
              <?php $pmDot = $payment_methods[$exp['payment_method']]['dot'] ?? '#64748b'; ?>
              <tr>
                <td>
                  <div style="font-weight:700;color:#0f172a;"><?= e($exp['title']) ?></div>
                  <?php if (!empty($exp['notes'])): ?>
                    <div style="font-size:12px;color:#64748b;margin-top:2px;max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                      <?= e($exp['notes']) ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td><?= expCategoryBadge((string)$exp['category']) ?></td>
                <td style="text-align:right;font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?= format_currency($exp['amount']) ?>
                </td>
                <td style="color:#475569;white-space:nowrap;">
                  <?= e(date('d M Y', strtotime($exp['expense_date']))) ?>
                </td>
                <td>
                  <span class="exp-method-pill">
                    <span class="exp-dot" style="background:<?= $pmDot ?>;"></span>
                    <?= e(str_replace('_', ' ', $exp['payment_method'])) ?>
                  </span>
                </td>
                <td style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:#64748b;">
                  <?= !empty($exp['reference_number']) ? e($exp['reference_number']) : '—' ?>
                </td>
                <td style="color:#475569;"><?= e($exp['creator_name'] ?? '—') ?></td>
                <td style="text-align:right;">
                  <form method="POST" action="<?= url('admin/expenses.php') ?>"
                        onsubmit="return confirm('Delete this expense permanently?')" style="display:inline-block;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$exp['id'] ?>">
                    <button type="submit" class="exp-btn-danger-sm">
                      <i data-lucide="trash-2" style="width:12px;height:12px;"></i>
                      Delete
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($total_pages > 1): ?>
      <div class="exp-pagination">
        <span style="font-size:12px;font-weight:600;color:#64748b;">
          Page <?= $page ?> of <?= $total_pages ?> · <?= number_format($total_rows) ?> records
        </span>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <?php for ($p = 1; $p <= $total_pages; $p++): ?>
            <?php $q = http_build_query(array_merge($_GET, ['page' => $p])); ?>
            <a href="<?= url('admin/expenses.php') ?>?<?= $q ?>"
               class="exp-page-btn <?= $p === $page ? 'is-active' : '' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

</div>

<script>
(function () {
  var selects = document.querySelectorAll('[data-exp-select]');
  function closeAll(except) {
    selects.forEach(function (el) {
      if (el !== except) {
        el.classList.remove('is-open');
        var btn = el.querySelector('.exp-select-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
    });
  }
  selects.forEach(function (el) {
    var btn = el.querySelector('.exp-select-btn');
    var input = el.querySelector('input[type="hidden"]');
    var labelEl = el.querySelector('[data-exp-label]');
    var dotEl = btn ? btn.querySelector('.exp-dot') : null;
    if (!btn) return;

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = !el.classList.contains('is-open');
      closeAll(el);
      el.classList.toggle('is-open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    el.querySelectorAll('.exp-select-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        var val = opt.getAttribute('data-value') || '';
        var lbl = opt.getAttribute('data-label') || '';
        var dot = opt.getAttribute('data-dot') || '#64748b';
        if (input) input.value = val;
        if (labelEl) labelEl.textContent = lbl;
        if (dotEl) dotEl.style.background = dot;
        el.querySelectorAll('.exp-select-opt').forEach(function (o) {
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
