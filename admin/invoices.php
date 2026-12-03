<?php
/**
 * MobileShopFlat — Admin Invoices & Billing
 */

$pageTitle = 'Invoices & Billing';
require_once __DIR__ . '/../includes/admin-header.php';

// ── Filters & Pagination ──────────────────────────────────────────────────────
$page     = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset   = ($page - 1) * $per_page;

$type   = trim((string)($_GET['type'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));

$where  = [];
$params = [];

if ($type !== '' && in_array($type, ['order', 'repair', 'pos'], true)) {
    $where[]  = 'i.invoice_type = ?';
    $params[] = $type;
}
if ($status !== '' && in_array($status, ['issued', 'paid', 'cancelled'], true)) {
    $where[]  = 'i.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[] = '(i.invoice_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    $like    = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total_rows = (int)db_fetch_value(
    "SELECT COUNT(*) FROM invoices i LEFT JOIN users u ON u.id = i.user_id $where_sql",
    $params
);
$total_pages = max(1, (int)ceil($total_rows / $per_page));

$invoices = db_fetch_all(
    "SELECT i.*, u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone
       FROM invoices i
  LEFT JOIN users u ON u.id = i.user_id
       $where_sql
   ORDER BY i.issued_at DESC
      LIMIT $per_page OFFSET $offset",
    $params
);

// Summary Stats
$total_invoiced = (float)db_fetch_value("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE status != 'cancelled'");
$order_total    = (float)db_fetch_value("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE invoice_type = 'order' AND status != 'cancelled'");
$pos_total      = (float)db_fetch_value("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE invoice_type = 'pos' AND status != 'cancelled'");
$repair_total   = (float)db_fetch_value("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE invoice_type = 'repair' AND status != 'cancelled'");

$typeOptions = [
    ''       => ['label' => 'All Invoice Types',   'dot' => '#94a3b8'],
    'order'  => ['label' => 'Online Store Orders', 'dot' => '#3b82f6'],
    'pos'    => ['label' => 'Counter POS Sales',   'dot' => '#10b981'],
    'repair' => ['label' => 'Device Repairs',      'dot' => '#f59e0b'],
];
$statusOptions = [
    ''          => ['label' => 'All Statuses',     'dot' => '#94a3b8'],
    'paid'      => ['label' => 'Paid',             'dot' => '#10b981'],
    'issued'    => ['label' => 'Issued (Pending)', 'dot' => '#f59e0b'],
    'cancelled' => ['label' => 'Cancelled',        'dot' => '#f43f5e'],
];

$selTypeLabel   = $typeOptions[$type]['label'] ?? 'All Invoice Types';
$selTypeDot     = $typeOptions[$type]['dot'] ?? '#94a3b8';
$selStatusLabel = $statusOptions[$status]['label'] ?? 'All Statuses';
$selStatusDot   = $statusOptions[$status]['dot'] ?? '#94a3b8';

$filterQs = http_build_query(array_filter([
    'type'   => $type,
    'status' => $status,
    'search' => $search,
], static fn($v) => $v !== ''));
?>

<style>
    .inv-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .inv-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .inv-kpi-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 640px) {
        .inv-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1100px) {
        .inv-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    .inv-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
        text-decoration: none;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: transform 150ms ease, box-shadow 150ms ease, border-color 150ms ease;
    }
    .inv-kpi-card:hover {
        transform: translateY(-2px);
        border-color: #cbd5e1;
        box-shadow: 0 10px 22px -6px rgba(15, 23, 42, 0.08);
    }
    .inv-icon-box {
        width: 46px;
        height: 46px;
        border-radius: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .inv-filter-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
        align-items: center;
    }
    @media (min-width: 640px) {
        .inv-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .inv-filter-grid { grid-template-columns: minmax(240px, 2fr) minmax(170px, 1.1fr) minmax(160px, 1fr) auto; }
    }
    .inv-input {
        width: 100%;
        box-sizing: border-box;
        border: 1px solid #cbd5e1;
        border-radius: 11px;
        padding: 9px 12px 9px 36px;
        font-size: 13px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
        transition: border-color 150ms ease, box-shadow 150ms ease;
    }
    .inv-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .inv-select {
        position: relative;
        width: 100%;
    }
    .inv-select-trigger {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 9px 12px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 11px;
        font-size: 12.5px;
        font-weight: 600;
        color: #1e293b;
        cursor: pointer;
        text-align: left;
    }
    .inv-select.is-open .inv-select-trigger {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .inv-select-menu {
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 13px;
        box-shadow: 0 18px 36px -8px rgba(15, 23, 42, 0.18);
        padding: 6px;
        display: none;
    }
    .inv-select.is-open .inv-select-menu { display: block; }
    .inv-select-opt {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 10px;
        border-radius: 9px;
        font-size: 12.5px;
        font-weight: 600;
        color: #1e293b;
        background: transparent;
        border: none;
        cursor: pointer;
        text-align: left;
    }
    .inv-select-opt:hover { background: #f1f5f9; }
    .inv-select-opt.is-selected { background: #eef2ff; color: #4338ca; }
    .inv-select-opt .inv-opt-check { opacity: 0; color: #4f46e5; flex-shrink: 0; }
    .inv-select-opt.is-selected .inv-opt-check { opacity: 1; }

    .inv-badge {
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
    .inv-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .inv-table th {
        background: #f8fafc;
        padding: 12px 18px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .inv-table td {
        padding: 14px 18px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .inv-table tbody tr:last-child td { border-bottom: none; }
    .inv-table tbody tr:hover { background: #f8fafc; }
</style>

<div class="inv-wrap">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-blue-600 mb-1">
                <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                <span>Finance &amp; Accounts</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Invoices &amp; Billing</h1>
            <p class="text-sm text-slate-500 mt-0.5">Master billing records across Online Orders, In-Store POS, and Mobile Repairs.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="<?= url('/admin/reports.php') ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-xs transition">
                <i data-lucide="bar-chart-3" class="w-4 h-4 text-purple-600"></i>
                <span>Sales Reports</span>
            </a>
            <a href="<?= url('/admin/pos.php') ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition">
                <i data-lucide="calculator" class="w-4 h-4"></i>
                <span>POS Cash Register</span>
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="inv-kpi-grid">
        <a href="<?= url('/admin/invoices.php') ?>" class="inv-kpi-card">
            <div class="inv-icon-box" style="background:#eff6ff; color:#2563eb;">
                <i data-lucide="receipt" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Invoiced</p>
                <p class="text-xl font-extrabold text-slate-900 mt-0.5"><?= format_currency($total_invoiced) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/invoices.php?type=order') ?>" class="inv-kpi-card">
            <div class="inv-icon-box" style="background:#eef2ff; color:#4f46e5;">
                <i data-lucide="shopping-bag" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Online Orders</p>
                <p class="text-xl font-extrabold text-slate-900 mt-0.5"><?= format_currency($order_total) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/invoices.php?type=pos') ?>" class="inv-kpi-card">
            <div class="inv-icon-box" style="background:#ecfdf5; color:#059669;">
                <i data-lucide="calculator" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Counter POS Sales</p>
                <p class="text-xl font-extrabold text-slate-900 mt-0.5"><?= format_currency($pos_total) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/invoices.php?type=repair') ?>" class="inv-kpi-card">
            <div class="inv-icon-box" style="background:#fffbeb; color:#d97706;">
                <i data-lucide="wrench" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Repairs Service</p>
                <p class="text-xl font-extrabold text-slate-900 mt-0.5"><?= format_currency($repair_total) ?></p>
            </div>
        </a>
    </div>

    <!-- Filters Bar -->
    <div class="inv-card p-4 sm:p-5">
        <form method="GET" action="<?= url('/admin/invoices.php') ?>" class="inv-filter-grid">
            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search invoice #, customer name, email…" class="inv-input">
            </div>

            <!-- Custom Type Dropdown -->
            <div>
                <input type="hidden" name="type" id="invTypeInput" value="<?= e($type) ?>">
                <div class="inv-select" data-inv-select="invTypeInput">
                    <button type="button" class="inv-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                        <span class="flex items-center gap-2 min-w-0">
                            <span class="inv-dot" data-inv-dot style="background:<?= e($selTypeDot) ?>;"></span>
                            <span class="truncate" data-inv-label><?= e($selTypeLabel) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                    </button>
                    <div class="inv-select-menu" role="listbox">
                        <?php foreach ($typeOptions as $tk => $tm): ?>
                            <button type="button" role="option" class="inv-select-opt <?= $type === $tk ? 'is-selected' : '' ?>"
                                    data-value="<?= e($tk) ?>" data-label="<?= e($tm['label']) ?>" data-dot="<?= e($tm['dot']) ?>">
                                <span class="flex items-center gap-2"><span class="inv-dot" style="background:<?= e($tm['dot']) ?>;"></span><?= e($tm['label']) ?></span>
                                <i data-lucide="check" class="w-4 h-4 inv-opt-check"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Custom Status Dropdown -->
            <div>
                <input type="hidden" name="status" id="invStatusInput" value="<?= e($status) ?>">
                <div class="inv-select" data-inv-select="invStatusInput">
                    <button type="button" class="inv-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                        <span class="flex items-center gap-2 min-w-0">
                            <span class="inv-dot" data-inv-dot style="background:<?= e($selStatusDot) ?>;"></span>
                            <span class="truncate" data-inv-label><?= e($selStatusLabel) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                    </button>
                    <div class="inv-select-menu" role="listbox">
                        <?php foreach ($statusOptions as $sk => $sm): ?>
                            <button type="button" role="option" class="inv-select-opt <?= $status === $sk ? 'is-selected' : '' ?>"
                                    data-value="<?= e($sk) ?>" data-label="<?= e($sm['label']) ?>" data-dot="<?= e($sm['dot']) ?>">
                                <span class="flex items-center gap-2"><span class="inv-dot" style="background:<?= e($sm['dot']) ?>;"></span><?= e($sm['label']) ?></span>
                                <i data-lucide="check" class="w-4 h-4 inv-opt-check"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-black text-white text-xs font-bold transition shadow-xs">
                    Filter
                </button>
                <?php if ($search !== '' || $type !== '' || $status !== ''): ?>
                    <a href="<?= url('/admin/invoices.php') ?>" class="p-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition" title="Clear Filters">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Invoices Table -->
    <div class="inv-card overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-slate-900">Invoice Ledger</h2>
            <span class="text-xs font-semibold text-slate-500"><?= number_format($total_rows) ?> invoice<?= $total_rows !== 1 ? 's' : '' ?></span>
        </div>

        <div class="overflow-x-auto">
            <table class="inv-table min-w-full text-left text-xs">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Type &amp; Ref</th>
                        <th>Customer</th>
                        <th>Date Issued</th>
                        <th>Status</th>
                        <th>Grand Total</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2.5">
                                    <i data-lucide="file-text" class="w-6 h-6"></i>
                                </div>
                                <p class="text-sm font-bold text-slate-600">No invoices found</p>
                                <p class="text-xs text-slate-400 mt-0.5">Invoices are generated for orders, repairs, and POS sales.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $inv):
                            $typeMeta = match ($inv['invoice_type']) {
                                'order'  => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#3b82f6'],
                                'pos'    => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
                                'repair' => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
                                default  => ['bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0', 'dot' => '#94a3b8'],
                            };
                            $stMeta = match ($inv['status']) {
                                'paid'      => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981'],
                                'cancelled' => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'dot' => '#f43f5e'],
                                default     => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b'],
                            };
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/admin/invoice-view.php?id=' . (int)$inv['id']) ?>" class="font-bold font-mono text-indigo-600 hover:underline">
                                        <?= e($inv['invoice_number']) ?>
                                    </a>
                                </td>
                                <td>
                                    <span class="inv-badge uppercase" style="background:<?= e($typeMeta['bg']) ?>; color:<?= e($typeMeta['text']) ?>; border-color:<?= e($typeMeta['border']) ?>;">
                                        <?= e($inv['invoice_type']) ?>
                                    </span>
                                    <span class="block text-[11px] text-slate-400 font-mono mt-1">Ref #<?= (int)$inv['reference_id'] ?></span>
                                </td>
                                <td>
                                    <div class="font-bold text-slate-900"><?= e($inv['customer_name'] ?? 'Walk-in Customer') ?></div>
                                    <?php if (!empty($inv['customer_phone'])): ?>
                                        <div class="text-[11px] text-slate-500 mt-0.5"><?= e($inv['customer_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="font-medium text-slate-600">
                                    <?= date('d M Y, h:i A', strtotime($inv['issued_at'])) ?>
                                </td>
                                <td>
                                    <span class="inv-badge" style="background:<?= e($stMeta['bg']) ?>; color:<?= e($stMeta['text']) ?>; border-color:<?= e($stMeta['border']) ?>;">
                                        <span class="inv-dot" style="background:<?= e($stMeta['dot']) ?>;"></span>
                                        <?= e(ucfirst($inv['status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="font-extrabold text-slate-900"><?= format_currency($inv['grand_total']) ?></div>
                                    <?php if ((float)$inv['tax_amount'] > 0): ?>
                                        <div class="text-[10px] text-slate-400 mt-0.5">Tax: <?= format_currency($inv['tax_amount']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <a href="<?= url('/admin/invoice-view.php?id=' . (int)$inv['id']) ?>"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition shadow-2xs">
                                        <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-500"></i>
                                        <span>Print / View</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/50 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>Showing page <strong><?= $page ?></strong> of <strong><?= $total_pages ?></strong> (<?= number_format($total_rows) ?> invoices)</span>
                <div class="flex items-center gap-1">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?= $i ?><?= $filterQs !== '' ? '&' . $filterQs : '' ?>"
                           class="px-2.5 py-1 rounded-lg border <?= $page === $i ? 'bg-indigo-600 text-white border-indigo-600 font-bold' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('[data-inv-select]').forEach(function(selectBox) {
        const hiddenId    = selectBox.getAttribute('data-inv-select');
        const hiddenInput = hiddenId ? document.getElementById(hiddenId) : null;
        const trigger     = selectBox.querySelector('.inv-select-trigger');
        const opts        = selectBox.querySelectorAll('.inv-select-opt');
        if (!trigger || !hiddenInput) return;

        trigger.addEventListener('click', function(e) {
            e.stopPropagation();
            const willOpen = !selectBox.classList.contains('is-open');
            document.querySelectorAll('.inv-select.is-open').forEach(el => {
                el.classList.remove('is-open');
                const t = el.querySelector('.inv-select-trigger');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
            selectBox.classList.toggle('is-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });

        opts.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.stopPropagation();
                hiddenInput.value = this.getAttribute('data-value') ?? '';
                const labelEl = trigger.querySelector('[data-inv-label]');
                if (labelEl) labelEl.textContent = this.getAttribute('data-label') ?? '';
                const dotEl = trigger.querySelector('[data-inv-dot]');
                const dotColor = this.getAttribute('data-dot');
                if (dotEl && dotColor) dotEl.style.background = dotColor;

                opts.forEach(o => o.classList.remove('is-selected'));
                this.classList.add('is-selected');
                selectBox.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            });
        });
    });

    document.addEventListener('click', function() {
        document.querySelectorAll('.inv-select.is-open').forEach(el => {
            el.classList.remove('is-open');
            const t = el.querySelector('.inv-select-trigger');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    });

    if (typeof lucide !== 'undefined') lucide.createIcons();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
