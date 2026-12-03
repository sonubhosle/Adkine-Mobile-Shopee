<?php
/**
 * MobileShopFlat — Admin Refunds Management
 */

$pageTitle = 'Refunds Management';
require_once __DIR__ . '/../includes/admin-header.php';

// ── Handle Refund Processing ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $order_id = (int)($_POST['order_id'] ?? 0);
    $amount   = (float)($_POST['amount'] ?? 0);
    $reason   = trim($_POST['reason'] ?? '');

    $order = db_fetch_one("SELECT * FROM orders WHERE id = ?", [$order_id]);
    if (!$order) {
        set_flash('error', 'Order not found.');
        redirect(url('/admin/refunds.php'));
    }

    $payment = db_fetch_one("SELECT * FROM payments WHERE order_id = ? AND status = 'captured' LIMIT 1", [$order_id]);
    $payment_id = $payment['id'] ?? null;

    if ($amount <= 0 || $amount > (float)$order['total_amount']) {
        set_flash('error', 'Invalid refund amount requested.');
        redirect(url('/admin/refunds.php'));
    }

    if (empty($reason)) {
        set_flash('error', 'Please provide a valid refund reason.');
        redirect(url('/admin/refunds.php'));
    }

    db_begin();
    try {
        $refund_ref = 'REF-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

        db_insert(
            "INSERT INTO refunds (payment_id, order_id, amount, reason, gateway_refund_id, status, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, 'processed', ?, NOW())",
            [$payment_id, $order_id, $amount, $reason, $refund_ref, auth_id()]
        );

        // Update order status if full refund
        if ($amount >= (float)$order['total_amount']) {
            db_query("UPDATE orders SET payment_status = 'refunded', order_status = 'cancelled' WHERE id = ?", [$order_id]);
        }

        db_commit();
        set_flash('success', "Refund {$refund_ref} of " . format_currency($amount) . " processed successfully.");
    } catch (\Throwable $e) {
        db_rollback();
        set_flash('error', 'Refund failed: ' . $e->getMessage());
    }

    redirect(url('/admin/refunds.php'));
}

// Eligible orders for refund
$eligible_orders = db_fetch_all(
    "SELECT o.id, o.order_number, o.total_amount, u.full_name AS customer_name, o.created_at,
            (SELECT COALESCE(SUM(amount), 0) FROM refunds r WHERE r.order_id = o.id AND r.status != 'failed') AS already_refunded
       FROM orders o
       JOIN users u ON u.id = o.user_id
      WHERE o.payment_status = 'paid'
     HAVING (total_amount - already_refunded) > 0
   ORDER BY o.created_at DESC
      LIMIT 50"
);

// Refund history
$refunds = db_fetch_all(
    "SELECT r.*, o.order_number, u_cust.full_name AS customer_name, u.full_name AS creator_name
       FROM refunds r
  LEFT JOIN orders o ON o.id = r.order_id
  LEFT JOIN users u_cust ON u_cust.id = o.user_id
  LEFT JOIN users u ON u.id = r.created_by
   ORDER BY r.created_at DESC
      LIMIT 100"
);

$total_refunded = (float)db_fetch_value("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE status = 'processed'");
$eligible_pool  = 0.0;
foreach ($eligible_orders as $eo) {
    $eligible_pool += max(0.0, (float)$eo['total_amount'] - (float)$eo['already_refunded']);
}

function refStatusBadge(string $status): string {
    $map = [
        'processed' => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
        'pending'   => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
        'failed'    => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'dot' => '#f43f5e'],
    ];
    $s = $map[$status] ?? ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0', 'dot' => '#64748b'];
    return '<span class="ref-badge" style="background:' . $s['bg'] . ';color:' . $s['text'] . ';border-color:' . $s['border'] . ';">'
         . '<span class="ref-dot" style="background:' . $s['dot'] . ';"></span>'
         . htmlspecialchars(ucfirst($status), ENT_QUOTES) . '</span>';
}
?>

