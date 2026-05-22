<?php
require_once __DIR__ . '/auth.php';

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function public_route_path(string $path): string {
    $path = parse_url($path, PHP_URL_PATH) ?: $path;
    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#^.*?/public/#', '', $path);
    return ltrim($path, '/');
}

function public_base_url(): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($script === '') {
        return '/public';
    }

    if (preg_match('#^(.*?/public)(?:/.*)?$#', $script, $m)) {
        return rtrim($m[1], '/');
    }

    $dir = str_replace('\\', '/', dirname($script));
    if ($dir === '\\' || $dir === '.') {
        return '';
    }
    return rtrim($dir, '/');
}

function app_url(string $path = ''): string {
    $base = rtrim(public_base_url(), '/');
    $path = ltrim($path, '/');
    return $path === '' ? ($base === '' ? '/' : $base) : (($base === '' ? '' : $base) . '/' . $path);
}

function nav_icon(string $file): string {
    switch ($file) {
        case 'dashboard.php':
        case 'admin_dashboard.php':
        case 'staff_panel.php':
        case 'client_dashboard.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13h8V3H3v10zm10 8h8V3h-8v18zM3 21h8v-6H3v6z"/></svg>';
        case 'users.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M23 21v-2a4 4 0 00-3-3.87"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 3.13a4 4 0 010 7.75"/></svg>';
        case 'branches.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01"/></svg>';
        case 'landing_content.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 9h10M7 13h6"/></svg>';
        case 'products.php':
        case 'suppliers.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7L12 3 4 7l8 4 8-4z"/><path stroke-linecap="round" stroke-linejoin="round" d="M4 7v10l8 4 8-4V7"/></svg>';
        case 'inventory.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 12h18M3 17h18"/></svg>';
        case 'customization.php':
        case 'customer_canvasing.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.1 2.1 0 113 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>';
        case 'orders.php':
        case 'reports.php':
        case 'cashier_sales.php':
        case 'cashier_purchases.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 14l4-4 3 3 5-6"/></svg>';
        case 'pos.php':
        case 'cashier_hold_items.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4"/></svg>';
        case 'shop.php':
        case 'cart.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 6L5 3H3"/></svg>';
        case 'my_orders.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 11l3 3L22 4"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>';
        case 'profile.php':
        case 'profile_settings.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M4 21a8 8 0 0116 0"/></svg>';
        case 'audit_logs.php':
        case 'error_logs.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 11l3 3L22 4"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>';
        case 'system_settings.php':
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 11-2.83 2.83l-.06-.06A1.65 1.65 0 0015 19.4a1.65 1.65 0 00-1 .6 1.65 1.65 0 01-2 0 1.65 1.65 0 00-1-.6 1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 11-2.83-2.83l.06-.06A1.65 1.65 0 004.6 15a1.65 1.65 0 00-.6-1 1.65 1.65 0 010-2 1.65 1.65 0 00.6-1 1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06A1.65 1.65 0 009 4.6c.38-.06.73-.26 1-.6a1.65 1.65 0 012 0c.27.34.62.54 1 .6.65.1 1.3-.12 1.82-.33l.06-.06a2 2 0 112.83 2.83l-.06.06c-.21.52-.43 1.17-.33 1.82.06.38.26.73.6 1a1.65 1.65 0 010 2c-.34.27-.54.62-.6 1z"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/></svg>';
    }
}

