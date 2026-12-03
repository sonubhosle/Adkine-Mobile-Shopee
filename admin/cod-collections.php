<?php
/**
 * MobileShopFlat — Admin COD Collections & Cash Reconciliation
 */

$pageTitle = 'COD Collections';
require_once __DIR__ . '/../includes/admin-header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $collectionId = (int) ($_POST['collection_id'] ?? 0);
    $collection = db_fetch_one("SELECT * FROM cod_collections WHERE id = ? AND collection_method = 'cash' AND collection_status = 'verified' LIMIT 1", [$collectionId]);
    if (!$collection) {
        set_flash('error', 'This cash collection is not available for reconciliation.');
    } else {
        db_query("UPDATE cod_collections SET collection_status = 'reconciled', reconciled_at = NOW(), reconciled_by = ? WHERE id = ?", [auth_id(), $collectionId]);
        set_flash('success', 'Cash collection marked reconciled.');
    }
    redirect('/admin/cod-collections.php');
}

$filterStatus = trim((string)($_GET['status'] ?? ''));
$allowedStatuses = ['pending', 'collected', 'verified', 'reconciled', 'failed'];
if (!in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = '';
}

$all_collections = db_fetch_all(
    "SELECT cc.*, o.order_number, o.order_status, u.full_name AS customer_name, da.full_name AS delivery_agent_name, ra.full_name AS reconciled_by_name
     FROM cod_collections cc
     JOIN orders o ON o.id = cc.order_id
     JOIN users u ON u.id = o.user_id
     LEFT JOIN users da ON da.id = cc.delivery_agent_id
     LEFT JOIN users ra ON ra.id = cc.reconciled_by
     ORDER BY FIELD(cc.collection_status, 'verified', 'collected', 'pending', 'reconciled', 'failed'), cc.updated_at DESC"
);

$awaitingCashTotal  = 0.0;
$awaitingCashCount  = 0;
$reconciledTotal    = 0.0;
$totalCollectedAmt  = 0.0;
$collections        = [];

foreach ($all_collections as $row) {
    $st  = (string)($row['collection_status'] ?? '');
    $amt = (float)($row['amount'] ?? 0);
    if ($row['collection_method'] === 'cash' && $st === 'verified') {
        $awaitingCashTotal += $amt;
        $awaitingCashCount++;
    }
    if ($st === 'reconciled') {
        $reconciledTotal += $amt;
    }
    if (in_array($st, ['collected', 'verified', 'reconciled'], true)) {
        $totalCollectedAmt += $amt;
    }
    if ($filterStatus === '' || $st === $filterStatus) {
        $collections[] = $row;
    }
}

function codStatusBadge(string $status): string {
    $map = [
        'verified'   => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
        'collected'  => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#3b82f6'],
        'pending'    => ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0', 'dot' => '#94a3b8'],
        'reconciled' => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
        'failed'     => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'dot' => '#f43f5e'],
    ];
    $s = $map[$status] ?? $map['pending'];
    return '<span class="cod-badge" style="background:' . $s['bg'] . ';color:' . $s['text'] . ';border-color:' . $s['border'] . ';">'
         . '<span class="cod-dot" style="background:' . $s['dot'] . ';"></span>'
         . htmlspecialchars(ucfirst($status), ENT_QUOTES) . '</span>';
}
?>

