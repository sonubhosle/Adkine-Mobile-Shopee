<?php
/**
 * MobileShopFlat — Admin Mobile Repairs Service Center
 */

$pageTitle = 'Mobile Repairs Service Center';
require_once __DIR__ . '/../includes/admin-header.php';

// ── Filters & Pagination ──────────────────────────────────────────────────────
$page     = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset   = ($page - 1) * $per_page;

$status     = trim((string)($_GET['status'] ?? ''));
$technician = (int)($_GET['technician'] ?? 0);
$priority   = trim((string)($_GET['priority'] ?? ''));
$search     = trim((string)($_GET['search'] ?? ''));

$where  = [];
$params = [];

if ($status !== '') {
    $where[]  = 'r.status = ?';
    $params[] = $status;
}
if ($technician > 0) {
    $where[]  = 'r.assigned_technician_id = ?';
    $params[] = $technician;
}
if ($priority !== '' && in_array($priority, ['normal', 'urgent'], true)) {
    $where[]  = 'r.priority = ?';
    $params[] = $priority;
}
if ($search !== '') {
    $where[] = '(r.repair_ticket_number LIKE ? OR r.customer_name LIKE ? OR r.customer_phone LIKE ? OR r.customer_email LIKE ? OR r.device_brand LIKE ? OR r.device_model LIKE ?)';
    $like    = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total_rows  = (int)db_fetch_value("SELECT COUNT(*) FROM repairs r $where_sql", $params);
$total_pages = max(1, (int)ceil($total_rows / $per_page));

$repairs = db_fetch_all(
    "SELECT r.*, u.full_name AS technician_name
       FROM repairs r
  LEFT JOIN users u ON u.id = r.assigned_technician_id
       $where_sql
   ORDER BY r.created_at DESC
      LIMIT $per_page OFFSET $offset",
    $params
);

// Technicians for filter dropdown
$tech_users = db_fetch_all(
    "SELECT u.id, u.full_name AS name, u.email
       FROM users u
       JOIN roles ro ON ro.id = u.role_id
      WHERE ro.slug IN ('technician', 'admin') AND u.status = 'active'
   ORDER BY u.full_name ASC"
);

// Quick Stats
$count_open      = (int)db_fetch_value("SELECT COUNT(*) FROM repairs WHERE status NOT IN ('completed', 'cancelled')");
$count_estimate  = (int)db_fetch_value("SELECT COUNT(*) FROM repairs WHERE status IN ('diagnosis_pending', 'estimate_sent')");
$count_in_repair = (int)db_fetch_value("SELECT COUNT(*) FROM repairs WHERE status IN ('estimate_approved', 'in_repair', 'waiting_parts')");
$count_ready     = (int)db_fetch_value("SELECT COUNT(*) FROM repairs WHERE status = 'ready_for_delivery'");

$statuses = [
    'received'           => ['label' => 'Received',                    'dot' => '#3b82f6', 'bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
    'diagnosis_pending'  => ['label' => 'Diagnosis Pending',           'dot' => '#8b5cf6', 'bg' => '#f5f3ff', 'text' => '#6d28d9', 'border' => '#ddd6fe'],
    'estimate_sent'      => ['label' => 'Estimate Sent',               'dot' => '#6366f1', 'bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe'],
    'estimate_approved'  => ['label' => 'Estimate Approved',           'dot' => '#06b6d4', 'bg' => '#ecfeff', 'text' => '#0e7490', 'border' => '#a5f3fc'],
    'in_repair'          => ['label' => 'In Repair',                   'dot' => '#f59e0b', 'bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a'],
    'waiting_parts'      => ['label' => 'Waiting for Parts',           'dot' => '#eab308', 'bg' => '#fefce8', 'text' => '#a16207', 'border' => '#fef08a'],
    'qa_testing'         => ['label' => 'QA & Testing',                'dot' => '#0ea5e9', 'bg' => '#f0f9ff', 'text' => '#0369a1', 'border' => '#bae6fd'],
    'ready_for_delivery' => ['label' => 'Ready for Pickup / Delivery', 'dot' => '#10b981', 'bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0'],
    'completed'          => ['label' => 'Completed',                   'dot' => '#10b981', 'bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0'],
    'cancelled'          => ['label' => 'Cancelled',                   'dot' => '#f43f5e', 'bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3'],
];

$selectedTechName = 'All Technicians';
foreach ($tech_users as $tu) {
    if ((int)$tu['id'] === $technician) {
        $selectedTechName = $tu['name'];
        break;
    }
}

$selectedStatusLabel = $statuses[$status]['label'] ?? 'All Statuses';
$selectedStatusDot   = $statuses[$status]['dot'] ?? '#94a3b8';

$priorities = [
    ''       => ['label' => 'All Priorities', 'dot' => '#94a3b8'],
    'normal' => ['label' => 'Normal',         'dot' => '#3b82f6'],
    'urgent' => ['label' => 'Urgent',         'dot' => '#f43f5e'],
];
$selectedPriorityLabel = $priorities[$priority]['label'] ?? 'All Priorities';
$selectedPriorityDot   = $priorities[$priority]['dot'] ?? '#94a3b8';

$filterQs = http_build_query(array_filter([
    'status'     => $status,
    'technician' => $technician > 0 ? $technician : '',
    'priority'   => $priority,
    'search'     => $search,
], static fn($v) => $v !== ''));
?>

<style>
    .rep-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .rep-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .rep-kpi-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 640px) {
        .rep-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1100px) {
        .rep-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    .rep-kpi-card {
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
    .rep-kpi-card:hover {
        transform: translateY(-2px);
        border-color: #cbd5e1;
        box-shadow: 0 10px 22px -6px rgba(15, 23, 42, 0.08);
    }
    .rep-icon-box {
        width: 46px;
        height: 46px;
        border-radius: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .rep-filter-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
        align-items: center;
    }
    @media (min-width: 640px) {
        .rep-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .rep-filter-grid { grid-template-columns: minmax(240px, 2fr) minmax(170px, 1.2fr) minmax(160px, 1.1fr) minmax(130px, 0.9fr) auto; }
    }
    .rep-input {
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
    .rep-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }

    /* Custom Filter Dropdowns */
    .rep-select {
        position: relative;
        width: 100%;
    }
    .rep-select-trigger {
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
        transition: border-color 150ms ease, box-shadow 150ms ease;
    }
    .rep-select-trigger:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .rep-select.is-open .rep-select-trigger {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .rep-select-menu {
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
        max-height: 250px;
        overflow-y: auto;
        display: none;
    }
    .rep-select.is-open .rep-select-menu {
        display: block;
    }
    .rep-select-opt {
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
    .rep-select-opt:hover { background: #f1f5f9; }
    .rep-select-opt.is-selected { background: #eef2ff; color: #4338ca; }
    .rep-select-opt .rep-opt-check { opacity: 0; color: #4f46e5; flex-shrink: 0; }
    .rep-select-opt.is-selected .rep-opt-check { opacity: 1; }

    .rep-badge {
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
    .rep-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        flex-shrink: 0;
    }
    .rep-table th {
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
    .rep-table td {
        padding: 14px 18px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .rep-table tbody tr:last-child td { border-bottom: none; }
    .rep-table tbody tr:hover { background: #f8fafc; }
</style>

<div class="rep-wrap">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-emerald-600 mb-1">
                <i data-lucide="wrench" class="w-3.5 h-3.5"></i>
                <span>Service Operations</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Repair Tickets</h1>
            <p class="text-sm text-slate-500 mt-0.5">Device intake, technician diagnostics, estimate approvals, and repair lifecycle.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="<?= url('/technician/index.php') ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-xs transition">
                <i data-lucide="cpu" class="w-4 h-4 text-indigo-600"></i>
                <span>Technician Workbench</span>
            </a>
            <a href="<?= url('/repair-book.php') ?>" target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Book New Repair</span>
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="rep-kpi-grid">
        <a href="<?= url('/admin/repairs.php') ?>" class="rep-kpi-card">
            <div class="rep-icon-box" style="background:#eff6ff; color:#2563eb;">
                <i data-lucide="wrench" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Active Tickets</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= number_format($count_open) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/repairs.php?status=diagnosis_pending') ?>" class="rep-kpi-card">
            <div class="rep-icon-box" style="background:#fffbeb; color:#d97706;">
                <i data-lucide="calculator" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Estimate Phase</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= number_format($count_estimate) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/repairs.php?status=in_repair') ?>" class="rep-kpi-card">
            <div class="rep-icon-box" style="background:#eef2ff; color:#4f46e5;">
                <i data-lucide="cog" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">In Repair</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= number_format($count_in_repair) ?></p>
            </div>
        </a>

        <a href="<?= url('/admin/repairs.php?status=ready_for_delivery') ?>" class="rep-kpi-card">
            <div class="rep-icon-box" style="background:#ecfdf5; color:#059669;">
                <i data-lucide="check-circle" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Ready for Pickup</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= number_format($count_ready) ?></p>
            </div>
        </a>
    </div>

    <!-- Filters Bar -->
    <div class="rep-card p-4 sm:p-5">
        <form method="GET" action="<?= url('/admin/repairs.php') ?>" class="rep-filter-grid">
            <!-- Search -->
            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search ticket #, customer, phone, model…" class="rep-input">
            </div>

            <!-- Custom Status Dropdown -->
            <div>
                <input type="hidden" name="status" id="filterStatusInput" value="<?= e($status) ?>">
                <div class="rep-select" data-rep-select="filterStatusInput">
                    <button type="button" class="rep-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                        <span class="flex items-center gap-2 min-w-0">
                            <span class="rep-dot" data-rep-dot style="background:<?= e($selectedStatusDot) ?>;"></span>
                            <span class="truncate" data-rep-label><?= e($selectedStatusLabel) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                    </button>
                    <div class="rep-select-menu" role="listbox">
                        <button type="button" role="option" class="rep-select-opt <?= $status === '' ? 'is-selected' : '' ?>"
                                data-value="" data-label="All Statuses" data-dot="#94a3b8">
                            <span class="flex items-center gap-2"><span class="rep-dot" style="background:#94a3b8;"></span>All Statuses</span>
                            <i data-lucide="check" class="w-4 h-4 rep-opt-check"></i>
                        </button>
                        <?php foreach ($statuses as $k => $stMeta): ?>
                            <button type="button" role="option" class="rep-select-opt <?= $status === $k ? 'is-selected' : '' ?>"
                                    data-value="<?= e($k) ?>" data-label="<?= e($stMeta['label']) ?>" data-dot="<?= e($stMeta['dot']) ?>">
                                <span class="flex items-center gap-2"><span class="rep-dot" style="background:<?= e($stMeta['dot']) ?>;"></span><?= e($stMeta['label']) ?></span>
                                <i data-lucide="check" class="w-4 h-4 rep-opt-check"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Custom Technician Dropdown -->
            <div>
                <input type="hidden" name="technician" id="filterTechInput" value="<?= $technician > 0 ? (int)$technician : '' ?>">
                <div class="rep-select" data-rep-select="filterTechInput">
                    <button type="button" class="rep-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                        <span class="flex items-center gap-2 min-w-0">
                            <i data-lucide="user" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                            <span class="truncate" data-rep-label><?= e($selectedTechName) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                    </button>
                    <div class="rep-select-menu" role="listbox">
                        <button type="button" role="option" class="rep-select-opt <?= $technician === 0 ? 'is-selected' : '' ?>"
                                data-value="" data-label="All Technicians">
                            <span>All Technicians</span>
                            <i data-lucide="check" class="w-4 h-4 rep-opt-check"></i>
                        </button>
                        <?php foreach ($tech_users as $tu): ?>
                            <button type="button" role="option" class="rep-select-opt <?= $technician === (int)$tu['id'] ? 'is-selected' : '' ?>"
                                    data-value="<?= (int)$tu['id'] ?>" data-label="<?= e($tu['name']) ?>">
                                <span class="truncate"><?= e($tu['name']) ?></span>
                                <i data-lucide="check" class="w-4 h-4 rep-opt-check"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Custom Priority Dropdown -->
            <div>
                <input type="hidden" name="priority" id="filterPriorityInput" value="<?= e($priority) ?>">
                <div class="rep-select" data-rep-select="filterPriorityInput">
                    <button type="button" class="rep-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                        <span class="flex items-center gap-2 min-w-0">
                            <span class="rep-dot" data-rep-dot style="background:<?= e($selectedPriorityDot) ?>;"></span>
                            <span class="truncate" data-rep-label><?= e($selectedPriorityLabel) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                    </button>
                    <div class="rep-select-menu" role="listbox">
                        <?php foreach ($priorities as $pk => $pm): ?>
                            <button type="button" role="option" class="rep-select-opt <?= $priority === $pk ? 'is-selected' : '' ?>"
                                    data-value="<?= e($pk) ?>" data-label="<?= e($pm['label']) ?>" data-dot="<?= e($pm['dot']) ?>">
                                <span class="flex items-center gap-2"><span class="rep-dot" style="background:<?= e($pm['dot']) ?>;"></span><?= e($pm['label']) ?></span>
                                <i data-lucide="check" class="w-4 h-4 rep-opt-check"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Submit & Clear -->
            <div class="flex items-center gap-2">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-black text-white text-xs font-bold transition shadow-xs">
                    Filter
                </button>
                <?php if ($search !== '' || $status !== '' || $technician > 0 || $priority !== ''): ?>
                    <a href="<?= url('/admin/repairs.php') ?>" class="p-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition" title="Clear Filters">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Repairs Table -->
    <div class="rep-card overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-slate-900">All Repair Tickets</h2>
            <span class="text-xs font-semibold text-slate-500"><?= number_format($total_rows) ?> ticket<?= $total_rows !== 1 ? 's' : '' ?></span>
        </div>

        <div class="overflow-x-auto">
            <table class="rep-table min-w-full text-left text-xs">
                <thead>
                    <tr>
                        <th>Ticket # &amp; Date</th>
                        <th>Customer</th>
                        <th>Device &amp; Issue</th>
                        <th>Assigned Tech</th>
                        <th>Status</th>
                        <th>Cost &amp; Due</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($repairs)): ?>
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2.5">
                                    <i data-lucide="wrench" class="w-6 h-6"></i>
                                </div>
                                <p class="text-sm font-bold text-slate-600">No repair tickets found</p>
                                <p class="text-xs text-slate-400 mt-0.5">Try adjusting your filters or book a new device repair.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($repairs as $r):
                            $stKey  = (string)$r['status'];
                            $stInfo = $statuses[$stKey] ?? ['label' => ucwords(str_replace('_', ' ', $stKey)), 'dot' => '#94a3b8', 'bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0'];
                            $cost   = (float)($r['final_cost'] > 0 ? $r['final_cost'] : $r['estimated_cost']);
                        ?>
                            <tr>
                                <td>
                                    <div class="flex items-center gap-1.5">
                                        <a href="<?= url('/admin/repair-detail.php?id=' . (int)$r['id']) ?>" class="font-bold font-mono text-indigo-600 hover:underline">
                                            <?= e($r['repair_ticket_number']) ?>
                                        </a>
                                        <?php if ($r['priority'] === 'urgent'): ?>
                                            <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-extrabold uppercase">Urgent</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        <?= date('d M Y, h:i A', strtotime($r['created_at'])) ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="font-bold text-slate-900"><?= e($r['customer_name']) ?></div>
                                    <div class="text-[11px] text-slate-500 font-medium mt-0.5"><?= e($r['customer_phone']) ?></div>
                                </td>

                                <td>
                                    <div class="font-bold text-slate-900"><?= e($r['device_brand']) ?> <?= e($r['device_model']) ?></div>
                                    <div class="text-[11px] text-slate-500 capitalize mt-0.5">
                                        <?= e(str_replace('_', ' ', $r['issue_type'])) ?>
                                        <?php if (!empty($r['service_mode'])): ?>
                                            &bull; <span class="text-slate-600 font-semibold"><?= $r['service_mode'] === 'pickup' ? 'Pickup' : 'Shop Visit' ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td>
                                    <?php if (!empty($r['technician_name'])): ?>
                                        <span class="inline-flex items-center gap-2 font-semibold text-slate-800">
                                            <span class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold flex items-center justify-center shrink-0">
                                                <?= e(strtoupper(substr($r['technician_name'], 0, 1))) ?>
                                            </span>
                                            <span><?= e($r['technician_name']) ?></span>
                                        </span>
                                    <?php else: ?>
                                        <span class="rep-badge" style="background:#fffbeb; color:#b45309; border-color:#fde68a;">
                                            Unassigned
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="rep-badge" style="background:<?= e($stInfo['bg']) ?>; color:<?= e($stInfo['text']) ?>; border-color:<?= e($stInfo['border']) ?>;">
                                        <span class="rep-dot" style="background:<?= e($stInfo['dot']) ?>;"></span>
                                        <?= e($stInfo['label']) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="font-extrabold text-slate-900"><?= format_currency($cost) ?></div>
                                    <?php if ((float)$r['advance_paid'] > 0): ?>
                                        <div class="text-[10px] text-emerald-600 font-bold mt-0.5">Adv: <?= format_currency($r['advance_paid']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <a href="<?= url('/admin/repair-detail.php?id=' . (int)$r['id']) ?>"
                                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition shadow-2xs">
                                            <span>Manage</span>
                                            <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                        </a>
                                        <form method="POST" action="<?= url('/admin/repair-detail.php?id=' . (int)$r['id']) ?>" class="inline"
                                              onsubmit="return confirm('Permanently delete repair ticket <?= e(addslashes($r['repair_ticket_number'])) ?>?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_repair">
                                            <button type="submit" title="Delete Repair"
                                                    class="inline-flex items-center justify-center p-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 transition">
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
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

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/50 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>Showing page <strong><?= $page ?></strong> of <strong><?= $total_pages ?></strong> (<?= number_format($total_rows) ?> repairs)</span>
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
    document.querySelectorAll('[data-rep-select]').forEach(function(selectBox) {
        const hiddenId    = selectBox.getAttribute('data-rep-select');
        const hiddenInput = hiddenId ? document.getElementById(hiddenId) : null;
        const trigger     = selectBox.querySelector('.rep-select-trigger');
        const opts        = selectBox.querySelectorAll('.rep-select-opt');
        if (!trigger || !hiddenInput) return;

        trigger.addEventListener('click', function(e) {
            e.stopPropagation();
            const willOpen = !selectBox.classList.contains('is-open');
            document.querySelectorAll('.rep-select.is-open').forEach(el => {
                el.classList.remove('is-open');
                const t = el.querySelector('.rep-select-trigger');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
            selectBox.classList.toggle('is-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });

        opts.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.stopPropagation();
                hiddenInput.value = this.getAttribute('data-value') ?? '';
                const labelEl = trigger.querySelector('[data-rep-label]');
                if (labelEl) labelEl.textContent = this.getAttribute('data-label') ?? '';
                const dotEl = trigger.querySelector('[data-rep-dot]');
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
        document.querySelectorAll('.rep-select.is-open').forEach(el => {
            el.classList.remove('is-open');
            const t = el.querySelector('.rep-select-trigger');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.rep-select.is-open').forEach(el => {
                el.classList.remove('is-open');
                const t = el.querySelector('.rep-select-trigger');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
        }
    });

    if (typeof lucide !== 'undefined') lucide.createIcons();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
