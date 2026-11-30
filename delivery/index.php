<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

session_init();
require_role('delivery_agent');

$orders = db_fetch_all(
    "SELECT o.id, o.order_number, o.order_status, o.payment_method, o.payment_status, o.total_amount, o.created_at, u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
            a.address_line1, a.address_line2, a.city, a.state, a.postal_code,
            odc.confirmed_at, odc.sent_at, odc.expires_at,
            cc.collection_status, cc.collection_method, cc.payment_url
     FROM orders o
     JOIN users u ON u.id = o.user_id
     LEFT JOIN addresses a ON a.id = o.shipping_address_id
     LEFT JOIN order_delivery_confirmations odc ON odc.order_id = o.id
     LEFT JOIN cod_collections cc ON cc.order_id = o.id
     WHERE o.delivery_agent_id = ? AND o.order_status <> 'cancelled'
     ORDER BY FIELD(o.order_status, 'shipped', 'processing', 'pending', 'delivered'), o.created_at DESC",
    [auth_id()]
);

$pageTitle = 'Delivery Portal';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 space-y-6">
    <div><h1 class="text-2xl font-black text-slate-900">Delivery Portal</h1><p class="mt-1 text-sm text-slate-500">For shipped orders, collect the delivery code from the customer after handover to mark the order delivered.</p></div>
    <div class="grid gap-4 md:grid-cols-2">
        <?php foreach ($orders as $order): ?>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
            <div class="flex items-start justify-between gap-3"><div><h2 class="font-bold text-slate-900">#<?= e($order['order_number']) ?></h2><p class="text-xs text-slate-500"><?= e($order['customer_name']) ?> · <?= e($order['customer_phone']) ?></p></div><span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase <?= $order['order_status'] === 'delivered' ? 'bg-emerald-50 text-emerald-700' : 'bg-indigo-50 text-indigo-700' ?>"><?= e($order['order_status']) ?></span></div>
            <p class="text-xs leading-5 text-slate-600"><?= e($order['address_line1'] ?? '') ?> <?= e($order['address_line2'] ?? '') ?><br><?= e($order['city'] ?? '') ?>, <?= e($order['state'] ?? '') ?> <?= e($order['postal_code'] ?? '') ?></p>
            <?php if ($order['order_status'] === 'shipped'): ?>
                <?php $codPaymentReady = $order['payment_method'] !== 'cod' || $order['payment_status'] === 'paid'; ?>
                <?php if (!$codPaymentReady): ?>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 space-y-3">
                    <p class="text-xs font-bold text-amber-900">COD collection required: <?= format_currency((float) $order['total_amount']) ?></p>
                    <form method="POST" action="<?= url('/delivery/complete.php') ?>" class="flex flex-wrap items-end gap-2">
                        <?= csrf_field() ?><input type="hidden" name="action" value="collect_cash"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <div><label class="mb-1 block text-[11px] font-bold text-amber-900">Cash received</label><input name="amount" required inputmode="decimal" value="<?= e(number_format((float) $order['total_amount'], 2, '.', '')) ?>" class="w-32 rounded-lg border border-amber-300 px-2 py-1.5 text-sm"></div>
                        <button class="rounded-lg bg-amber-600 px-3 py-2 text-xs font-bold text-white">Record cash</button>
                    </form>
                    <form method="POST" action="<?= url('/delivery/complete.php') ?>" class="flex items-center gap-2">
                        <?= csrf_field() ?><input type="hidden" name="action" value="create_payment_link"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <button class="text-xs font-bold text-blue-700 hover:underline">Create Razorpay payment link</button>
                        <?php if (!empty($order['payment_url'])): ?><a class="text-xs font-bold text-blue-700 underline" target="_blank" rel="noopener" href="<?= e($order['payment_url']) ?>">Open active link</a><?php endif; ?>
                    </form>
                    <p class="text-[11px] text-amber-800">For UPI, wait for Razorpay confirmation before verifying the customer code.</p>
                </div>
                <?php else: ?>
                <p class="text-xs text-slate-500">Ask the customer for the 6-digit code emailed when this order was shipped.</p>
                <form method="POST" action="<?= url('/delivery/complete.php') ?>" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <div><label class="mb-1 block text-xs font-bold text-slate-700" for="delivery-code-<?= (int) $order['id'] ?>">Customer delivery code</label><input id="delivery-code-<?= (int) $order['id'] ?>" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" class="w-44 rounded-xl border border-slate-300 px-3 py-2 text-center text-sm font-bold tracking-[0.25em]"></div>
                    <button class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white hover:bg-indigo-700">Verify code &amp; mark delivered</button>
                </form>
                <form method="POST" action="<?= url('/delivery/complete.php') ?>" class="pt-1"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><button class="text-xs font-bold text-blue-600 hover:underline">Send a new code to customer</button></form>
                <?php endif; ?>
            <?php elseif (!empty($order['confirmed_at'])): ?>
                <p class="text-xs font-semibold text-emerald-700">Delivery code verified and receipt recorded.</p>
            <?php elseif ($order['order_status'] === 'delivered'): ?>
                <form method="POST" action="<?= url('/delivery/complete.php') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><button class="text-xs font-bold text-blue-600 hover:underline">Resend customer confirmation code</button></form>
            <?php else: ?>
                <p class="text-xs font-semibold text-amber-700">Waiting for the store to mark this order as shipped.</p>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
        <?php if (!$orders): ?><p class="rounded-2xl border border-slate-200 bg-white p-8 text-sm text-slate-500 md:col-span-2">No active orders are assigned to you.</p><?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
