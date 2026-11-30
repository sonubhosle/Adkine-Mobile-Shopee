<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

session_init();
require_auth();

$userId = auth_id();
$orderId = (int)($_GET['id'] ?? 0);
$isStaff = has_role('admin', 'manager', 'technician');

// Allow staff/admin to view customer order or enforce user ownership
$query = "SELECT o.*,
            sa.full_name as ship_name, sa.phone as ship_phone, sa.address_line1 as ship_line1,
            sa.address_line2 as ship_line2, sa.city as ship_city, sa.state as ship_state, sa.postal_code as ship_pin,
            u.email as customer_email, u.full_name as customer_name
          FROM orders o
          LEFT JOIN addresses sa ON o.shipping_address_id = sa.id
          LEFT JOIN users u ON o.user_id = u.id
          WHERE o.id = ?" . ($isStaff ? "" : " AND o.user_id = ?") . " LIMIT 1";

$params = $isStaff ? [$orderId] : [$orderId, $userId];
$order = db_fetch_one($query, $params);

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect('/orders.php');
}

$items = db_fetch_all(
    "SELECT oi.*, p.slug as product_slug, p.thumbnail, p.brand_id, b.name as brand_name
     FROM order_items oi
     LEFT JOIN products p ON oi.product_id = p.id
     LEFT JOIN brands b ON p.brand_id = b.id
     WHERE oi.order_id = ?",
    [$orderId]
);

$timeline = db_fetch_all(
    "SELECT * FROM order_status_history WHERE order_id = ? ORDER BY id ASC",
    [$orderId]
);
$deliveryConfirmation = db_fetch_one(
    'SELECT confirmed_at FROM order_delivery_confirmations WHERE order_id = ? LIMIT 1',
    [$orderId]
);

// Map timeline events to milestone timestamps
$statusTimestamps = [
    'pending' => $order['created_at'],
    'processing' => null,
    'shipped' => null,
    'delivered' => null,
    'cancelled' => null,
];

foreach ($timeline as $entry) {
    $st = strtolower($entry['new_status']);
    if (array_key_exists($st, $statusTimestamps)) {
        $statusTimestamps[$st] = $entry['created_at'];
    }
}

// Stepper milestones
$standardMilestones = [
    'pending' => [
        'title' => 'Order Confirmed',
        'short' => 'Confirmed',
        'icon' => 'check',
        'desc' => 'Your order has been placed and confirmed.',
    ],
    'processing' => [
        'title' => 'Processing',
        'short' => 'Packed',
        'icon' => 'package-check',
        'desc' => 'Item has been inspected and securely packed.',
    ],
    'shipped' => [
        'title' => 'Shipped',
        'short' => 'In Transit',
        'icon' => 'truck',
        'desc' => 'Item is in transit with our logistics partner.',
    ],
    'delivered' => [
        'title' => 'Delivered',
        'short' => 'Delivered',
        'icon' => 'home',
        'desc' => 'Package has been delivered to your doorstep.',
    ],
];

$orderStatus = strtolower($order['order_status']);
$isCancelled = ($orderStatus === 'cancelled');

// Determine current step index (0 to 3)
$statusOrder = ['pending', 'processing', 'shipped', 'delivered'];
$currentIndex = array_search($orderStatus, $statusOrder);
if ($currentIndex === false && !$isCancelled) {
    $currentIndex = 0;
}

$pageTitle = 'Order #' . $order['order_number'];
$robotsMeta = 'noindex, nofollow';
require_once __DIR__ . '/includes/header.php';
?>

