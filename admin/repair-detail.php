<?php
/**
 * MobileShopFlat — Admin Repair Ticket Detail
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-service.php';

session_init();
require_role('admin', 'manager');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid Repair Ticket ID.');
    redirect(url('/admin/repairs.php'));
}

$repair = db_fetch_one(
    "SELECT r.*, u.full_name AS technician_name, u.email AS technician_email
       FROM repairs r
  LEFT JOIN users u ON u.id = r.assigned_technician_id
      WHERE r.id = ?",
    [$id]
);

if (!$repair) {
    set_flash('error', 'Repair ticket not found.');
    redirect(url('/admin/repairs.php'));
}

// ── Handle POST Actions (before HTML output) ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_repair') {
        $ticketNum = $repair['repair_ticket_number'];
        $deviceImages = [];
        if (!empty($repair['device_images'])) {
            $decoded = json_decode((string)$repair['device_images'], true);
            if (is_array($decoded)) {
                $deviceImages = $decoded;
            }
        }

        db_transaction(static function () use ($id): void {
            db_query("DELETE FROM invoices WHERE invoice_type = 'repair' AND reference_id = ?", [$id]);
            db_query("DELETE FROM repairs WHERE id = ?", [$id]);
        });

        foreach ($deviceImages as $imgFile) {
            if (!is_string($imgFile) || $imgFile === '') continue;
            $path = ROOT_PATH . '/uploads/repairs/' . basename($imgFile);
            if (is_file($path)) {
                @unlink($path);
            }
        }

        set_flash('success', "Repair ticket #{$ticketNum} deleted permanently.");
        redirect(url('/admin/repairs.php'));
    }

    if ($action === 'assign_technician') {
        $technician_id = !empty($_POST['technician_id']) ? (int)$_POST['technician_id'] : null;

        $tech_name = 'Unassigned';
        if ($technician_id) {
            $tech_user = db_fetch_one("SELECT full_name AS name FROM users WHERE id = ?", [$technician_id]);
            $tech_name = $tech_user['name'] ?? 'Technician';
        }

        db_query("UPDATE repairs SET assigned_technician_id = ?, updated_at = NOW() WHERE id = ?", [$technician_id, $id]);

        db_insert(
            "INSERT INTO repair_history (repair_id, status_from, status_to, notes, updated_by, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$id, $repair['status'], $repair['status'], "Assigned to {$tech_name}", auth_id()]
        );

        set_flash('success', "Technician assignment updated ({$tech_name}).");
        redirect(url('/admin/repair-detail.php?id=' . $id));
    }

    if ($action === 'update_status') {
        $new_status = $_POST['status'] ?? '';
        $notes      = trim((string)($_POST['notes'] ?? ''));

        $allowed = ['received', 'diagnosis_pending', 'estimate_sent', 'estimate_approved', 'in_repair', 'waiting_parts', 'qa_testing', 'ready_for_delivery', 'completed', 'cancelled'];
        if (in_array($new_status, $allowed, true)) {
            $old_status = $repair['status'];

            db_query("UPDATE repairs SET status = ?, updated_at = NOW() WHERE id = ?", [$new_status, $id]);

            db_insert(
                "INSERT INTO repair_history (repair_id, status_from, status_to, notes, updated_by, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$id, $old_status, $new_status, $notes !== '' ? $notes : "Status changed from {$old_status} to {$new_status}", auth_id()]
            );

            if ($new_status === 'completed' && (float)$repair['final_cost'] <= 0 && (float)$repair['estimated_cost'] > 0) {
                db_query("UPDATE repairs SET final_cost = estimated_cost, balance_due = GREATEST(0, estimated_cost - advance_paid) WHERE id = ?", [$id]);
            }

            $statusLabel = ucwords(str_replace('_', ' ', $new_status));
            if ($new_status === 'ready_for_delivery' && $old_status !== 'ready_for_delivery') {
                $sent = deliver_repair_ready_confirmation($repair);
                $channels = [];
                if ($sent['email']) $channels[] = 'Email';
                if ($sent['sms'])   $channels[] = 'SMS';
                if (!empty($channels)) {
                    set_flash('success', "Ticket status updated to {$statusLabel}. Confirmation sent via " . implode(' & ', $channels) . '.');
                } else {
                    set_flash('warning', "Ticket status updated to {$statusLabel}, but email/SMS confirmation could not be delivered.");
                }
            } else {
                if (!empty($repair['user_id']) && $old_status !== $new_status) {
                    deliver_customer_update((int)$repair['user_id'], 'repair_update', [
                        'reference' => $repair['repair_ticket_number'],
                        'status'    => $new_status,
                    ]);
                }
                set_flash('success', "Ticket status updated to {$statusLabel}");
            }
        } else {
            set_flash('error', 'Invalid status selected.');
        }
        redirect(url('/admin/repair-detail.php?id=' . $id));
    }

    if ($action === 'approve_estimate') {
        $approved_discount = max(0.0, (float)($_POST['approved_discount'] ?? 0));

        $estimate = db_fetch_one("SELECT * FROM repair_estimates WHERE repair_id = ? ORDER BY id DESC LIMIT 1", [$id]);
        if ($estimate) {
            $final_total = max(0.0, (float)$estimate['spare_parts_cost'] + (float)$estimate['labour_cost'] + (float)$estimate['tax_amount'] - $approved_discount);

            db_query(
                "UPDATE repair_estimates SET discount = ?, total_estimate = ?, status = 'approved', responded_at = NOW() WHERE id = ?",
                [$approved_discount, $final_total, $estimate['id']]
            );

            $balance = max(0.0, $final_total - (float)$repair['advance_paid']);
            db_query(
                "UPDATE repairs SET estimated_cost = ?, final_cost = ?, discount_amount = ?, balance_due = ?, customer_approval_status = 'approved', customer_approval_at = NOW(), status = 'estimate_approved', updated_at = NOW() WHERE id = ?",
                [$final_total, $final_total, $approved_discount, $balance, $id]
            );

            db_insert(
                "INSERT INTO repair_history (repair_id, status_from, status_to, notes, updated_by, created_at)
                 VALUES (?, ?, 'estimate_approved', ?, ?, NOW())",
                [$id, $repair['status'], "Estimate approved by admin. Total: ₹" . number_format($final_total, 2), auth_id()]
            );

            set_flash('success', 'Estimate approved successfully.');
        }
        redirect(url('/admin/repair-detail.php?id=' . $id));
    }

    if ($action === 'generate_invoice') {
        $existing = db_fetch_one("SELECT id, invoice_number FROM invoices WHERE invoice_type = 'repair' AND reference_id = ?", [$id]);
        if ($existing) {
            set_flash('info', "Invoice {$existing['invoice_number']} already exists for this repair.");
            redirect(url('/admin/invoice-view.php?id=' . $existing['id']));
        }

        $inv_num  = 'INV-REP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $total    = (float)($repair['final_cost'] > 0 ? $repair['final_cost'] : $repair['estimated_cost']);
        $subtotal = round($total / 1.18, 2);
        $tax      = round($total - $subtotal, 2);

        $inv_id = db_insert(
            "INSERT INTO invoices (invoice_number, invoice_type, reference_id, user_id, subtotal, tax_amount, discount_amount, grand_total, status, issued_at)
             VALUES (?, 'repair', ?, ?, ?, ?, ?, ?, 'paid', NOW())",
            [$inv_num, $id, $repair['user_id'] ?: null, $subtotal, $tax, (float)$repair['discount_amount'], $total]
        );

        set_flash('success', "Invoice {$inv_num} generated for this repair.");
        redirect(url('/admin/invoice-view.php?id=' . $inv_id));
    }
}

// Fetch technicians list
$tech_users = db_fetch_all(
    "SELECT u.id, u.full_name AS name, u.email
       FROM users u
       JOIN roles ro ON ro.id = u.role_id
      WHERE ro.slug IN ('technician', 'admin') AND u.status = 'active'
   ORDER BY u.full_name ASC"
);

// Fetch estimates, parts, history, invoice
$estimates = db_fetch_all("SELECT * FROM repair_estimates WHERE repair_id = ? ORDER BY id DESC", [$id]);
$parts     = db_fetch_all("SELECT * FROM repair_parts WHERE repair_id = ? ORDER BY id ASC", [$id]);
$history   = db_fetch_all(
    "SELECT rh.*, u.full_name AS author_name
       FROM repair_history rh
  LEFT JOIN users u ON u.id = rh.updated_by
      WHERE rh.repair_id = ?
   ORDER BY rh.created_at DESC, rh.id DESC",
    [$id]
);
$invoice = db_fetch_one("SELECT * FROM invoices WHERE invoice_type = 'repair' AND reference_id = ?", [$id]);

$pageTitle = 'Repair Ticket #' . $repair['repair_ticket_number'];
require_once __DIR__ . '/../includes/admin-header.php';

// ── UI Status Metadata ────────────────────────────────────────────────────────
$all_statuses = [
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

$curStatus     = (string)$repair['status'];
$curStatusMeta = $all_statuses[$curStatus] ?? ['label' => ucwords(str_replace('_', ' ', $curStatus)), 'dot' => '#94a3b8', 'bg' => '#f8fafc', 'text' => '#475569', 'border' => '#e2e8f0'];

// Stepper stage mapping
$stepperStages = [
    ['key' => 'received',  'label' => 'Intake',     'icon' => 'inbox'],
    ['key' => 'diagnosis', 'label' => 'Diagnosis',  'icon' => 'search'],
    ['key' => 'repair',    'label' => 'In Repair',  'icon' => 'wrench'],
    ['key' => 'ready',     'label' => 'QA / Ready', 'icon' => 'package-check'],
    ['key' => 'completed', 'label' => 'Completed',  'icon' => 'badge-check'],
];
$stageIndexMap = [
    'received'           => 0,
    'diagnosis_pending'  => 1,
    'estimate_sent'      => 1,
    'estimate_approved'  => 2,
    'in_repair'          => 2,
    'waiting_parts'      => 2,
    'qa_testing'         => 3,
    'ready_for_delivery' => 3,
    'completed'          => 4,
];
$curStageIdx = $stageIndexMap[$curStatus] ?? 0;

$assignedTechId   = (int)($repair['assigned_technician_id'] ?? 0);
$assignedTechName = 'Unassigned';
foreach ($tech_users as $tu) {
    if ((int)$tu['id'] === $assignedTechId) {
        $assignedTechName = $tu['name'];
        break;
    }
}

$displayCost = (float)($repair['final_cost'] > 0 ? $repair['final_cost'] : $repair['estimated_cost']);
$balanceDue  = max(0.0, $displayCost - (float)$repair['advance_paid']);
?>

<style>
    .rd-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .rd-card-header {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        background: #f8fafc;
        border-radius: 16px 16px 0 0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .rd-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 11px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        border: 1px solid transparent;
        white-space: nowrap;
    }
    .rd-dot {
        width: 7px;
        height: 7px;
        border-radius: 9999px;
        flex-shrink: 0;
    }

    /* Custom Dropdowns */
    .rd-select {
        position: relative;
        width: 100%;
    }
    .rd-select-trigger {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 14px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        text-align: left;
        cursor: pointer;
        transition: border-color 150ms ease, box-shadow 150ms ease;
    }
    .rd-select-trigger:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .rd-select.is-open .rd-select-trigger {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    .rd-select-menu {
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 18px 36px -8px rgba(15, 23, 42, 0.18);
        padding: 6px;
        max-height: 250px;
        overflow-y: auto;
        display: none;
    }
    .rd-select.is-open .rd-select-menu {
        display: block;
    }
    .rd-select-opt {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 9px 11px;
        border-radius: 10px;
        font-size: 12.5px;
        font-weight: 600;
        color: #1e293b;
        background: transparent;
        border: none;
        cursor: pointer;
        text-align: left;
    }
    .rd-select-opt:hover { background: #f1f5f9; }
    .rd-select-opt.is-selected { background: #eef2ff; color: #4338ca; }
    .rd-select-opt .rd-opt-check { opacity: 0; color: #4f46e5; flex-shrink: 0; }
    .rd-select-opt.is-selected .rd-opt-check { opacity: 1; }

    @media print {
        #adminSidebar, header, .no-print { display: none !important; }
        body, main { background: #ffffff !important; padding: 0 !important; }
        .rd-card { box-shadow: none !important; border-color: #cbd5e1 !important; }
    }
</style>

<div class="mx-auto max-w-7xl space-y-6 pb-8">

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- HEADER BAR + STEPPER                                                      -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="rd-card p-5 sm:p-6">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5">
                <a href="<?= url('/admin/repairs.php') ?>" title="Back to Repairs"
                   class="no-print inline-flex items-center justify-center w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 transition shrink-0">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                </a>
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight font-mono">
                            <?= e($repair['repair_ticket_number']) ?>
                        </h1>
                        <span class="rd-badge" style="background:<?= e($curStatusMeta['bg']) ?>; color:<?= e($curStatusMeta['text']) ?>; border-color:<?= e($curStatusMeta['border']) ?>;">
                            <span class="rd-dot" style="background:<?= e($curStatusMeta['dot']) ?>;"></span>
                            <?= e($curStatusMeta['label']) ?>
                        </span>
                        <?php if ($repair['priority'] === 'urgent'): ?>
                            <span class="rd-badge" style="background:#fff1f2; color:#be123c; border-color:#fecdd3;">
                                Urgent Priority
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-500 font-medium">
                        Booked <?= date('D, d M Y \a\t h:i A', strtotime($repair['created_at'])) ?>
                        &bull; Device: <strong class="text-slate-700"><?= e($repair['device_brand']) ?> <?= e($repair['device_model']) ?></strong>
                    </p>
                </div>
            </div>

            <div class="no-print flex flex-wrap items-center gap-2.5 pt-2 lg:pt-0 border-t lg:border-t-0 border-slate-100">
                <?php if ($invoice): ?>
                    <a href="<?= url('/admin/invoice-view.php?id=' . (int)$invoice['id']) ?>"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-bold hover:bg-blue-100 transition">
                        <i data-lucide="receipt" class="w-3.5 h-3.5"></i>
                        <span>Invoice (<?= e($invoice['invoice_number']) ?>)</span>
                    </a>
                <?php elseif (in_array($curStatus, ['ready_for_delivery', 'completed'], true)): ?>
                    <form method="POST" action="<?= url('/admin/repair-detail.php?id=' . $id) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="generate_invoice">
                        <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition">
                            <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                            <span>Generate Invoice</span>
                        </button>
                    </form>
                <?php endif; ?>

                <button type="button" onclick="window.print()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-black text-white text-xs font-bold shadow-xs transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                    <span>Print Ticket</span>
                </button>

                <form method="POST" action="<?= url('/admin/repair-detail.php?id=' . $id) ?>"
                      onsubmit="return confirm('Permanently delete repair ticket <?= e(addslashes($repair['repair_ticket_number'])) ?>? This will also remove its estimates, parts, and history.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_repair">
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                        <span>Delete Repair</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Connected Node Progress Stepper -->
        <div class="mt-6 pt-5 border-t border-slate-100">
            <?php if ($curStatus === 'cancelled'): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3.5 flex items-center gap-3 text-rose-800">
                    <div class="w-9 h-9 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <i data-lucide="x-circle" class="w-5 h-5"></i>
                    </div>
                    <div class="text-xs">
                        <div class="font-bold text-rose-900">Repair Ticket Cancelled</div>
                        <div class="text-rose-700 mt-0.5">This repair request has been cancelled.</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="flex items-start justify-between w-full">
                    <?php foreach ($stepperStages as $idx => $st):
                        $isDone   = ($curStatus === 'completed') || ($idx < $curStageIdx);
                        $isActive = ($curStatus !== 'completed') && ($idx === $curStageIdx);
                        $isFirst  = ($idx === 0);
                        $isLast   = ($idx === count($stepperStages) - 1);
                    ?>
                        <div class="flex-1 flex flex-col items-center">
                            <div class="w-full flex items-center">
                                <div class="flex-1 h-1 rounded-full <?= $isFirst ? 'invisible' : ($isDone || $isActive ? 'bg-emerald-500' : 'bg-slate-200') ?>"></div>
                                <div class="relative z-10 shrink-0">
                                    <?php if ($isDone): ?>
                                        <div class="w-8 h-8 rounded-full bg-emerald-500 text-white flex items-center justify-center shadow-xs">
                                            <i data-lucide="check" class="w-4 h-4"></i>
                                        </div>
                                    <?php elseif ($isActive): ?>
                                        <div class="w-8 h-8 rounded-full bg-indigo-600 text-white flex items-center justify-center ring-4 ring-indigo-100 shadow-sm">
                                            <i data-lucide="<?= e($st['icon']) ?>" class="w-4 h-4"></i>
                                        </div>
                                    <?php else: ?>
                                        <div class="w-8 h-8 rounded-full bg-white border-2 border-slate-200 text-slate-400 flex items-center justify-center text-xs font-bold">
                                            <?= $idx + 1 ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 h-1 rounded-full <?= $isLast ? 'invisible' : ($isDone ? 'bg-emerald-500' : 'bg-slate-200') ?>"></div>
                            </div>
                            <span class="mt-2 text-[11px] font-bold text-center px-1 <?= ($isDone || $isActive) ? 'text-slate-900' : 'text-slate-400' ?>">
                                <?= e($st['label']) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MAIN 12-COLUMN GRID                                                       -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- ── LEFT COLUMN (8 COLS) ────────────────────────────────────────────── -->
        <div class="lg:col-span-8 space-y-6">

            <!-- Device & Diagnostics Card -->
            <div class="rd-card overflow-hidden">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="smartphone" class="w-4 h-4 text-indigo-600"></i>
                        <span>Device &amp; Reported Issue</span>
                    </h2>
                    <?php if (!empty($repair['device_imei_serial'])): ?>
                        <span class="font-mono text-xs px-2.5 py-0.5 rounded-md bg-white border border-slate-200 text-slate-700 font-semibold">
                            IMEI/SN: <?= e($repair['device_imei_serial']) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="p-5 sm:p-6 space-y-4 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-base font-extrabold text-slate-900">
                            <?= e($repair['device_brand']) ?> <?= e($repair['device_model']) ?>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-bold capitalize">
                            Issue: <?= e(str_replace('_', ' ', $repair['issue_type'])) ?>
                        </span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 text-slate-700 whitespace-pre-wrap leading-relaxed">
                        <?= e($repair['issue_description']) ?>
                    </div>

                    <?php if (!empty($repair['condition_notes'])): ?>
                        <div class="text-slate-600">
                            <strong class="text-slate-800">Condition Notes:</strong> <?= e($repair['condition_notes']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Diagnostic Estimates Card -->
            <div class="rd-card overflow-hidden">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="calculator" class="w-4 h-4 text-indigo-600"></i>
                        <span>Diagnostic Estimates &amp; Quotes</span>
                    </h2>
                    <span class="rd-badge" style="background:<?= $repair['customer_approval_status'] === 'approved' ? '#ecfdf5' : '#fffbeb' ?>; color:<?= $repair['customer_approval_status'] === 'approved' ? '#047857' : '#b45309' ?>; border-color:<?= $repair['customer_approval_status'] === 'approved' ? '#a7f3d0' : '#fde68a' ?>;">
                        Customer: <?= e(ucfirst($repair['customer_approval_status'] ?? 'pending')) ?>
                    </span>
                </div>

                <div class="p-5 sm:p-6 space-y-4">
                    <?php if (empty($estimates)): ?>
                        <p class="text-xs text-slate-400 py-4 text-center">No diagnostic estimates have been submitted by the technician yet.</p>
                    <?php else: ?>
                        <?php foreach ($estimates as $est): ?>
                            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/60 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Estimate Quote</span>
                                        <span class="rd-badge" style="background:<?= $est['status'] === 'approved' ? '#ecfdf5' : '#fffbeb' ?>; color:<?= $est['status'] === 'approved' ? '#047857' : '#b45309' ?>; border-color:<?= $est['status'] === 'approved' ? '#a7f3d0' : '#fde68a' ?>;">
                                            <?= e(ucfirst($est['status'])) ?>
                                        </span>
                                    </div>
                                    <div class="text-lg font-extrabold text-slate-900">
                                        <?= format_currency($est['total_estimate']) ?>
                                    </div>
                                </div>

                                <?php if (!empty($est['diagnostic_notes'])): ?>
                                    <p class="text-xs text-slate-700 bg-white p-3 rounded-lg border border-slate-200 whitespace-pre-wrap">
                                        <?= e($est['diagnostic_notes']) ?>
                                    </p>
                                <?php endif; ?>

                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs pt-1">
                                    <div><span class="text-slate-400 block">Spare Parts</span><strong class="text-slate-800"><?= format_currency($est['spare_parts_cost']) ?></strong></div>
                                    <div><span class="text-slate-400 block">Labour</span><strong class="text-slate-800"><?= format_currency($est['labour_cost']) ?></strong></div>
                                    <div><span class="text-slate-400 block">Taxes</span><strong class="text-slate-800"><?= format_currency($est['tax_amount']) ?></strong></div>
                                    <div><span class="text-slate-400 block">Discount</span><strong class="text-slate-800"><?= format_currency($est['discount']) ?></strong></div>
                                </div>

                                <?php if ($est['status'] !== 'approved'): ?>
                                    <form method="POST" action="<?= url('/admin/repair-detail.php?id=' . $id) ?>" class="no-print flex flex-wrap items-center gap-3 pt-3 border-t border-slate-200">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve_estimate">
                                        <label class="text-xs font-bold text-slate-700">Approve with Discount (₹):</label>
                                        <input type="number" name="approved_discount" step="0.01" min="0" value="<?= e((string)$est['discount']) ?>"
                                               class="w-28 px-3 py-1.5 text-xs rounded-lg border border-slate-300 bg-white outline-none focus:border-indigo-600">
                                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition">
                                            Approve Estimate &amp; Set Price
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Spare Parts Used Card -->
            <div class="rd-card overflow-hidden">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="cpu" class="w-4 h-4 text-indigo-600"></i>
                        <span>Spare Parts Used</span>
                    </h2>
                    <span class="text-xs font-semibold text-slate-500"><?= count($parts) ?> recorded</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Part Description</th>
                                <th class="px-5 py-3 text-right">Qty</th>
                                <th class="px-5 py-3 text-right">Unit Price</th>
                                <th class="px-5 py-3 text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <?php if (empty($parts)): ?>
                                <tr><td colspan="4" class="px-5 py-8 text-center text-slate-400">No spare parts recorded for this repair.</td></tr>
                            <?php else: ?>
                                <?php foreach ($parts as $p): ?>
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-5 py-3 font-bold text-slate-900"><?= e($p['part_name']) ?></td>
                                        <td class="px-5 py-3 text-right font-semibold"><?= (int)$p['quantity'] ?></td>
                                        <td class="px-5 py-3 text-right text-slate-600"><?= format_currency($p['unit_price']) ?></td>
                                        <td class="px-5 py-3 text-right font-extrabold text-slate-900"><?= format_currency((int)$p['quantity'] * (float)$p['unit_price']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Repair History Timeline -->
            <div class="rd-card overflow-hidden">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="history" class="w-4 h-4 text-indigo-600"></i>
                        <span>Repair History &amp; Activity</span>
                    </h2>
                    <span class="text-xs font-semibold text-slate-500"><?= count($history) ?> event(s)</span>
                </div>
                <div class="p-5 sm:p-6">
                    <?php if (empty($history)): ?>
                        <p class="text-xs text-slate-400 text-center py-4">No activity logged yet.</p>
                    <?php else: ?>
                        <ol class="relative border-l-2 border-slate-200 ml-2.5 space-y-5 text-xs">
                            <?php foreach ($history as $h): ?>
                                <li class="ml-6 relative">
                                    <span class="absolute -left-[33px] top-0.5 flex h-6 w-6 items-center justify-center rounded-full bg-indigo-50 border border-indigo-200 ring-4 ring-white">
                                        <i data-lucide="git-commit-horizontal" class="w-3.5 h-3.5 text-indigo-600"></i>
                                    </span>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-bold text-slate-900"><?= e(ucwords(str_replace('_', ' ', $h['status_to']))) ?></span>
                                        <span class="text-[11px] text-slate-400"><?= date('d M Y, h:i A', strtotime($h['created_at'])) ?></span>
                                        <?php if (!empty($h['author_name'])): ?>
                                            <span class="text-[11px] text-slate-500 font-semibold">&bull; <?= e($h['author_name']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($h['notes'])): ?>
                                        <p class="mt-1 text-slate-600 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2"><?= e($h['notes']) ?></p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- ── RIGHT COLUMN (4 COLS): CONTROLS & DETAILS SIDEBAR ───────────────── -->
        <div class="lg:col-span-4 space-y-6">

            <!-- 1. Update Ticket Status (Custom Dropdown) -->
            <div class="rd-card no-print">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4 text-indigo-600"></i>
                        <span>Update Ticket Status</span>
                    </h2>
                </div>
                <form method="POST" action="<?= url('/admin/repair-detail.php?id=' . $id) ?>" class="p-5 space-y-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="status" id="repairStatusHidden" value="<?= e($curStatus) ?>">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Current Stage</label>
                        <div class="rd-select" data-rd-select="repairStatusHidden">
                            <button type="button" class="rd-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <span class="rd-dot" data-rd-dot style="background:<?= e($curStatusMeta['dot']) ?>;"></span>
                                    <span class="truncate" data-rd-label><?= e($curStatusMeta['label']) ?></span>
                                </span>
                                <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                            </button>
                            <div class="rd-select-menu" role="listbox">
                                <?php foreach ($all_statuses as $sk => $sm): ?>
                                    <button type="button" role="option"
                                            class="rd-select-opt <?= $curStatus === $sk ? 'is-selected' : '' ?>"
                                            data-value="<?= e($sk) ?>" data-label="<?= e($sm['label']) ?>" data-dot="<?= e($sm['dot']) ?>">
                                        <span class="flex items-center gap-2"><span class="rd-dot" style="background:<?= e($sm['dot']) ?>;"></span><?= e($sm['label']) ?></span>
                                        <i data-lucide="check" class="w-4 h-4 rd-opt-check"></i>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="repairNotes" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Progress Note</label>
                        <textarea id="repairNotes" name="notes" rows="2"
                                  placeholder="Optional internal or customer-visible note…"
                                  class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-indigo-600 resize-none"></textarea>
                    </div>

                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Save Status Update</span>
                    </button>
                </form>
            </div>

            <!-- 2. Technician Assignment (Custom Dropdown) -->
            <div class="rd-card no-print">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="user-cog" class="w-4 h-4 text-indigo-600"></i>
                        <span>Technician Assignment</span>
                    </h2>
                </div>
                <form method="POST" action="<?= url('/admin/repair-detail.php?id=' . $id) ?>" class="p-5 space-y-3.5">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign_technician">
                    <input type="hidden" name="technician_id" id="repairTechHidden" value="<?= $assignedTechId > 0 ? $assignedTechId : '' ?>">

                    <div class="rd-select" data-rd-select="repairTechHidden">
                        <button type="button" class="rd-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                            <span class="flex items-center gap-2.5 min-w-0">
                                <span class="w-6 h-6 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-bold flex items-center justify-center shrink-0" data-rd-avatar>
                                    <?= $assignedTechId > 0 ? e(strtoupper(substr($assignedTechName, 0, 1))) : '—' ?>
                                </span>
                                <span class="truncate" data-rd-label><?= e($assignedTechName) ?></span>
                            </span>
                            <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                        </button>
                        <div class="rd-select-menu" role="listbox">
                            <button type="button" role="option"
                                    class="rd-select-opt <?= $assignedTechId === 0 ? 'is-selected' : '' ?>"
                                    data-value="" data-label="Unassigned" data-avatar="—">
                                <span class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold flex items-center justify-center">—</span>Unassigned</span>
                                <i data-lucide="check" class="w-4 h-4 rd-opt-check"></i>
                            </button>
                            <?php foreach ($tech_users as $tu):
                                $tid = (int)$tu['id'];
                                $ini = strtoupper(substr($tu['name'], 0, 1));
                            ?>
                                <button type="button" role="option"
                                        class="rd-select-opt <?= $assignedTechId === $tid ? 'is-selected' : '' ?>"
                                        data-value="<?= $tid ?>" data-label="<?= e($tu['name']) ?>" data-avatar="<?= e($ini) ?>">
                                    <span class="flex items-center gap-2.5 min-w-0">
                                        <span class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold flex items-center justify-center shrink-0"><?= e($ini) ?></span>
                                        <span class="min-w-0">
                                            <span class="block text-xs font-bold text-slate-900 truncate"><?= e($tu['name']) ?></span>
                                            <span class="block text-[10px] text-slate-500 truncate"><?= e($tu['email']) ?></span>
                                        </span>
                                    </span>
                                    <i data-lucide="check" class="w-4 h-4 rd-opt-check"></i>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-800 transition">
                        <i data-lucide="user-check" class="w-4 h-4 text-indigo-600"></i>
                        <span>Assign Technician</span>
                    </button>
                </form>
            </div>

            <!-- 3. Customer & Cost Summary Card -->
            <div class="rd-card overflow-hidden">
                <div class="rd-card-header">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="user" class="w-4 h-4 text-indigo-600"></i>
                        <span>Customer &amp; Billing</span>
                    </h2>
                </div>
                <div class="p-5 space-y-4 text-xs">
                    <div class="space-y-1.5">
                        <div class="text-sm font-bold text-slate-900"><?= e($repair['customer_name']) ?></div>
                        <div class="text-slate-600 flex items-center gap-2">
                            <i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400"></i>
                            <span><?= e($repair['customer_phone']) ?></span>
                        </div>
                        <div class="text-slate-600 flex items-center gap-2">
                            <i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400"></i>
                            <span class="truncate"><?= e($repair['customer_email']) ?></span>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Service Mode</span>
                            <span class="font-bold text-slate-800 capitalize"><?= e(str_replace('_', ' ', $repair['service_mode'])) ?></span>
                        </div>
                        <?php if (!empty($repair['pickup_address'])): ?>
                            <div class="mt-2 p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-slate-600">
                                <strong class="text-slate-800 block mb-0.5">Pickup Address</strong>
                                <?= e($repair['pickup_address']) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="pt-3 border-t border-slate-100 space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Estimated / Final</span>
                            <span class="font-bold text-slate-900"><?= format_currency($displayCost) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Advance Paid</span>
                            <span class="font-bold text-emerald-600"><?= format_currency($repair['advance_paid']) ?></span>
                        </div>
                        <div class="flex justify-between pt-2 border-t border-dashed border-slate-200 text-sm font-extrabold">
                            <span class="text-slate-900">Balance Due</span>
                            <span class="text-indigo-700"><?= format_currency($balanceDue) ?></span>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('[data-rd-select]').forEach(function(selectBox) {
        const hiddenId    = selectBox.getAttribute('data-rd-select');
        const hiddenInput = hiddenId ? document.getElementById(hiddenId) : null;
        const trigger     = selectBox.querySelector('.rd-select-trigger');
        const opts        = selectBox.querySelectorAll('.rd-select-opt');
        if (!trigger || !hiddenInput) return;

        trigger.addEventListener('click', function(e) {
            e.stopPropagation();
            const willOpen = !selectBox.classList.contains('is-open');
            document.querySelectorAll('.rd-select.is-open').forEach(el => {
                el.classList.remove('is-open');
                const t = el.querySelector('.rd-select-trigger');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
            selectBox.classList.toggle('is-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });

        opts.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.stopPropagation();
                hiddenInput.value = this.getAttribute('data-value') ?? '';
                const labelEl = trigger.querySelector('[data-rd-label]');
                if (labelEl) labelEl.textContent = this.getAttribute('data-label') ?? '';
                const dotEl = trigger.querySelector('[data-rd-dot]');
                const dotColor = this.getAttribute('data-dot');
                if (dotEl && dotColor) dotEl.style.background = dotColor;
                const avEl = trigger.querySelector('[data-rd-avatar]');
                const avText = this.getAttribute('data-avatar');
                if (avEl && avText) avEl.textContent = avText;

                opts.forEach(o => o.classList.remove('is-selected'));
                this.classList.add('is-selected');
                selectBox.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            });
        });
    });

    document.addEventListener('click', function() {
        document.querySelectorAll('.rd-select.is-open').forEach(el => {
            el.classList.remove('is-open');
            const t = el.querySelector('.rd-select-trigger');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.rd-select.is-open').forEach(el => {
                el.classList.remove('is-open');
                const t = el.querySelector('.rd-select-trigger');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
        }
    });

    if (typeof lucide !== 'undefined') lucide.createIcons();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
