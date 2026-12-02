<?php
/**
 * MobileShopFlat — Admin Dashboard
 */

$pageTitle = 'Dashboard';
require_once __DIR__ . '/../includes/admin-header.php';
require_once __DIR__ . '/../includes/report-functions.php';
require_once __DIR__ . '/../includes/inventory-functions.php';

$metrics      = report_get_dashboard_metrics();
$dailyTrend   = report_get_daily_sales_trend(30);
$catBreakdown = report_get_category_sales_breakdown();
$topProducts  = report_get_top_products(5);
$lowStock     = inventory_get_low_stock_alerts();

// Total products count
$totalProducts = (int)(db_fetch_value("SELECT COUNT(*) FROM products") ?? 0);
$metrics['total_products'] = $totalProducts;

// Recent orders
$recentOrders = db_fetch_all(
    "SELECT o.id, o.order_number, u.full_name AS customer_name, o.total_amount, o.payment_status, o.order_status AS status, o.created_at
     FROM orders o
     JOIN users u ON o.user_id = u.id
     ORDER BY o.created_at DESC
     LIMIT 8"
);

// Recent repairs
$recentRepairs = db_fetch_all(
    "SELECT r.id, r.repair_ticket_number AS ticket_number, r.device_brand, r.device_model, r.status, r.created_at,
            r.customer_name
     FROM repairs r
     ORDER BY r.created_at DESC
     LIMIT 6"
);

// Recent customers
$recentCustomers = db_fetch_all(
    "SELECT u.id, u.full_name, u.email, u.created_at
     FROM users u
     JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'customer'
     ORDER BY u.created_at DESC
     LIMIT 6"
);

$thirtyDayTotal = array_sum(array_map('floatval', $dailyTrend['data'] ?? []));

$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
$dailyTrendJson = json_encode($dailyTrend ?? [], $jsonFlags);
$catBreakdownJson = json_encode($catBreakdown ?? [], $jsonFlags);

function dashOrderBadge(string $status): string
{
    $map = [
        'pending'    => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
        'processing' => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#3b82f6'],
        'shipped'    => ['bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'dot' => '#6366f1'],
        'delivered'  => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
        'cancelled'  => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'dot' => '#f43f5e'],
    ];
    $s = strtolower($status);
    $c = $map[$s] ?? ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0', 'dot' => '#94a3b8'];
    return '<span class="dash-badge" style="background:' . $c['bg'] . ';color:' . $c['text'] . ';border-color:' . $c['border'] . ';">'
        . '<span class="dash-badge-dot" style="background:' . $c['dot'] . ';"></span>'
        . e(ucfirst($s)) . '</span>';
}

function dashRepairBadge(string $status): string
{
    $map = [
        'received'           => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
        'diagnosis_pending'  => ['bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe'],
        'estimate_sent'      => ['bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe'],
        'estimate_approved'  => ['bg' => '#ecfeff', 'text' => '#0e7490', 'border' => '#a5f3fc'],
        'in_repair'          => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a'],
        'waiting_parts'      => ['bg' => '#fefce8', 'text' => '#a16207', 'border' => '#fef08a'],
        'qa_testing'         => ['bg' => '#f0f9ff', 'text' => '#0369a1', 'border' => '#bae6fd'],
        'ready_for_delivery' => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0'],
        'completed'          => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0'],
        'cancelled'          => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3'],
    ];
    $s = strtolower($status);
    $c = $map[$s] ?? ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0'];
    return '<span class="dash-badge" style="background:' . $c['bg'] . ';color:' . $c['text'] . ';border-color:' . $c['border'] . ';">'
        . e(ucwords(str_replace('_', ' ', $s))) . '</span>';
}
?>