function render_header(string $title): void {
    $user = current_user();
    $currentRoute = public_route_path($_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? ''));

    // Security headers — sent before any output
    if (!headers_sent()) {
        // CSP: allow scripts/styles from self + Tailwind CDN + Google Fonts
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self'; frame-ancestors 'none';");
        header("X-Frame-Options: DENY");
        header("X-Content-Type-Options: nosniff");
        header("Referrer-Policy: strict-origin-when-cross-origin");
        header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
    }
    $dashboardFile = 'dashboard.php';
    $salesViewLabel = ($user && $user['role'] === 'cashier') ? 'Sales History' : 'Sales View';
    if ($user) {
        if ($user['role'] === 'super_admin' || $user['role'] === 'admin') {
            $dashboardFile = 'admin/index.php';
        } elseif ($user['role'] === 'staff') {
            $dashboardFile = 'staff/index.php';
        } elseif ($user['role'] === 'client') {
            $dashboardFile = 'client/index.php';
        } elseif ($user['role'] === 'cashier') {
            $dashboardFile = 'cashier/index.php';
        }
    }
    $navGroups = [
        'Admin' => [
            ['file' => $dashboardFile, 'label' => 'Dashboard', 'roles' => ['super_admin', 'admin', 'staff', 'cashier']],
            ['file' => 'admin/users.php', 'label' => 'Accounts', 'roles' => ['super_admin', 'admin']],
            ['file' => 'admin/branches.php', 'label' => 'Branch', 'roles' => ['super_admin', 'admin']],
            ['file' => 'admin/products.php', 'label' => 'Products', 'roles' => ['super_admin', 'admin']],
            ['file' => 'staff/orders.php', 'label' => 'Orders', 'roles' => ['super_admin', 'admin', 'staff']],
            ['file' => 'staff/customization.php', 'label' => 'Custom Orders', 'roles' => ['super_admin', 'admin', 'staff']],
            ['file' => 'admin/landing_content.php', 'label' => 'Landing Page', 'roles' => ['super_admin']],
            ['file' => 'admin/product_requests.php', 'label' => 'Pending Approvals', 'roles' => ['super_admin']],
            ['file' => 'admin/inventory.php', 'label' => 'Active Orders', 'roles' => ['super_admin', 'admin']],
            ['file' => 'admin/reports.php', 'label' => 'Sales Reports', 'roles' => ['super_admin', 'admin', 'staff']],
            ['file' => 'admin/audit_logs.php', 'label' => 'Audit Trail', 'roles' => ['super_admin', 'admin', 'staff', 'cashier']],
            ['file' => $user && $user['role'] === 'staff' ? 'staff/session_logs.php' : 'admin/session_logs.php', 'label' => 'Session Logs', 'roles' => ['super_admin', 'admin', 'staff', 'cashier']],
            ['file' => 'admin/system_settings.php', 'label' => 'System Settings', 'roles' => ['super_admin', 'admin']],
        ],
        'Operations' => [
            ['file' => 'staff/products.php?mode=add', 'label' => 'Add Product', 'roles' => ['staff']],
            ['file' => 'staff/products.php?mode=view', 'label' => 'Products', 'roles' => ['staff']],
        ],
        'Cashier' => [
            ['file' => 'cashier/pos.php', 'label' => 'Buy Item', 'roles' => ['cashier']],
            ['file' => 'cashier/cashier_sales.php', 'label' => 'Sales', 'roles' => ['cashier']],
            ['file' => 'cashier/cashier_hold_items.php', 'label' => 'Hold Items', 'roles' => ['cashier']],
            ['file' => 'cashier/cashier_purchases.php', 'label' => 'Purchases', 'roles' => ['cashier']],
            ['file' => 'staff/customization.php', 'label' => 'Custom Orders', 'roles' => ['cashier']],
            ['file' => 'staff/orders.php', 'label' => 'Manage Orders', 'roles' => ['cashier']],
        ],
        'Store' => [
            ['file' => $dashboardFile, 'label' => 'Dashboard', 'roles' => ['client']],
            ['file' => 'client/shop.php', 'label' => 'Shop', 'roles' => ['client']],
            ['file' => 'client/cart.php', 'label' => 'My Cart', 'roles' => ['client']],
            ['file' => 'client/my_orders.php', 'label' => 'My Orders', 'roles' => ['client']],
            ['file' => 'client/customer_canvasing.php', 'label' => 'Custom Order', 'roles' => ['client']],
        ],
    ];

    $visibleNavGroups = [];
    foreach ($navGroups as $groupLabel => $items) {
        $groupItems = [];
        foreach ($items as $item) {
            if ($user && in_array($user['role'], $item['roles'], true)) {
                $groupItems[] = $item;
            }
        }
        if ($groupItems) {
            $visibleNavGroups[] = [
                'label' => $groupLabel,
                'items' => $groupItems,
            ];
        }
    }

    $visibleNavItems = [];
    foreach ($visibleNavGroups as $group) {
        foreach ($group['items'] as $item) {
            $visibleNavItems[] = $item;
        }
    }
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= e($title) ?> - Yangman System</title>
        <link rel="icon" type="image/png" sizes="64x64" href="<?= e(app_url('assets/images/logo.png')) ?>">
        <link rel="shortcut icon" href="<?= e(app_url('assets/images/logo.png')) ?>">
        <link rel="apple-touch-icon" href="<?= e(app_url('assets/images/logo.png')) ?>">
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="<?= e(app_url('assets/style.css')) ?>">
        <style>
          html { scroll-behavior: smooth; }
          *, *::before, *::after { scroll-behavior: inherit; }
          body { overflow-x: hidden; }
          ::-webkit-scrollbar { width: 6px; height: 6px; }
          ::-webkit-scrollbar-track { background: transparent; }
          ::-webkit-scrollbar-thumb { background: rgba(100,116,139,0.35); border-radius: 99px; }
          ::-webkit-scrollbar-thumb:hover { background: rgba(100,116,139,0.6); }


        </style>
    </head>
    <body class="app-shell text-slate-900 min-h-screen">
    <div class="min-h-screen md:flex">
        <?php if ($user): ?>
        <aside class="hidden md:flex md:w-72 md:flex-col md:border-r md:border-cyan-400/10 md:bg-slate-950/80 md:text-slate-100 md:backdrop-blur-xl sticky top-0 h-screen overflow-y-auto">
            <div class="border-b border-white/10 px-6 py-5">
                <div class="flex items-center gap-3">
                    <img src="<?= e(app_url('assets/images/logo.png')) ?>" alt="Yangman" style="width:44px;height:44px;object-fit:contain;border-radius:8px;flex-shrink:0;">
                    <div>
                        <h1 class="text-base font-bold tracking-wide text-white leading-tight">YANGMAN</h1>
                        <p class="text-xs font-medium text-slate-400">
                            <?php
                            $sidebarRole = $user['role'] ?? '';
                            if ($sidebarRole === 'super_admin')  echo 'Super Admin Dashboard';
                            elseif ($sidebarRole === 'admin')    echo 'Admin Dashboard';
                            elseif ($sidebarRole === 'staff')    echo 'Staff Dashboard';
                            elseif ($sidebarRole === 'cashier')  echo 'Cashier Dashboard';
                            elseif ($sidebarRole === 'client')   echo 'Client Dashboard';
                            else                                 echo 'Operations console';
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-6 flex flex-col">
                <div class="flex flex-col">
                    <?php foreach ($visibleNavGroups as $index => $group): ?>
                        <?php 
                        $hideLabel = in_array($group['label'], ['Admin', 'Operations', 'Store', 'Cashier'], true);
                        $marginTop = ($index === 0) ? '' : ($hideLabel ? 'mt-1' : 'mt-6');
                        ?>
                        <div class="<?= $marginTop ?>">
                            <?php if (!$hideLabel): ?>
                                <p class="px-3 pb-3 text-xs font-semibold uppercase tracking-[0.28em] text-slate-500"><?= e($group['label']) ?></p>
                            <?php endif; ?>
                            <div class="space-y-1">
                                <?php foreach ($group['items'] as $item): ?>
                            <?php
                        $itemPath = public_route_path($item['file']);
                        $active = $currentRoute === $itemPath;
                        $itemQuery = parse_url($item['file'], PHP_URL_QUERY) ?: '';
                        if ($active && $itemQuery !== '') {
                            parse_str($itemQuery, $itemQueryParams);
                            foreach ($itemQueryParams as $k => $v) {
                                if (!isset($_GET[$k]) || (string)$_GET[$k] !== (string)$v) {
                                    $active = false;
                                    break;
                                }
                            }
                        }
                        ?>
                        <a href="<?= e(app_url($item['file'])) ?>"
                                    class="group flex items-center gap-3 rounded-xl border px-3 py-2.5 text-sm font-medium transition-all duration-200 <?= $active ? 'border-cyan-400/30 bg-cyan-400/12 text-white shadow-lg shadow-cyan-500/10' : 'border-transparent text-slate-300 hover:border-white/10 hover:bg-white/5 hover:text-white' ?>">
                            <span class="inline-flex h-5 w-5 items-center justify-center flex-shrink-0"><?= nav_icon(basename($itemPath)) ?></span>
                            <span><?= e($item['label']) ?></span>
                        </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php
                    // Render Profile Settings at the very bottom
                    if ($user):
                        $profPath = public_route_path('client/profile_settings.php');
                        $profActive = $currentRoute === $profPath;
                    ?>
                    <div class="mt-1">
                        <div class="space-y-1">
                            <a href="<?= e(app_url('client/profile_settings.php')) ?>"
                               class="group flex items-center gap-3 rounded-xl border px-3 py-2.5 text-sm font-medium transition-all duration-200 <?= $profActive ? 'border-cyan-400/30 bg-cyan-400/12 text-white shadow-lg shadow-cyan-500/10' : 'border-transparent text-slate-300 hover:border-white/10 hover:bg-white/5 hover:text-white' ?>">
                                <span class="inline-flex h-5 w-5 items-center justify-center flex-shrink-0"><?= nav_icon(basename($profPath)) ?></span>
                                <span>Profile Settings</span>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </nav>

        </aside>
        <?php endif; ?>

        <div class="flex min-h-screen min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-40 border-b border-white/10 bg-slate-950/70 backdrop-blur-xl shadow-[0_1px_0_rgba(255,255,255,0.03)]">
                <div class="flex items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
                    <div class="flex items-center gap-4">
                        <?php if ($user): ?>
                        <button id="mobileMenuToggle" type="button" class="inline-flex items-center justify-center rounded-xl border border-cyan-400/20 bg-white/5 px-3 py-2 text-sm font-semibold text-slate-100 transition-all duration-200 hover:border-cyan-300/40 hover:bg-white/10 md:hidden">
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="4" y1="6" x2="20" y2="6"/>
                                <line x1="4" y1="12" x2="20" y2="12"/>
                                <line x1="4" y1="18" x2="20" y2="18"/>
                            </svg>
                        </button>
                        <?php endif; ?>
                        <div>
                            <h2 class="text-lg font-semibold tracking-tight text-white"><?= e($title) ?></h2>
                            <?php if ($user): ?>
                            <p class="text-sm font-medium text-slate-400">Welcome, <?= e($user['name']) ?> <span class="text-cyan-300">•</span> <span class="text-cyan-300"><?= ucfirst(e($user['role'])) ?></span></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($user): ?>
                    <div class="flex items-center gap-2 sm:gap-3">
                        <button id="logoutBtn" type="button" class="inline-flex items-center gap-2 rounded-xl border border-cyan-400/20 bg-white/5 px-3 py-2 text-sm font-semibold text-slate-100 transition-all duration-200 hover:border-cyan-300/40 hover:bg-white/10">
                            <span class="inline-flex h-4 w-4 items-center justify-center">
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 17l5-5-5-5"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12H9"/></svg>
                            </span>
                            <span>Logout</span>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($user): ?>
                <nav id="mobileNav" class="hidden border-t border-white/10 bg-slate-950/95 px-4 py-3 backdrop-blur-xl md:hidden">
                    <div class="space-y-4">
                        <?php foreach ($visibleNavGroups as $group): ?>
                            <?php $compact = in_array($group['label'], ['Admin', 'Operations', 'Store'], true) ? 'compact-group' : ''; ?>
                            <div class="<?= $compact ?>">
                                <?php if (!in_array($group['label'], ['Admin', 'Operations', 'Store'], true)): ?>
                                <p class="px-3 pb-2 text-xs font-semibold uppercase tracking-[0.28em] text-slate-500"><?= e($group['label']) ?></p>
                                <?php endif; ?>
                                <div class="grid gap-1.5">
                                    <?php foreach ($group['items'] as $item): ?>
                                        <?php
                                        $itemPath = public_route_path($item['file']);
                                        $active = $currentRoute === $itemPath;
                                        $itemQuery = parse_url($item['file'], PHP_URL_QUERY) ?: '';
                                        if ($active && $itemQuery !== '') {
                                            parse_str($itemQuery, $itemQueryParams);
                                            foreach ($itemQueryParams as $k => $v) {
                                                if (!isset($_GET[$k]) || (string)$_GET[$k] !== (string)$v) {
                                                    $active = false;
                                                    break;
                                                }
                                            }
                                        }
                                        ?>
                                        <a href="<?= e(app_url($item['file'])) ?>"
                                                     class="flex items-center gap-3 rounded-xl border px-3 py-2 text-sm font-medium transition-all duration-200 <?= $active ? 'border-cyan-400/30 bg-cyan-400/12 text-white' : 'border-transparent text-slate-300 hover:border-white/10 hover:bg-white/5 hover:text-white' ?>">
                                            <span class="inline-flex h-5 w-5 items-center justify-center"><?= nav_icon(basename($itemPath)) ?></span>
                                            <span><?= e($item['label']) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </nav>
                <?php endif; ?>
            </header>

            <main class="relative w-full px-4 py-8 sm:px-6 lg:px-8">
    <?php
}

