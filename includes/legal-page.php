<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

session_init();
require_once __DIR__ . '/legal-policies.php';

$policies = legal_policies();
$policy = $policies[$legalPolicyKey] ?? null;
if ($policy === null) {
    http_response_code(404);
    exit('Policy not found.');
}

$locale = current_language();
$copy = $policy[$locale] ?? $policy['en'];
$pageTitle = $copy['title'];
$metaDescription = $copy['intro'];
$canonicalUrl = $policy['path'];
$robotsMeta = 'index, follow';

require __DIR__ . '/header.php';
?>

<main id="main-content" class="min-h-screen bg-slate-50 py-8 sm:py-12">
    <div class="mx-auto w-full max-w-5xl px-4 sm:px-6 lg:px-8">
        <nav aria-label="<?= e($locale === 'mr' ? 'कायदेशीर धोरणे' : 'Legal policies') ?>" class="mb-6 flex flex-wrap gap-2">
            <?php foreach ($policies as $key => $item): ?>
                <?php $itemCopy = $item[$locale] ?? $item['en']; ?>
                <a href="<?= e(url($item['path'])) ?>" class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-bold transition <?= $key === $legalPolicyKey ? 'border-blue-600 bg-blue-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700' ?>">
                    <i data-lucide="<?= e($item['icon']) ?>" class="h-3.5 w-3.5"></i>
                    <?= e($itemCopy['title']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <header class="bg-gradient-to-br from-slate-950 via-blue-950 to-indigo-950 px-6 py-9 text-white sm:px-10 sm:py-12">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/10 ring-1 ring-white/20">
                        <i data-lucide="<?= e($policy['icon']) ?>" class="h-6 w-6 text-blue-200"></i>
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-extrabold uppercase tracking-[0.18em] text-blue-200"><?= e($locale === 'mr' ? 'कायदेशीर माहिती' : 'Legal information') ?></p>
                        <h1 class="text-3xl font-black tracking-tight sm:text-4xl"><?= e($copy['title']) ?></h1>
                        <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-200 sm:text-base"><?= e($copy['intro']) ?></p>
                    </div>
                </div>
                <p class="mt-7 inline-flex rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-semibold text-slate-100">
                    <?= e($locale === 'mr' ? 'प्रभावी तारीख: 16 डिसेंबर 2026' : 'Effective date: 16 December 2026') ?>
                </p>
            </header>

            <div class="px-6 py-8 sm:px-10 sm:py-10">
                <?php foreach ($copy['sections'] as $index => [$heading, $blocks]): ?>
                    <section class="<?= $index > 0 ? 'mt-9 border-t border-slate-100 pt-9' : '' ?>">
                        <h2 class="text-lg font-extrabold text-slate-900 sm:text-xl"><span class="mr-2 text-blue-600"><?= $index + 1 ?>.</span><?= e($heading) ?></h2>
                        <div class="mt-3 space-y-3 text-sm leading-7 text-slate-600 sm:text-[15px]">
                            <?php foreach ($blocks as $block): ?>
                                <?php if (is_array($block)): ?>
                                    <ul class="space-y-2 pl-5 marker:text-blue-600" role="list">
                                        <?php foreach ($block as $point): ?>
                                            <li class="pl-1"><?= e($point) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p><?= e($block) ?></p>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>

                <section class="mt-9 border-t border-slate-100 pt-9">
                    <h2 class="text-lg font-extrabold text-slate-900 sm:text-xl"><span class="mr-2 text-blue-600"><?= count($copy['sections']) + 1 ?>.</span><?= e($locale === 'mr' ? 'आमच्याशी संपर्क करा' : 'Contact Us') ?></h2>
                    <p class="mt-3 text-sm leading-7 text-slate-600 sm:text-[15px]"><?= e($locale === 'mr' ? 'या धोरणाबद्दल प्रश्न, तक्रार किंवा चिंता असल्यास आमच्याशी संपर्क करा:' : 'For questions, complaints, or concerns regarding this policy, please contact us:') ?></p>
                    <dl class="mt-4 grid gap-3 rounded-2xl bg-slate-50 p-5 text-sm sm:grid-cols-2">
                        <div><dt class="font-bold text-slate-500"><?= e($locale === 'mr' ? 'व्यवसायाचे नाव' : 'Business name') ?></dt><dd class="mt-0.5 font-semibold text-slate-800">Adkine Mobile Shop &amp; Repairing Center</dd></div>
                        <div><dt class="font-bold text-slate-500"><?= e($locale === 'mr' ? 'ईमेल' : 'Email') ?></dt><dd class="mt-0.5 font-semibold text-slate-800"><a class="text-blue-700 hover:underline" href="mailto:<?= e(setting('site_email', 'support@mobileshop.com')) ?>"><?= e(setting('site_email', 'support@mobileshop.com')) ?></a></dd></div>
                        <div><dt class="font-bold text-slate-500"><?= e($locale === 'mr' ? 'फोन' : 'Phone') ?></dt><dd class="mt-0.5 font-semibold text-slate-800"><?= e(setting('site_phone', '+91 98765 43210')) ?></dd></div>
                        <div><dt class="font-bold text-slate-500"><?= e($locale === 'mr' ? 'पत्ता' : 'Address') ?></dt><dd class="mt-0.5 font-semibold text-slate-800"><?= e(setting('store_address', 'Maharashtra, India')) ?></dd></div>
                    </dl>
                </section>
            </div>
        </article>
    </div>
</main>

<?php require __DIR__ . '/footer.php'; ?>