<style>
    .cod-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .cod-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
        overflow: hidden;
    }
    .cod-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .cod-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #059669;
        margin-bottom: 4px;
    }
    .cod-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .cod-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .cod-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 1024px) {
        .cod-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .cod-kpi-grid { grid-template-columns: 1fr; }
    }
    .cod-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
        text-decoration: none;
        transition: transform .15s, border-color .15s;
    }
    .cod-kpi:hover {
        transform: translateY(-2px);
        border-color: #cbd5e1;
    }
    .cod-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .cod-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .cod-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .cod-kpi-hero .cod-kpi-label { color: #94a3b8; }
    .cod-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .cod-kpi-hero .cod-kpi-value { color: #ffffff; }

    .cod-filter-tabs {
        padding: 14px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .cod-tab-list {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }
    .cod-tab {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 13px;
        border-radius: 9999px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        transition: all .15s;
    }
    .cod-tab:hover { background: #f1f5f9; color: #0f172a; }
    .cod-tab.is-active {
        background: #0f172a;
        border-color: #0f172a;
        color: #ffffff;
    }

    .cod-table-wrap { overflow-x: auto; }
    .cod-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .cod-table th {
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
    .cod-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .cod-table tbody tr:hover { background: #f8fafc; }
    .cod-table tbody tr:last-child td { border-bottom: none; }

    .cod-badge {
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
    .cod-dot {
        width: 7px;
        height: 7px;
        border-radius: 9999px;
    }
    .cod-method-pill {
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
    }
    .cod-btn-reconcile {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 13px;
        border-radius: 9px;
        border: none;
        background: #059669;
        color: #ffffff;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: background .15s;
    }
    .cod-btn-reconcile:hover { background: #047857; }
    .cod-order-link {
        font-weight: 800;
        color: #4f46e5;
        text-decoration: none;
    }
    .cod-order-link:hover { text-decoration: underline; }
</style>

<div class="cod-wrap">

  <!-- Header -->
  <div class="cod-header">
    <div>
      <div class="cod-eyebrow">
        <i data-lucide="banknote" style="width:14px;height:14px;"></i>
        Doorstep Settlement
      </div>
      <h1 class="cod-title">COD Collections</h1>
      <p class="cod-subtitle">Cash and Razorpay doorstep payments recorded by delivery agents and awaiting cash reconciliation.</p>
    </div>
  </div>

  <!-- Summary KPIs -->
  <div class="cod-kpi-grid">
    <a href="<?= url('/admin/cod-collections.php?status=verified') ?>" class="cod-card cod-kpi cod-kpi-hero">
      <span class="cod-kpi-icon" style="background:rgba(245,158,11,0.22);color:#fcd34d;">
        <i data-lucide="clock" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cod-kpi-label">Awaiting Cash Reconcile</div>
        <div class="cod-kpi-value"><?= format_currency($awaitingCashTotal) ?></div>
      </div>
    </a>
    <a href="<?= url('/admin/cod-collections.php?status=reconciled') ?>" class="cod-card cod-kpi">
      <span class="cod-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="check-circle-2" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cod-kpi-label">Reconciled Cash</div>
        <div class="cod-kpi-value"><?= format_currency($reconciledTotal) ?></div>
      </div>
    </a>
    <a href="<?= url('/admin/cod-collections.php') ?>" class="cod-card cod-kpi">
      <span class="cod-kpi-icon" style="background:#eef2ff;color:#4f46e5;">
        <i data-lucide="indian-rupee" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cod-kpi-label">Total Collected</div>
        <div class="cod-kpi-value"><?= format_currency($totalCollectedAmt) ?></div>
      </div>
    </a>
    <a href="<?= url('/admin/cod-collections.php') ?>" class="cod-card cod-kpi">
      <span class="cod-kpi-icon" style="background:#fffbeb;color:#d97706;">
        <i data-lucide="package-check" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cod-kpi-label">Pending Cash Handover</div>
        <div class="cod-kpi-value"><?= number_format($awaitingCashCount) ?></div>
      </div>
    </a>
  </div>

  <!-- Table Card -->
  <div class="cod-card">
    <div class="cod-filter-tabs">
      <div class="cod-tab-list">
        <a href="<?= url('/admin/cod-collections.php') ?>" class="cod-tab <?= $filterStatus === '' ? 'is-active' : '' ?>">
          All (<?= count($all_collections) ?>)
        </a>
        <?php foreach ($allowedStatuses as $st): ?>
          <a href="<?= url('/admin/cod-collections.php?status=' . urlencode($st)) ?>"
             class="cod-tab <?= $filterStatus === $st ? 'is-active' : '' ?>">
            <?= ucfirst($st) ?>
          </a>
        <?php endforeach; ?>
      </div>
      <span style="font-size:12px;font-weight:600;color:#64748b;">
        Showing <?= count($collections) ?> entries
      </span>
    </div>

    <div class="cod-table-wrap">
      <table class="cod-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Delivery Agent</th>
            <th>Method</th>
            <th style="text-align:right;">Amount</th>
            <th>Status</th>
            <th>Reconciliation</th>
            <th style="text-align:right;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($collections)): ?>
            <tr>
              <td colspan="8" style="padding:44px 16px;text-align:center;color:#94a3b8;">
                No COD collections found for this filter.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($collections as $collection): ?>
              <?php $isCash = ($collection['collection_method'] ?? '') === 'cash'; ?>
              <tr>
                <td>
                  <a href="<?= url('/admin/order-detail.php?id=' . (int)$collection['order_id']) ?>" class="cod-order-link">
                    #<?= e($collection['order_number']) ?>
                  </a>
                </td>
                <td style="font-weight:700;color:#0f172a;"><?= e($collection['customer_name']) ?></td>
                <td style="color:#475569;"><?= e($collection['delivery_agent_name'] ?? '—') ?></td>
                <td>
                  <span class="cod-method-pill">
                    <span class="cod-dot" style="background:<?= $isCash ? '#10b981' : '#4f46e5' ?>;"></span>
                    <?= e(str_replace('_', ' ', $collection['collection_method'])) ?>
                  </span>
                </td>
                <td style="text-align:right;font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?= format_currency((float)$collection['amount']) ?>
                </td>
                <td><?= codStatusBadge((string)$collection['collection_status']) ?></td>
                <td style="font-size:12px;color:#64748b;">
                  <?php if (!empty($collection['reconciled_by_name'])): ?>
                    <div style="font-weight:600;color:#334155;"><?= e($collection['reconciled_by_name']) ?></div>
                    <?php if (!empty($collection['reconciled_at'])): ?>
                      <div><?= date('d M Y, h:i A', strtotime($collection['reconciled_at'])) ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td style="text-align:right;">
                  <?php if ($isCash && $collection['collection_status'] === 'verified'): ?>
                    <form method="POST" action="<?= url('/admin/cod-collections.php') ?>" style="display:inline-block;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="collection_id" value="<?= (int)$collection['id'] ?>">
                      <button type="submit" class="cod-btn-reconcile">
                        <i data-lucide="check" style="width:13px;height:13px;"></i>
                        Reconcile Cash
                      </button>
                    </form>
                  <?php else: ?>
                    <span style="font-size:12px;color:#94a3b8;">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
