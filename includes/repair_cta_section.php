<?php
/* Repair CTA Section */
?>
<section class="py-14 bg-white border-t border-slate-200">
    <div class="px-6">

        <!-- Section Heading -->
        <div class="text-center mb-10">
            <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Device Repair</span>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight mt-1">We Fix Your Phone Fast</h2>
            <p class="text-sm text-slate-500 mt-2 max-w-xl mx-auto">
                Genuine parts, certified technicians, and a 90-day warranty on every repair.
            </p>
        </div>

        <!-- 4 Repair Types -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-10">

            <a href="<?= url('/repair-book.php?issue=screen_damage') ?>" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-slate-200 hover:border-blue-300 hover:shadow-md transition text-center group">
                <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center text-blue-500 group-hover:bg-blue-100 transition">
                    <i data-lucide="smartphone" class="w-6 h-6"></i>
                </div>
                <div class="font-bold text-sm text-slate-800">Screen Repair</div>
                <div class="text-[11px] text-slate-400">Glass, Touch, OLED · ~45 min</div>
            </a>

            <a href="<?= url('/repair-book.php?issue=battery_replacement') ?>" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-slate-200 hover:border-emerald-300 hover:shadow-md transition text-center group">
                <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-500 group-hover:bg-emerald-100 transition">
                    <i data-lucide="battery-charging" class="w-6 h-6"></i>
                </div>
                <div class="font-bold text-sm text-slate-800">Battery Replace</div>
                <div class="text-[11px] text-slate-400">OEM Cell, Fast Drain · ~30 min</div>
            </a>

            <a href="<?= url('/repair-book.php?issue=charging_port') ?>" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-slate-200 hover:border-amber-300 hover:shadow-md transition text-center group">
                <div class="w-12 h-12 rounded-xl bg-amber-50 flex items-center justify-center text-amber-500 group-hover:bg-amber-100 transition">
                    <i data-lucide="zap" class="w-6 h-6"></i>
                </div>
                <div class="font-bold text-sm text-slate-800">Charging Port</div>
                <div class="text-[11px] text-slate-400">Loose pin, Slow charge · ~40 min</div>
            </a>

            <a href="<?= url('/repair-book.php?issue=water_damage') ?>" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-slate-200 hover:border-purple-300 hover:shadow-md transition text-center group">
                <div class="w-12 h-12 rounded-xl bg-purple-50 flex items-center justify-center text-purple-500 group-hover:bg-purple-100 transition">
                    <i data-lucide="droplets" class="w-6 h-6"></i>
                </div>
                <div class="font-bold text-sm text-slate-800">Water Damage</div>
                <div class="text-[11px] text-slate-400">Ultrasonic wash & micro-solder</div>
            </a>

        </div>

        <!-- Trust Badges Row -->
        <div class="flex flex-wrap justify-center gap-4 mb-10">
            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-slate-50 border border-slate-200 text-slate-600 text-xs font-semibold">
                <i data-lucide="shield-check" class="w-4 h-4 text-emerald-500"></i> 90-Day Warranty
            </span>
            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-slate-50 border border-slate-200 text-slate-600 text-xs font-semibold">
                <i data-lucide="cpu" class="w-4 h-4 text-blue-500"></i> 100% OEM Parts
            </span>
            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-slate-50 border border-slate-200 text-slate-600 text-xs font-semibold">
                <i data-lucide="zap" class="w-4 h-4 text-amber-500"></i> 45-Min Express
            </span>
            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-slate-50 border border-slate-200 text-slate-600 text-xs font-semibold">
                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-500"></i> No Fix, No Fee
            </span>
        </div>

        <!-- CTA Buttons -->
        <div class="flex flex-wrap justify-center gap-3">
            <a href="<?= url('/repair-book.php') ?>" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm transition">
                <i data-lucide="calendar" class="w-4 h-4"></i>
                Book a Repair
            </a>
            <a href="<?= url('/repair-track.php') ?>" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl border border-slate-200 hover:border-slate-300 bg-white text-slate-700 hover:text-slate-900 font-bold text-sm transition">
                <i data-lucide="search" class="w-4 h-4"></i>
                Track My Repair
            </a>
            <?php if ($sitePhone = setting('site_phone')): ?>
                <a href="tel:<?= preg_replace('/\s+/', '', $sitePhone) ?>" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl border border-slate-200 hover:border-slate-300 bg-white text-slate-700 font-bold text-sm transition">
                    <i data-lucide="phone-call" class="w-4 h-4 text-blue-500"></i>
                    <?= e($sitePhone) ?>
                </a>
            <?php endif; ?>
        </div>

    </div>
</section>
