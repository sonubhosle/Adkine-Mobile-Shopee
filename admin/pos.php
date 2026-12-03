<?php
/**
 * MobileShopFlat — Admin Counter POS Terminal
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/inventory-functions.php';

session_init();

// ── AJAX Product Search Endpoint (before HTML output) ─────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'search') {
    if (!is_logged_in()) {
        json_response(['success' => false, 'products' => []], 401);
    }
    $q = trim((string)($_GET['q'] ?? ''));
    if (strlen($q) < 1) {
        json_response(['success' => false, 'products' => []]);
    }

    $like = '%' . $q . '%';
    $results = db_fetch_all(
        "SELECT p.id, p.name, p.sku, p.base_price, p.sale_price, p.thumbnail,
                pv.id AS variant_id, pv.variant_name, pv.sku AS variant_sku, pv.image AS variant_image,
                CASE
                    WHEN pv.id IS NOT NULL AND pv.sale_price > 0 THEN pv.sale_price
                    WHEN pv.id IS NOT NULL AND pv.base_price > 0 THEN pv.base_price
                    ELSE (CASE WHEN p.sale_price > 0 THEN p.sale_price ELSE p.base_price END) + COALESCE(pv.additional_price, 0)
                END AS variant_price,
                COALESCE(inv.current_stock, 0) AS stock
           FROM products p
      LEFT JOIN product_variants pv ON pv.product_id = p.id AND pv.is_active = 1
      LEFT JOIN inventory inv ON inv.product_id = p.id AND (inv.variant_id = pv.id OR (pv.id IS NULL AND inv.variant_id IS NULL))
          WHERE p.is_active = 1
            AND (p.name LIKE ? OR p.sku = ? OR pv.sku = ? OR p.sku LIKE ? OR pv.variant_name LIKE ?)
       ORDER BY p.name ASC
          LIMIT 20",
        [$like, $q, $q, $like, $like]
    );

    $formatted = [];
    foreach ($results as $r) {
        $price = (float)($r['variant_price'] ?? ($r['sale_price'] > 0 ? $r['sale_price'] : $r['base_price']));
        $formatted[] = [
            'id'           => (int)$r['id'],
            'variant_id'   => !empty($r['variant_id']) ? (int)$r['variant_id'] : null,
            'name'         => $r['name'],
            'variant_name' => $r['variant_name'] ?? null,
            'sku'          => $r['variant_sku'] ?: $r['sku'],
            'price'        => $price,
            'stock'        => (int)$r['stock'],
            'thumbnail'    => $r['variant_image'] ?: ($r['thumbnail'] ?: null),
        ];
    }

    json_response(['success' => true, 'products' => $formatted]);
}

$pageTitle = 'POS Cash Register Terminal';
require_once __DIR__ . '/../includes/admin-header.php';

// ── Handle POS Sale Submission ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $customer_name   = trim((string)($_POST['customer_name'] ?? 'Walk-in Customer'));
    $customer_phone  = trim((string)($_POST['customer_phone'] ?? ''));
    $payment_method  = (string)($_POST['payment_method'] ?? 'cash');
    $discount_amount = max(0.0, (float)($_POST['discount_amount'] ?? 0));
    $amount_paid     = max(0.0, (float)($_POST['amount_paid'] ?? 0));
    $notes           = trim((string)($_POST['notes'] ?? ''));

    $cart_json  = (string)($_POST['cart_data'] ?? '[]');
    $cart_items = json_decode($cart_json, true) ?: [];

    if (empty($cart_items)) {
        set_flash('error', 'Cannot complete sale: POS cart is empty.');
        redirect(url('/admin/pos.php'));
    }

    db_begin();
    try {
        $subtotal = 0.0;
        $items_to_process = [];

        foreach ($cart_items as $item) {
            $pid = (int)($item['id'] ?? 0);
            $vid = !empty($item['variant_id']) ? (int)$item['variant_id'] : null;
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $unit_price = max(0.0, (float)($item['price'] ?? 0));

            $stock_row = db_fetch_one(
                "SELECT current_stock FROM inventory WHERE product_id = ? AND (variant_id = ? OR (? IS NULL AND variant_id IS NULL)) FOR UPDATE",
                [$pid, $vid, $vid]
            );
            $available = $stock_row ? (int)$stock_row['current_stock'] : 0;
            if ($available < $qty) {
                throw new RuntimeException("Insufficient stock for '{$item['name']}'. Requested: {$qty}, Available: {$available}");
            }

            $line_total = round($qty * $unit_price, 2);
            $subtotal += $line_total;

            $items_to_process[] = [
                'product_id'   => $pid,
                'variant_id'   => $vid,
                'product_name' => $item['name'],
                'variant_name' => $item['variant_name'] ?? null,
                'sku'          => $item['sku'] ?? 'GEN',
                'unit_price'   => $unit_price,
                'quantity'     => $qty,
                'total_price'  => $line_total,
            ];
        }

        $tax_amount  = round($subtotal * (18 / 118), 2);
        $grand_total = max(0.0, round($subtotal - $discount_amount, 2));

        if ($amount_paid < $grand_total && $payment_method === 'cash') {
            $amount_paid = $grand_total;
        }
        $change_returned = max(0.0, round($amount_paid - $grand_total, 2));

        $invoice_number = 'POS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

        $sale_id = db_insert(
            "INSERT INTO pos_sales (invoice_number, cashier_id, customer_name, customer_phone, subtotal, tax_amount, discount_amount, grand_total, payment_method, amount_paid, change_returned, status, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed', ?, NOW())",
            [
                $invoice_number,
                auth_id(),
                $customer_name ?: 'Walk-in Customer',
                $customer_phone ?: null,
                $subtotal,
                $tax_amount,
                $discount_amount,
                $grand_total,
                $payment_method,
                $amount_paid,
                $change_returned,
                $notes ?: null
            ]
        );

        foreach ($items_to_process as $it) {
            db_insert(
                "INSERT INTO pos_sale_items (pos_sale_id, product_id, variant_id, product_name, variant_name, sku, unit_price, quantity, tax_rate, total_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 18.00, ?)",
                [
                    $sale_id,
                    $it['product_id'],
                    $it['variant_id'],
                    $it['product_name'],
                    $it['variant_name'],
                    $it['sku'],
                    $it['unit_price'],
                    $it['quantity'],
                    $it['total_price']
                ]
            );

            inventory_deduct_stock(
                $it['product_id'],
                $it['variant_id'],
                $it['quantity'],
                'pos_sale',
                $invoice_number,
                "POS Counter Sale #{$invoice_number}",
                auth_id()
            );
        }

        $inv_id = db_insert(
            "INSERT INTO invoices (invoice_number, invoice_type, reference_id, subtotal, tax_amount, discount_amount, grand_total, status, issued_at)
             VALUES (?, 'pos', ?, ?, ?, ?, ?, 'paid', NOW())",
            [$invoice_number, $sale_id, $subtotal, $tax_amount, $discount_amount, $grand_total]
        );

        db_commit();
        set_flash('success', "Sale #{$invoice_number} completed successfully!");
        redirect(url('/admin/invoice-view.php?id=' . $inv_id));
    } catch (\Throwable $e) {
        db_rollback();
        set_flash('error', 'Sale failed: ' . $e->getMessage());
        redirect(url('/admin/pos.php'));
    }
}

// Quick products list (top in-stock products)
$quick_products = db_fetch_all(
    "SELECT p.id, p.name, p.sku, p.base_price, p.sale_price, p.thumbnail,
            pv.id AS variant_id, pv.variant_name, pv.sku AS variant_sku, pv.image AS variant_image,
            CASE
                WHEN pv.id IS NOT NULL AND pv.sale_price > 0 THEN pv.sale_price
                WHEN pv.id IS NOT NULL AND pv.base_price > 0 THEN pv.base_price
                ELSE (CASE WHEN p.sale_price > 0 THEN p.sale_price ELSE p.base_price END) + COALESCE(pv.additional_price, 0)
            END AS variant_price,
            COALESCE(inv.current_stock, 0) AS stock
       FROM products p
  LEFT JOIN product_variants pv ON pv.product_id = p.id AND pv.is_active = 1
  LEFT JOIN inventory inv ON inv.product_id = p.id AND (inv.variant_id = pv.id OR (pv.id IS NULL AND inv.variant_id IS NULL))
      WHERE p.is_active = 1 AND COALESCE(inv.current_stock, 0) > 0
   ORDER BY inv.current_stock DESC, p.name ASC
      LIMIT 12"
);
?>

<style>
    .pos-wrap {
        max-width: 1560px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 20px;
        padding-bottom: 28px;
    }
    .pos-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .pos-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding-bottom: 14px;
        border-bottom: 1px solid #e2e8f0;
    }
    .pos-brand-badge {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        box-shadow: 0 6px 16px rgba(5, 150, 105, 0.22);
    }
    .pos-title {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
    }
    .pos-subtitle {
        margin: 2px 0 0;
        font-size: 12px;
        color: #64748b;
    }
    .pos-history-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 14px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
    }
    .pos-history-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
    .pos-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 12px;
        border-radius: 9999px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
        font-size: 12px;
        font-weight: 700;
    }
    .pos-live-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        background: #10b981;
    }

    /* Main Workspace Grid */
    .pos-grid {
        display: grid;
        grid-template-columns: 7fr 5fr;
        gap: 20px;
        align-items: start;
    }
    @media (max-width: 1080px) {
        .pos-grid { grid-template-columns: 1fr; }
    }

    /* Search Bar */
    .pos-search-box {
        padding: 18px;
        position: relative;
    }
    .pos-label {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #475569;
        margin-bottom: 8px;
    }
    .pos-search-input {
        width: 100%;
        padding: 12px 40px 12px 40px;
        border-radius: 12px;
        border: 1.5px solid #cbd5e1;
        background: #f8fafc;
        font-size: 14px;
        font-weight: 500;
        color: #0f172a;
        outline: none;
        transition: border-color .15s, background .15s, box-shadow .15s;
    }
    .pos-search-input:focus {
        border-color: #059669;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }
    .pos-dropdown {
        position: absolute;
        left: 18px;
        right: 18px;
        top: calc(100% - 6px);
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.14);
        max-height: 320px;
        overflow-y: auto;
        display: none;
    }
    .pos-dropdown.is-open { display: block; }
    .pos-drop-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 11px 14px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        transition: background .12s;
    }
    .pos-drop-item:hover { background: #ecfdf5; }
    .pos-drop-item:last-child { border-bottom: none; }

    /* Quick Grid */
    .pos-quick-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }
    @media (max-width: 1320px) {
        .pos-quick-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .pos-quick-grid { grid-template-columns: 1fr; }
    }
    .pos-prod-tile {
        padding: 13px;
        border-radius: 13px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        text-align: left;
        cursor: pointer;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 10px;
        transition: border-color .15s, transform .12s, box-shadow .15s;
    }
    .pos-prod-tile:hover {
        border-color: #10b981;
        transform: translateY(-2px);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }
    .pos-prod-name {
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.3;
        margin: 0;
    }
    .pos-prod-var {
        font-size: 11px;
        font-weight: 600;
        color: #4f46e5;
        margin-top: 2px;
    }
    .pos-prod-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding-top: 9px;
        border-top: 1px solid #f1f5f9;
    }
    .pos-stock-pill {
        padding: 2px 8px;
        border-radius: 9999px;
        background: #f1f5f9;
        color: #475569;
        font-size: 10px;
        font-weight: 700;
    }

    /* Cart Panel */
    .pos-cart-panel {
        padding: 20px;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    .pos-cart-list {
        max-height: 290px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding-right: 2px;
    }
    .pos-cart-item {
        padding: 11px 12px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    .pos-qty-btn {
        width: 26px;
        height: 26px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        font-weight: 800;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .pos-qty-btn:hover { background: #eef2ff; border-color: #a5b4fc; }
    .pos-input {
        width: 100%;
        padding: 8px 11px;
        border-radius: 10px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 13px;
        font-weight: 500;
        color: #0f172a;
        outline: none;
    }
    .pos-input:focus {
        border-color: #059669;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }

    /* Summary Box */
    .pos-summary-box {
        padding: 14px;
        border-radius: 12px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        display: flex;
        flex-direction: column;
        gap: 9px;
        font-size: 13px;
    }
    .pos-sum-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        color: #475569;
    }
    .pos-grand-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding-top: 10px;
        border-top: 1px solid #cbd5e1;
        font-size: 16px;
        font-weight: 800;
        color: #0f172a;
    }

    /* Payment Method Cards */
    .pos-pay-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }
    .pos-pay-label {
        position: relative;
        cursor: pointer;
    }
    .pos-pay-radio {
        position: absolute;
        top: 50%;
        left: 50%;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }
    .pos-pay-card {
        padding: 10px 8px;
        border-radius: 11px;
        border: 1.5px solid #e2e8f0;
        background: #ffffff;
        text-align: center;
        font-size: 12px;
        font-weight: 700;
        color: #475569;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        transition: all .15s;
    }
    .pos-pay-label.is-checked .pos-pay-card {
        border-color: #059669;
        background: #ecfdf5;
        color: #047857;
    }

    .pos-submit-btn {
        width: 100%;
        padding: 14px 18px;
        border-radius: 12px;
        border: none;
        background: #059669;
        color: #ffffff;
        font-size: 14px;
        font-weight: 800;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        box-shadow: 0 8px 20px rgba(5, 150, 105, 0.22);
        transition: background .15s;
    }
    .pos-submit-btn:hover:not(:disabled) { background: #047857; }
    .pos-submit-btn:disabled {
        background: #cbd5e1;
        box-shadow: none;
        cursor: not-allowed;
    }
</style>

<div class="pos-wrap">

  <!-- Header -->
  <div class="pos-header">
    <div style="display:flex;align-items:center;gap:12px;">
      <div class="pos-brand-badge">
        <i data-lucide="calculator" style="width:22px;height:22px;"></i>
      </div>
      <div>
        <h1 class="pos-title">Counter POS Terminal</h1>
        <p class="pos-subtitle">Scan barcode or search catalog to process instant in-store sales</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <a href="<?= url('/admin/invoices.php?type=pos') ?>" class="pos-history-btn">
        <i data-lucide="receipt" style="width:14px;height:14px;color:#64748b;"></i>
        POS Sales History
      </a>
      <span class="pos-live-pill">
        <span class="pos-live-dot"></span>
        Terminal Active
      </span>
    </div>
  </div>

  <!-- Main Workspace -->
  <div class="pos-grid">

    <!-- Left: Scanner & Quick Catalog -->
    <div style="display:flex;flex-direction:column;gap:18px;">

      <!-- Search Card -->
      <div class="pos-card pos-search-box">
        <label class="pos-label" for="posSearchInput">
          <i data-lucide="scan-barcode" style="width:14px;height:14px;color:#059669;"></i>
          Scan Barcode or Search Catalog
        </label>
        <div style="position:relative;">
          <i data-lucide="search" style="width:16px;height:16px;color:#94a3b8;position:absolute;left:13px;top:50%;transform:translateY(-50%);pointer-events:none;"></i>
          <input type="text" id="posSearchInput" class="pos-search-input"
                 placeholder="Scan barcode or type product name / SKU…" autofocus autocomplete="off">
          <div id="searchSpinner" style="display:none;position:absolute;right:13px;top:50%;transform:translateY(-50%);">
            <i data-lucide="loader-2" class="animate-spin" style="width:16px;height:16px;color:#059669;"></i>
          </div>
        </div>
        <div id="searchResultsDropdown" class="pos-dropdown"></div>
      </div>

      <!-- Quick In-Stock Catalog -->
      <div class="pos-card" style="padding:18px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
          <span style="font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.06em;color:#64748b;">
            Quick Select (In-Stock Items)
          </span>
          <span style="font-size:12px;color:#94a3b8;">Click tile to add</span>
        </div>

        <div class="pos-quick-grid">
          <?php foreach ($quick_products as $qp): ?>
            <?php
              $price = (float)($qp['variant_price'] ?? ($qp['sale_price'] > 0 ? $qp['sale_price'] : $qp['base_price']));
              $item_payload = htmlspecialchars(json_encode([
                  'id'           => (int)$qp['id'],
                  'variant_id'   => !empty($qp['variant_id']) ? (int)$qp['variant_id'] : null,
                  'name'         => $qp['name'],
                  'variant_name' => $qp['variant_name'] ?? null,
                  'sku'          => $qp['variant_sku'] ?: $qp['sku'],
                  'price'        => $price,
                  'stock'        => (int)$qp['stock'],
              ]), ENT_QUOTES, 'UTF-8');
            ?>
            <button type="button" onclick="addToCart(<?= $item_payload ?>)" class="pos-prod-tile">
              <div>
                <p class="pos-prod-name"><?= e($qp['name']) ?></p>
                <?php if (!empty($qp['variant_name'])): ?>
                  <div class="pos-prod-var"><?= e($qp['variant_name']) ?></div>
                <?php endif; ?>
              </div>
              <div class="pos-prod-foot">
                <span style="font-size:13px;font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?= format_currency($price) ?>
                </span>
                <span class="pos-stock-pill"><?= (int)$qp['stock'] ?> left</span>
              </div>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Right: Cart & Checkout -->
    <form method="POST" action="<?= url('/admin/pos.php') ?>" id="posForm" class="pos-card pos-cart-panel">
      <?= csrf_field() ?>
      <input type="hidden" name="cart_data" id="cartDataInput" value="[]">

      <div style="display:flex;align-items:center;justify-content:space-between;padding-bottom:12px;border-bottom:1px solid #f1f5f9;">
        <div style="display:flex;align-items:center;gap:8px;">
          <i data-lucide="shopping-basket" style="width:17px;height:17px;color:#059669;"></i>
          <h2 style="margin:0;font-size:15px;font-weight:800;color:#0f172a;">Current Sale Cart</h2>
        </div>
        <button type="button" onclick="clearCart()"
                style="border:none;background:transparent;color:#e11d48;font-size:12px;font-weight:700;cursor:pointer;">
          Clear Cart
        </button>
      </div>

      <!-- Cart Items -->
      <div id="cartItemsList" class="pos-cart-list">
        <div id="emptyCartMessage" style="padding:36px 12px;text-align:center;color:#94a3b8;font-size:13px;">
          <i data-lucide="shopping-bag" style="width:30px;height:30px;margin:0 auto 8px;display:block;opacity:.35;"></i>
          Cart is empty. Scan a barcode or click an item.
        </div>
      </div>

      <!-- Customer -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;padding-top:12px;border-top:1px solid #f1f5f9;">
        <div>
          <label class="pos-label">Customer Name</label>
          <input type="text" name="customer_name" value="Walk-in Customer" class="pos-input">
        </div>
        <div>
          <label class="pos-label">Mobile Number</label>
          <input type="tel" name="customer_phone" placeholder="Optional" class="pos-input">
        </div>
      </div>

      <!-- Totals -->
      <div class="pos-summary-box">
        <div class="pos-sum-row">
          <span>Items Subtotal</span>
          <span id="posSubtotal" style="font-weight:700;color:#0f172a;font-variant-numeric:tabular-nums;">₹0.00</span>
        </div>
        <div class="pos-sum-row">
          <span>Discount (₹)</span>
          <input type="number" name="discount_amount" id="posDiscount" min="0" step="0.01" value="0.00"
                 oninput="renderCartSummary()" class="pos-input"
                 style="width:104px;padding:5px 8px;text-align:right;font-weight:700;color:#059669;">
        </div>
        <div class="pos-sum-row">
          <span>GST Tax (18% Incl.)</span>
          <span id="posTax" style="font-weight:700;color:#0f172a;font-variant-numeric:tabular-nums;">₹0.00</span>
        </div>
        <div class="pos-grand-row">
          <span>Grand Total</span>
          <span id="posGrandTotal" style="color:#059669;font-size:20px;font-variant-numeric:tabular-nums;">₹0.00</span>
        </div>
      </div>

      <!-- Payment Method -->
      <div class="pos-pay-grid">
        <label class="pos-pay-label is-checked" data-pos-pay>
          <input type="radio" name="payment_method" value="cash" checked class="pos-pay-radio">
          <span class="pos-pay-card">
            <i data-lucide="banknote" style="width:16px;height:16px;"></i>
            Cash
          </span>
        </label>
        <label class="pos-pay-label" data-pos-pay>
          <input type="radio" name="payment_method" value="upi" class="pos-pay-radio">
          <span class="pos-pay-card">
            <i data-lucide="qr-code" style="width:16px;height:16px;"></i>
            UPI / QR
          </span>
        </label>
        <label class="pos-pay-label" data-pos-pay>
          <input type="radio" name="payment_method" value="card" class="pos-pay-radio">
          <span class="pos-pay-card">
            <i data-lucide="credit-card" style="width:16px;height:16px;"></i>
            Card
          </span>
        </label>
      </div>

      <!-- Cash Received & Change -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div>
          <label class="pos-label">Cash Received</label>
          <input type="number" name="amount_paid" id="posAmountPaid" min="0" step="0.01" placeholder="0.00"
                 oninput="calculateChange()" class="pos-input" style="font-weight:700;">
        </div>
        <div>
          <label class="pos-label">Change Return</label>
          <div id="posChangeDue" style="padding:8px 11px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;font-weight:800;font-size:14px;color:#0f172a;font-variant-numeric:tabular-nums;">
            ₹0.00
          </div>
        </div>
      </div>

      <button type="submit" id="posSubmitBtn" disabled class="pos-submit-btn">
        <i data-lucide="check-circle-2" style="width:18px;height:18px;"></i>
        Complete Sale &amp; Print Receipt
      </button>
    </form>

  </div>
</div>

<script>
let cart = [];
let searchTimer = null;

const searchInput = document.getElementById('posSearchInput');
const dropdown    = document.getElementById('searchResultsDropdown');
const spinner     = document.getElementById('searchSpinner');

document.querySelectorAll('[data-pos-pay]').forEach(function (lbl) {
  var radio = lbl.querySelector('input[type="radio"]');
  if (!radio) return;
  radio.addEventListener('change', function () {
    document.querySelectorAll('[data-pos-pay]').forEach(function (other) {
      var r = other.querySelector('input[type="radio"]');
      other.classList.toggle('is-checked', !!(r && r.checked));
    });
  });
});

searchInput.addEventListener('input', function () {
  clearTimeout(searchTimer);
  const q = this.value.trim();
  if (q.length < 1) {
    dropdown.classList.remove('is-open');
    return;
  }

  spinner.style.display = 'block';
  searchTimer = setTimeout(() => {
    fetch(`<?= url('/admin/pos.php') ?>?action=search&q=${encodeURIComponent(q)}`)
      .then(res => res.json())
      .then(data => {
        spinner.style.display = 'none';
        if (data.success && data.products.length > 0) {
          renderSearchResults(data.products);
        } else {
          dropdown.innerHTML = `<div style="padding:16px;text-align:center;font-size:12px;color:#94a3b8;">No matching products found.</div>`;
          dropdown.classList.add('is-open');
        }
      })
      .catch(() => { spinner.style.display = 'none'; });
  }, 220);
});

searchInput.addEventListener('keydown', function (e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    const q = this.value.trim();
    if (!q) return;
    fetch(`<?= url('/admin/pos.php') ?>?action=search&q=${encodeURIComponent(q)}`)
      .then(res => res.json())
      .then(data => {
        if (data.success && data.products.length === 1) {
          addToCart(data.products[0]);
          searchInput.value = '';
          dropdown.classList.remove('is-open');
        }
      });
  }
});

function renderSearchResults(products) {
  dropdown.innerHTML = '';
  products.forEach(p => {
    const row = document.createElement('div');
    row.className = 'pos-drop-item';
    row.innerHTML = `
      <div>
        <div style="font-size:13px;font-weight:700;color:#0f172a;">${escapeHtml(p.name)} ${p.variant_name ? '<span style="color:#4f46e5;">(' + escapeHtml(p.variant_name) + ')</span>' : ''}</div>
        <div style="font-size:11px;color:#64748b;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">SKU: ${escapeHtml(p.sku)} · ${p.stock} in stock</div>
      </div>
      <div style="text-align:right;">
        <div style="font-size:13px;font-weight:800;color:#059669;">₹${p.price.toFixed(2)}</div>
        <div style="font-size:11px;font-weight:700;color:#4f46e5;">+ Add</div>
      </div>
    `;
    row.onclick = () => {
      addToCart(p);
      dropdown.classList.remove('is-open');
      searchInput.value = '';
      searchInput.focus();
    };
    dropdown.appendChild(row);
  });
  dropdown.classList.add('is-open');
}

function addToCart(product) {
  if (product.stock <= 0) {
    alert('This product is currently out of stock.');
    return;
  }
  const key = `${product.id}-${product.variant_id || 0}`;
  const existing = cart.find(i => `${i.id}-${i.variant_id || 0}` === key);
  if (existing) {
    if (existing.quantity >= product.stock) {
      alert(`Cannot add more. Only ${product.stock} units available in stock.`);
      return;
    }
    existing.quantity += 1;
  } else {
    cart.push({
      id: product.id,
      variant_id: product.variant_id,
      name: product.name,
      variant_name: product.variant_name,
      sku: product.sku,
      price: product.price,
      stock: product.stock,
      quantity: 1
    });
  }
  renderCart();
}

function updateQty(key, delta) {
  const item = cart.find(i => `${i.id}-${i.variant_id || 0}` === key);
  if (!item) return;
  const newQty = item.quantity + delta;
  if (newQty <= 0) {
    cart = cart.filter(i => `${i.id}-${i.variant_id || 0}` !== key);
  } else if (newQty > item.stock) {
    alert(`Only ${item.stock} units available in stock.`);
  } else {
    item.quantity = newQty;
  }
  renderCart();
}

function removeFromCart(key) {
  cart = cart.filter(i => `${i.id}-${i.variant_id || 0}` !== key);
  renderCart();
}

function clearCart() {
  cart = [];
  renderCart();
}

function renderCart() {
  const list = document.getElementById('cartItemsList');
  const emptyMsg = document.getElementById('emptyCartMessage');
  const submitBtn = document.getElementById('posSubmitBtn');

  if (cart.length === 0) {
    list.innerHTML = '';
    list.appendChild(emptyMsg);
    emptyMsg.style.display = 'block';
    submitBtn.disabled = true;
    renderCartSummary();
    return;
  }

  emptyMsg.style.display = 'none';
  submitBtn.disabled = false;
  list.innerHTML = '';

  cart.forEach(item => {
    const key = `${item.id}-${item.variant_id || 0}`;
    const row = document.createElement('div');
    row.className = 'pos-cart-item';
    row.innerHTML = `
      <div style="min-width:0;flex:1;">
        <div style="font-size:13px;font-weight:700;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(item.name)}</div>
        ${item.variant_name ? `<div style="font-size:11px;color:#4f46e5;font-weight:600;">${escapeHtml(item.variant_name)}</div>` : ''}
        <div style="font-size:11px;color:#64748b;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">₹${item.price.toFixed(2)} each</div>
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
        <button type="button" onclick="updateQty('${key}', -1)" class="pos-qty-btn">-</button>
        <span style="min-width:22px;text-align:center;font-weight:800;font-size:13px;color:#0f172a;">${item.quantity}</span>
        <button type="button" onclick="updateQty('${key}', 1)" class="pos-qty-btn">+</button>
      </div>
      <div style="text-align:right;flex-shrink:0;">
        <div style="font-size:13px;font-weight:800;color:#0f172a;">₹${(item.quantity * item.price).toFixed(2)}</div>
        <button type="button" onclick="removeFromCart('${key}')" style="border:none;background:transparent;color:#e11d48;font-size:11px;font-weight:700;cursor:pointer;padding:0;">Remove</button>
      </div>
    `;
    list.appendChild(row);
  });

  renderCartSummary();
}

function renderCartSummary() {
  let subtotal = 0;
  cart.forEach(i => subtotal += (i.quantity * i.price));
  const discount = parseFloat(document.getElementById('posDiscount').value) || 0;
  const grandTotal = Math.max(0, subtotal - discount);
  const tax = grandTotal * (18 / 118);

  const fmt = v => '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  document.getElementById('posSubtotal').textContent = fmt(subtotal);
  document.getElementById('posTax').textContent = fmt(tax);
  document.getElementById('posGrandTotal').textContent = fmt(grandTotal);
  document.getElementById('cartDataInput').value = JSON.stringify(cart);
  calculateChange();
}

function calculateChange() {
  let subtotal = 0;
  cart.forEach(i => subtotal += (i.quantity * i.price));
  const discount = parseFloat(document.getElementById('posDiscount').value) || 0;
  const grandTotal = Math.max(0, subtotal - discount);
  const paid = parseFloat(document.getElementById('posAmountPaid').value) || 0;
  const change = Math.max(0, paid - grandTotal);
  document.getElementById('posChangeDue').textContent = '₹' + change.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(str) {
  return String(str).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

document.addEventListener('click', function (e) {
  if (!dropdown.contains(e.target) && e.target !== searchInput) {
    dropdown.classList.remove('is-open');
  }
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
