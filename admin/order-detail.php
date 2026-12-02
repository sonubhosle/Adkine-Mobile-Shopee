<?php
/**
 * MobileShopFlat — Admin Order Detail
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-service.php';
require_once __DIR__ . '/../includes/delivery-confirmation.php';

session_init();
require_role('admin', 'manager');

$validStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid order ID.');
    redirect(url('/admin/orders.php'));
}

// ── POST: assign_delivery_agent ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_delivery_agent') {
    require_csrf();
    $agentId = (int) ($_POST['delivery_agent_id'] ?? 0);
    $assignOrder = db_fetch_one('SELECT id, order_status FROM orders WHERE id = ?', [$id]);

    if (!$assignOrder || $assignOrder['order_status'] === 'cancelled') {
        set_flash('error', 'Cancelled orders cannot be assigned to a delivery agent.');
    } elseif ($agentId === 0) {
        db_query('UPDATE orders SET delivery_agent_id = NULL, updated_at = NOW() WHERE id = ?', [$id]);
        set_flash('success', 'Delivery agent unassigned from this order.');
    } else {
        $agent = db_fetch_one(
            "SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.slug = 'delivery_agent' AND u.status = 'active'",
            [$agentId]
        );
        if (!$agent) {
            set_flash('error', 'Select an active delivery agent.');
        } else {
            db_query('UPDATE orders SET delivery_agent_id = ?, updated_at = NOW() WHERE id = ?', [$agentId, $id]);
            set_flash('success', 'Delivery agent "' . $agent['full_name'] . '" assigned to this order.');
        }
    }
    redirect(url('/admin/order-detail.php?id=' . $id));
}

// ── POST: create_delivery_agent (Quick Add Modal) ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_delivery_agent') {
    require_csrf();
    $agentName     = trim((string)($_POST['agent_name'] ?? ''));
    $agentEmail    = strtolower(trim((string)($_POST['agent_email'] ?? '')));
    $agentPhone    = trim((string)($_POST['agent_phone'] ?? ''));
    $agentPassword = (string)($_POST['agent_password'] ?? '');
    $autoAssign    = !empty($_POST['auto_assign']);

    if ($agentName === '') {
        set_flash('error', 'Delivery agent full name is required.');
    } elseif ($agentEmail === '' || !filter_var($agentEmail, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Please enter a valid email address for the delivery agent.');
    } elseif (strlen($agentPassword) < 8) {
        set_flash('error', 'Delivery agent password must be at least 8 characters.');
    } elseif (db_fetch_value('SELECT id FROM users WHERE email = ?', [$agentEmail])) {
        set_flash('error', 'An account with this email address already exists.');
    } else {
        $roleId = (int)db_fetch_value("SELECT id FROM roles WHERE slug = 'delivery_agent'");
        if ($roleId <= 0) {
            set_flash('error', 'Delivery agent role is missing in the database.');
        } else {
            $hash = password_hash($agentPassword, PASSWORD_DEFAULT);
            $newAgentId = db_insert(
                "INSERT INTO users (full_name, email, phone, password_hash, role_id, status, email_verified_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'active', NOW(), NOW(), NOW())",
                [$agentName, $agentEmail, $agentPhone, $hash, $roleId]
            );

            if ($autoAssign) {
                $assignOrder = db_fetch_one('SELECT id, order_status FROM orders WHERE id = ?', [$id]);
                if ($assignOrder && $assignOrder['order_status'] !== 'cancelled') {
                    db_query('UPDATE orders SET delivery_agent_id = ?, updated_at = NOW() WHERE id = ?', [$newAgentId, $id]);
                    set_flash('success', "Delivery agent \"{$agentName}\" created and assigned to this order.");
                } else {
                    set_flash('success', "Delivery agent \"{$agentName}\" created successfully.");
                }
            } else {
                set_flash('success', "Delivery agent \"{$agentName}\" created successfully.");
            }
        }
    }
    redirect(url('/admin/order-detail.php?id=' . $id));
}

// ── POST: review_cancellation ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review_cancellation') {
    require_csrf();
    $decision = $_POST['decision'] ?? '';
    $request = db_fetch_one("SELECT * FROM order_cancellation_requests WHERE order_id = ? AND status = 'pending'", [$id]);
    $cancelOrder = db_fetch_one('SELECT id, order_status FROM orders WHERE id = ?', [$id]);
    if (!$request || !$cancelOrder || !in_array($decision, ['approved', 'rejected'], true)) {
        set_flash('error', 'This cancellation request is no longer available.');
    } elseif ($decision === 'approved' && !in_array($cancelOrder['order_status'], ['pending', 'processing'], true)) {
        set_flash('error', 'Cancellation cannot be approved after dispatch.');
    } else {
        db_transaction(static function () use ($id, $decision, $cancelOrder): void {
            db_query('UPDATE order_cancellation_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE order_id = ?', [$decision, auth_id(), $id]);
            if ($decision === 'approved') {
                db_query("UPDATE orders SET order_status = 'cancelled', updated_at = NOW() WHERE id = ?", [$id]);
                db_insert("INSERT INTO order_status_history (order_id, old_status, new_status, comment, changed_by) VALUES (?, ?, 'cancelled', 'Cancellation approved by store.', ?)", [$id, $cancelOrder['order_status'], auth_id()]);
                require_once __DIR__ . '/../includes/inventory-functions.php';
                foreach (db_fetch_all('SELECT product_id, variant_id, quantity, unit_price FROM order_items WHERE order_id = ?', [$id]) as $item) {
                    inventory_add_stock((int)$item['product_id'], $item['variant_id'] ? (int)$item['variant_id'] : null, (int)$item['quantity'], 'order_cancellation', 'ORD-' . $id, (float)$item['unit_price'], 'Restocked from approved cancellation', auth_id());
                }
            }
        });
        set_flash('success', $decision === 'approved' ? 'Cancellation approved. Stock was restored; process any paid refund from Refunds.' : 'Cancellation request rejected.');
    }
    redirect(url('/admin/order-detail.php?id=' . $id));
}

// ── POST: update_status ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        redirect(url('/admin/order-detail.php?id=' . $id));
    }

    $newStatus = $_POST['order_status'] ?? '';
    $comment   = trim($_POST['comment'] ?? '');

    if (!in_array($newStatus, $validStatuses, true)) {
        set_flash('error', 'Invalid order status.');
        redirect(url('/admin/order-detail.php?id=' . $id));
    }
    if ($newStatus === 'delivered') {
        set_flash('error', 'Only the assigned delivery agent can mark an order as delivered.');
        redirect(url('/admin/order-detail.php?id=' . $id));
    }

    $order = db_fetch_one("SELECT id, user_id, order_number, order_status FROM orders WHERE id = ?", [$id]);
    if (!$order) {
        set_flash('error', 'Order not found.');
        redirect(url('/admin/orders.php'));
    }
    if ($newStatus === 'cancelled' && !in_array($order['order_status'], ['pending', 'processing'], true)) {
        set_flash('error', 'Shipped or delivered orders must be handled as returns, not cancellations.');
        redirect(url('/admin/order-detail.php?id=' . $id));
    }

    if ($newStatus === 'cancelled' && $order['order_status'] !== 'cancelled') {
        require_once __DIR__ . '/../includes/inventory-functions.php';
        $items = db_fetch_all("SELECT product_id, variant_id, quantity, unit_price FROM order_items WHERE order_id = ?", [$id]);
        foreach ($items as $item) {
            inventory_add_stock(
                (int)$item['product_id'],
                $item['variant_id'] ? (int)$item['variant_id'] : null,
                (int)$item['quantity'],
                'order_cancellation',
                'ORD-' . $id,
                (float)$item['unit_price'],
                'Restocked on order cancellation by admin',
                auth_id()
            );
        }
    }

    db_query("UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ?", [$newStatus, $id]);
    db_insert(
        "INSERT INTO order_status_history (order_id, old_status, new_status, comment, changed_by, created_at)
         VALUES (?, ?, ?, ?, ?, NOW())",
        [$id, $order['order_status'], $newStatus, $comment, auth_id()]
    );
    if ($order['order_status'] !== $newStatus) {
        deliver_customer_update((int) $order['user_id'], 'order_update', [
            'reference' => $order['order_number'],
            'status' => $newStatus,
        ]);
    }

    $deliveryCodeProblem = false;
    if ($newStatus === 'shipped' && $order['order_status'] !== 'shipped') {
        try {
            send_delivery_confirmation_code($order);
        } catch (RuntimeException $e) {
            error_log('Delivery code email failed: ' . $e->getMessage());
            $deliveryCodeProblem = true;
        }
    }

    if ($deliveryCodeProblem) {
        set_flash('error', 'Order status was updated, but the delivery code could not be emailed to the customer.');
    } else {
        set_flash('success', 'Order status updated to ' . ucfirst($newStatus) . ($newStatus === 'shipped' && $order['order_status'] !== 'shipped' ? '. A delivery code was emailed to the customer.' : '.'));
    }
    redirect(url('/admin/order-detail.php?id=' . $id));
}

// ── Load order & related data ─────────────────────────────────────────────────
$order = db_fetch_one(
    "SELECT o.*, o.total_amount AS grand_total,
            u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
            da.full_name AS delivery_agent_name, da.phone AS delivery_agent_phone, da.email AS delivery_agent_email,
            a.full_name AS addr_name, a.phone AS addr_phone,
            a.address_line1, a.address_line2, a.city, a.state, a.postal_code AS pincode
     FROM orders o
     JOIN users u ON u.id = o.user_id
     LEFT JOIN users da ON da.id = o.delivery_agent_id
     LEFT JOIN addresses a ON a.id = o.shipping_address_id
     WHERE o.id = ?",
    [$id]
);

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(url('/admin/orders.php'));
}

$items = db_fetch_all(
    "SELECT oi.*, p.thumbnail, p.slug AS product_slug, b.name AS brand_name
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     LEFT JOIN brands b ON b.id = p.brand_id
     WHERE oi.order_id = ?
     ORDER BY oi.id ASC",
    [$id]
);

$history = db_fetch_all(
    "SELECT osh.*, u.full_name AS changed_by_name
     FROM order_status_history osh
     LEFT JOIN users u ON u.id = osh.changed_by
     WHERE osh.order_id = ?
     ORDER BY osh.id ASC",
    [$id]
);

$deliveryConfirmation = db_fetch_one(
    'SELECT confirmed_at, sent_at, expires_at, attempts FROM order_delivery_confirmations WHERE order_id = ? LIMIT 1',
    [$id]
);

$deliveryAgents = db_fetch_all(
    "SELECT u.id, u.full_name, u.phone, u.email,
            (SELECT COUNT(*) FROM orders o2 WHERE o2.delivery_agent_id = u.id AND o2.order_status IN ('pending', 'processing', 'shipped')) AS active_orders
     FROM users u
     JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'delivery_agent' AND u.status = 'active'
     ORDER BY u.full_name ASC"
);

$cancellationRequest = db_fetch_one(
    'SELECT ocr.*, u.full_name AS requester_name FROM order_cancellation_requests ocr JOIN users u ON u.id = ocr.requested_by WHERE ocr.order_id = ? LIMIT 1',
    [$id]
);

$codCollection = db_fetch_one(
    'SELECT * FROM cod_collections WHERE order_id = ? LIMIT 1',
    [$id]
);

$pageTitle = 'Order ' . $order['order_number'];
require_once __DIR__ . '/../includes/admin-header.php';

// ── UI Helpers ────────────────────────────────────────────────────────────────
$orderStatus = strtolower((string)$order['order_status']);
$paymentStatus = strtolower((string)$order['payment_status']);

$statusStyles = [
    'pending'    => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'dot' => '#f59e0b', 'label' => 'Pending',    'hint' => 'Awaiting packing & review'],
    'processing' => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#3b82f6', 'label' => 'Processing', 'hint' => 'Being packed for dispatch'],
    'shipped'    => ['bg' => '#eef2ff', 'text' => '#4338ca', 'border' => '#c7d2fe', 'dot' => '#6366f1', 'label' => 'Shipped',    'hint' => 'In transit · emails 6-digit code'],
    'delivered'  => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'dot' => '#10b981', 'label' => 'Delivered',  'hint' => 'Verified with customer code'],
    'cancelled'  => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'dot' => '#f43f5e', 'label' => 'Cancelled',  'hint' => 'Order cancelled & stock restored'],
];

$paymentStyles = [
    'paid'     => ['bg' => '#ecfdf5', 'text' => '#047857', 'border' => '#a7f3d0', 'label' => 'Paid'],
    'pending'  => ['bg' => '#fffbeb', 'text' => '#b45309', 'border' => '#fde68a', 'label' => 'Payment Pending'],
    'failed'   => ['bg' => '#fff1f2', 'text' => '#be123c', 'border' => '#fecdd3', 'label' => 'Failed'],
    'refunded' => ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe', 'label' => 'Refunded'],
];

$curStStyle  = $statusStyles[$orderStatus] ?? $statusStyles['pending'];
$curPayStyle = $paymentStyles[$paymentStatus] ?? $paymentStyles['pending'];

$stepperSteps = [
    'pending'    => ['label' => 'Order Placed',  'icon' => 'shopping-bag'],
    'processing' => ['label' => 'Processing',    'icon' => 'package-check'],
    'shipped'    => ['label' => 'Shipped',       'icon' => 'truck'],
    'delivered'  => ['label' => 'Delivered',     'icon' => 'badge-check'],
];
$stepKeys = array_keys($stepperSteps);
$curStepIndex = array_search($orderStatus, $stepKeys, true);
if ($curStepIndex === false) {
    $curStepIndex = 0;
}

$stepTimestamps = ['pending' => $order['created_at'], 'processing' => null, 'shipped' => null, 'delivered' => null];
foreach ($history as $h) {
    $ns = strtolower((string)($h['new_status'] ?? ''));
    if (array_key_exists($ns, $stepTimestamps)) {
        $stepTimestamps[$ns] = $h['created_at'];
    }
}

$editableStatuses = ['pending', 'processing', 'shipped', 'cancelled'];
$selectedEditableStatus = in_array($orderStatus, $editableStatuses, true) ? $orderStatus : 'shipped';
$selectedStatusMeta = $statusStyles[$selectedEditableStatus];

$assignedAgentId = (int)($order['delivery_agent_id'] ?? 0);
$assignedAgentObj = null;
foreach ($deliveryAgents as $ag) {
    if ((int)$ag['id'] === $assignedAgentId) {
        $assignedAgentObj = $ag;
        break;
    }
}
?>

<style>
    /* Scoped Custom ERP Components (independent of Tailwind utility rebuilds) */
    .erp-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
    }
    .erp-card-header {
        padding: 16px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .erp-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 11px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        border: 1px solid transparent;
    }
    .erp-pill-dot {
        width: 7px;
        height: 7px;
        border-radius: 9999px;
        flex-shrink: 0;
    }

    /* Custom Select Dropdown */
    .custom-select {
        position: relative;
        width: 100%;
    }
    .custom-select-trigger {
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
        transition: border-color 150ms ease, box-shadow 150ms ease, background-color 150ms ease;
    }
    .custom-select-trigger:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .custom-select.is-open .custom-select-trigger,
    .custom-select-trigger:focus-visible {
        outline: none;
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
        background: #ffffff;
    }
    .custom-select-chevron {
        width: 16px;
        height: 16px;
        color: #64748b;
        transition: transform 180ms ease;
        flex-shrink: 0;
    }
    .custom-select.is-open .custom-select-chevron {
        transform: rotate(180deg);
        color: #4f46e5;
    }
    .custom-select-menu {
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 18px 36px -8px rgba(15, 23, 42, 0.18), 0 6px 14px -4px rgba(15, 23, 42, 0.08);
        padding: 6px;
        display: none;
        animation: dropdownPop 140ms cubic-bezier(0.16, 1, 0.3, 1);
    }
    .custom-select.is-open .custom-select-menu {
        display: block;
    }
    @keyframes dropdownPop {
        from { opacity: 0; transform: translateY(-4px) scale(0.98); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    .custom-select-search-wrap {
        padding: 4px 4px 8px;
        border-bottom: 1px solid #f1f5f9;
        margin-bottom: 4px;
    }
    .custom-select-search {
        width: 100%;
        padding: 7px 10px 7px 30px;
        font-size: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #f8fafc;
        color: #0f172a;
        outline: none;
    }
    .custom-select-search:focus {
        border-color: #4f46e5;
        background: #ffffff;
    }
    .custom-select-list {
        max-height: 230px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .custom-select-option {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 10px;
        border-radius: 10px;
        text-align: left;
        background: transparent;
        border: none;
        cursor: pointer;
        transition: background-color 120ms ease;
    }
    .custom-select-option:hover {
        background: #f1f5f9;
    }
    .custom-select-option.is-selected {
        background: #eef2ff;
    }
    .custom-select-option-check {
        width: 16px;
        height: 16px;
        color: #4f46e5;
        flex-shrink: 0;
        opacity: 0;
    }
    .custom-select-option.is-selected .custom-select-option-check {
        opacity: 1;
    }
    .custom-select-footer {
        margin-top: 6px;
        padding-top: 6px;
        border-top: 1px solid #f1f5f9;
    }

    /* Modal Backdrop */
    .erp-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 90;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(3px);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .erp-modal-backdrop.is-open {
        display: flex;
    }
    .erp-modal-panel {
        width: 100%;
        max-width: 460px;
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.25);
        overflow: hidden;
        animation: dropdownPop 180ms cubic-bezier(0.16, 1, 0.3, 1);
    }

    @media print {
        #adminSidebar, header, .no-print { display: none !important; }
        body, main { background: #ffffff !important; padding: 0 !important; }
        .erp-card { box-shadow: none !important; border-color: #cbd5e1 !important; }
    }
</style>

<div class="mx-auto max-w-7xl space-y-6 pb-8">

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- TOP HEADER BAR                                                            -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="erp-card p-5 sm:p-6">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5">
                <a href="<?= url('/admin/orders.php') ?>" title="Back to Orders"
                   class="no-print inline-flex items-center justify-center w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 transition shrink-0">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                </a>
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight font-mono">
                            #<?= e($order['order_number']) ?>
                        </h1>
                        <button type="button" onclick="copyOrderText('<?= e($order['order_number']) ?>', this)" title="Copy Order Number"
                                class="no-print inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-500 transition">
                            <i data-lucide="copy" class="w-3 h-3"></i>
                            <span>Copy</span>
                        </button>
                        <span class="erp-pill" style="background:<?= $curStStyle['bg'] ?>; color:<?= $curStStyle['text'] ?>; border-color:<?= $curStStyle['border'] ?>;">
                            <span class="erp-pill-dot" style="background:<?= $curStStyle['dot'] ?>;"></span>
                            <?= e($curStStyle['label']) ?>
                        </span>
                        <span class="erp-pill" style="background:<?= $curPayStyle['bg'] ?>; color:<?= $curPayStyle['text'] ?>; border-color:<?= $curPayStyle['border'] ?>;">
                            <?= e($curPayStyle['label']) ?>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 font-medium">
                        <span class="inline-flex items-center gap-1.5">
                            <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                            Placed <?= date('D, d M Y \a\t h:i A', strtotime($order['created_at'])) ?>
                        </span>
                        <span class="text-slate-300 hidden sm:inline">•</span>
                        <span class="inline-flex items-center gap-1.5">
                            <i data-lucide="credit-card" class="w-3.5 h-3.5 text-slate-400"></i>
                            <?= $order['payment_method'] === 'razorpay' ? 'Razorpay Online' : strtoupper(str_replace('_', ' ', $order['payment_method'])) ?>
                        </span>
                        <span class="text-slate-300 hidden sm:inline">•</span>
                        <span class="inline-flex items-center gap-1.5 font-bold text-slate-800">
                            Total: <?= format_currency($order['grand_total']) ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="no-print flex flex-wrap items-center gap-2.5 pt-2 lg:pt-0 border-t lg:border-t-0 border-slate-100">
                <?php if ($orderStatus !== 'cancelled'): ?>
                    <button type="button" onclick="openQuickAgentModal()"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold transition">
                        <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                        <span>Add Delivery Agent</span>
                    </button>
                <?php endif; ?>
                <button type="button" onclick="window.print()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-black text-white text-xs font-bold shadow-xs transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                    <span>Print Invoice</span>
                </button>
            </div>
        </div>

        <!-- Connected Node Fulfillment Progress Stepper -->
        <div class="mt-6 pt-5 border-t border-slate-100">
            <?php if ($orderStatus === 'cancelled'): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3.5 flex items-center gap-3 text-rose-800">
                    <div class="w-9 h-9 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <i data-lucide="x-circle" class="w-5 h-5"></i>
                    </div>
                    <div class="text-xs">
                        <div class="font-bold text-rose-900">Order Cancelled</div>
                        <div class="text-rose-700 mt-0.5">This order has been cancelled and reserved inventory has been restored.</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="flex items-start justify-between w-full">
                    <?php foreach ($stepKeys as $idx => $sKey):
                        $stepMeta = $stepperSteps[$sKey];
                        $isDone = ($orderStatus === 'delivered') || ($idx < $curStepIndex);
                        $isActive = ($orderStatus !== 'delivered') && ($idx === $curStepIndex);
                        $isFirst = ($idx === 0);
                        $isLast = ($idx === count($stepKeys) - 1);
                        $ts = $stepTimestamps[$sKey] ?? null;
                    ?>
                        <div class="flex-1 flex flex-col items-center">
                            <div class="w-full flex items-center">
                                <div class="flex-1 h-1 rounded-full <?= $isFirst ? 'invisible' : ($isDone || $isActive ? 'bg-emerald-500' : 'bg-slate-200') ?>"></div>
                                <div class="relative z-10 shrink-0">
                                    <?php if ($isDone): ?>
                                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-emerald-500 text-white flex items-center justify-center shadow-xs">
                                            <i data-lucide="check" class="w-4 h-4"></i>
                                        </div>
                                    <?php elseif ($isActive): ?>
                                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-indigo-600 text-white flex items-center justify-center ring-4 ring-indigo-100 shadow-sm">
                                            <i data-lucide="<?= e($stepMeta['icon']) ?>" class="w-4 h-4"></i>
                                        </div>
                                    <?php else: ?>
                                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-white border-2 border-slate-200 text-slate-400 flex items-center justify-center text-xs font-bold">
                                            <?= $idx + 1 ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 h-1 rounded-full <?= $isLast ? 'invisible' : ($isDone ? 'bg-emerald-500' : 'bg-slate-200') ?>"></div>
                            </div>
                            <div class="mt-2.5 text-center px-1">
                                <div class="text-xs font-bold <?= ($isDone || $isActive) ? 'text-slate-900' : 'text-slate-400' ?>">
                                    <?= e($stepMeta['label']) ?>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    <?php if (!empty($ts)): ?>
                                        <?= date('d M, h:i A', strtotime($ts)) ?>
                                    <?php elseif ($isActive): ?>
                                        <span class="text-indigo-600 font-semibold">Current</span>
                                    <?php else: ?>
                                        Pending
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MAIN 12-COLUMN ERP LAYOUT                                                 -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- ── LEFT COLUMN (8 COLS): ITEMS, PAYMENT/CONFIRMATION, TIMELINE ─────── -->
        <div class="lg:col-span-8 space-y-6">

            <!-- Cancellation Request Banner (if pending) -->
            <?php if ($cancellationRequest && $cancellationRequest['status'] === 'pending'): ?>
                <div class="rounded-2xl border border-amber-300 bg-amber-50 p-5 space-y-3 shadow-xs">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                            <i data-lucide="alert-circle" class="w-5 h-5"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h2 class="font-bold text-amber-950 text-sm">Customer Cancellation Request</h2>
                            <p class="text-xs text-amber-800 mt-0.5">
                                Requested by <strong><?= e($cancellationRequest['requester_name']) ?></strong> on <?= date('d M Y, h:i A', strtotime($cancellationRequest['requested_at'])) ?>.
                            </p>
                            <?php if (!empty($cancellationRequest['reason'])): ?>
                                <p class="mt-2 rounded-lg bg-white/70 border border-amber-200 px-3 py-2 text-xs text-amber-900">
                                    <strong>Reason:</strong> <?= e($cancellationRequest['reason']) ?>
                                </p>
                            <?php endif; ?>
                            <div class="no-print flex flex-wrap gap-2 mt-3">
                                <form method="POST" action="<?= url('/admin/order-detail.php?id=' . $id) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="review_cancellation">
                                    <input type="hidden" name="decision" value="approved">
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white transition">
                                        <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                        Approve Cancellation
                                    </button>
                                </form>
                                <form method="POST" action="<?= url('/admin/order-detail.php?id=' . $id) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="review_cancellation">
                                    <input type="hidden" name="decision" value="rejected">
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl border border-amber-300 bg-white hover:bg-amber-100 px-3.5 py-2 text-xs font-bold text-amber-900 transition">
                                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                        Reject Request
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Order Items & Pricing Card -->
            <div class="erp-card overflow-hidden">
                <div class="erp-card-header bg-slate-50/70">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="package" class="w-4 h-4 text-indigo-600"></i>
                        <span>Order Items (<?= count($items) ?>)</span>
                    </h2>
                    <span class="text-xs font-semibold text-slate-500">Order #<?= e($order['order_number']) ?></span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50/60 text-[11px] uppercase tracking-wider text-slate-500 font-bold">
                            <tr>
                                <th class="px-5 py-3 text-left">Product</th>
                                <th class="px-4 py-3 text-left">SKU</th>
                                <th class="px-4 py-3 text-center">Qty</th>
                                <th class="px-4 py-3 text-right">Unit Price</th>
                                <th class="px-5 py-3 text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($items as $item):
                                $thumb = $item['thumbnail'] ?? '';
                                $hasThumb = !empty($thumb) && (file_exists(ROOT_PATH . '/' . ltrim($thumb, '/')) || file_exists(ROOT_PATH . $thumb));
                            ?>
                                <tr class="hover:bg-slate-50/60 transition">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <div class="w-11 h-11 rounded-xl border border-slate-200 bg-slate-50 p-1 flex items-center justify-center shrink-0 overflow-hidden">
                                                <?php if ($hasThumb): ?>
                                                    <img src="<?= e(asset($thumb)) ?>" alt="<?= e($item['product_name']) ?>" class="w-full h-full object-contain">
                                                <?php else: ?>
                                                    <i data-lucide="smartphone" class="w-5 h-5 text-slate-400"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="font-semibold text-slate-900 leading-snug"><?= e($item['product_name']) ?></div>
                                                <div class="flex flex-wrap items-center gap-2 mt-0.5 text-[11px] text-slate-500">
                                                    <?php if (!empty($item['brand_name'])): ?>
                                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 font-semibold text-slate-600"><?= e($item['brand_name']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($item['variant_name'])): ?>
                                                        <span class="text-indigo-600 font-semibold"><?= e($item['variant_name']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <span class="font-mono text-xs px-2 py-0.5 rounded-md bg-slate-100 text-slate-600"><?= e($item['sku'] ?? '—') ?></span>
                                    </td>
                                    <td class="px-4 py-3.5 text-center font-semibold text-slate-700"><?= (int)$item['quantity'] ?></td>
                                    <td class="px-4 py-3.5 text-right text-slate-600"><?= format_currency($item['unit_price']) ?></td>
                                    <td class="px-5 py-3.5 text-right font-bold text-slate-900"><?= format_currency($item['total_price']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Summary Footer -->
                <div class="bg-slate-50/70 border-t border-slate-100 px-5 py-4">
                    <div class="max-w-xs ml-auto space-y-2 text-xs">
                        <div class="flex justify-between text-slate-600">
                            <span>Subtotal</span>
                            <span class="font-semibold text-slate-900"><?= format_currency($order['subtotal']) ?></span>
                        </div>
                        <?php if ((float)$order['discount_amount'] > 0): ?>
                            <div class="flex justify-between text-emerald-600 font-semibold">
                                <span>Discount</span>
                                <span>−<?= format_currency($order['discount_amount']) ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="flex justify-between text-slate-600">
                            <span>GST / Tax</span>
                            <span class="font-semibold text-slate-900"><?= format_currency($order['tax_amount']) ?></span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Shipping Fee</span>
                            <span class="font-semibold text-slate-900"><?= (float)$order['shipping_fee'] > 0 ? format_currency($order['shipping_fee']) : 'FREE' ?></span>
                        </div>
                        <div class="flex justify-between items-baseline border-t border-slate-200 pt-2.5 text-sm font-extrabold">
                            <span class="text-slate-900">Grand Total</span>
                            <span class="text-lg text-indigo-700"><?= format_currency($order['grand_total']) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment & Delivery Verification Card -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="erp-card p-5 space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i data-lucide="wallet" class="w-4 h-4 text-indigo-600"></i>
                            <span>Payment &amp; Gateway</span>
                        </h3>
                        <span class="erp-pill" style="background:<?= $curPayStyle['bg'] ?>; color:<?= $curPayStyle['text'] ?>; border-color:<?= $curPayStyle['border'] ?>;">
                            <?= e($curPayStyle['label']) ?>
                        </span>
                    </div>
                    <div class="space-y-2 text-xs">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Method</span>
                            <span class="font-bold text-slate-800 uppercase"><?= e(str_replace('_', ' ', $order['payment_method'])) ?></span>
                        </div>
                        <?php if (!empty($order['razorpay_order_id'])): ?>
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-500">Razorpay Order</span>
                                <span class="font-mono text-slate-700 truncate"><?= e($order['razorpay_order_id']) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($order['razorpay_payment_id'])): ?>
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-500">Payment ID</span>
                                <span class="font-mono text-slate-700 truncate"><?= e($order['razorpay_payment_id']) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($codCollection): ?>
                            <div class="flex justify-between gap-2 pt-2 border-t border-slate-100">
                                <span class="text-slate-500">COD Collection</span>
                                <span class="font-bold text-slate-800 uppercase"><?= e($codCollection['collection_status']) ?> (<?= e($codCollection['collection_method']) ?>)</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="erp-card p-5 space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i data-lucide="shield-check" class="w-4 h-4 text-indigo-600"></i>
                            <span>Delivery Confirmation</span>
                        </h3>
                    </div>
                    <div class="text-xs text-slate-600 leading-relaxed">
                        <?php if (!empty($deliveryConfirmation['confirmed_at'])): ?>
                            <div class="flex items-start gap-2.5 text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl p-3">
                                <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0 mt-0.5"></i>
                                <div>
                                    <div class="font-bold">Confirmed by Customer</div>
                                    <div class="text-[11px] mt-0.5"><?= date('d M Y, h:i A', strtotime($deliveryConfirmation['confirmed_at'])) ?></div>
                                </div>
                            </div>
                        <?php elseif ($deliveryConfirmation): ?>
                            <div class="bg-indigo-50/70 border border-indigo-200 rounded-xl p-3 space-y-1 text-indigo-900">
                                <div class="font-bold">6-Digit Code Active</div>
                                <p class="text-[11px] text-indigo-800">
                                    Sent <?= date('d M Y, h:i A', strtotime($deliveryConfirmation['sent_at'])) ?> · Expires <?= date('d M Y, h:i A', strtotime($deliveryConfirmation['expires_at'])) ?>
                                </p>
                            </div>
                        <?php else: ?>
                            <p class="text-slate-500">
                                <?= $orderStatus === 'shipped'
                                    ? 'No confirmation code record found for this shipment yet.'
                                    : 'A 6-digit confirmation code is automatically emailed to the customer when marked as Shipped.' ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Status Timeline Card -->
            <div class="erp-card overflow-hidden">
                <div class="erp-card-header bg-slate-50/70">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="history" class="w-4 h-4 text-indigo-600"></i>
                        <span>Activity &amp; Status Timeline</span>
                    </h2>
                    <span class="text-xs text-slate-500 font-semibold"><?= count($history) ?> event(s)</span>
                </div>
                <div class="p-5 sm:p-6">
                    <?php if ($history): ?>
                        <ol class="relative border-l-2 border-slate-200 space-y-6 ml-2.5">
                            <?php foreach ($history as $h): ?>
                                <li class="ml-6 relative">
                                    <span class="absolute -left-[33px] top-0.5 flex h-6 w-6 items-center justify-center rounded-full bg-indigo-50 border border-indigo-200 ring-4 ring-white">
                                        <i data-lucide="git-commit-horizontal" class="w-3.5 h-3.5 text-indigo-600"></i>
                                    </span>
                                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-400">
                                        <span><?= date('d M Y, h:i A', strtotime($h['created_at'])) ?></span>
                                        <?php if (!empty($h['changed_by_name'])): ?>
                                            <span>&bull;</span>
                                            <span class="font-semibold text-slate-600"><?= e($h['changed_by_name']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-1 flex items-center gap-2 text-sm font-bold text-slate-800">
                                        <?php if (!empty($h['old_status'])): ?>
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold"><?= e(ucfirst($h['old_status'])) ?></span>
                                            <i data-lucide="arrow-right" class="w-3.5 h-3.5 text-slate-400"></i>
                                        <?php endif; ?>
                                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-xs font-bold"><?= e(!empty($h['new_status']) ? ucfirst($h['new_status']) : '—') ?></span>
                                    </div>
                                    <?php if (!empty($h['comment'])): ?>
                                        <p class="mt-1.5 text-xs text-slate-600 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2">
                                            <?= e($h['comment']) ?>
                                        </p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php else: ?>
                        <p class="text-sm text-slate-400 text-center py-4">No status history recorded yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ── RIGHT COLUMN (4 COLS): LOGISTICS & CONTROLS SIDEBAR ─────────────── -->
        <div class="lg:col-span-4 space-y-6">

            <!-- 1. Update Status Card (with Custom Dropdown) -->
            <div class="erp-card no-print">
                <div class="erp-card-header bg-slate-50/70">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4 text-indigo-600"></i>
                        <span>Update Order Status</span>
                    </h2>
                </div>
                <form method="POST" action="<?= url('/admin/order-detail.php?id=' . $id) ?>" class="p-5 space-y-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="order_status" id="statusHiddenInput" value="<?= e($selectedEditableStatus) ?>">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Order Stage</label>

                        <!-- Custom Status Dropdown -->
                        <div class="custom-select" id="statusDropdown" data-hidden-input="statusHiddenInput">
                            <button type="button" class="custom-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <span class="erp-pill-dot" data-selected-dot style="background:<?= $selectedStatusMeta['dot'] ?>;"></span>
                                    <span class="truncate" data-selected-label><?= e($selectedStatusMeta['label']) ?></span>
                                </span>
                                <i data-lucide="chevron-down" class="custom-select-chevron"></i>
                            </button>

                            <div class="custom-select-menu" role="listbox">
                                <div class="custom-select-list">
                                    <?php foreach ($editableStatuses as $sKey):
                                        $stInfo = $statusStyles[$sKey];
                                        $isSel = ($selectedEditableStatus === $sKey);
                                    ?>
                                        <button type="button"
                                                role="option"
                                                aria-selected="<?= $isSel ? 'true' : 'false' ?>"
                                                class="custom-select-option <?= $isSel ? 'is-selected' : '' ?>"
                                                data-value="<?= e($sKey) ?>"
                                                data-label="<?= e($stInfo['label']) ?>"
                                                data-dot="<?= e($stInfo['dot']) ?>">
                                            <span class="flex items-start gap-2.5 min-w-0">
                                                <span class="erp-pill-dot mt-1.5" style="background:<?= $stInfo['dot'] ?>;"></span>
                                                <span class="min-w-0">
                                                    <span class="block text-xs font-bold text-slate-900"><?= e($stInfo['label']) ?></span>
                                                    <span class="block text-[11px] text-slate-500"><?= e($stInfo['hint']) ?></span>
                                                </span>
                                            </span>
                                            <i data-lucide="check" class="custom-select-option-check"></i>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="statusComment" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Internal / Timeline Note <span class="font-normal text-slate-400 normal-case">(optional)</span>
                        </label>
                        <textarea id="statusComment" name="comment" rows="2"
                                  class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-500/15 outline-none resize-none transition"
                                  placeholder="e.g. Packed & handed over to courier…"></textarea>
                    </div>

                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition active:scale-[0.99]">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Save Status Update</span>
                    </button>
                </form>
            </div>

            <!-- 2. Delivery Agent Assignment Card (with Searchable Custom Dropdown + Quick Create) -->
            <div class="erp-card no-print">
                <div class="erp-card-header bg-slate-50/70">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="truck" class="w-4 h-4 text-indigo-600"></i>
                        <span>Delivery Agent</span>
                    </h2>
                    <?php if ($assignedAgentObj): ?>
                        <span class="erp-pill" style="background:#ecfdf5; color:#047857; border-color:#a7f3d0;">Assigned</span>
                    <?php else: ?>
                        <span class="erp-pill" style="background:#f8fafc; color:#64748b; border-color:#e2e8f0;">Unassigned</span>
                    <?php endif; ?>
                </div>

                <div class="p-5 space-y-4">
                    <?php if ($assignedAgentObj): ?>
                        <div class="flex items-center gap-3 rounded-xl border border-indigo-100 bg-indigo-50/50 p-3">
                            <div class="w-9 h-9 rounded-full bg-indigo-600 text-white font-bold text-xs flex items-center justify-center shrink-0">
                                <?= e(strtoupper(substr($assignedAgentObj['full_name'], 0, 1))) ?>
                            </div>
                            <div class="min-w-0 flex-1 text-xs">
                                <div class="font-bold text-slate-900 truncate"><?= e($assignedAgentObj['full_name']) ?></div>
                                <div class="text-slate-500 truncate"><?= e($assignedAgentObj['phone'] ?: $assignedAgentObj['email']) ?></div>
                            </div>
                        </div>
                    <?php elseif (empty($deliveryAgents)): ?>
                        <div class="rounded-xl border border-amber-200 bg-amber-50/80 p-3.5 space-y-2.5">
                            <div class="flex items-start gap-2.5 text-xs text-amber-900">
                                <i data-lucide="user-x" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                                <div>
                                    <div class="font-bold">No delivery agents available</div>
                                    <p class="text-amber-800 mt-0.5 leading-relaxed">
                                        Create an active Delivery Agent account to assign this order for doorstep delivery.
                                    </p>
                                </div>
                            </div>
                            <button type="button" onclick="openQuickAgentModal()"
                                    class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 px-3 py-2 text-xs font-bold text-white transition">
                                <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                                <span>Create &amp; Assign Delivery Agent</span>
                            </button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= url('/admin/order-detail.php?id=' . $id) ?>" class="space-y-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="assign_delivery_agent">
                        <input type="hidden" name="delivery_agent_id" id="agentHiddenInput" value="<?= $assignedAgentId ?>">

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="text-xs font-bold text-slate-700 uppercase tracking-wider">Assign Agent</label>
                                <button type="button" onclick="openQuickAgentModal()" class="text-[11px] font-bold text-indigo-600 hover:text-indigo-700 hover:underline">
                                    + New Agent
                                </button>
                            </div>

                            <!-- Custom Searchable Delivery Agent Dropdown -->
                            <div class="custom-select" id="agentDropdown" data-hidden-input="agentHiddenInput">
                                <button type="button" class="custom-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                                    <span class="flex items-center gap-2.5 min-w-0">
                                        <span class="w-6 h-6 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center text-[11px] font-bold shrink-0" data-selected-avatar>
                                            <?= $assignedAgentObj ? e(strtoupper(substr($assignedAgentObj['full_name'], 0, 1))) : '?' ?>
                                        </span>
                                        <span class="truncate <?= $assignedAgentObj ? 'text-slate-900' : 'text-slate-500 font-medium' ?>" data-selected-label>
                                            <?= $assignedAgentObj ? e($assignedAgentObj['full_name']) : (empty($deliveryAgents) ? 'No agents available — Add one' : 'Select delivery agent…') ?>
                                        </span>
                                    </span>
                                    <i data-lucide="chevron-down" class="custom-select-chevron"></i>
                                </button>

                                <div class="custom-select-menu" role="listbox">
                                    <?php if (!empty($deliveryAgents)): ?>
                                        <div class="custom-select-search-wrap relative">
                                            <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-3 pointer-events-none"></i>
                                            <input type="text" class="custom-select-search" placeholder="Search agent by name or phone…" autocomplete="off">
                                        </div>
                                    <?php endif; ?>

                                    <div class="custom-select-list">
                                        <?php if ($assignedAgentId > 0): ?>
                                            <button type="button"
                                                    role="option"
                                                    class="custom-select-option"
                                                    data-value="0"
                                                    data-label="Unassigned (Remove agent)"
                                                    data-avatar="—"
                                                    data-search="unassign remove">
                                                <span class="flex items-center gap-2.5 min-w-0">
                                                    <span class="w-7 h-7 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center text-xs font-bold shrink-0">—</span>
                                                    <span class="text-xs font-semibold text-rose-600">Unassign current agent</span>
                                                </span>
                                                <i data-lucide="check" class="custom-select-option-check"></i>
                                            </button>
                                        <?php endif; ?>

                                        <?php if (empty($deliveryAgents)): ?>
                                            <div class="px-3 py-4 text-center text-xs text-slate-500">
                                                No active delivery agents found.
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($deliveryAgents as $agent):
                                                $agId = (int)$agent['id'];
                                                $isSel = ($assignedAgentId === $agId);
                                                $initial = strtoupper(substr($agent['full_name'], 0, 1));
                                                $searchText = strtolower($agent['full_name'] . ' ' . ($agent['phone'] ?? '') . ' ' . ($agent['email'] ?? ''));
                                            ?>
                                                <button type="button"
                                                        role="option"
                                                        aria-selected="<?= $isSel ? 'true' : 'false' ?>"
                                                        class="custom-select-option <?= $isSel ? 'is-selected' : '' ?>"
                                                        data-value="<?= $agId ?>"
                                                        data-label="<?= e($agent['full_name']) ?>"
                                                        data-avatar="<?= e($initial) ?>"
                                                        data-search="<?= e($searchText) ?>">
                                                    <span class="flex items-center gap-2.5 min-w-0">
                                                        <span class="w-7 h-7 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center text-xs font-bold shrink-0"><?= e($initial) ?></span>
                                                        <span class="min-w-0">
                                                            <span class="block text-xs font-bold text-slate-900 truncate"><?= e($agent['full_name']) ?></span>
                                                            <span class="block text-[11px] text-slate-500 truncate">
                                                                <?= e($agent['phone'] ?: $agent['email']) ?> &bull; <?= (int)$agent['active_orders'] ?> active
                                                            </span>
                                                        </span>
                                                    </span>
                                                    <i data-lucide="check" class="custom-select-option-check"></i>
                                                </button>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="custom-select-footer">
                                        <button type="button" onclick="closeAllCustomSelects(); openQuickAgentModal();"
                                                class="w-full flex items-center justify-center gap-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 px-3 py-2 text-xs font-bold text-indigo-700 transition">
                                            <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                                            <span>Add New Delivery Agent</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($deliveryAgents)): ?>
                            <button type="submit"
                                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-800 transition">
                                <i data-lucide="user-check" class="w-4 h-4 text-indigo-600"></i>
                                <span><?= $assignedAgentObj ? 'Update Assigned Agent' : 'Assign Delivery Agent' ?></span>
                            </button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- 3. Customer Details Card -->
            <div class="erp-card overflow-hidden">
                <div class="erp-card-header bg-slate-50/70">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="user" class="w-4 h-4 text-indigo-600"></i>
                        <span>Customer</span>
                    </h2>
                    <a href="<?= url('/admin/customer-detail.php?id=' . (int)$order['user_id']) ?>" class="no-print text-xs font-bold text-indigo-600 hover:underline">
                        Profile
                    </a>
                </div>
                <div class="p-5 space-y-3 text-xs">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-slate-100 border border-slate-200 text-slate-700 font-extrabold text-sm flex items-center justify-center shrink-0">
                            <?= e(strtoupper(substr($order['customer_name'] ?? 'C', 0, 1))) ?>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-bold text-slate-900 truncate"><?= e($order['customer_name']) ?></div>
                            <div class="text-slate-500 truncate"><?= e($order['customer_email']) ?></div>
                        </div>
                    </div>
                    <div class="pt-2 border-t border-slate-100 space-y-2 text-slate-600">
                        <div class="flex items-center gap-2">
                            <i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                            <span class="font-semibold text-slate-800"><?= e($order['customer_phone'] ?? '—') ?></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                            <a href="mailto:<?= e($order['customer_email']) ?>" class="text-indigo-600 hover:underline truncate"><?= e($order['customer_email']) ?></a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Shipping Address Card -->
            <div class="erp-card overflow-hidden">
                <div class="erp-card-header bg-slate-50/70">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i data-lucide="map-pin" class="w-4 h-4 text-indigo-600"></i>
                        <span>Shipping Address</span>
                    </h2>
                </div>
                <div class="p-5 text-xs text-slate-600 leading-relaxed space-y-1.5">
                    <?php if (!empty($order['addr_name'])): ?>
                        <div class="text-sm font-bold text-slate-900"><?= e($order['addr_name']) ?></div>
                        <p class="text-slate-700">
                            <?= e($order['address_line1']) ?>
                            <?php if (!empty($order['address_line2'])): ?><br><?= e($order['address_line2']) ?><?php endif; ?>
                        </p>
                        <p class="font-semibold text-slate-800">
                            <?= e($order['city']) ?>, <?= e($order['state']) ?> — <span class="font-mono"><?= e($order['pincode']) ?></span>
                        </p>
                        <?php if (!empty($order['addr_phone'])): ?>
                            <div class="pt-2 border-t border-slate-100 flex items-center gap-2 font-semibold text-slate-800">
                                <i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400"></i>
                                <span><?= e($order['addr_phone']) ?></span>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-slate-400">No shipping address recorded.</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Shipping Notes (if present) -->
            <?php if (!empty($order['shipping_notes'])): ?>
                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 space-y-1">
                    <div class="font-bold flex items-center gap-1.5">
                        <i data-lucide="sticky-note" class="w-4 h-4 text-amber-600"></i>
                        <span>Customer / Order Notes</span>
                    </div>
                    <p class="leading-relaxed"><?= e($order['shipping_notes']) ?></p>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════════ -->
<!-- QUICK ADD DELIVERY AGENT MODAL                                                -->
<!-- ══════════════════════════════════════════════════════════════════════════════ -->
<div id="quickAgentModal" class="erp-modal-backdrop no-print" role="dialog" aria-modal="true" aria-labelledby="quickAgentModalTitle">
    <div class="erp-modal-panel">
        <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center">
                    <i data-lucide="truck" class="w-4 h-4"></i>
                </span>
                <div>
                    <h3 id="quickAgentModalTitle" class="text-sm font-bold text-slate-900">Add Delivery Agent</h3>
                    <p class="text-[11px] text-slate-500">Create an active agent account for order deliveries</p>
                </div>
            </div>
            <button type="button" onclick="closeQuickAgentModal()" class="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 hover:text-slate-700 transition" aria-label="Close modal">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form method="POST" action="<?= url('/admin/order-detail.php?id=' . $id) ?>" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_delivery_agent">

            <div>
                <label for="agent_name" class="block text-xs font-bold text-slate-700 mb-1">Full Name <span class="text-rose-500">*</span></label>
                <input type="text" id="agent_name" name="agent_name" required placeholder="e.g. Rahul Deshmukh"
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-500/15 outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label for="agent_email" class="block text-xs font-bold text-slate-700 mb-1">Email Address <span class="text-rose-500">*</span></label>
                    <input type="email" id="agent_email" name="agent_email" required placeholder="agent@mobileshop.com"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-500/15 outline-none">
                </div>
                <div>
                    <label for="agent_phone" class="block text-xs font-bold text-slate-700 mb-1">Phone Number</label>
                    <input type="text" id="agent_phone" name="agent_phone" placeholder="9876543210"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-500/15 outline-none">
                </div>
            </div>

            <div>
                <label for="agent_password" class="block text-xs font-bold text-slate-700 mb-1">Portal Password <span class="text-rose-500">*</span></label>
                <input type="password" id="agent_password" name="agent_password" required minlength="8" placeholder="Minimum 8 characters"
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-500/15 outline-none">
            </div>

            <?php if ($orderStatus !== 'cancelled'): ?>
                <label class="flex items-center gap-2.5 rounded-xl bg-indigo-50/70 border border-indigo-100 px-3.5 py-2.5 text-xs font-semibold text-indigo-950 cursor-pointer">
                    <input type="checkbox" name="auto_assign" value="1" checked class="rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Assign immediately to Order #<?= e($order['order_number']) ?></span>
                </label>
            <?php endif; ?>

            <div class="flex items-center justify-between gap-3 pt-2 border-t border-slate-100">
                <a href="<?= url('/admin/staff-create.php?role=delivery_agent') ?>" class="text-xs font-semibold text-slate-500 hover:text-indigo-600 hover:underline">
                    Open full staff form
                </a>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeQuickAgentModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition">
                        Create Agent
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function copyOrderText(text, btn) {
    if (!navigator.clipboard) return;
    navigator.clipboard.writeText(text).then(function() {
        const span = btn.querySelector('span');
        if (span) {
            const orig = span.textContent;
            span.textContent = 'Copied!';
            setTimeout(() => { span.textContent = orig; }, 1400);
        }
    });
}

function openQuickAgentModal() {
    const modal = document.getElementById('quickAgentModal');
    if (!modal) return;
    modal.classList.add('is-open');
    const nameInput = document.getElementById('agent_name');
    if (nameInput) setTimeout(() => nameInput.focus(), 60);
}

function closeQuickAgentModal() {
    const modal = document.getElementById('quickAgentModal');
    if (modal) modal.classList.remove('is-open');
}

function closeAllCustomSelects(exceptEl = null) {
    document.querySelectorAll('.custom-select.is-open').forEach(function(el) {
        if (el !== exceptEl) {
            el.classList.remove('is-open');
            const trig = el.querySelector('.custom-select-trigger');
            if (trig) trig.setAttribute('aria-expanded', 'false');
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    // Initialize custom dropdowns
    document.querySelectorAll('.custom-select').forEach(function(dropdown) {
        const trigger = dropdown.querySelector('.custom-select-trigger');
        const hiddenInputId = dropdown.getAttribute('data-hidden-input');
        const hiddenInput = hiddenInputId ? document.getElementById(hiddenInputId) : null;
        const searchInput = dropdown.querySelector('.custom-select-search');
        const options = dropdown.querySelectorAll('.custom-select-option');

        if (trigger) {
            trigger.addEventListener('click', function(e) {
                e.stopPropagation();
                const willOpen = !dropdown.classList.contains('is-open');
                closeAllCustomSelects(dropdown);
                dropdown.classList.toggle('is-open', willOpen);
                trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen && searchInput) {
                    searchInput.value = '';
                    options.forEach(opt => opt.style.display = 'flex');
                    setTimeout(() => searchInput.focus(), 40);
                }
            });
        }

        if (searchInput) {
            searchInput.addEventListener('click', e => e.stopPropagation());
            searchInput.addEventListener('input', function() {
                const q = this.value.trim().toLowerCase();
                options.forEach(function(opt) {
                    const hay = opt.getAttribute('data-search') || opt.textContent.toLowerCase();
                    opt.style.display = hay.includes(q) ? 'flex' : 'none';
                });
            });
        }

        options.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.stopPropagation();
                const val = this.getAttribute('data-value');
                const label = this.getAttribute('data-label');
                const dot = this.getAttribute('data-dot');
                const avatar = this.getAttribute('data-avatar');

                if (hiddenInput && val !== null) {
                    hiddenInput.value = val;
                }

                const labelEl = trigger.querySelector('[data-selected-label]');
                if (labelEl && label !== null) {
                    labelEl.textContent = label;
                    labelEl.classList.remove('text-slate-500', 'font-medium');
                    labelEl.classList.add('text-slate-900');
                }

                const dotEl = trigger.querySelector('[data-selected-dot]');
                if (dotEl && dot) {
                    dotEl.style.background = dot;
                }

                const avatarEl = trigger.querySelector('[data-selected-avatar]');
                if (avatarEl && avatar) {
                    avatarEl.textContent = avatar;
                }

                options.forEach(o => {
                    o.classList.remove('is-selected');
                    o.setAttribute('aria-selected', 'false');
                });
                this.classList.add('is-selected');
                this.setAttribute('aria-selected', 'true');

                closeAllCustomSelects();
            });
        });
    });

    document.addEventListener('click', function() {
        closeAllCustomSelects();
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeAllCustomSelects();
            closeQuickAgentModal();
        }
    });

    const modalBackdrop = document.getElementById('quickAgentModal');
    if (modalBackdrop) {
        modalBackdrop.addEventListener('click', function(e) {
            if (e.target === modalBackdrop) closeQuickAgentModal();
        });
    }

    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