<style>
    /* Self-contained Dashboard Theme & Layout Tokens */
    .dash-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }
    .dash-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
        transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
    }
    .dash-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 10px 24px -6px rgba(15, 23, 42, 0.07);
    }
    .dash-hero-card {
        background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 55%, #1e3a8a 100%);
        border: 1px solid #1e293b;
        border-radius: 16px;
        box-shadow: 0 12px 28px -8px rgba(30, 27, 75, 0.45);
        color: #ffffff;
        position: relative;
        overflow: hidden;
    }
    .dash-hero-card::after {
        content: '';
        position: absolute;
        right: -28px;
        top: -28px;
        width: 120px;
        height: 120px;
        border-radius: 9999px;
        background: radial-gradient(circle, rgba(99, 102, 241, 0.35) 0%, transparent 70%);
        pointer-events: none;
    }
    .dash-kpi-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 18px;
    }
    .dash-secondary-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 640px) {
        .dash-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1200px) {
        .dash-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .dash-secondary-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    .dash-icon-box {
        width: 46px;
        height: 46px;
        border-radius: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .dash-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        border: 1px solid transparent;
        white-space: nowrap;
    }
    .dash-badge-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .dash-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 2px 9px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(16, 185, 129, 0.16);
        color: #6ee7b7;
        border: 1px solid rgba(16, 185, 129, 0.32);
    }
    .dash-live-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        background: #34d399;
        animation: dashPulse 1.8s infinite;
    }
    @keyframes dashPulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.45; transform: scale(1.25); }
    }
    .dash-card-header {
        padding: 16px 22px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .dash-table th {
        background: #f8fafc;
        padding: 10px 16px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        border-bottom: 1px solid #e2e8f0;
    }
    .dash-table td {
        padding: 12px 16px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .dash-table tbody tr:last-child td {
        border-bottom: none;
    }
    .dash-table tbody tr:hover {
        background: #f8fafc;
    }
    .dash-customers-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 12px;
    }
    @media (min-width: 640px) {
        .dash-customers-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .dash-customers-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
</style>

<div class="dash-wrap admin-dashboard">

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- PAGE HEADER                                                               -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-[11px] font-extrabold uppercase tracking-wider text-indigo-600 mb-1">
                <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                <span>Business Overview</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Dashboard</h1>
            <p class="text-sm text-slate-500 mt-0.5">
                Welcome back, <strong class="text-slate-700"><?= e(auth()['full_name'] ?? 'Admin') ?></strong> &mdash; live store, POS &amp; repair operations.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="<?= url('/admin/orders.php') ?>"
               class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs transition">
                <i data-lucide="shopping-bag" class="w-4 h-4 text-blue-600"></i>
                <span>Manage Orders</span>
            </a>
            <a href="<?= url('/admin/reports.php') ?>"
               class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs transition">
                <i data-lucide="bar-chart-3" class="w-4 h-4 text-purple-600"></i>
                <span>Reports</span>
            </a>
            <a href="<?= url('/admin/pos.php') ?>"
               class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-xs font-bold text-white shadow-sm transition">
                <i data-lucide="calculator" class="w-4 h-4"></i>
                <span>Open POS</span>
            </a>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- PRIMARY KPI ROW (4 CARDS)                                                 -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="dash-kpi-grid">
        <!-- 1. Today's Revenue -->
        <div class="dash-hero-card p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-3">
                <div class="dash-icon-box" style="background:rgba(255,255,255,0.12); color:#7dd3fc;">
                    <i data-lucide="indian-rupee" class="w-6 h-6"></i>
                </div>
                <span class="dash-live-pill">
                    <span class="dash-live-dot"></span>
                    Live Today
                </span>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-300">Today's Revenue</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-white mt-1 tracking-tight">
                    <?= format_currency($metrics['today_revenue'] ?? 0) ?>
                </p>
                <p class="text-[11px] text-indigo-200 mt-1.5">
                    Online + POS completed sales today
                </p>
            </div>
        </div>

        <!-- 2. Monthly Revenue -->
        <div class="dash-card p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-3">
                <div class="dash-icon-box" style="background:#ecfdf5; color:#059669;">
                    <i data-lucide="trending-up" class="w-6 h-6"></i>
                </div>
                <span class="dash-badge" style="background:#ecfdf5; color:#047857; border-color:#a7f3d0;">
                    <?= date('M Y') ?>
                </span>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Monthly Revenue</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1 tracking-tight">
                    <?= format_currency($metrics['monthly_revenue'] ?? 0) ?>
                </p>
                <p class="text-[11px] text-slate-500 mt-1.5">
                    All-time: <strong class="text-slate-700"><?= format_currency($metrics['total_revenue'] ?? 0) ?></strong>
                </p>
            </div>
        </div>

        <!-- 3. Orders Overview -->
        <div class="dash-card p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-3">
                <div class="dash-icon-box" style="background:#eef2ff; color:#4f46e5;">
                    <i data-lucide="shopping-bag" class="w-6 h-6"></i>
                </div>
                <?php if (($metrics['pending_orders'] ?? 0) > 0): ?>
                    <a href="<?= url('/admin/orders.php?status=pending') ?>"
                       class="dash-badge" style="background:#fffbeb; color:#b45309; border-color:#fde68a;">
                        <?= number_format($metrics['pending_orders']) ?> Pending
                    </a>
                <?php else: ?>
                    <span class="dash-badge" style="background:#ecfdf5; color:#047857; border-color:#a7f3d0;">
                        All Clear
                    </span>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Orders</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1 tracking-tight">
                    <?= number_format($metrics['total_orders'] ?? 0) ?>
                </p>
                <p class="text-[11px] text-slate-500 mt-1.5">
                    Completed: <strong class="text-emerald-700"><?= number_format($metrics['completed_orders'] ?? 0) ?></strong>
                    &bull; Online: <strong class="text-slate-700"><?= number_format($metrics['online_orders'] ?? 0) ?></strong>
                </p>
            </div>
        </div>

        <!-- 4. Low Stock Alerts -->
        <div class="dash-card p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-3">
                <div class="dash-icon-box" style="background:<?= ($metrics['low_stock_count'] ?? 0) > 0 ? '#fff1f2' : '#ecfdf5' ?>; color:<?= ($metrics['low_stock_count'] ?? 0) > 0 ? '#e11d48' : '#059669' ?>;">
                    <i data-lucide="<?= ($metrics['low_stock_count'] ?? 0) > 0 ? 'alert-triangle' : 'package-check' ?>" class="w-6 h-6"></i>
                </div>
                <a href="<?= url('/admin/inventory-low-stock.php') ?>" class="text-xs font-bold text-indigo-600 hover:underline">
                    View stock &rarr;
                </a>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Low Stock Alerts</p>
                <p class="text-2xl sm:text-3xl font-extrabold <?= ($metrics['low_stock_count'] ?? 0) > 0 ? 'text-rose-600' : 'text-slate-900' ?> mt-1 tracking-tight">
                    <?= number_format($metrics['low_stock_count'] ?? 0) ?>
                </p>
                <p class="text-[11px] text-slate-500 mt-1.5">
                    <?= ($metrics['low_stock_count'] ?? 0) > 0 ? 'Items at or below minimum threshold' : 'All inventory thresholds healthy' ?>
                </p>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- SECONDARY OPERATIONAL STRIP (4 BALANCED TILES)                            -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="dash-secondary-grid">
        <a href="<?= url('/admin/customers.php') ?>" class="dash-card p-4 flex items-center gap-3.5">
            <div class="dash-icon-box" style="width:40px;height:40px;background:#f5f3ff;color:#7c3aed;">
                <i data-lucide="users" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Customers</p>
                <p class="text-lg font-extrabold text-slate-900"><?= number_format($metrics['total_customers'] ?? 0) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/repairs.php') ?>" class="dash-card p-4 flex items-center gap-3.5">
            <div class="dash-icon-box" style="width:40px;height:40px;background:#ecfeff;color:#0891b2;">
                <i data-lucide="wrench" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Active Repairs</p>
                <p class="text-lg font-extrabold text-slate-900"><?= number_format($metrics['active_repairs'] ?? 0) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/products.php') ?>" class="dash-card p-4 flex items-center gap-3.5">
            <div class="dash-icon-box" style="width:40px;height:40px;background:#eff6ff;color:#2563eb;">
                <i data-lucide="package" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Catalog Products</p>
                <p class="text-lg font-extrabold text-slate-900"><?= number_format($metrics['total_products'] ?? 0) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/expenses.php') ?>" class="dash-card p-4 flex items-center gap-3.5">
            <div class="dash-icon-box" style="width:40px;height:40px;background:#fff7ed;color:#ea580c;">
                <i data-lucide="receipt" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Store Expenses</p>
                <p class="text-lg font-extrabold text-slate-900"><?= format_currency($metrics['total_expenses'] ?? 0) ?></p>
            </div>
        </a>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- ANALYTICS CHARTS ROW (8 / 4 SPLIT)                                        -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- Daily Sales Trend -->
        <div class="xl:col-span-2 dash-card overflow-hidden">
            <div class="dash-card-header">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Daily Sales Trend</h2>
                    <p class="text-xs text-slate-500 mt-0.5">30-day combined Online &amp; POS revenue</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="dash-badge" style="background:#eef2ff; color:#4338ca; border-color:#c7d2fe;">
                        30D: <?= format_currency($thirtyDayTotal) ?>
                    </span>
                </div>
            </div>
            <div class="p-5 sm:p-6">
                <div class="relative h-64">
                    <canvas id="salesTrendChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Sales by Category Doughnut -->
        <div class="dash-card overflow-hidden flex flex-col">
            <div class="dash-card-header">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Sales by Category</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Paid order revenue share</p>
                </div>
            </div>
            <div class="p-5 sm:p-6 flex-1 flex flex-col justify-center">
                <?php if (!empty($catBreakdown['labels'])): ?>
                    <div class="relative h-48">
                        <canvas id="catDoughnutChart"></canvas>
                    </div>
                    <div id="catLegend" class="mt-4 space-y-2 border-t border-slate-100 pt-3"></div>
                <?php else: ?>
                    <div class="py-12 text-center text-slate-400 space-y-2">
                        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                            <i data-lucide="pie-chart" class="w-6 h-6"></i>
                        </div>
                        <p class="text-xs font-semibold text-slate-500">No paid category sales yet</p>
                        <p class="text-[11px] text-slate-400">Revenue breakdown will appear once orders are paid.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- TOP PRODUCTS + LOW STOCK ALERTS                                           -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- Top Products -->
        <div class="xl:col-span-2 dash-card overflow-hidden">
            <div class="dash-card-header">
                <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i data-lucide="award" class="w-4 h-4 text-indigo-600"></i>
                    <span>Top Selling Products</span>
                </h2>
                <a href="<?= url('/admin/products.php') ?>" class="text-xs font-bold text-indigo-600 hover:underline">View catalog &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="dash-table min-w-full text-left">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th class="text-right">Orders</th>
                            <th class="text-right">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($topProducts)): ?>
                            <?php foreach ($topProducts as $prod):
                                $img = $prod['image'] ?? '';
                                $hasImg = !empty($img) && (file_exists(ROOT_PATH . '/' . ltrim($img, '/')) || file_exists(ROOT_PATH . $img));
                            ?>
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <?php if ($hasImg): ?>
                                            <img src="<?= e(asset($img)) ?>" alt="<?= e($prod['name']) ?>" class="w-9 h-9 rounded-lg object-contain border border-slate-200 bg-slate-50 p-0.5 shrink-0">
                                        <?php else: ?>
                                            <div class="w-9 h-9 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center shrink-0">
                                                <i data-lucide="smartphone" class="w-4 h-4 text-slate-400"></i>
                                            </div>
                                        <?php endif; ?>
                                        <span class="text-xs sm:text-sm font-semibold text-slate-800 truncate max-w-[200px]"><?= e($prod['name']) ?></span>
                                    </div>
                                </td>
                                <td class="text-xs text-slate-500 font-medium"><?= e($prod['category_name'] ?? '—') ?></td>
                                <td class="text-right text-xs sm:text-sm font-bold text-slate-700"><?= number_format($prod['order_count']) ?></td>
                                <td class="text-right text-xs sm:text-sm font-extrabold text-indigo-700"><?= format_currency($prod['revenue']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="py-10 text-center text-sm text-slate-400">No paid product sales recorded yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Low Stock Alerts -->
        <div class="dash-card overflow-hidden">
            <div class="dash-card-header">
                <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-500"></i>
                    <span>Low Stock Alerts</span>
                </h2>
                <a href="<?= url('/admin/inventory-low-stock.php') ?>" class="text-xs font-bold text-rose-600 hover:underline">Restock &rarr;</a>
            </div>
            <div class="p-4 sm:p-5 space-y-2.5">
                <?php if (!empty($lowStock)): ?>
                    <?php foreach (array_slice($lowStock, 0, 7) as $item): ?>
                        <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border border-rose-200 bg-rose-50/70">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-900 truncate"><?= e($item['product_name']) ?></p>
                                <p class="text-[11px] text-slate-500 font-mono truncate"><?= e($item['product_sku'] ?? 'NO-SKU') ?></p>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="text-sm font-extrabold text-rose-600"><?= (int)$item['current_stock'] ?></span>
                                <span class="block text-[10px] text-slate-500">/ <?= (int)($item['min_stock_threshold'] ?? 5) ?> min</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="py-10 text-center flex flex-col items-center gap-2 text-emerald-700">
                        <div class="w-11 h-11 rounded-2xl bg-emerald-50 border border-emerald-200 flex items-center justify-center">
                            <i data-lucide="check-circle-2" class="w-6 h-6 text-emerald-600"></i>
                        </div>
                        <p class="text-xs font-bold">All stock levels healthy</p>
                        <p class="text-[11px] text-slate-400">No items are below minimum threshold.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- RECENT ORDERS + RECENT REPAIRS                                            -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Recent Orders -->
        <div class="dash-card overflow-hidden">
            <div class="dash-card-header">
                <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i data-lucide="shopping-bag" class="w-4 h-4 text-blue-600"></i>
                    <span>Recent Orders</span>
                </h2>
                <a href="<?= url('/admin/orders.php') ?>" class="text-xs font-bold text-indigo-600 hover:underline">All orders &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="dash-table min-w-full text-left">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th class="text-right">Amount</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($recentOrders)): ?>
                            <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/admin/order-detail.php?id=' . (int)$order['id']) ?>" class="text-xs font-bold font-mono text-indigo-600 hover:underline">
                                        #<?= e($order['order_number']) ?>
                                    </a>
                                    <p class="text-[11px] text-slate-400 mt-0.5"><?= date('d M, h:i A', strtotime($order['created_at'])) ?></p>
                                </td>
                                <td class="text-xs font-semibold text-slate-700"><?= e($order['customer_name']) ?></td>
                                <td class="text-right text-xs font-extrabold text-slate-900">
                                    <?= format_currency($order['total_amount']) ?>
                                    <span class="block text-[10px] font-bold <?= $order['payment_status'] === 'paid' ? 'text-emerald-600' : 'text-amber-600' ?>">
                                        <?= strtoupper($order['payment_status']) ?>
                                    </span>
                                </td>
                                <td class="text-center"><?= dashOrderBadge($order['status']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" class="py-10 text-center text-sm text-slate-400">No recent orders.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Repairs -->
        <div class="dash-card overflow-hidden">
            <div class="dash-card-header">
                <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i data-lucide="wrench" class="w-4 h-4 text-emerald-600"></i>
                    <span>Recent Repairs</span>
                </h2>
                <a href="<?= url('/admin/repairs.php') ?>" class="text-xs font-bold text-indigo-600 hover:underline">All repairs &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="dash-table min-w-full text-left">
                    <thead>
                        <tr>
                            <th>Ticket</th>
                            <th>Device</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($recentRepairs)): ?>
                            <?php foreach ($recentRepairs as $repair): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/admin/repair-detail.php?id=' . (int)$repair['id']) ?>" class="text-xs font-bold font-mono text-indigo-600 hover:underline">
                                        <?= e($repair['ticket_number']) ?>
                                    </a>
                                    <p class="text-[11px] text-slate-400 mt-0.5"><?= e($repair['customer_name']) ?></p>
                                </td>
                                <td class="text-xs font-semibold text-slate-700"><?= e($repair['device_brand']) ?> <?= e($repair['device_model']) ?></td>
                                <td class="text-center"><?= dashRepairBadge($repair['status']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" class="py-10 text-center text-sm text-slate-400">No recent repairs.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- RECENT CUSTOMER REGISTRATIONS                                             -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <section class="dash-card overflow-hidden">
        <div class="dash-card-header">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i data-lucide="user-plus" class="w-4 h-4 text-purple-600"></i>
                <span>Recent Customer Registrations</span>
            </h2>
            <a href="<?= url('/admin/customers.php') ?>" class="text-xs font-bold text-indigo-600 hover:underline">View all customers &rarr;</a>
        </div>
        <div class="p-5">
            <?php if (!empty($recentCustomers)): ?>
                <div class="dash-customers-grid">
                    <?php foreach ($recentCustomers as $customer): ?>
                        <a href="<?= url('/admin/customer-detail.php?id=' . (int)$customer['id']) ?>"
                           class="flex items-center justify-between gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50/70 hover:bg-indigo-50/50 hover:border-indigo-200 transition">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-full bg-indigo-100 text-indigo-700 font-bold text-xs flex items-center justify-center shrink-0">
                                    <?= e(strtoupper(substr($customer['full_name'] ?? 'C', 0, 1))) ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-900 truncate"><?= e($customer['full_name']) ?></p>
                                    <p class="text-[11px] text-slate-500 truncate"><?= e($customer['email']) ?></p>
                                </div>
                            </div>
                            <time class="shrink-0 text-[11px] font-semibold text-slate-400" datetime="<?= e($customer['created_at']) ?>">
                                <?= date('d M', strtotime($customer['created_at'])) ?>
                            </time>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="py-8 text-center text-sm text-slate-400">No customer registrations yet.</p>
            <?php endif; ?>
        </div>
    </section>

</div>

<!-- Chart.js Scripts -->
<script>
(function() {
    const trend = <?= $dailyTrendJson ?>;
    const cats  = <?= $catBreakdownJson ?>;

    // Daily Sales Trend Line Chart
    const tCtx = document.getElementById('salesTrendChart');
    if (tCtx && Array.isArray(trend.labels) && trend.labels.length && typeof Chart !== 'undefined') {
        const ctx2d = tCtx.getContext('2d');
        const gradient = ctx2d.createLinearGradient(0, 0, 0, 240);
        gradient.addColorStop(0, 'rgba(79, 70, 229, 0.24)');
        gradient.addColorStop(1, 'rgba(79, 70, 229, 0.01)');

        new Chart(tCtx, {
            type: 'line',
            data: {
                labels: trend.labels,
                datasets: [{
                    label: 'Revenue (₹)',
                    data: trend.data,
                    borderColor: '#4f46e5',
                    backgroundColor: gradient,
                    borderWidth: 2.5,
                    pointRadius: 2.5,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#4f46e5',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 1.5,
                    fill: true,
                    tension: 0.35,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: ctx => ' ₹' + Number(ctx.parsed.y || 0).toLocaleString('en-IN')
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: v => v >= 1000 ? '₹' + (v / 1000).toFixed(0) + 'k' : '₹' + v,
                            font: { size: 11 },
                            color: '#64748b'
                        },
                        grid: { color: 'rgba(15, 23, 42, 0.05)' }
                    },
                    x: {
                        ticks: { font: { size: 10 }, color: '#64748b', maxTicksLimit: 10 },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    // Category Doughnut
    const cCtx = document.getElementById('catDoughnutChart');
    if (cCtx && Array.isArray(cats.labels) && cats.labels.length && typeof Chart !== 'undefined') {
        const palette = ['#4f46e5', '#10b981', '#0891b2', '#f59e0b', '#ec4899', '#7c3aed'];
        new Chart(cCtx, {
            type: 'doughnut',
            data: {
                labels: cats.labels,
                datasets: [{
                    data: cats.data,
                    backgroundColor: palette.slice(0, cats.labels.length),
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: ctx => ' ' + ctx.label + ': ₹' + Number(ctx.parsed || 0).toLocaleString('en-IN')
                        }
                    }
                }
            }
        });

        const legend = document.getElementById('catLegend');
        if (legend) {
            cats.labels.forEach((categoryName, i) => {
                const div = document.createElement('div');
                div.className = 'flex items-center justify-between text-xs';
                const labelGroup = document.createElement('span');
                labelGroup.className = 'flex items-center gap-2 min-w-0';
                const swatch = document.createElement('span');
                swatch.className = 'w-2.5 h-2.5 rounded-full shrink-0';
                swatch.style.backgroundColor = palette[i % palette.length];
                const label = document.createElement('span');
                label.className = 'text-slate-600 font-medium truncate';
                label.textContent = categoryName;
                const value = document.createElement('span');
                value.className = 'font-bold text-slate-900';
                value.textContent = '₹' + Number(cats.data[i] || 0).toLocaleString('en-IN');
                labelGroup.append(swatch, label);
                div.append(labelGroup, value);
                legend.appendChild(div);
            });
        }
    }

    if (typeof lucide !== 'undefined') lucide.createIcons();
})();
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
