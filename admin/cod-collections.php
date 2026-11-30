<?php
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

$collections = db_fetch_all(
    "SELECT cc.*, o.order_number, o.order_status, u.full_name AS customer_name, da.full_name AS delivery_agent_name, ra.full_name AS reconciled_by_name
     FROM cod_collections cc
     JOIN orders o ON o.id = cc.order_id
     JOIN users u ON u.id = o.user_id
     LEFT JOIN users da ON da.id = cc.delivery_agent_id
     LEFT JOIN users ra ON ra.id = cc.reconciled_by
     ORDER BY FIELD(cc.collection_status, 'verified', 'collected', 'pending', 'reconciled', 'failed'), cc.updated_at DESC"
);
?>
<main id="adminMainContent" class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
    <div class="mb-6"><h1 class="text-2xl font-black text-slate-900">COD Collections</h1><p class="mt-1 text-sm text-slate-500">Cash and Razorpay doorstep payments recorded by delivery agents.</p></div>
    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Order</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Agent</th><th class="px-4 py-3">Method</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead><tbody class="divide-y divide-slate-100">
        <?php foreach ($collections as $collection): ?>
            <tr><td class="px-4 py-3 font-bold text-slate-800">#<?= e($collection['order_number']) ?></td><td class="px-4 py-3"><?= e($collection['customer_name']) ?></td><td class="px-4 py-3"><?= e($collection['delivery_agent_name'] ?? '—') ?></td><td class="px-4 py-3 capitalize"><?= e(str_replace('_', ' ', $collection['collection_method'])) ?></td><td class="px-4 py-3 font-semibold"><?= format_currency((float) $collection['amount']) ?></td><td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-slate-700"><?= e(ucfirst($collection['collection_status'])) ?></span></td><td class="px-4 py-3 text-right"><?php if ($collection['collection_method'] === 'cash' && $collection['collection_status'] === 'verified'): ?><form method="POST"><?= csrf_field() ?><input type="hidden" name="collection_id" value="<?= (int) $collection['id'] ?>"><button class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white">Reconcile cash</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$collections): ?><tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No COD collections yet.</td></tr><?php endif; ?>
        </tbody></table>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