function render_footer(): void {
    ?>
    </main>
        </div>
    </div>
        <!-- Custom Logout Modal -->
        <div id="logoutModal" class="fixed inset-0 z-[9999] hidden">
            <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm transition-opacity duration-200 opacity-0" id="logoutModalBackdrop"></div>
            <div class="fixed top-1/2 left-1/2 w-full max-w-sm -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-white/10 bg-slate-900 p-6 text-slate-100 shadow-2xl scale-95 opacity-0 transition-all duration-200" id="logoutModalContent">
                <div class="mb-4 inline-flex h-12 w-12 items-center justify-center rounded-full bg-cyan-500/10 text-cyan-400">
                    <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 17l5-5-5-5"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12H9"/></svg>
                </div>
                <h3 class="text-xl font-bold">Sign Out</h3>
                <p class="mt-2 text-sm text-slate-400">Are you sure you want to log out? You will need to log in again to access your account.</p>
                <div class="mt-6 flex justify-end gap-3">
                    <button id="cancelLogoutBtn" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-300 hover:bg-white/10 transition-colors">Cancel</button>
                    <button id="confirmLogoutBtn" class="rounded-xl bg-cyan-500 px-4 py-2 text-sm font-bold text-slate-950 hover:bg-cyan-400 transition-colors shadow-lg shadow-cyan-500/20">Sign Out</button>
                </div>
            </div>
        </div>

        <script>
            (function () {
                const mobileMenuButton = document.getElementById('mobileMenuToggle');
                const mobileNav = document.getElementById('mobileNav');

                if (mobileMenuButton && mobileNav) {
                    mobileMenuButton.addEventListener('click', function () {
                        mobileNav.classList.toggle('hidden');
                    });
                }

                document.querySelectorAll('[data-alert]').forEach(function (el) {
                    setTimeout(function () {
                        el.style.opacity = '0';
                        el.style.transform = 'translateY(-4px)';
                        el.style.transition = 'all 220ms ease';
                        setTimeout(function () {
                            el.remove();
                        }, 250);
                    }, 3500);
                });

                // Custom Modal Logout Logic
                const logoutBtn = document.getElementById('logoutBtn');
                const logoutModal = document.getElementById('logoutModal');
                const logoutModalContent = document.getElementById('logoutModalContent');
                const logoutModalBackdrop = document.getElementById('logoutModalBackdrop');
                const cancelLogoutBtn = document.getElementById('cancelLogoutBtn');
                const confirmLogoutBtn = document.getElementById('confirmLogoutBtn');

                function hideLogoutModal() {
                    logoutModalContent.classList.remove('scale-100', 'opacity-100', '-translate-x-1/2', '-translate-y-1/2');
                    logoutModalContent.classList.add('scale-95', 'opacity-0', '-translate-x-1/2', '-translate-y-1/2');
                    logoutModalBackdrop.classList.remove('opacity-100');
                    logoutModalBackdrop.classList.add('opacity-0');
                    setTimeout(() => logoutModal.classList.add('hidden'), 200);
                }

                if (logoutBtn && logoutModal) {
                    logoutBtn.addEventListener('click', function (ev) {
                        ev.preventDefault();
                        logoutModal.classList.remove('hidden');
                        // Small delay to allow display:block to apply before animating opacity
                        setTimeout(() => {
                            logoutModalContent.classList.remove('scale-95', 'opacity-0');
                            logoutModalContent.classList.add('scale-100', 'opacity-100');
                            logoutModalBackdrop.classList.remove('opacity-0');
                            logoutModalBackdrop.classList.add('opacity-100');
                        }, 10);
                    });

                    cancelLogoutBtn.addEventListener('click', hideLogoutModal);
                    logoutModalBackdrop.addEventListener('click', hideLogoutModal);

                    confirmLogoutBtn.addEventListener('click', function () {
                        const form = document.createElement('form');
                        form.method = 'post';
                        form.action = '<?= e(app_url('auth/logout.php')) ?>';
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'action';
                        input.value = 'confirm_logout';
                        form.appendChild(input);
                        document.body.appendChild(form);
                        form.submit();
                    });
                }
            })();
        </script>
    </body>
    </html>
    <?php
}
