<?php
/**
 * MobileShopFlat — Admin Inventory Levels & Stock Adjustment
 */

$pageTitle = 'Inventory Levels';
require_once __DIR__ . '/../includes/admin-header.php';
require_once __DIR__ . '/../includes/inventory-functions.php';

// Handle Stock Adjustment POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $productId = (int)($_POST['product_id'] ?? 0);
    $variantId = !empty($_POST['variant_id']) ? (int)$_POST['variant_id'] : null;
    $type = trim((string)($_POST['type'] ?? 'in'));
    $quantity = (int)($_POST['quantity'] ?? 0);
    $notes = trim((string)($_POST['notes'] ?? ''));

    if ($productId <= 0 || $quantity < 0 || $notes === '') {
        set_flash('error', 'Please provide a valid product, quantity, and reason.');
    } else {
        try {
            if ($type === 'in') {
                inventory_add_stock($productId, $variantId, $quantity, 'manual_in', 'MANUAL-' . time(), 0.00, $notes, auth_id());
                set_flash('success', "Added {$quantity} units to inventory.");
            } elseif ($type === 'out') {
                inventory_deduct_stock($productId, $variantId, $quantity, 'manual_out', 'MANUAL-' . time(), $notes, auth_id());
                set_flash('success', "Deducted {$quantity} units from inventory.");
            } elseif ($type === 'adjustment') {
                inventory_adjust_stock($productId, $variantId, $quantity, $notes, auth_id());
                set_flash('success', "Stock level adjusted to exact count of {$quantity}.");
            }
        } catch (\Throwable $e) {
            set_flash('error', $e->getMessage());
        }
    }
    redirect(url('/admin/inventory.php'));
}

$search = trim((string)($_GET['search'] ?? ''));
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;

$where = '';
$params = [];
if ($search !== '') {
    $where = "WHERE (p.name LIKE ? OR p.sku LIKE ? OR pv.sku LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%"];
}

$total = (int)(db_fetch_value(
    "SELECT COUNT(*) FROM inventory i
     JOIN products p ON i.product_id = p.id
     LEFT JOIN product_variants pv ON i.variant_id = pv.id
     $where",
    $params
) ?? 0);
$pages = max(1, (int)ceil($total / $limit));

$items = db_fetch_all(
    "SELECT i.*, p.name AS product_name, COALESCE(pv.sku, p.sku) AS sku, pv.variant_name
     FROM inventory i
     JOIN products p ON i.product_id = p.id
     LEFT JOIN product_variants pv ON i.variant_id = pv.id
     $where
     ORDER BY i.current_stock ASC
     LIMIT $limit OFFSET $offset",
    $params
);

// All items for adjustment dropdown
$allItems = db_fetch_all(
    "SELECT i.product_id, i.variant_id, i.current_stock, p.name AS product_name, pv.variant_name
     FROM inventory i
     JOIN products p ON i.product_id = p.id
     LEFT JOIN product_variants pv ON i.variant_id = pv.id
     WHERE p.is_active = 1
     ORDER BY p.name ASC"
);

// Summary KPIs
$total_skus    = (int)(db_fetch_value("SELECT COUNT(*) FROM inventory") ?? 0);
$total_units   = (int)(db_fetch_value("SELECT COALESCE(SUM(current_stock), 0) FROM inventory") ?? 0);
$low_stock_cnt = (int)(db_fetch_value("SELECT COUNT(*) FROM inventory WHERE current_stock <= min_stock_threshold AND current_stock > 0") ?? 0);
$out_stock_cnt = (int)(db_fetch_value("SELECT COUNT(*) FROM inventory WHERE current_stock <= 0") ?? 0);
?>

