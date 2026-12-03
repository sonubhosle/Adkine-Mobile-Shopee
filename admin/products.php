<?php
/**
 * MobileShopFlat — Admin Products List
 */

$pageTitle = 'Products Catalog';
require_once __DIR__ . '/../includes/admin-header.php';

// Handle Delete via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        db_begin();
        try {
            $orderCount = (int)db_fetch_value("SELECT COUNT(*) FROM order_items WHERE product_id = ?", [$id]);
            if ($orderCount > 0) {
                db_query("DELETE FROM order_items WHERE product_id = ?", [$id]);
            }
            $posCount = (int)db_fetch_value("SELECT COUNT(*) FROM pos_sale_items WHERE product_id = ?", [$id]);
            if ($posCount > 0) {
                db_query("DELETE FROM pos_sale_items WHERE product_id = ?", [$id]);
            }
            $product = db_fetch_one("SELECT thumbnail FROM products WHERE id = ?", [$id]);
            if ($product && !empty($product['thumbnail'])) {
                $thumbPath = ROOT_PATH . '/' . ltrim($product['thumbnail'], '/');
                if (is_file($thumbPath)) {
                    @unlink($thumbPath);
                }
            }
            db_query("DELETE FROM products WHERE id = ?", [$id]);
            db_commit();
            set_flash('success', 'Product deleted permanently.');
        } catch (Throwable $e) {
            db_rollback();
            set_flash('error', 'Failed to delete product: ' . $e->getMessage());
        }
    }
    redirect(url('/admin/products.php'));
}

// Handle Deactivation via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'deactivate') {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        db_query("UPDATE products SET is_active = 0 WHERE id = ?", [$id]);
        set_flash('success', 'Product deactivated successfully.');
    }
    redirect(url('/admin/products.php'));
}

$search     = trim((string)($_GET['search'] ?? ''));
$catFilter  = (int)($_GET['category_id'] ?? 0);
$stateFilter = trim((string)($_GET['state'] ?? ''));
$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 15;
$offset     = ($page - 1) * $limit;

$whereParts = [];
$params     = [];
if ($search !== '') {
    $whereParts[] = "(p.name LIKE ? OR p.sku LIKE ?)";
    $params[]     = "%$search%";
    $params[]     = "%$search%";
}
if ($catFilter > 0) {
    $whereParts[] = "p.category_id = ?";
    $params[]     = $catFilter;
}
if ($stateFilter === 'active') {
    $whereParts[] = "p.is_active = 1";
} elseif ($stateFilter === 'inactive') {
    $whereParts[] = "p.is_active = 0";
}

$where = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$total = (int)(db_fetch_value("SELECT COUNT(*) FROM products p $where", $params) ?? 0);
$pages = max(1, (int)ceil($total / $limit));

$products = db_fetch_all(
    "SELECT p.*, c.name AS category_name, b.name AS brand_name,
            COALESCE(SUM(i.current_stock), 0) AS total_stock
     FROM products p
     LEFT JOIN categories c ON p.category_id = c.id
     LEFT JOIN brands b ON p.brand_id = b.id
     LEFT JOIN inventory i ON i.product_id = p.id
     $where
     GROUP BY p.id
     ORDER BY p.created_at DESC
     LIMIT $limit OFFSET $offset",
    $params
);

$categories = db_fetch_all("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name");

// KPI Summary
$kpi_total    = (int)(db_fetch_value("SELECT COUNT(*) FROM products") ?? 0);
$kpi_active   = (int)(db_fetch_value("SELECT COUNT(*) FROM products WHERE is_active = 1") ?? 0);
$kpi_featured = (int)(db_fetch_value("SELECT COUNT(*) FROM products WHERE is_featured = 1 AND is_active = 1") ?? 0);
$kpi_low      = (int)(db_fetch_value(
    "SELECT COUNT(*) FROM (
        SELECT p.id, COALESCE(SUM(i.current_stock), 0) AS qty
        FROM products p
        LEFT JOIN inventory i ON i.product_id = p.id
        GROUP BY p.id
        HAVING qty <= 5
    ) t"
) ?? 0);