<div class="bg-slate-50 min-h-screen py-6 sm:py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

        <!-- Breadcrumbs (Amazon/Flipkart Style) -->
        <nav aria-label="Breadcrumb" class="flex items-center text-xs font-semibold text-slate-500 space-x-2 print:hidden">
            <a href="<?= url('/index.php') ?>" class="hover:text-blue-600 transition flex items-center gap-1">
                <i data-lucide="home" class="w-3.5 h-3.5"></i>
                <span>Home</span>
            </a>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-400"></i>
            <a href="<?= url('/account.php') ?>" class="hover:text-blue-600 transition">My Account</a>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-400"></i>
            <a href="<?= url('/orders.php') ?>" class="hover:text-blue-600 transition">My Orders</a>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-400"></i>
            <span class="text-slate-900 font-bold truncate max-w-[180px] sm:max-w-none"><?= e($order['order_number']) ?></span>
        </nav>

        <!-- Order Top Bar Card (Flipkart/Amazon Header) -->
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-4 sm:p-6 transition">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2">
                            <span>Order</span>
                            <span class="font-mono text-blue-700 font-black">#<?= e($order['order_number']) ?></span>
                        </h1>

                        <!-- Status Badge -->
                        <?php
                        $badgeClasses = [
                            'pending' => 'bg-amber-50 text-amber-700 border-amber-200 ring-amber-500/10',
                            'processing' => 'bg-blue-50 text-blue-700 border-blue-200 ring-blue-500/10',
                            'shipped' => 'bg-indigo-50 text-indigo-700 border-indigo-200 ring-indigo-500/10',
                            'delivered' => 'bg-emerald-50 text-emerald-700 border-emerald-200 ring-emerald-500/10',
                            'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200 ring-rose-500/10',
                        ];
                        $badgeClass = $badgeClasses[$orderStatus] ?? 'bg-slate-50 text-slate-700 border-slate-200';
                        ?>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-xs font-black uppercase tracking-wider ring-1 <?= $badgeClass ?>">
                            <span class="w-1.5 h-1.5 rounded-full <?= $orderStatus === 'delivered' ? 'bg-emerald-500' : ($orderStatus === 'cancelled' ? 'bg-rose-500' : 'bg-blue-500 animate-pulse') ?>"></span>
                            <?= e(ucfirst($orderStatus)) ?>
                        </span>

                        <?php if ($order['payment_status'] === 'paid'): ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                <i data-lucide="check-circle" class="w-3 h-3 text-emerald-600"></i>
                                Paid
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-[11px] font-bold">
                                <i data-lucide="clock" class="w-3 h-3 text-amber-600"></i>
                                Payment Pending
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="flex flex-wrap items-center gap-y-1 gap-x-4 text-xs text-slate-500 font-medium">
                        <span>Placed on: <strong class="text-slate-800 font-semibold"><?= date('D, d M Y, h:i A', strtotime($order['created_at'])) ?></strong></span>
                        <span class="hidden sm:inline text-slate-300">•</span>
                        <span>Items: <strong class="text-slate-800 font-semibold"><?= count($items) ?></strong></span>
                        <span class="hidden sm:inline text-slate-300">•</span>
                        <span>Total: <strong class="text-slate-900 font-extrabold text-sm"><?= format_currency($order['total_amount']) ?></strong></span>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="flex items-center flex-wrap gap-2.5 pt-2 md:pt-0 border-t md:border-t-0 border-slate-100 print:hidden">
                    <button onclick="window.print()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs transition active:scale-[0.98]">
                        <i data-lucide="printer" class="w-4 h-4 text-slate-600"></i>
                        <span>Invoice</span>
                    </button>

                    <?php if (in_array($orderStatus, ['pending', 'processing'], true)): ?>
                        <form action="<?= url('/actions/order-cancel.php') ?>" method="POST" onsubmit="return confirm('Send a cancellation request to the store?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                            <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-xs transition active:scale-[0.98]">
                                <i data-lucide="x" class="w-4 h-4 text-rose-600"></i>
                                <span>Request Cancellation</span>
                            </button>
                        </form>
                    <?php endif; ?>

                    <a href="<?= url('/shop.php') ?>" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-sm transition active:scale-[0.98]">
                        <i data-lucide="shopping-bag" class="w-4 h-4"></i>
                        <span>Continue Shopping</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- ═════════════════════════════════════════════════════════════════════════ -->
        <!-- FLIPKART & AMAZON-STYLE CONNECTED NODE STEPPER                             -->
        <!-- ═════════════════════════════════════════════════════════════════════════ -->
        <section class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 sm:p-8 transition overflow-hidden">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-4 mb-6">
                <div>
                    <h2 class="text-base sm:text-lg font-black text-slate-900 tracking-tight flex items-center gap-2">
                        <i data-lucide="package" class="w-5 h-5 text-blue-600"></i>
                        <span>Order & Delivery Status</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <?php if ($isCancelled): ?>
                            <span class="text-rose-600 font-semibold">This order has been cancelled.</span>
                        <?php elseif ($orderStatus === 'delivered'): ?>
                            <span class="text-emerald-600 font-semibold">Delivered successfully on <?= !empty($statusTimestamps['delivered']) ? date('D, d M Y', strtotime($statusTimestamps['delivered'])) : 'time' ?>.</span>
                        <?php elseif ($orderStatus === 'shipped'): ?>
                            <span class="text-blue-600 font-semibold">Your package is on its way. In transit to your address.</span>
                        <?php elseif ($orderStatus === 'processing'): ?>
                            <span class="text-blue-600 font-semibold">Your item is packed and ready for carrier dispatch.</span>
                        <?php else: ?>
                            <span class="text-slate-600 font-semibold">Order placed. Awaiting dispatch preparation.</span>
                        <?php endif; ?>
                    </p>
                </div>

                <div class="text-left sm:text-right">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Estimated Delivery</span>
                    <span class="text-xs sm:text-sm font-extrabold text-slate-900">
                        <?php
                        $orderTs = strtotime($order['created_at']);
                        $estDeliveryStart = date('D, d M', strtotime('+3 days', $orderTs));
                        $estDeliveryEnd = date('D, d M', strtotime('+5 days', $orderTs));
                        echo $orderStatus === 'delivered' ? 'Delivered' : "{$estDeliveryStart} – {$estDeliveryEnd}";
                        ?>
                    </span>
                </div>
            </div>

            <?php if ($isCancelled): ?>
                <!-- Cancelled State Banner -->
                <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-5 flex items-start gap-4 text-rose-900">
                    <div class="w-10 h-10 rounded-full bg-rose-100 border border-rose-300 flex items-center justify-center text-rose-600 shrink-0 mt-0.5">
                        <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-sm font-bold text-rose-900">Order Cancelled</h3>
                        <p class="text-xs text-rose-700 leading-relaxed">
                            This order was cancelled on <?= !empty($statusTimestamps['cancelled']) ? date('d M Y, h:i A', strtotime($statusTimestamps['cancelled'])) : date('d M Y') ?>.
                            <?php if ($order['payment_status'] === 'paid'): ?>
                                Any payment made via Razorpay will be refunded to your original payment method within 5–7 business days.
                            <?php else: ?>
                                Since this was a Cash on Delivery order, no amount was charged.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <!-- Connected Node Stepper (Horizontal on all screens with responsive scaling) -->
                <div class="py-4">
                    <div class="flex items-center justify-between w-full relative">
                        <?php foreach ($statusOrder as $idx => $stKey):
                            $meta = $standardMilestones[$stKey];
                            if ($orderStatus === 'delivered') {
                                $isCompleted = true;
                                $isCurrent = false;
                                $isPending = false;
                            } else {
                                $isCompleted = ($idx < $currentIndex);
                                $isCurrent = ($idx === $currentIndex);
                                $isPending = ($idx > $currentIndex);
                            }
                            $timestamp = $statusTimestamps[$stKey] ?? null;
                            $isFirst = ($idx === 0);
                            $isLast = ($idx === count($statusOrder) - 1);
                        ?>
                            <!-- Step Item Column -->
                            <div class="flex-1 flex flex-col items-center relative">

                                <!-- Node and Connectors Container -->
                                <div class="w-full flex items-center justify-center relative">
                                    <!-- Left Connector Line -->
                                    <div class="flex-1 h-1 transition-all duration-500 <?= $isFirst ? 'invisible' : ($isCompleted || $isCurrent ? 'bg-emerald-500' : 'bg-slate-200') ?>"></div>

                                    <!-- Node Circle -->
                                    <div class="relative z-10 shrink-0">
                                        <?php if ($isCompleted): ?>
                                            <!-- Completed Node: Solid Emerald with Checkmark -->
                                            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-emerald-500 text-white flex items-center justify-center font-bold shadow-md shadow-emerald-500/25 transition-transform hover:scale-105" title="<?= e($meta['title']) ?>">
                                                <i data-lucide="check" class="w-4 h-4 sm:w-5 sm:h-5 stroke-[2.5]"></i>
                                            </div>
                                        <?php elseif ($isCurrent): ?>
                                            <!-- Current Active Node: Halo Pulse Ring with Icon -->
                                            <div class="relative flex items-center justify-center">
                                                <span class="absolute -inset-1.5 rounded-full bg-emerald-400/30 animate-ping"></span>
                                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold ring-4 ring-emerald-100 shadow-md shadow-emerald-600/30" title="<?= e($meta['title']) ?>">
                                                    <i data-lucide="<?= e($meta['icon']) ?>" class="w-4 h-4 sm:w-5 sm:h-5"></i>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <!-- Pending Future Node: Clean Outline -->
                                            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-white border-2 border-slate-300 text-slate-400 flex items-center justify-center font-bold text-xs" title="<?= e($meta['title']) ?>">
                                                <span class="text-xs sm:text-sm font-semibold"><?= $idx + 1 ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Right Connector Line -->
                                    <div class="flex-1 h-1 transition-all duration-500 <?= $isLast ? 'invisible' : ($isCompleted ? 'bg-emerald-500' : 'bg-slate-200') ?>"></div>
                                </div>

                                <!-- Node Labels & Subtitles -->
                                <div class="mt-3 text-center px-1">
                                    <div class="text-xs sm:text-sm font-extrabold tracking-tight transition <?= ($isCompleted || $isCurrent) ? 'text-slate-900' : 'text-slate-400' ?>">
                                        <span class="hidden sm:inline"><?= e($meta['title']) ?></span>
                                        <span class="sm:hidden"><?= e($meta['short']) ?></span>
                                    </div>
                                    <div class="text-[10px] sm:text-xs font-medium text-slate-500 mt-0.5">
                                        <?php if (!empty($timestamp)): ?>
                                            <span class="text-slate-600 font-semibold block"><?= date('d M, h:i A', strtotime($timestamp)) ?></span>
                                        <?php elseif ($isCurrent): ?>
                                            <span class="text-emerald-600 font-semibold flex items-center justify-center gap-1">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                                In Progress
                                            </span>
                                        <?php else: ?>
                                            <span class="text-slate-400">Pending</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Detailed Milestone Activity Drawer / Accordion -->
                <?php if (!empty($timeline)): ?>
                    <div class="mt-6 pt-5 border-t border-slate-100" x-data="{ open: false }">
                        <button type="button" @click="open = !open" class="flex items-center justify-between w-full text-xs font-bold text-slate-700 hover:text-blue-600 transition group focus:outline-hidden">
                            <span class="flex items-center gap-2">
                                <i data-lucide="history" class="w-4 h-4 text-slate-400 group-hover:text-blue-600 transition"></i>
                                <span>Detailed Tracking & Audit Trail (<?= count($timeline) ?> updates)</span>
                            </span>
                            <span class="text-blue-600 text-xs flex items-center gap-1 font-semibold">
                                <span x-text="open ? 'Hide details' : 'View all updates'">View all updates</span>
                                <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200" :class="{ 'rotate-180': open }"></i>
                            </span>
                        </button>

                        <div x-show="open" x-cloak class="mt-4 pl-4 sm:pl-6 border-l-2 border-blue-200 space-y-4">
                            <?php foreach ($timeline as $t): ?>
                                <div class="relative text-xs">
                                    <span class="absolute -left-[21px] sm:-left-[29px] top-1 w-3 h-3 rounded-full bg-indigo-600 ring-4 ring-blue-50"></span>
                                    <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-100 space-y-1">
                                        <div class="flex flex-wrap items-center justify-between gap-1">
                                            <strong class="text-slate-900 font-bold uppercase tracking-wider text-[11px]"><?= e($t['new_status']) ?></strong>
                                            <span class="text-slate-400 text-[11px] font-mono"><?= date('d M Y, h:i A', strtotime($t['created_at'])) ?></span>
                                        </div>
                                        <p class="text-slate-600 font-normal"><?= e($t['comment'] ?? "Status updated to {$t['new_status']}") ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <?php if ($orderStatus === 'delivered'): ?>
        <section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-900">
            <div class="flex items-start gap-3"><i data-lucide="badge-check" class="h-5 w-5 shrink-0 text-emerald-600"></i><div><h2 class="font-extrabold">Delivery confirmed</h2><p class="mt-1 text-xs">The assigned delivery agent verified your delivery code<?= !empty($deliveryConfirmation['confirmed_at']) ? ' on ' . e(date('d M Y, h:i A', strtotime($deliveryConfirmation['confirmed_at']))) : '' ?>.</p></div></div>
        </section>
        <?php endif; ?>

        <!-- ═════════════════════════════════════════════════════════════════════════ -->
        <!-- MAIN CONTENT GRID: PRODUCT ITEMS & SIDEBAR DETAILS                         -->
        <!-- ═════════════════════════════════════════════════════════════════════════ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- LEFT COLUMN: PURCHASED ITEMS CARD (Flipkart/Amazon Layout) -->
            <div class="lg:col-span-8 space-y-6">
                <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                        <div class="flex items-center gap-2">
                            <i data-lucide="shopping-bag" class="w-4 h-4 text-blue-600"></i>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wider">
                                Items in this Order (<?= count($items) ?>)
                            </h3>
                        </div>
                        <span class="text-xs text-slate-500 font-medium">Standard Delivery</span>
                    </div>

                    <div class="divide-y divide-slate-100">
                        <?php foreach ($items as $it):
                            $thumb = $it['thumbnail'] ?? '';
                            $hasThumb = !empty($thumb) && (file_exists(ROOT_PATH . '/' . ltrim($thumb, '/')) || file_exists(ROOT_PATH . $thumb));
                        ?>
                            <div class="p-4 sm:p-6 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 hover:bg-slate-50/40 transition">
                                <div class="flex items-start gap-4">
                                    <!-- Product Image Thumbnail -->
                                    <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-xl bg-slate-100 border border-slate-200/70 p-1.5 flex items-center justify-center shrink-0 overflow-hidden">
                                        <?php if ($hasThumb): ?>
                                            <img src="<?= e(asset($thumb)) ?>" alt="<?= e($it['product_name']) ?>" class="w-full h-full object-contain transition-transform duration-300 hover:scale-105" loading="lazy">
                                        <?php else: ?>
                                            <i data-lucide="smartphone" class="w-8 h-8 text-slate-400"></i>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Product Details -->
                                    <div class="space-y-1">
                                        <?php if (!empty($it['brand_name'])): ?>
                                            <span class="text-[10px] font-black tracking-wider uppercase text-blue-600 bg-blue-50 px-2 py-0.5 rounded-md inline-block">
                                                <?= e($it['brand_name']) ?>
                                            </span>
                                        <?php endif; ?>

                                        <h4 class="text-sm sm:text-base font-bold text-slate-900 leading-snug">
                                            <a href="<?= url('/product.php?slug=' . ($it['product_slug'] ?? '')) ?>" class="hover:text-blue-600 transition">
                                                <?= e($it['product_name']) ?>
                                            </a>
                                        </h4>

                                        <?php if (!empty($it['variant_name'])): ?>
                                            <p class="text-xs text-slate-600 font-semibold flex items-center gap-1.5">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                                <span>Variant: <?= e($it['variant_name']) ?></span>
                                            </p>
                                        <?php endif; ?>

                                        <p class="text-[11px] text-slate-400 font-mono">
                                            SKU: <span class="font-semibold text-slate-600"><?= e($it['sku']) ?></span>
                                        </p>

                                        <p class="text-xs text-slate-500 pt-1">
                                            Sold by: <span class="font-semibold text-slate-700">Adkine Mobile Shopee</span>
                                            <span class="text-emerald-600 font-bold ml-1">✓ Verified</span>
                                        </p>
                                    </div>
                                </div>

                                <!-- Price & Actions -->
                                <div class="w-full sm:w-auto flex sm:flex-col items-center sm:items-end justify-between sm:justify-center border-t sm:border-t-0 pt-3 sm:pt-0 border-slate-100 gap-2 shrink-0">
                                    <div class="text-left sm:text-right">
                                        <div class="text-base sm:text-lg font-black text-slate-900">
                                            <?= format_currency($it['total_price']) ?>
                                        </div>
                                        <div class="text-xs text-slate-400 font-medium">
                                            <?= $it['quantity'] ?> &times; <?= format_currency($it['unit_price']) ?>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2 print:hidden">
                                        <a href="<?= url('/product.php?slug=' . ($it['product_slug'] ?? '')) ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 bg-white text-slate-700 font-bold text-xs hover:bg-slate-50 transition shadow-2xs">
                                            View Item
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Flipkart/Amazon Customer Support Banner -->
                <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 text-blue-600 flex items-center justify-center shrink-0">
                            <i data-lucide="help-circle" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h4 class="text-xs font-bold text-slate-900">Need Help with your Order?</h4>
                            <p class="text-xs text-slate-500">Contact our support team for warranty inquiries, tracking, or delivery adjustments.</p>
                        </div>
                    </div>
                    <a href="tel:<?= e(setting('site_phone', '+919876543210')) ?>" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 hover:bg-black text-white text-xs font-bold shrink-0 transition shadow-sm">
                        <i data-lucide="phone-call" class="w-3.5 h-3.5"></i>
                        <span>Contact Support</span>
                    </a>
                </div>
            </div>

            <!-- RIGHT COLUMN: DELIVERY ADDRESS & PRICE DETAILS -->
            <div class="lg:col-span-4 space-y-6">

                <!-- Delivery Address Card (Flipkart Style) -->
                <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 sm:p-6 space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                            <i data-lucide="map-pin" class="w-4 h-4 text-blue-600"></i>
                            <span>Delivery Address</span>
                        </h3>
                        <span class="text-[10px] font-black uppercase text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">Home</span>
                    </div>

                    <div class="text-xs text-slate-600 leading-relaxed space-y-1.5">
                        <div class="text-sm font-black text-slate-900"><?= e($order['ship_name'] ?? $order['customer_name'] ?? 'Customer') ?></div>
                        <p class="text-slate-700 font-medium">
                            <?= e($order['ship_line1'] ?? '') ?>
                            <?= !empty($order['ship_line2']) ? '<br>' . e($order['ship_line2']) : '' ?>
                        </p>
                        <p class="text-slate-800 font-semibold">
                            <?= e($order['ship_city'] ?? '') ?>, <?= e($order['ship_state'] ?? '') ?> - <span class="font-mono"><?= e($order['ship_pin'] ?? '') ?></span>
                        </p>
                        <div class="pt-2 border-t border-slate-100 flex items-center gap-2 text-slate-700 font-bold">
                            <i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400"></i>
                            <span>Phone: <?= e($order['ship_phone'] ?? 'Not provided') ?></span>
                        </div>
                    </div>
                </div>

                <!-- Payment Details Card (Flipkart Style) -->
                <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 sm:p-6 space-y-3">
                    <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-1.5 border-b border-slate-100 pb-2.5">
                        <i data-lucide="credit-card" class="w-4 h-4 text-blue-600"></i>
                        <span>Payment Mode</span>
                    </h3>

                    <div class="space-y-2 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Method</span>
                            <span class="font-extrabold text-slate-900 uppercase">
                                <?= $order['payment_method'] === 'razorpay' ? 'Online (UPI / Card / NetBanking)' : 'Cash on Delivery (COD)' ?>
                            </span>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Status</span>
                            <span class="font-bold <?= $order['payment_status'] === 'paid' ? 'text-emerald-600' : 'text-amber-600' ?>">
                                <?= strtoupper($order['payment_status']) ?>
                            </span>
                        </div>

                        <?php if (!empty($order['razorpay_payment_id'])): ?>
                            <div class="flex items-center justify-between pt-1 border-t border-slate-100">
                                <span class="text-slate-400 text-[11px]">Txn ID</span>
                                <span class="font-mono text-[11px] text-slate-600 font-semibold truncate max-w-[160px]" title="<?= e($order['razorpay_payment_id']) ?>">
                                    <?= e($order['razorpay_payment_id']) ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Price Details Card (Flipkart Hallmark Style) -->
                <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 sm:p-6 space-y-4">
                    <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2.5 flex items-center gap-1.5">
                        <i data-lucide="receipt" class="w-4 h-4 text-blue-600"></i>
                        <span>Price Breakdown</span>
                    </h3>

                    <div class="space-y-2.5 text-xs">
                        <div class="flex justify-between text-slate-600 font-medium">
                            <span>Price (<?= count($items) ?> <?= count($items) === 1 ? 'item' : 'items' ?>)</span>
                            <span class="font-bold text-slate-900"><?= format_currency($order['subtotal']) ?></span>
                        </div>

                        <?php if ($order['discount_amount'] > 0): ?>
                            <div class="flex justify-between text-emerald-600 font-bold">
                                <span>Discount Savings</span>
                                <span>-<?= format_currency($order['discount_amount']) ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="flex justify-between text-slate-600 font-medium">
                            <span>GST & Taxes (18%)</span>
                            <span class="font-bold text-slate-900"><?= format_currency($order['tax_amount']) ?></span>
                        </div>

                        <div class="flex justify-between text-slate-600 font-medium items-center">
                            <span>Delivery Charges</span>
                            <div class="flex items-center gap-1.5">
                                <span class="line-through text-slate-400 text-[11px]">₹99.00</span>
                                <span class="text-emerald-600 font-extrabold uppercase">FREE</span>
                            </div>
                        </div>

                        <div class="border-t-2 border-dashed border-slate-200 pt-3.5 flex justify-between items-baseline font-black">
                            <span class="text-sm font-black text-slate-900">Total Amount</span>
                            <span class="text-xl font-black text-blue-700"><?= format_currency($order['total_amount']) ?></span>
                        </div>
                    </div>

                    <!-- Savings Callout (Flipkart Green Strip) -->
                    <?php if ($order['discount_amount'] > 0 || $order['shipping_fee'] == 0): ?>
                        <div class="bg-emerald-50 border border-emerald-200/70 rounded-xl p-3 text-center">
                            <span class="text-xs font-extrabold text-emerald-800">
                                🎉 You saved <?= format_currency($order['discount_amount'] + 99.00) ?> on this order!
                            </span>
                        </div>
                    <?php endif; ?>

                    <!-- Guarantee Badges -->
                    <div class="border-t border-slate-100 pt-3 space-y-2 text-[11px] text-slate-500 font-medium">
                        <div class="flex items-center gap-2">
                            <i data-lucide="shield-check" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                            <span>100% Original Brand Certified Products</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i data-lucide="rotate-ccw" class="w-4 h-4 text-blue-600 shrink-0"></i>
                            <span>7-Day Replacement Guarantee</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<!-- Print Stylesheet for Clean Printable Tax Invoice -->
<style>
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
    }
    header, footer, nav, .print\:hidden, #appToastContainer {
        display: none !important;
    }
    .shadow-xs, .shadow-sm, .shadow-md {
        box-shadow: none !important;
    }
    .border, .border-slate-200 {
        border-color: #cbd5e1 !important;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
