<?php
/**
 * MobileShopFlat — Admin Analytics & Reports
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

session_init();
require_role('admin', 'manager');

// ── Date Range Filter ──────────────────────────────────────────────────────────
$from_date = $_GET['from_date'] ?? date('Y-m-01');
$to_date   = $_GET['to_date']   ?? date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date)) $from_date = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date))   $to_date   = date('Y-m-d');

// ── CSV Export (runs before any HTML output) ──────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = db_fetch_all(
        "SELECT DATE(created_at) AS sale_date, order_number, total_amount AS grand_total, order_status, payment_status
         FROM orders
         WHERE order_status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?
         ORDER BY created_at DESC",
        [$from_date, $to_date]
    );
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="orders-' . $from_date . '-to-' . $to_date . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Order Number', 'Grand Total', 'Order Status', 'Payment Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['sale_date'], $r['order_number'], $r['grand_total'], $r['order_status'], $r['payment_status']]);
    }
    fclose($out);
    exit;
}

// ── Key Metrics ────────────────────────────────────────────────────────────────
$revenue = (float)(db_fetch_value(
    "SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE order_status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?",
    [$from_date, $to_date]
) ?? 0);

$total_orders = (int)(db_fetch_value(
    "SELECT COUNT(*) FROM orders WHERE order_status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?",
    [$from_date, $to_date]
) ?? 0);

$avg_order = $total_orders > 0 ? $revenue / $total_orders : 0;

$total_repairs = (int)(db_fetch_value(
    "SELECT COUNT(*) FROM repairs WHERE DATE(created_at) BETWEEN ? AND ?",
    [$from_date, $to_date]
) ?? 0);

// ── Sales Summary ──────────────────────────────────────────────────────────────
$sales_summary = db_fetch_all(
    "SELECT DATE(created_at) AS sale_date, COUNT(*) AS orders, SUM(total_amount) AS revenue
     FROM orders WHERE order_status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?
     GROUP BY DATE(created_at) ORDER BY sale_date DESC LIMIT 30",
    [$from_date, $to_date]
);

// ── Top 10 Products ────────────────────────────────────────────────────────────
$top_products = db_fetch_all(
    "SELECT oi.product_name, oi.sku, SUM(oi.quantity) AS qty_sold, SUM(oi.total_price) AS revenue
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     WHERE o.order_status != 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY oi.product_name, oi.sku ORDER BY revenue DESC LIMIT 10",
    [$from_date, $to_date]
);

// ── Order Status Breakdown ─────────────────────────────────────────────────────
$order_statuses = db_fetch_all(
    "SELECT order_status, COUNT(*) AS count, SUM(total_amount) AS total
     FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY order_status",
    [$from_date, $to_date]
);

// ── Payment Method Breakdown ───────────────────────────────────────────────────
$payment_methods = db_fetch_all(
    "SELECT payment_method, COUNT(*) AS count, SUM(amount) AS total
     FROM payments WHERE status='captured' AND DATE(created_at) BETWEEN ? AND ?
     GROUP BY payment_method",
    [$from_date, $to_date]
);

// ── Repair Stats ───────────────────────────────────────────────────────────────
$repair_stats = db_fetch_all(
    "SELECT status, COUNT(*) AS count FROM repairs
     WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status",
    [$from_date, $to_date]
);

$chartRows = array_reverse($sales_summary);
$chartLabels = array_map(static fn($r) => date('d M', strtotime($r['sale_date'])), $chartRows);
$chartData   = array_map(static fn($r) => (float)$r['revenue'], $chartRows);
$jsonFlags   = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;

$pageTitle = 'Analytics & Reports';
require_once __DIR__ . '/../includes/admin-header.php';

function rptStatusBadge(string $status): string
{
    $map = [
        'pending'            => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
        'processing'         => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#3b82f6'],
        'shipped'            => ['bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'dot' => '#6366f1'],
        'delivered'          => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
        'completed'          => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
        'cancelled'          => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'dot' => '#f43f5e'],
        'received'           => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#3b82f6'],
        'diagnosis_pending'  => ['bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe', 'dot' => '#8b5cf6'],
        'estimate_sent'      => ['bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'dot' => '#6366f1'],
        'estimate_approved'  => ['bg' => '#ecfeff', 'text' => '#0e7490', 'border' => '#a5f3fc', 'dot' => '#06b6d4'],
        'in_repair'          => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
        'waiting_parts'      => ['bg' => '#fefce8', 'text' => '#a16207', 'border' => '#fef08a', 'dot' => '#eab308'],
        'qa_testing'         => ['bg' => '#f0f9ff', 'text' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0ea5e9'],
        'ready_for_delivery' => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
    ];
    $s = strtolower($status);
    $c = $map[$s] ?? ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0', 'dot' => '#94a3b8'];
    return '<span class="rpt-badge" style="background:' . $c['bg'] . ';color:' . $c['text'] . ';border-color:' . $c['border'] . ';">'
        . '<span class="rpt-dot" style="background:' . $c['dot'] . ';"></span>'
        . e(ucwords(str_replace('_', ' ', $s))) . '</span>';
}

$todayStr     = date('Y-m-d');
$last7Str     = date('Y-m-d', strtotime('-6 days'));
$monthStart   = date('Y-m-01');
$last30Str    = date('Y-m-d', strtotime('-29 days'));
?>

<style>
    .rpt-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .rpt-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .rpt-card-header {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        background: #f8fafc;
        border-radius: 16px 16px 0 0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .rpt-kpi-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 640px) {
        .rpt-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1100px) {
        .rpt-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    .rpt-hero-card {
        background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 55%, #1e3a8a 100%);
        border: 1px solid #1e293b;
        border-radius: 16px;
        padding: 18px 20px;
        color: #ffffff;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 12px 26px -8px rgba(30, 27, 75, 0.4);
    }
    .rpt-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .rpt-icon-box {
        width: 46px;
        height: 46px;
        border-radius: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .rpt-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        border: 1px solid transparent;
        white-space: nowrap;
    }
    .rpt-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .rpt-date-input {
        border: 1px solid #cbd5e1;
        border-radius: 11px;
        padding: 8px 12px;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        background: #ffffff;
        outline: none;
    }
    .rpt-date-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .rpt-preset {
        padding: 6px 12px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #475569;
        text-decoration: none;
        transition: background-color 140ms ease, border-color 140ms ease;
    }
    .rpt-preset:hover { background: #f1f5f9; color: #0f172a; }
    .rpt-preset.is-active { background: #eef2ff; border-color: #c7d2fe; color: #4338ca; }
    .rpt-table th {
        background: #f8fafc;
        padding: 11px 18px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        border-bottom: 1px solid #e2e8f0;
    }
    .rpt-table td {
        padding: 12px 18px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .rpt-table tbody tr:last-child td { border-bottom: none; }
    .rpt-table tbody tr:hover { background: #f8fafc; }
</style>

<div class="rpt-wrap">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-purple-600 mb-1">
                <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>
                <span>Finance &amp; Analytics</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Analytics &amp; Reports</h1>
            <p class="text-sm text-slate-500 mt-0.5">
                Performance summary for <strong><?= e(date('d M Y', strtotime($from_date))) ?></strong> &ndash; <strong><?= e(date('d M Y', strtotime($to_date))) ?></strong>
            </p>
        </div>

        <a href="reports.php?export=csv&from_date=<?= e($from_date) ?>&to_date=<?= e($to_date) ?>"
           class="inline-flex items-center gap-2 rounded-xl bg-slate-900 hover:bg-black px-4 py-2.5 text-xs font-bold text-white shadow-xs transition self-start sm:self-auto">
            <i data-lucide="download" class="w-4 h-4"></i>
            <span>Export Orders CSV</span>
        </a>
    </div>

    <!-- Date Range Filter + Presets -->
    <div class="rpt-card p-4 sm:p-5 space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Quick Range:</span>
            <a href="?from_date=<?= e($todayStr) ?>&to_date=<?= e($todayStr) ?>" class="rpt-preset <?= ($from_date === $todayStr && $to_date === $todayStr) ? 'is-active' : '' ?>">Today</a>
            <a href="?from_date=<?= e($last7Str) ?>&to_date=<?= e($todayStr) ?>" class="rpt-preset <?= ($from_date === $last7Str && $to_date === $todayStr) ? 'is-active' : '' ?>">Last 7 Days</a>
            <a href="?from_date=<?= e($monthStart) ?>&to_date=<?= e($todayStr) ?>" class="rpt-preset <?= ($from_date === $monthStart && $to_date === $todayStr) ? 'is-active' : '' ?>">This Month</a>
            <a href="?from_date=<?= e($last30Str) ?>&to_date=<?= e($todayStr) ?>" class="rpt-preset <?= ($from_date === $last30Str && $to_date === $todayStr) ? 'is-active' : '' ?>">Last 30 Days</a>
        </div>

        <form method="GET" class="flex flex-wrap gap-3 items-end">
            <div class="flex flex-col gap-1">
                <label for="from_date" class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">From Date</label>
                <input type="date" id="from_date" name="from_date" value="<?= e($from_date) ?>" class="rpt-date-input">
            </div>
            <div class="flex flex-col gap-1">
                <label for="to_date" class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">To Date</label>
                <input type="date" id="to_date" name="to_date" value="<?= e($to_date) ?>" class="rpt-date-input">
            </div>
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold text-white shadow-xs transition">
                <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                <span>Apply Filter</span>
            </button>
            <a href="reports.php" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-600 transition">
                <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                <span>Reset</span>
            </a>
        </form>
    </div>

    <!-- KPI Row -->
    <div class="rpt-kpi-grid">
        <div class="rpt-hero-card">
            <div class="rpt-icon-box" style="background:rgba(255,255,255,0.14); color:#7dd3fc;">
                <i data-lucide="indian-rupee" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-300">Order Revenue</p>
                <p class="text-2xl font-extrabold text-white mt-0.5"><?= format_currency($revenue) ?></p>
            </div>
        </div>

        <div class="rpt-kpi-card">
            <div class="rpt-icon-box" style="background:#ecfdf5; color:#059669;">
                <i data-lucide="shopping-bag" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Orders</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= number_format($total_orders) ?></p>
            </div>
        </div>

        <div class="rpt-kpi-card">
            <div class="rpt-icon-box" style="background:#fffbeb; color:#d97706;">
                <i data-lucide="trending-up" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Avg Order Value</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= format_currency($avg_order) ?></p>
            </div>
        </div>

        <div class="rpt-kpi-card">
            <div class="rpt-icon-box" style="background:#f5f3ff; color:#7c3aed;">
                <i data-lucide="wrench" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Repairs</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= number_format($total_repairs) ?></p>
            </div>
        </div>
    </div>

    <!-- Revenue Trend Chart + Breakdowns -->
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

        <!-- Left 2 Cols: Chart + Daily Sales Table -->
        <div class="xl:col-span-2 space-y-6">
            <div class="rpt-card overflow-hidden">
                <div class="rpt-card-header">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="trending-up" class="w-4 h-4 text-indigo-600"></i>
                        <span>Revenue Trend</span>
                    </h2>
                    <span class="text-xs font-semibold text-slate-500"><?= count($chartLabels) ?> active day(s)</span>
                </div>
                <div class="p-5">
                    <?php if (empty($chartLabels)): ?>
                        <div class="py-10 text-center text-xs text-slate-400">No sales chart data for the selected date range.</div>
                    <?php else: ?>
                        <div class="relative h-60">
                            <canvas id="reportTrendChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="rpt-card overflow-hidden">
                <div class="rpt-card-header">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="bar-chart-2" class="w-4 h-4 text-indigo-600"></i>
                        <span>Daily Sales Summary</span>
                    </h2>
                    <span class="text-xs font-semibold text-slate-500">Up to 30 days</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="rpt-table min-w-full text-left text-xs">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th class="text-right">Orders</th>
                                <th class="text-right">Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sales_summary)): ?>
                                <tr><td colspan="3" class="py-10 text-center text-sm text-slate-400">No sales data for this period.</td></tr>
                            <?php else: ?>
                                <?php foreach ($sales_summary as $row): ?>
                                    <tr>
                                        <td class="font-semibold text-slate-800"><?= e(date('D, d M Y', strtotime($row['sale_date']))) ?></td>
                                        <td class="text-right font-semibold text-slate-600"><?= number_format($row['orders']) ?></td>
                                        <td class="text-right font-extrabold text-slate-900"><?= format_currency($row['revenue']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Right Column: Breakdowns -->
        <div class="space-y-6">
            <!-- Order Status -->
            <div class="rpt-card overflow-hidden">
                <div class="rpt-card-header">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="pie-chart" class="w-4 h-4 text-indigo-600"></i>
                        <span>Order Status</span>
                    </h2>
                </div>
                <div class="divide-y divide-slate-100">
                    <?php if (empty($order_statuses)): ?>
                        <p class="px-5 py-6 text-xs text-slate-400 text-center">No orders in this period.</p>
                    <?php else: ?>
                        <?php foreach ($order_statuses as $row): ?>
                            <div class="px-5 py-3 flex items-center justify-between text-xs">
                                <?= rptStatusBadge((string)$row['order_status']) ?>
                                <div class="text-right">
                                    <span class="font-bold text-slate-800"><?= number_format($row['count']) ?></span>
                                    <span class="text-slate-400 ml-2"><?= format_currency($row['total'] ?? 0) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Repair Status -->
            <div class="rpt-card overflow-hidden">
                <div class="rpt-card-header">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="wrench" class="w-4 h-4 text-purple-600"></i>
                        <span>Repair Status</span>
                    </h2>
                </div>
                <div class="divide-y divide-slate-100">
                    <?php if (empty($repair_stats)): ?>
                        <p class="px-5 py-6 text-xs text-slate-400 text-center">No repairs in this period.</p>
                    <?php else: ?>
                        <?php foreach ($repair_stats as $row): ?>
                            <div class="px-5 py-3 flex items-center justify-between text-xs">
                                <?= rptStatusBadge((string)$row['status']) ?>
                                <span class="font-bold text-slate-800"><?= number_format($row['count']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment Methods -->
            <div class="rpt-card overflow-hidden">
                <div class="rpt-card-header">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="credit-card" class="w-4 h-4 text-emerald-600"></i>
                        <span>Payment Methods</span>
                    </h2>
                </div>
                <div class="divide-y divide-slate-100">
                    <?php if (empty($payment_methods)): ?>
                        <p class="px-5 py-6 text-xs text-slate-400 text-center">No captured payments in period.</p>
                    <?php else: ?>
                        <?php foreach ($payment_methods as $row):
                            $pmIcon = match (strtolower((string)($row['payment_method'] ?? ''))) {
                                'upi'           => 'smartphone',
                                'card'          => 'credit-card',
                                'bank_transfer' => 'landmark',
                                default         => 'banknote',
                            };
                        ?>
                            <div class="px-5 py-3 flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2 font-semibold text-slate-700 capitalize">
                                    <i data-lucide="<?= e($pmIcon) ?>" class="w-4 h-4 text-slate-400"></i>
                                    <span><?= e(str_replace('_', ' ', $row['payment_method'])) ?></span>
                                </div>
                                <div class="text-right">
                                    <span class="font-bold text-slate-800"><?= number_format($row['count']) ?></span>
                                    <span class="text-slate-400 ml-2"><?= format_currency($row['total'] ?? 0) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Top 10 Products -->
    <div class="rpt-card overflow-hidden">
        <div class="rpt-card-header">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i data-lucide="award" class="w-4 h-4 text-indigo-600"></i>
                <span>Top 10 Products by Revenue</span>
            </h2>
            <span class="text-xs font-semibold text-slate-500"><?= e($from_date) ?> &rarr; <?= e($to_date) ?></span>
        </div>
        <div class="overflow-x-auto">
            <table class="rpt-table min-w-full text-left text-xs">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>SKU</th>
                        <th class="text-right">Qty Sold</th>
                        <th class="text-right">Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($top_products)): ?>
                        <tr><td colspan="5" class="py-10 text-center text-sm text-slate-400">No product sales in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($top_products as $i => $p): ?>
                            <tr>
                                <td class="font-bold text-slate-400"><?= $i + 1 ?></td>
                                <td class="font-bold text-slate-900"><?= e($p['product_name']) ?></td>
                                <td><span class="font-mono px-2 py-0.5 rounded bg-slate-100 text-slate-600"><?= e($p['sku'] ?? '—') ?></span></td>
                                <td class="text-right font-semibold text-slate-700"><?= number_format($p['qty_sold']) ?></td>
                                <td class="text-right font-extrabold text-indigo-700"><?= format_currency($p['revenue']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const labels = <?= json_encode($chartLabels, $jsonFlags) ?>;
    const data   = <?= json_encode($chartData, $jsonFlags) ?>;
    const canvas = document.getElementById('reportTrendChart');

    if (canvas && Array.isArray(labels) && labels.length && typeof Chart !== 'undefined') {
        const ctx = canvas.getContext('2d');
        const grad = ctx.createLinearGradient(0, 0, 0, 220);
        grad.addColorStop(0, 'rgba(79, 70, 229, 0.24)');
        grad.addColorStop(1, 'rgba(79, 70, 229, 0.01)');

        new Chart(canvas, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Revenue (₹)',
                    data: data,
                    borderColor: '#4f46e5',
                    backgroundColor: grad,
                    borderWidth: 2.5,
                    pointRadius: 3,
                    pointBackgroundColor: '#4f46e5',
                    fill: true,
                    tension: 0.35
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: { label: c => ' ₹' + Number(c.parsed.y || 0).toLocaleString('en-IN') }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: v => v >= 1000 ? '₹' + (v / 1000).toFixed(0) + 'k' : '₹' + v, font: { size: 11 }, color: '#64748b' },
                        grid: { color: 'rgba(15, 23, 42, 0.05)' }
                    },
                    x: {
                        ticks: { font: { size: 10 }, color: '#64748b' },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    if (typeof lucide !== 'undefined') lucide.createIcons();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