$selCatLabel = 'All Categories';
foreach ($categories as $c) {
    if ((int)$c['id'] === $catFilter) {
        $selCatLabel = $c['name'];
        break;
    }
}
$stateLabels = ['' => 'All States', 'active' => 'Active Only', 'inactive' => 'Inactive Only'];
$stateDots   = ['' => '#94a3b8', 'active' => '#10b981', 'inactive' => '#f43f5e'];
$selStateLabel = $stateLabels[$stateFilter] ?? 'All States';
$selStateDot   = $stateDots[$stateFilter] ?? '#94a3b8';

$filterQs = http_build_query(array_filter([
    'search'      => $search,
    'category_id' => $catFilter > 0 ? $catFilter : '',
    'state'       => $stateFilter,
], static fn($v) => $v !== ''));
?>

<style>
    .prd-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .prd-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .prd-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .prd-eyebrow {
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
    .prd-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .prd-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }

    /* KPIs */
    .prd-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 1024px) {
        .prd-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .prd-kpi-grid { grid-template-columns: 1fr; }
    }
    .prd-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .prd-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .prd-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .prd-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .prd-kpi-hero .prd-kpi-label { color: #94a3b8; }
    .prd-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .prd-kpi-hero .prd-kpi-value { color: #ffffff; }

    /* Filter Bar */
    .prd-filter-bar {
        padding: 16px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: grid;
        grid-template-columns: 1.5fr 1fr 1fr auto;
        gap: 12px;
        align-items: end;
    }
    @media (max-width: 1024px) {
        .prd-filter-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .prd-filter-bar { grid-template-columns: 1fr; }
    }
    .prd-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .prd-input {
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
    .prd-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }

    /* Custom Dropdown */
    .prd-select { position: relative; width: 100%; }
    .prd-select-btn {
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
    }
    .prd-select.is-open .prd-select-btn {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .prd-select-val {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .prd-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .prd-chevron {
        width: 15px;
        height: 15px;
        color: #64748b;
        transition: transform .15s;
    }
    .prd-select.is-open .prd-chevron { transform: rotate(180deg); }
    .prd-select-menu {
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
    .prd-select.is-open .prd-select-menu { display: block; }
    .prd-select-opt {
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
    .prd-select-opt:hover { background: #f8fafc; color: #0f172a; }
    .prd-select-opt.is-selected {
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
    }

    /* Buttons */
    .prd-btn-primary {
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
        transition: background .15s;
    }
    .prd-btn-primary:hover { background: #4338ca; }
    .prd-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 9px 14px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }
    .prd-btn-secondary:hover { background: #f1f5f9; }
    .prd-btn-sm {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }
    .prd-btn-sm.is-indigo { color: #4338ca; border-color: #c7d2fe; background: #eef2ff; }
    .prd-btn-sm.is-indigo:hover { background: #e0e7ff; }
    .prd-btn-sm.is-rose { color: #be123c; border-color: #fecdd3; background: #fff1f2; }
    .prd-btn-sm.is-rose:hover { background: #ffe4e6; }

    /* Table */
    .prd-table-wrap { overflow-x: auto; }
    .prd-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .prd-table th {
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
    .prd-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .prd-table tbody tr:hover { background: #f8fafc; }
    .prd-table tbody tr:last-child td { border-bottom: none; }

    .prd-thumb {
        width: 44px;
        height: 44px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
    }
    .prd-disc-pill {
        display: inline-flex;
        padding: 2px 7px;
        border-radius: 9999px;
        background: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
        font-size: 10px;
        font-weight: 800;
        margin-left: 4px;
    }
    .prd-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 11px;
        font-weight: 700;
    }
    .prd-pagination {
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
    .prd-page-btn {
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
    }
    .prd-page-btn.is-active {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }

    /* Delete Modal */
    .prd-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 80;
        background: rgba(15, 23, 42, 0.55);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .prd-modal-backdrop.is-open { display: flex; }
    .prd-modal {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 25px 50px rgba(15, 23, 42, 0.22);
        width: 100%;
        max-width: 400px;
        padding: 24px;
    }
</style>

<div class="prd-wrap">

  <!-- Header -->
  <div class="prd-header">
    <div>
      <div class="prd-eyebrow">
        <i data-lucide="smartphone" style="width:14px;height:14px;"></i>
        Catalog &amp; Pricing
      </div>
      <h1 class="prd-title">Products Catalog</h1>
      <p class="prd-subtitle">Manage phones, accessories, base &amp; sale pricing, discounts, and live stock.</p>
    </div>
    <a href="<?= url('/admin/product-create.php') ?>" class="prd-btn-primary">
      <i data-lucide="plus" style="width:16px;height:16px;"></i>
      Add Product
    </a>
  </div>

  <!-- KPIs -->
  <div class="prd-kpi-grid">
    <div class="prd-card prd-kpi prd-kpi-hero">
      <span class="prd-kpi-icon" style="background:rgba(99,102,241,0.22);color:#a5b4fc;">
        <i data-lucide="package" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="prd-kpi-label">Total Products</div>
        <div class="prd-kpi-value"><?= number_format($kpi_total) ?></div>
      </div>
    </div>
    <div class="prd-card prd-kpi">
      <span class="prd-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="check-circle-2" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="prd-kpi-label">Active Listings</div>
        <div class="prd-kpi-value"><?= number_format($kpi_active) ?></div>
      </div>
    </div>
    <div class="prd-card prd-kpi">
      <span class="prd-kpi-icon" style="background:#fff1f2;color:#e11d48;">
        <i data-lucide="alert-triangle" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="prd-kpi-label">Low / Out Stock</div>
        <div class="prd-kpi-value"><?= number_format($kpi_low) ?></div>
      </div>
    </div>
    <div class="prd-card prd-kpi">
      <span class="prd-kpi-icon" style="background:#fffbeb;color:#d97706;">
        <i data-lucide="star" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="prd-kpi-label">Featured</div>
        <div class="prd-kpi-value"><?= number_format($kpi_featured) ?></div>
      </div>
    </div>
  </div>

  <!-- Filters + Table Card -->
  <div class="prd-card">
    <form method="GET" action="<?= url('/admin/products.php') ?>" class="prd-filter-bar">
      <div>
        <label class="prd-label">Search Product or SKU</label>
        <div style="position:relative;">
          <i data-lucide="search" style="width:15px;height:15px;color:#94a3b8;position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;"></i>
          <input name="search" value="<?= e($search) ?>" placeholder="Search by product name or SKU…" class="prd-input" style="padding-left:34px;">
        </div>
      </div>

      <div>
        <label class="prd-label">Category</label>
        <div class="prd-select" data-prd-select>
          <input type="hidden" name="category_id" value="<?= $catFilter > 0 ? $catFilter : '' ?>">
          <button type="button" class="prd-select-btn" aria-expanded="false">
            <span class="prd-select-val">
              <span class="prd-dot" style="background:<?= $catFilter > 0 ? '#4f46e5' : '#94a3b8' ?>;"></span>
              <span data-prd-label><?= e($selCatLabel) ?></span>
            </span>
            <i data-lucide="chevron-down" class="prd-chevron"></i>
          </button>
          <div class="prd-select-menu">
            <button type="button" class="prd-select-opt <?= $catFilter === 0 ? 'is-selected' : '' ?>"
                    data-value="" data-label="All Categories" data-dot="#94a3b8">
              <span class="prd-dot" style="background:#94a3b8;"></span>
              <span>All Categories</span>
            </button>
            <?php foreach ($categories as $cat): ?>
              <button type="button" class="prd-select-opt <?= (int)$cat['id'] === $catFilter ? 'is-selected' : '' ?>"
                      data-value="<?= (int)$cat['id'] ?>" data-label="<?= e($cat['name']) ?>" data-dot="#4f46e5">
                <span class="prd-dot" style="background:#4f46e5;"></span>
                <span><?= e($cat['name']) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div>
        <label class="prd-label">State</label>
        <div class="prd-select" data-prd-select>
          <input type="hidden" name="state" value="<?= e($stateFilter) ?>">
          <button type="button" class="prd-select-btn" aria-expanded="false">
            <span class="prd-select-val">
              <span class="prd-dot" style="background:<?= $selStateDot ?>;"></span>
              <span data-prd-label><?= e($selStateLabel) ?></span>
            </span>
            <i data-lucide="chevron-down" class="prd-chevron"></i>
          </button>
          <div class="prd-select-menu">
            <?php foreach ($stateLabels as $sKey => $sLbl): ?>
              <button type="button" class="prd-select-opt <?= $stateFilter === $sKey ? 'is-selected' : '' ?>"
                      data-value="<?= e($sKey) ?>" data-label="<?= e($sLbl) ?>" data-dot="<?= $stateDots[$sKey] ?>">
                <span class="prd-dot" style="background:<?= $stateDots[$sKey] ?>;"></span>
                <span><?= e($sLbl) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div style="display:flex;gap:8px;">
        <button type="submit" class="prd-btn-primary" style="padding:9px 16px;">Filter</button>
        <?php if ($search !== '' || $catFilter > 0 || $stateFilter !== ''): ?>
          <a href="<?= url('/admin/products.php') ?>" class="prd-btn-secondary">Clear</a>
        <?php endif; ?>
      </div>
    </form>

    <div class="prd-table-wrap">
      <table class="prd-table">
        <thead>
          <tr>
            <th>Product &amp; SKU</th>
            <th>Category / Brand</th>
            <th style="text-align:right;">Base &amp; Sale Price</th>
            <th style="text-align:right;">Stock</th>
            <th>State</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($products)): ?>
            <tr>
              <td colspan="6" style="padding:48px 16px;text-align:center;color:#94a3b8;">
                <i data-lucide="package-x" style="width:30px;height:30px;margin:0 auto 8px;display:block;opacity:.5;"></i>
                No products found matching your criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($products as $product): ?>
              <?php
                $baseP = (float)$product['base_price'];
                $saleP = ($product['sale_price'] !== null && (float)$product['sale_price'] > 0) ? (float)$product['sale_price'] : null;
                $discPct = ($saleP !== null && $baseP > 0 && $saleP < $baseP)
                    ? round((($baseP - $saleP) / $baseP) * 100, 1)
                    : ((float)($product['discount_percent'] ?? 0));
                $stockQty = (int)$product['total_stock'];
              ?>
              <tr>
                <td>
                  <div style="display:flex;align-items:center;gap:12px;">
                    <div class="prd-thumb">
                      <?php if (!empty($product['thumbnail'])): ?>
                        <img src="<?= asset($product['thumbnail']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;">
                      <?php else: ?>
                        <i data-lucide="package" style="width:18px;height:18px;color:#94a3b8;"></i>
                      <?php endif; ?>
                    </div>
                    <div style="min-width:0;">
                      <a href="<?= url('/admin/product-edit.php?id=' . (int)$product['id']) ?>"
                         style="font-weight:800;color:#0f172a;text-decoration:none;display:block;"
                         onmouseover="this.style.color='#4f46e5'" onmouseout="this.style.color='#0f172a'">
                        <?= e($product['name']) ?>
                      </a>
                      <span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#64748b;">
                        <?= e($product['sku']) ?>
                      </span>
                    </div>
                  </div>
                </td>
                <td>
                  <div style="font-weight:700;color:#1e293b;"><?= e($product['category_name'] ?? '—') ?></div>
                  <div style="font-size:12px;color:#64748b;"><?= e($product['brand_name'] ?? '—') ?></div>
                </td>
                <td style="text-align:right;font-variant-numeric:tabular-nums;">
                  <?php if ($saleP !== null): ?>
                    <div>
                      <span style="font-weight:800;color:#e11d48;"><?= format_currency($saleP) ?></span>
                      <?php if ($discPct > 0): ?>
                        <span class="prd-disc-pill">-<?= $discPct ?>%</span>
                      <?php endif; ?>
                    </div>
                    <div style="font-size:11px;color:#94a3b8;text-decoration:line-through;">
                      <?= format_currency($baseP) ?>
                    </div>
                  <?php else: ?>
                    <span style="font-weight:800;color:#0f172a;"><?= format_currency($baseP) ?></span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right;font-variant-numeric:tabular-nums;">
                  <?php if ($stockQty <= 5): ?>
                    <span class="prd-badge" style="background:#fff1f2;color:#be123c;border-color:#fecdd3;">
                      <?= $stockQty ?>
                    </span>
                  <?php else: ?>
                    <span class="prd-badge" style="background:#f8fafc;color:#334155;border-color:#e2e8f0;">
                      <?= $stockQty ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($product['is_active']): ?>
                    <span class="prd-badge" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">
                      <span class="prd-dot" style="background:#10b981;"></span> Active
                    </span>
                  <?php else: ?>
                    <span class="prd-badge" style="background:#f8fafc;color:#64748b;border-color:#e2e8f0;">
                      <span class="prd-dot" style="background:#94a3b8;"></span> Inactive
                    </span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right;">
                  <div style="display:inline-flex;align-items:center;gap:6px;">
                    <a href="<?= url('/admin/product-edit.php?id=' . (int)$product['id']) ?>" class="prd-btn-sm is-indigo">
                      <i data-lucide="pencil" style="width:12px;height:12px;"></i> Edit
                    </a>
                    <button type="button" class="delete-btn prd-btn-sm is-rose" data-id="<?= (int)$product['id'] ?>">
                      <i data-lucide="trash-2" style="width:12px;height:12px;"></i> Delete
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="prd-pagination">
      <span style="font-size:12px;font-weight:600;color:#64748b;">
        Showing <?= count($products) ?> of <?= number_format($total) ?> products · Page <?= $page ?> of <?= $pages ?>
      </span>
      <?php if ($pages > 1): ?>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <?php for ($p = 1; $p <= $pages; $p++): ?>
            <?php $href = url('/admin/products.php?page=' . $p . ($filterQs !== '' ? '&' . $filterQs : '')); ?>
            <a href="<?= $href ?>" class="prd-page-btn <?= $p === $page ? 'is-active' : '' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Delete Confirmation Modal -->
<div id="delete-modal" class="prd-modal-backdrop" onclick="if(event.target === this) this.classList.remove('is-open')">
  <div class="prd-modal">
    <h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:#0f172a;">Delete this product?</h3>
    <p style="margin:0 0 20px;font-size:13px;color:#64748b;line-height:1.5;">This action cannot be undone and will permanently remove the product from your catalog.</p>
    <div style="display:flex;justify-content:flex-end;gap:10px;">
      <button id="cancel-delete" type="button" class="prd-btn-secondary">Cancel</button>
      <button id="confirm-delete" type="button" class="prd-btn-primary" style="background:#e11d48;">Delete Product</button>
    </div>
  </div>
</div>

<form id="delete-form" method="POST" action="<?= url('/admin/products.php') ?>" style="display:none;">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="id" id="delete-id" value="">
</form>

<script>
(function () {
  var selects = document.querySelectorAll('[data-prd-select]');
  function closeAll(except) {
    selects.forEach(function (el) {
      if (el !== except) {
        el.classList.remove('is-open');
        var btn = el.querySelector('.prd-select-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
    });
  }
  selects.forEach(function (el) {
    var btn = el.querySelector('.prd-select-btn');
    var input = el.querySelector('input[type="hidden"]');
    var labelEl = el.querySelector('[data-prd-label]');
    var dotEl = btn ? btn.querySelector('.prd-dot') : null;
    if (!btn) return;

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = !el.classList.contains('is-open');
      closeAll(el);
      el.classList.toggle('is-open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    el.querySelectorAll('.prd-select-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        if (input) input.value = opt.getAttribute('data-value') || '';
        if (labelEl) labelEl.textContent = opt.getAttribute('data-label') || '';
        if (dotEl) dotEl.style.background = opt.getAttribute('data-dot') || '#94a3b8';
        el.querySelectorAll('.prd-select-opt').forEach(function (o) {
          o.classList.toggle('is-selected', o === opt);
        });
        closeAll(null);
      });
    });
  });

  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeAll(null);
      var m = document.getElementById('delete-modal');
      if (m) m.classList.remove('is-open');
    }
  });

  var modal = document.getElementById('delete-modal');
  var confirmBtn = document.getElementById('confirm-delete');
  var cancelBtn = document.getElementById('cancel-delete');
  var deleteForm = document.getElementById('delete-form');
  var deleteIdInput = document.getElementById('delete-id');

  document.querySelectorAll('.delete-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      deleteIdInput.value = btn.getAttribute('data-id') || '';
      modal.classList.add('is-open');
    });
  });
  if (cancelBtn) cancelBtn.addEventListener('click', function () { modal.classList.remove('is-open'); });
  if (confirmBtn) confirmBtn.addEventListener('click', function () {
    modal.classList.remove('is-open');
    deleteForm.submit();
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