<style>
    .ref-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .ref-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
        overflow: hidden;
    }
    .ref-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .ref-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #e11d48;
        margin-bottom: 4px;
    }
    .ref-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .ref-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .ref-kpi-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 768px) {
        .ref-kpi-grid { grid-template-columns: 1fr; }
    }
    .ref-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .ref-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .ref-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .ref-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .ref-kpi-hero .ref-kpi-label { color: #94a3b8; }
    .ref-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .ref-kpi-hero .ref-kpi-value { color: #ffffff; }

    .ref-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .ref-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
    }
    .ref-count-pill {
        display: inline-flex;
        align-items: center;
        padding: 4px 10px;
        border-radius: 9999px;
        background: #f1f5f9;
        color: #475569;
        font-size: 11px;
        font-weight: 700;
    }

    .ref-table-wrap { overflow-x: auto; }
    .ref-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .ref-table th {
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
    .ref-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .ref-table tbody tr:hover { background: #f8fafc; }
    .ref-table tbody tr:last-child td { border-bottom: none; }

    .ref-inline-form {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        flex-wrap: wrap;
    }
    .ref-input-sm {
        padding: 7px 10px;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 12px;
        font-weight: 600;
        color: #0f172a;
        outline: none;
        transition: border-color .15s, box-shadow .15s;
    }
    .ref-input-sm:focus {
        border-color: #e11d48;
        box-shadow: 0 0 0 3px rgba(225, 29, 72, 0.12);
    }
    .ref-btn-refund {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 7px 13px;
        border-radius: 9px;
        border: none;
        background: #e11d48;
        color: #ffffff;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: background .15s;
    }
    .ref-btn-refund:hover { background: #be123c; }

    .ref-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .ref-dot {
        width: 7px;
        height: 7px;
        border-radius: 9999px;
    }
    .ref-order-link {
        font-weight: 800;
        color: #4f46e5;
        text-decoration: none;
    }
    .ref-order-link:hover { text-decoration: underline; }
</style>

<div class="ref-wrap">

  <!-- Header -->
  <div class="ref-header">
    <div>
      <div class="ref-eyebrow">
        <i data-lucide="rotate-ccw" style="width:14px;height:14px;"></i>
        Returns &amp; Settlements
      </div>
      <h1 class="ref-title">Refunds Management</h1>
      <p class="ref-subtitle">Process order returns, manage partial or full refund balances, and audit gateway settlements.</p>
    </div>
  </div>

  <!-- Summary KPIs -->
  <div class="ref-kpi-grid">
    <div class="ref-card ref-kpi ref-kpi-hero">
      <span class="ref-kpi-icon" style="background:rgba(244,63,94,0.22);color:#fda4af;">
        <i data-lucide="rotate-ccw" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="ref-kpi-label">Total Refunded</div>
        <div class="ref-kpi-value"><?= format_currency($total_refunded) ?></div>
      </div>
    </div>
    <div class="ref-card ref-kpi">
      <span class="ref-kpi-icon" style="background:#fff1f2;color:#e11d48;">
        <i data-lucide="shield-alert" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="ref-kpi-label">Refundable Orders</div>
        <div class="ref-kpi-value"><?= number_format(count($eligible_orders)) ?></div>
      </div>
    </div>
    <div class="ref-card ref-kpi">
      <span class="ref-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="wallet" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="ref-kpi-label">Available Refund Pool</div>
        <div class="ref-kpi-value"><?= format_currency($eligible_pool) ?></div>
      </div>
    </div>
  </div>

  <!-- Eligible Orders for Refund -->
  <div class="ref-card">
    <div class="ref-card-head">
      <h2 class="ref-card-title">
        <i data-lucide="shield-alert" style="width:16px;height:16px;color:#e11d48;"></i>
        Orders Eligible for Refund
      </h2>
      <span class="ref-count-pill"><?= count($eligible_orders) ?> refundable orders</span>
    </div>
    <div class="ref-table-wrap">
      <table class="ref-table">
        <thead>
          <tr>
            <th>Order Number</th>
            <th>Customer</th>
            <th>Order Date</th>
            <th style="text-align:right;">Order Total</th>
            <th style="text-align:right;">Available Refund</th>
            <th style="text-align:right;">Process Refund</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($eligible_orders)): ?>
            <tr>
              <td colspan="6" style="padding:40px 16px;text-align:center;color:#94a3b8;">
                No refundable paid orders found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($eligible_orders as $eo): ?>
              <?php $avail = (float)$eo['total_amount'] - (float)$eo['already_refunded']; ?>
              <tr>
                <td>
                  <a href="<?= url('/admin/order-detail.php?id=' . (int)$eo['id']) ?>" class="ref-order-link">
                    <?= e($eo['order_number']) ?>
                  </a>
                </td>
                <td style="font-weight:700;color:#0f172a;"><?= e($eo['customer_name']) ?></td>
                <td style="color:#64748b;white-space:nowrap;"><?= date('d M Y', strtotime($eo['created_at'])) ?></td>
                <td style="text-align:right;font-weight:700;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?= format_currency($eo['total_amount']) ?>
                </td>
                <td style="text-align:right;font-weight:800;color:#059669;font-variant-numeric:tabular-nums;">
                  <?= format_currency($avail) ?>
                </td>
                <td style="text-align:right;">
                  <form method="POST" action="<?= url('/admin/refunds.php') ?>" class="ref-inline-form"
                        onsubmit="return confirm('Process this refund?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="order_id" value="<?= (int)$eo['id'] ?>">
                    <input type="number" name="amount" min="1" max="<?= $avail ?>" step="0.01" value="<?= $avail ?>"
                           placeholder="Amount" class="ref-input-sm" style="width:105px;text-align:right;font-variant-numeric:tabular-nums;">
                    <input type="text" name="reason" placeholder="Refund reason…" required
                           class="ref-input-sm" style="width:170px;">
                    <button type="submit" class="ref-btn-refund">
                      <i data-lucide="rotate-ccw" style="width:12px;height:12px;"></i>
                      Refund
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Refund Settlement History -->
  <div class="ref-card">
    <div class="ref-card-head">
      <h2 class="ref-card-title">
        <i data-lucide="history" style="width:16px;height:16px;color:#4f46e5;"></i>
        Refund Settlement History
      </h2>
      <span class="ref-count-pill"><?= count($refunds) ?> recorded</span>
    </div>
    <div class="ref-table-wrap">
      <table class="ref-table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Order &amp; Gateway Ref</th>
            <th>Customer</th>
            <th>Reason</th>
            <th>Status</th>
            <th style="text-align:right;">Amount</th>
            <th style="text-align:right;">Processed By</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($refunds)): ?>
            <tr>
              <td colspan="7" style="padding:40px 16px;text-align:center;color:#94a3b8;">
                No refunds recorded in history yet.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($refunds as $rf): ?>
              <tr>
                <td style="color:#64748b;white-space:nowrap;">
                  <?= date('d M Y, h:i A', strtotime($rf['created_at'])) ?>
                </td>
                <td>
                  <div style="font-weight:800;color:#0f172a;"><?= e($rf['order_number'] ?? '—') ?></div>
                  <?php if (!empty($rf['gateway_refund_id'])): ?>
                    <div style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#64748b;">
                      <?= e($rf['gateway_refund_id']) ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td style="font-weight:600;color:#334155;"><?= e($rf['customer_name'] ?? '—') ?></td>
                <td style="color:#475569;max-width:280px;"><?= e($rf['reason']) ?></td>
                <td><?= refStatusBadge((string)($rf['status'] ?? 'processed')) ?></td>
                <td style="text-align:right;font-weight:800;color:#e11d48;font-variant-numeric:tabular-nums;">
                  <?= format_currency($rf['amount']) ?>
                </td>
                <td style="text-align:right;color:#64748b;"><?= e($rf['creator_name'] ?? 'System') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
