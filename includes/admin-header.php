<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

session_init();
require_role('admin', 'manager');

$lowCount = (int)(db_fetch_value("SELECT COUNT(*) FROM inventory WHERE current_stock <= min_stock_threshold") ?? 0);
?>
<!DOCTYPE html>
<html lang="<?= e(current_language()) ?>" class="h-full bg-slate-100">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' | Admin ERP' : 'Admin ERP Dashboard | ' . e(setting('site_name', 'Apex Mobile Hub')) ?></title>
    
    <link rel="stylesheet" href="<?= e(asset('/public/assets/app.css')) ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="<?= e(asset('/public/assets/lucide.min.js')) ?>"></script>
    <!-- Resource Hints -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="dns-prefetch" href="https://cdn.jsdelivr.net">
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"></noscript>
    
    <style>
        body { font-family: 'Plus Jakarta Sans', 'Noto Sans Devanagari', sans-serif; -webkit-tap-highlight-color: transparent; }
        html, body { overflow-x: hidden; }

        /* Prevent iOS Safari 100%+ auto-zoom on input focus when font-size < 16px */
        @media screen and (max-width: 768px) {
            input, select, textarea {
                font-size: 16px !important;
            }
        }
        .touch-scroll {
            -webkit-overflow-scrolling: touch;
        }
        html { scrollbar-color: #cbd5e1 #f1f5f9; scrollbar-width: thin; }
        *::-webkit-scrollbar { width: 6px; height: 6px; }
        *::-webkit-scrollbar-track { background: #f1f5f9; }
        *::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
        *::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        /* Ultra-thin white sidebar scrollbar */
        #adminSidebar,
        .admin-sidebar-scroll {
            scrollbar-color: #cbd5e1 transparent;
            scrollbar-width: thin;
        }
        #adminSidebar::-webkit-scrollbar,
        .admin-sidebar-scroll::-webkit-scrollbar {
            width: 4px;
            height: 4px;
        }
        #adminSidebar::-webkit-scrollbar-track,
        .admin-sidebar-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        #adminSidebar::-webkit-scrollbar-thumb,
        .admin-sidebar-scroll::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 999px;
        }
        #adminSidebar:hover::-webkit-scrollbar-thumb,
        .admin-sidebar-scroll:hover::-webkit-scrollbar-thumb {
            background: #cbd5e1;
        }

        /* White ERP Sidebar Theme */
        #adminSidebar {
            background: #ffffff;
            color: #1e293b;
            border-right: 1px solid #e2e8f0;
            box-shadow: 2px 0 12px rgba(15, 23, 42, 0.03);
            width: 18rem;
            min-width: 18rem;
            will-change: width, transform;
            transition: transform 240ms cubic-bezier(0.4, 0, 0.2, 1), width 240ms cubic-bezier(0.4, 0, 0.2, 1), min-width 240ms cubic-bezier(0.4, 0, 0.2, 1);
        }
        .admin-sidebar-header {
            background: #ffffff;
            border-bottom: 1px solid #f1f5f9;
        }
        .admin-sidebar-footer {
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
        }
        .admin-nav-group-title {
            padding: 0 12px;
            margin-bottom: 6px;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #94a3b8;
            white-space: nowrap;
            overflow: hidden;
            transition: opacity 180ms ease;
        }
        .admin-nav-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            text-decoration: none;
            white-space: nowrap;
            overflow: hidden;
            transition: background-color 150ms ease, color 150ms ease, padding 220ms ease;
        }
        .admin-nav-link:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .admin-nav-link.is-active {
            background: #eef2ff;
            color: #1e293b;
            font-weight: 700;
        }
        .admin-nav-link.is-pos {
            color: #1e293b;
            background: #f8fafc;
        }
        .admin-nav-link.is-pos:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .admin-nav-link i,
        .admin-nav-link svg {
            width: 17px;
            height: 17px;
            color: #1e293b;
            flex-shrink: 0;
        }
        .admin-nav-label {
            transition: opacity 160ms ease;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .admin-dashboard { animation: dashboardReveal 260ms ease-out both; }
        .admin-dashboard > .grid > div,
        .admin-dashboard > .grid > section { border-color: #dce4ee; transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease; }
        .admin-dashboard > .grid > div:hover,
        .admin-dashboard > .grid > section:hover { transform: translateY(-2px); border-color: #c5d2e0; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.07); }
        @keyframes dashboardReveal { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

        @media (min-width: 1024px) {
            #adminSidebar.sidebar-collapsed {
                width: 70px !important;
                min-width: 70px !important;
                max-width: 70px !important;
            }
            #adminSidebar.sidebar-collapsed .admin-sidebar-scroll {
                padding-left: 8px !important;
                padding-right: 8px !important;
            }
            #adminSidebar.sidebar-collapsed .admin-sidebar-header {
                padding-left: 6px !important;
                padding-right: 6px !important;
                justify-content: center !important;
                gap: 4px !important;
            }
            #adminSidebar.sidebar-collapsed .admin-brand-text,
            #adminSidebar.sidebar-collapsed .admin-nav-group-title,
            #adminSidebar.sidebar-collapsed .admin-nav-label,
            #adminSidebar.sidebar-collapsed .admin-nav-badge,
            #adminSidebar.sidebar-collapsed #adminProfileText,
            #adminSidebar.sidebar-collapsed .admin-logout-form {
                display: none !important;
            }
            #adminSidebar.sidebar-collapsed .admin-brand-logo {
                display: none !important;
            }
            #adminSidebar.sidebar-collapsed .admin-nav-link {
                justify-content: center !important;
                padding: 10px 0 !important;
                gap: 0 !important;
            }
            #adminSidebar.sidebar-collapsed .admin-sidebar-footer {
                justify-content: center !important;
                padding: 12px 0 !important;
            }
        }
        :focus-visible {
            outline: 2px solid #2563eb !important;
            outline-offset: 2px !important;
        }

        @media (prefers-reduced-motion: reduce) {
            *, ::before, ::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body class="h-full flex overflow-hidden text-slate-800 antialiased">

    <!-- WCAG 2.2 Skip to Main Content Link -->
    <a href="#adminMainContent" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[99999] focus:px-4 focus:py-2.5 focus:bg-blue-600 focus:text-white focus:font-bold focus:text-xs focus:rounded-xl focus:shadow-2xl focus:outline-none focus:ring-4 focus:ring-white">
        Skip to admin content
    </a>

    <!-- Mobile Sidebar Backdrop -->
    <div id="mobileSidebarBackdrop" class="fixed inset-0 bg-slate-900/60 z-40 lg:hidden hidden" onclick="toggleSidebar()"></div>

    <?php
    $currentAdminPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
    $navActive = static fn(string ...$files): string => in_array($currentAdminPage, $files, true) ? ' is-active' : '';
    ?>
    <!-- Sidebar Navigation (White Theme) -->
    <aside id="adminSidebar" class="fixed inset-y-0 left-0 z-50 flex flex-col lg:static lg:translate-x-0 -translate-x-full">
        <!-- Brand Header -->
        <div class="admin-sidebar-header h-16 flex items-center justify-between px-4 shrink-0">
            <a href="<?= url('/admin/index.php') ?>" class="admin-brand-logo flex items-center gap-2.5 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-blue-600 to-indigo-600 flex items-center justify-center text-white font-black text-sm shadow-xs shrink-0">
                    A
                </div>
                <div class="admin-brand-text min-w-0">
                    <span class="text-sm font-black text-slate-900 tracking-tight">ADKINE <span class="text-indigo-600">ERP</span></span>
                    <span class="block text-[10px] uppercase tracking-wider text-slate-400 -mt-0.5">Control Center</span>
                </div>
            </a>
            <button type="button" id="sidebarInnerToggle" onclick="toggleSidebar()" class="p-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-800 hover:bg-slate-100 transition shrink-0" title="Close Sidebar" aria-label="Open or close sidebar">
                <i data-lucide="chevrons-left" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Navigation Links Scrollable -->
        <div class="admin-sidebar-scroll flex-1 overflow-y-auto px-3.5 py-4 space-y-5">
            <!-- Group 1: Overview -->
            <div>
                <div class="admin-nav-group-title">Overview</div>
                <nav class="space-y-1">
                    <a href="<?= url('/admin/index.php') ?>" title="Dashboard" class="admin-nav-link<?= $navActive('index.php') ?>">
                        <i data-lucide="layout-dashboard"></i>
                        <span class="admin-nav-label">Dashboard</span>
                    </a>
                    <a href="<?= url('/admin/pos.php') ?>" title="POS Cash Register" class="admin-nav-link is-pos<?= $navActive('pos.php') ?>">
                        <i data-lucide="calculator"></i>
                        <span class="admin-nav-label">POS Cash Register</span>
                        <span class="admin-nav-badge ml-auto px-1.5 py-0.5 bg-slate-200 text-slate-800 text-[10px] font-bold rounded">Quick</span>
                    </a>
                </nav>
            </div>

            <!-- Group 2: Catalog & Stocks -->
            <div>
                <div class="admin-nav-group-title">Catalog &amp; Stocks</div>
                <nav class="space-y-1">
                    <a href="<?= url('/admin/products.php') ?>" title="Products & Variants" class="admin-nav-link<?= $navActive('products.php', 'product-create.php', 'product-edit.php') ?>">
                        <i data-lucide="package"></i>
                        <span class="admin-nav-label">Products &amp; Variants</span>
                    </a>
                    <a href="<?= url('/admin/categories.php') ?>" title="Categories" class="admin-nav-link<?= $navActive('categories.php') ?>">
                        <i data-lucide="grid"></i>
                        <span class="admin-nav-label">Categories</span>
                    </a>
                    <a href="<?= url('/admin/brands.php') ?>" title="Brands" class="admin-nav-link<?= $navActive('brands.php') ?>">
                        <i data-lucide="tag"></i>
                        <span class="admin-nav-label">Brands</span>
                    </a>
                    <a href="<?= url('/admin/inventory.php') ?>" title="Inventory Levels" class="admin-nav-link<?= $navActive('inventory.php', 'inventory-low-stock.php', 'inventory-movements.php') ?>">
                        <i data-lucide="boxes"></i>
                        <span class="admin-nav-label">Inventory Levels</span>
                    </a>
                    <a href="<?= url('/admin/suppliers.php') ?>" title="Suppliers" class="admin-nav-link<?= $navActive('suppliers.php') ?>">
                        <i data-lucide="truck"></i>
                        <span class="admin-nav-label">Suppliers</span>
                    </a>
                    <a href="<?= url('/admin/purchases.php') ?>" title="Purchases (Stock-In)" class="admin-nav-link<?= $navActive('purchases.php', 'purchase-create.php', 'purchase-detail.php') ?>">
                        <i data-lucide="shopping-cart"></i>
                        <span class="admin-nav-label">Purchases (Stock-In)</span>
                    </a>
                </nav>
            </div>

            <!-- Group 3: Sales & Operations -->
            <div>
                <div class="admin-nav-group-title">Sales &amp; Operations</div>
                <nav class="space-y-1">
                    <a href="<?= url('/admin/orders.php') ?>" title="Customer Orders" class="admin-nav-link<?= $navActive('orders.php', 'order-detail.php') ?>">
                        <i data-lucide="shopping-bag"></i>
                        <span class="admin-nav-label">Customer Orders</span>
                    </a>
                    <a href="<?= url('/admin/repairs.php') ?>" title="Mobile Repairs" class="admin-nav-link<?= $navActive('repairs.php', 'repair-detail.php') ?>">
                        <i data-lucide="wrench"></i>
                        <span class="admin-nav-label">Mobile Repairs</span>
                    </a>
                    <a href="<?= url('/admin/invoices.php') ?>" title="Invoices & Billing" class="admin-nav-link<?= $navActive('invoices.php', 'invoice-view.php') ?>">
                        <i data-lucide="file-text"></i>
                        <span class="admin-nav-label">Invoices &amp; Billing</span>
                    </a>
                </nav>
            </div>

            <!-- Group 4: Finance & Analytics -->
            <div>
                <div class="admin-nav-group-title">Finance &amp; Analytics</div>
                <nav class="space-y-1">
                    <a href="<?= url('/admin/reports.php') ?>" title="Reports & Analytics" class="admin-nav-link<?= $navActive('reports.php') ?>">
                        <i data-lucide="bar-chart-3"></i>
                        <span class="admin-nav-label">Reports &amp; Analytics</span>
                    </a>
                    <a href="<?= url('/admin/expenses.php') ?>" title="Store Expenses" class="admin-nav-link<?= $navActive('expenses.php') ?>">
                        <i data-lucide="receipt"></i>
                        <span class="admin-nav-label">Store Expenses</span>
                    </a>
                    <a href="<?= url('/admin/coupons.php') ?>" title="Coupons & Promos" class="admin-nav-link<?= $navActive('coupons.php') ?>">
                        <i data-lucide="percent"></i>
                        <span class="admin-nav-label">Coupons &amp; Promos</span>
                    </a>
                    <a href="<?= url('/admin/refunds.php') ?>" title="Refunds & Returns" class="admin-nav-link<?= $navActive('refunds.php') ?>">
                        <i data-lucide="rotate-ccw"></i>
                        <span class="admin-nav-label">Refunds &amp; Returns</span>
                    </a>
                    <a href="<?= url('/admin/cod-collections.php') ?>" title="COD Collections" class="admin-nav-link<?= $navActive('cod-collections.php') ?>">
                        <i data-lucide="banknote"></i>
                        <span class="admin-nav-label">COD Collections</span>
                    </a>
                </nav>
            </div>

            <!-- Group 5: Administration -->
            <div>
                <div class="admin-nav-group-title">Administration</div>
                <nav class="space-y-1">
                    <a href="<?= url('/admin/customers.php') ?>" title="Customers CRM" class="admin-nav-link<?= $navActive('customers.php', 'customer-detail.php') ?>">
                        <i data-lucide="users"></i>
                        <span class="admin-nav-label">Customers CRM</span>
                    </a>
                    <a href="<?= url('/admin/staff.php') ?>" title="Staff & Roles" class="admin-nav-link<?= $navActive('staff.php', 'staff-create.php', 'staff-edit.php') ?>">
                        <i data-lucide="shield"></i>
                        <span class="admin-nav-label">Staff &amp; Roles</span>
                    </a>
                    <a href="<?= url('/admin/settings.php') ?>" title="Store Settings" class="admin-nav-link<?= $navActive('settings.php') ?>">
                        <i data-lucide="settings"></i>
                        <span class="admin-nav-label">Store Settings</span>
                    </a>
                </nav>
            </div>
        </div>

        <!-- Sidebar Footer -->
        <div class="admin-sidebar-footer p-3.5 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white font-bold text-xs flex items-center justify-center shrink-0">
                    <?= strtoupper(substr(auth()['full_name'] ?? 'A', 0, 1)) ?>
                </div>
                <div class="min-w-0" id="adminProfileText">
                    <p class="text-sm font-bold text-slate-900 truncate"><?= e(auth()['full_name'] ?? 'Staff') ?></p>
                    <p class="text-xs text-slate-500 capitalize truncate"><?= e(auth()['role_slug'] ?? 'Admin') ?></p>
                </div>
            </div>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <!-- Top App Bar -->
        <header class="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-4 sm:px-6 z-20 shrink-0">
            <div class="flex items-center gap-2">
                <button type="button" onclick="toggleSidebar()" class="lg:hidden p-2 rounded-xl border border-slate-200 bg-white text-slate-800 hover:bg-slate-50 transition" title="Open / Close Menu" aria-label="Open or close menu">
                    <i data-lucide="menu" class="w-4 h-4"></i>
                </button>
                <button type="button" id="desktopSidebarToggle" onclick="toggleDesktopSidebar()" class="hidden lg:inline-flex items-center justify-center p-2 rounded-xl border border-slate-200 bg-white text-slate-800 hover:bg-slate-50 transition" title="Collapse / Expand Sidebar" aria-label="Collapse or expand sidebar">
                    <i data-lucide="panel-left-close" class="w-4 h-4"></i>
                </button>
                <div class="text-xs text-slate-500 font-medium hidden sm:block ml-1">
                    ERP Session &bull; <?= date('l, d F Y') ?>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <?= language_switcher('hidden sm:flex items-center gap-1 border border-slate-200 rounded-lg p-0.5') ?>
                <a href="<?= url('/index.php') ?>" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition">
                    <i data-lucide="external-link" class="w-3.5 h-3.5 text-slate-400"></i>
                    <span>Storefront</span>
                </a>

                <a href="<?= url('/admin/pos.php') ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition">
                    <i data-lucide="calculator" class="w-3.5 h-3.5"></i>
                    <span>POS Terminal</span>
                </a>

                <form action="<?= url('/logout.php') ?>" method="POST" class="inline-flex">
                    <?= csrf_field() ?>
                    <button type="submit" title="Logout" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                        <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                        <span class="hidden sm:inline">Logout</span>
                    </button>
                </form>

                <a href="<?= url('/admin/inventory-low-stock.php') ?>" class="relative p-2 rounded-xl text-slate-500 hover:bg-slate-100 transition" title="Low Stock Alerts">
                    <i data-lucide="bell" class="w-5 h-5"></i>
                    <?php if ($lowCount > 0): ?>
                        <span class="absolute top-1 right-1 w-4 h-4 bg-rose-600 text-white text-[9px] font-bold rounded-full flex items-center justify-center">
                            <?= $lowCount ?>
                        </span>
                    <?php endif; ?>
                </a>
            </div>
        </header>

        <!-- Flash Alerts (React-style Toast) -->
        <?php require __DIR__ . '/toast.php'; ?>

        <!-- Page Dynamic Body -->
        <main id="adminMainContent" tabindex="-1" class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8 focus:outline-none">