<style>
    .invt-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .invt-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .invt-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .invt-eyebrow {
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
    .invt-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .invt-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .invt-head-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }
    .invt-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 15px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
        transition: background .15s, border-color .15s;
    }
    .invt-btn-secondary:hover { background: #f8fafc; border-color: #cbd5e1; }
    .invt-btn-alert {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 15px;
        border-radius: 11px;
        border: 1px solid #fecdd3;
        background: #fff1f2;
        color: #be123c;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        transition: background .15s;
    }
    .invt-btn-alert:hover { background: #ffe4e6; }
    .invt-btn-primary {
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
        transition: background .15s;
    }
    .invt-btn-primary:hover { background: #4338ca; }

    /* KPI Grid */
    .invt-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 1024px) {
        .invt-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .invt-kpi-grid { grid-template-columns: 1fr; }
    }
    .invt-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
        text-decoration: none;
    }
    .invt-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .invt-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .invt-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .invt-kpi-hero .invt-kpi-label { color: #94a3b8; }
    .invt-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .invt-kpi-hero .invt-kpi-value { color: #ffffff; }

    /* Form */
    .invt-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .invt-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
    }
    .invt-form-grid {
        display: grid;
        grid-template-columns: 1.5fr 1fr 0.7fr 1.3fr;
        gap: 14px;
        padding: 20px;
    }
    @media (max-width: 1100px) {
        .invt-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .invt-form-grid { grid-template-columns: 1fr; }
    }
    .invt-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .invt-input {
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
    .invt-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }

    /* Custom Dropdown */
    .invt-select { position: relative; width: 100%; }
    .invt-select-btn {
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
    .invt-select-btn:hover { border-color: #94a3b8; }
    .invt-select.is-open .invt-select-btn {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .invt-select-val {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .invt-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .invt-chevron {
        width: 15px;
        height: 15px;
        color: #64748b;
        flex-shrink: 0;
        transition: transform .15s;
    }
    .invt-select.is-open .invt-chevron { transform: rotate(180deg); }
    .invt-select-menu {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        right: 0;
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
        padding: 6px;
        display: none;
        max-height: 270px;
        overflow-y: auto;
    }
    .invt-select.is-open .invt-select-menu { display: block; }
    .invt-select-search {
        width: 100%;
        padding: 7px 10px;
        margin-bottom: 6px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        font-size: 12px;
        outline: none;
    }
    .invt-select-search:focus { border-color: #4f46e5; }
    .invt-select-opt {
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
    .invt-select-opt:hover { background: #f8fafc; color: #0f172a; }
    .invt-select-opt.is-selected {
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
    }

    /* Table */
    .invt-table-wrap { overflow-x: auto; }
    .invt-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .invt-table th {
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
    .invt-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .invt-table tbody tr:hover { background: #f8fafc; }
    .invt-table tbody tr:last-child td { border-bottom: none; }

    .invt-stock-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 44px;
        padding: 4px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 12px;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
    }
    .invt-pagination {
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
    .invt-page-btn {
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
    .invt-page-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
    .invt-page-btn.is-active {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }
</style>

<div class="invt-wrap">

  <!-- Header -->
  <div class="invt-header">
    <div>
      <div class="invt-eyebrow">
        <i data-lucide="boxes" style="width:14px;height:14px;"></i>
        Stock Control
      </div>
      <h1 class="invt-title">Inventory Levels</h1>
      <p class="invt-subtitle">Monitor real-time stock availability, rack locations, and record manual stock adjustments.</p>
    </div>
    <div class="invt-head-actions">
      <a href="<?= url('/admin/inventory-movements.php') ?>" class="invt-btn-secondary">
        <i data-lucide="history" style="width:15px;height:15px;color:#64748b;"></i>
        Movement History
      </a>
      <a href="<?= url('/admin/inventory-low-stock.php') ?>" class="invt-btn-alert">
        <i data-lucide="alert-triangle" style="width:15px;height:15px;"></i>
        Low Stock Alerts
      </a>
    </div>
  </div>

  <!-- Summary KPIs -->
  <div class="invt-kpi-grid">
    <div class="invt-card invt-kpi invt-kpi-hero">
      <span class="invt-kpi-icon" style="background:rgba(99,102,241,0.22);color:#a5b4fc;">
        <i data-lucide="layers" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="invt-kpi-label">Tracked SKUs</div>
        <div class="invt-kpi-value"><?= number_format($total_skus) ?></div>
      </div>
    </div>
    <div class="invt-card invt-kpi">
      <span class="invt-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="package-check" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="invt-kpi-label">Total Units in Stock</div>
        <div class="invt-kpi-value"><?= number_format($total_units) ?></div>
      </div>
    </div>
    <a href="<?= url('/admin/inventory-low-stock.php') ?>" class="invt-card invt-kpi">
      <span class="invt-kpi-icon" style="background:#fffbeb;color:#d97706;">
        <i data-lucide="alert-triangle" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="invt-kpi-label">Low Stock SKUs</div>
        <div class="invt-kpi-value"><?= number_format($low_stock_cnt) ?></div>
      </div>
    </a>
    <div class="invt-card invt-kpi">
      <span class="invt-kpi-icon" style="background:#fff1f2;color:#e11d48;">
        <i data-lucide="package-x" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="invt-kpi-label">Out of Stock</div>
        <div class="invt-kpi-value"><?= number_format($out_stock_cnt) ?></div>
      </div>
    </div>
  </div>

  <!-- Adjust Stock Form -->
  <div class="invt-card">
    <div class="invt-card-head">
      <h2 class="invt-card-title">
        <i data-lucide="package-plus" style="width:16px;height:16px;color:#059669;"></i>
        Adjust Stock
      </h2>
      <span style="font-size:12px;color:#64748b;">Receive, deduct, or reconcile physical inventory</span>
    </div>

    <form method="POST" action="<?= url('/admin/inventory.php') ?>" id="invtAdjustForm">
      <?= csrf_field() ?>
      <input type="hidden" name="product_id" id="invtProductId" value="">
      <input type="hidden" name="variant_id" id="invtVariantId" value="">

      <div class="invt-form-grid">
        <div>
          <label class="invt-label">Product / Variant <span style="color:#e11d48;">*</span></label>
          <div class="invt-select" data-invt-select="item">
            <input type="hidden" name="stock_item" id="invtStockItemVal" value="">
            <button type="button" class="invt-select-btn" aria-expanded="false">
              <span class="invt-select-val">
                <span class="invt-dot" style="background:#94a3b8;"></span>
                <span data-invt-label>Select item…</span>
              </span>
              <i data-lucide="chevron-down" class="invt-chevron"></i>
            </button>
            <div class="invt-select-menu">
              <input type="text" class="invt-select-search" placeholder="Search product…" data-invt-search>
              <?php foreach ($allItems as $it): ?>
                <?php
                  $itemVal   = (int)$it['product_id'] . ':' . (int)($it['variant_id'] ?? 0);
                  $itemLabel = $it['product_name'] . ($it['variant_name'] ? ' (' . $it['variant_name'] . ')' : '');
                  $qty       = (int)$it['current_stock'];
                  $dotColor  = $qty <= 0 ? '#f43f5e' : '#10b981';
                ?>
                <button type="button" class="invt-select-opt"
                        data-value="<?= e($itemVal) ?>"
                        data-label="<?= e($itemLabel) ?>"
                        data-dot="<?= $dotColor ?>">
                  <span class="invt-select-val">
                    <span class="invt-dot" style="background:<?= $dotColor ?>;"></span>
                    <span><?= e($itemLabel) ?></span>
                  </span>
                  <span style="font-size:11px;font-weight:700;color:#64748b;white-space:nowrap;"><?= $qty ?> in stock</span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div>
          <label class="invt-label">Operation</label>
          <div class="invt-select" data-invt-select="type">
            <input type="hidden" name="type" value="in">
            <button type="button" class="invt-select-btn" aria-expanded="false">
              <span class="invt-select-val">
                <span class="invt-dot" style="background:#10b981;"></span>
                <span data-invt-label>Stock In (+)</span>
              </span>
              <i data-lucide="chevron-down" class="invt-chevron"></i>
            </button>
            <div class="invt-select-menu">
              <button type="button" class="invt-select-opt is-selected" data-value="in" data-label="Stock In (+)" data-dot="#10b981">
                <span class="invt-select-val"><span class="invt-dot" style="background:#10b981;"></span><span>Stock In (+)</span></span>
              </button>
              <button type="button" class="invt-select-opt" data-value="out" data-label="Stock Out (-)" data-dot="#f43f5e">
                <span class="invt-select-val"><span class="invt-dot" style="background:#f43f5e;"></span><span>Stock Out (-)</span></span>
              </button>
              <button type="button" class="invt-select-opt" data-value="adjustment" data-label="Set Exact Count (=)" data-dot="#4f46e5">
                <span class="invt-select-val"><span class="invt-dot" style="background:#4f46e5;"></span><span>Set Exact Count (=)</span></span>
              </button>
            </div>
          </div>
        </div>

        <div>
          <label class="invt-label">Quantity <span style="color:#e11d48;">*</span></label>
          <input type="number" name="quantity" min="0" required placeholder="Units count" class="invt-input" style="font-variant-numeric:tabular-nums;">
        </div>

        <div>
          <label class="invt-label">Reason / Reference <span style="color:#e11d48;">*</span></label>
          <input name="notes" maxlength="255" required placeholder="e.g. Audit correction, damage write-off" class="invt-input">
        </div>
      </div>

      <div style="padding:0 20px 18px;display:flex;justify-content:flex-end;">
        <button type="submit" class="invt-btn-primary">
          <i data-lucide="arrow-left-right" style="width:15px;height:15px;"></i>
          Apply Adjustment
        </button>
      </div>
    </form>
  </div>

  <!-- Stock On Hand Table -->
  <div class="invt-card">
    <div class="invt-card-head">
      <div>
        <h2 class="invt-card-title">
          <i data-lucide="clipboard-list" style="width:16px;height:16px;color:#4f46e5;"></i>
          Stock on Hand
        </h2>
        <p style="margin:2px 0 0;font-size:12px;color:#64748b;">
          Showing <?= count($items) ?> of <?= number_format($total) ?> records · Page <?= $page ?> of <?= $pages ?>
        </p>
      </div>
      <form method="GET" action="<?= url('/admin/inventory.php') ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <div style="position:relative;min-width:240px;">
          <i data-lucide="search" style="width:15px;height:15px;color:#94a3b8;position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;"></i>
          <input name="search" value="<?= e($search) ?>" placeholder="Product name or SKU…" class="invt-input" style="padding-left:34px;">
        </div>
        <button type="submit" class="invt-btn-primary" style="padding:9px 14px;">Search</button>
        <?php if ($search !== ''): ?>
          <a href="<?= url('/admin/inventory.php') ?>" class="invt-btn-secondary">Clear</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="invt-table-wrap">
      <table class="invt-table">
        <thead>
          <tr>
            <th>Product</th>
            <th>SKU</th>
            <th>Variant</th>
            <th>Rack Location</th>
            <th style="text-align:right;">Available Units</th>
            <th style="text-align:right;">Alert Threshold</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($items)): ?>
            <tr>
              <td colspan="6" style="padding:44px 16px;text-align:center;color:#94a3b8;">
                No inventory records found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <?php
                $stockQty = (int)$item['current_stock'];
                $thresh   = (int)$item['min_stock_threshold'];
                if ($stockQty <= 0) {
                    $pillStyle = 'background:#fff1f2;color:#be123c;border-color:#fecdd3;';
                } elseif ($stockQty <= $thresh) {
                    $pillStyle = 'background:#fffbeb;color:#b45309;border-color:#fde68a;';
                } else {
                    $pillStyle = 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;';
                }
              ?>
              <tr>
                <td style="font-weight:700;color:#0f172a;"><?= e($item['product_name']) ?></td>
                <td style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:#64748b;">
                  <?= e($item['sku']) ?>
                </td>
                <td style="color:#475569;"><?= e($item['variant_name'] ?? 'Standard') ?></td>
                <td style="color:#475569;"><?= e($item['location_rack'] ?? 'Main Display') ?></td>
                <td style="text-align:right;">
                  <span class="invt-stock-pill" style="<?= $pillStyle ?>">
                    <?= $stockQty ?>
                  </span>
                </td>
                <td style="text-align:right;font-weight:700;color:#64748b;font-variant-numeric:tabular-nums;">
                  <?= $thresh ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div class="invt-pagination">
        <span style="font-size:12px;font-weight:600;color:#64748b;">
          Page <?= $page ?> of <?= $pages ?> · <?= number_format($total) ?> records
        </span>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a href="<?= url('/admin/inventory.php?page=' . $p . ($search !== '' ? '&search=' . urlencode($search) : '')) ?>"
               class="invt-page-btn <?= $p === $page ? 'is-active' : '' ?>">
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
  var selects = document.querySelectorAll('[data-invt-select]');
  function closeAll(except) {
    selects.forEach(function (el) {
      if (el !== except) {
        el.classList.remove('is-open');
        var btn = el.querySelector('.invt-select-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  selects.forEach(function (el) {
    var btn = el.querySelector('.invt-select-btn');
    var input = el.querySelector('input[type="hidden"]');
    var labelEl = el.querySelector('[data-invt-label]');
    var dotEl = btn ? btn.querySelector('.invt-dot') : null;
    var searchInput = el.querySelector('[data-invt-search]');
    if (!btn) return;

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = !el.classList.contains('is-open');
      closeAll(el);
      el.classList.toggle('is-open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (willOpen && searchInput) {
        setTimeout(function () { searchInput.focus(); }, 20);
      }
    });

    if (searchInput) {
      searchInput.addEventListener('click', function (e) { e.stopPropagation(); });
      searchInput.addEventListener('input', function () {
        var q = searchInput.value.trim().toLowerCase();
        el.querySelectorAll('.invt-select-opt').forEach(function (opt) {
          var txt = (opt.getAttribute('data-label') || '').toLowerCase();
          opt.style.display = (!q || txt.indexOf(q) !== -1) ? 'flex' : 'none';
        });
      });
    }

    el.querySelectorAll('.invt-select-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        var val = opt.getAttribute('data-value') || '';
        var lbl = opt.getAttribute('data-label') || '';
        var dot = opt.getAttribute('data-dot') || '#4f46e5';
        if (input) input.value = val;
        if (labelEl) labelEl.textContent = lbl;
        if (dotEl) dotEl.style.background = dot;
        el.querySelectorAll('.invt-select-opt').forEach(function (o) {
          o.classList.toggle('is-selected', o === opt);
        });
        if (el.getAttribute('data-invt-select') === 'item') {
          var parts = val.split(':');
          var pEl = document.getElementById('invtProductId');
          var vEl = document.getElementById('invtVariantId');
          if (pEl) pEl.value = parts[0] || '';
          if (vEl) vEl.value = parts[1] || '';
        }
        closeAll(null);
      });
    });
  });

  var form = document.getElementById('invtAdjustForm');
  if (form) {
    form.addEventListener('submit', function (e) {
      var val = document.getElementById('invtStockItemVal').value;
      if (!val) {
        e.preventDefault();
        alert('Please select a Product / Variant first.');
      }
    });
  }

  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAll(null);
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
