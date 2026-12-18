<?php
// ============================================================
// Shared admin header partial (used by MVC views AND legacy pages
// through inc/header.php). Nav links use routes (url()).
// ============================================================
$currentLang = Lang::current();
$defaultLang = Lang::defaultLang();
$langSuffix = '?lang=' . $currentLang;
$pageTitle = isset($pageTitle) ? $pageTitle . ' - ' . t('app_name') : t('app_name');
$user = Auth::user();

// Identity card in the sidebar footer. The name is localized once here and
// reused by the topbar, so the Bengali UI does not pay for a second
// translation lookup on the same string.
$accountName = $user ? displayUserName($user['full_name'] ?? '', $user['username'] ?? '') : '';
$accountRole = $user ? t($user['role'] ?? '', ucfirst((string)($user['role'] ?? ''))) : '';
$accountInitials = '';
foreach (preg_split('/\s+/u', trim($accountName)) ?: [] as $namePart) {
    if ($namePart !== '') {
        $accountInitials .= mb_substr($namePart, 0, 1);
    }
}
$accountInitials = mb_strtoupper(mb_substr($accountInitials, 0, 2));
?>
<!DOCTYPE html>
<html lang="<?php echo $currentLang === 'bn' ? 'bn' : 'en'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?></title>
    <!-- Tailwind CSS (runtime CDN) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <!-- Flatpickr (date picker) CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <!-- Custom CSS -->
    <link href="<?php echo asset('assets/css/style.css'); ?>" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="<?php echo url('assets/images/favicon.svg'); ?>">
    <!-- Core app JS loaded early with defer so toggleDropdown etc. are always defined -->
    <script src="<?php echo asset('assets/js/app.js'); ?>" defer></script>
<?php require __DIR__ . '/pwa_head.php'; ?>
</head>
<body class="bg-[#f4f7f5]">
<script>
function setDefaultLanguage(lang) {
    ajax(BASE_URL + "ajax/settings_save.php", { language: lang }, function (result) {
        if (result.success) {
            setLanguage(lang);
        } else {
            showToast(result.message || "Could not save the default language", "danger");
        }
    });
}
</script>
<div class="flex" id="wrapper">
    <!-- Mobile sidebar backdrop -->
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="<?php echo url('dashboard') . $langSuffix; ?>" class="sidebar-brand-link">
                <span class="sidebar-logo" aria-hidden="true"><i class="bi bi-buildings"></i></span>
                <span class="sidebar-brand-wrap">
                    <span class="sidebar-brand"><?php echo t('app_name'); ?></span>
                    <span class="sidebar-brand-sub"><?php echo t('admin_panel'); ?></span>
                </span>
            </a>
            <button class="btn btn-link md:hidden text-white sidebar-close ml-auto" onclick="toggleSidebar()" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <nav class="sidebar-nav">
            <div class="sidebar-section"><?php echo t('nav_overview'); ?></div>
            <a href="<?php echo url('dashboard') . $langSuffix; ?>" class="nav-link <?php echo routeIs('dashboard') ? 'active' : ''; ?>">
                <i class="bi bi-speedometer2"></i> <span><?php echo t('dashboard'); ?></span>
            </a>

            <div class="sidebar-section"><?php echo t('properties'); ?></div>
            <a href="<?php echo url('buildings') . $langSuffix; ?>" class="nav-link <?php echo routeIs('buildings') ? 'active' : ''; ?>">
                <i class="bi bi-buildings"></i> <span><?php echo t('buildings'); ?></span>
            </a>
            <a href="<?php echo url('flats') . $langSuffix; ?>" class="nav-link <?php echo routeIs('flats') ? 'active' : ''; ?>">
                <i class="bi bi-door-open"></i> <span><?php echo t('Flats or Shops'); ?></span>
            </a>
            <a href="<?php echo url('tenants') . $langSuffix; ?>" class="nav-link <?php echo routeIs('tenants') ? 'active' : ''; ?>">
                <i class="bi bi-people"></i> <span><?php echo t('tenants'); ?></span>
            </a>
            <a href="<?php echo url('leases') . $langSuffix; ?>" class="nav-link <?php echo routeIs('leases') ? 'active' : ''; ?>">
                <i class="bi bi-file-earmark-text"></i> <span><?php echo t('leases'); ?></span>
            </a>

            <div class="sidebar-section"><?php echo t('nav_finance'); ?></div>
            <a href="<?php echo url('payments') . $langSuffix; ?>" class="nav-link <?php echo routeIs('payments') ? 'active' : ''; ?>">
                <i class="bi bi-cash-stack"></i> <span><?php echo t('payments'); ?></span>
            </a>
            <a href="<?php echo url('invoices') . $langSuffix; ?>" class="nav-link <?php echo routeIs('invoices') ? 'active' : ''; ?>">
                <i class="bi bi-envelope-paper"></i> <span><?php echo t('invoices'); ?></span>
            </a>
            <a href="<?php echo url('print-receipts') . $langSuffix; ?>" class="nav-link <?php echo routeIs('print-receipts') ? 'active' : ''; ?>">
                <i class="bi bi-printer"></i> <span><?php echo t('print_receipts'); ?></span>
            </a>
            <a href="<?php echo url('expenses') . $langSuffix; ?>" class="nav-link <?php echo routeIs('expenses') ? 'active' : ''; ?>">
                <i class="bi bi-receipt"></i> <span><?php echo t('expenses'); ?></span>
            </a>
            <a href="<?php echo url('reports') . $langSuffix; ?>" class="nav-link <?php echo routeIs('reports') ? 'active' : ''; ?>">
                <i class="bi bi-graph-up"></i> <span><?php echo t('reports'); ?></span>
            </a>

            <div class="sidebar-section"><?php echo t('nav_administration'); ?></div>
            <?php if (($user['role'] ?? '') === 'admin'): ?>
            <a href="<?php echo url('users') . $langSuffix; ?>" class="nav-link <?php echo routeIs('users') ? 'active' : ''; ?>">
                <i class="bi bi-person-gear"></i> <span><?php echo t('users'); ?></span>
            </a>
            <a href="<?php echo url('settings') . $langSuffix; ?>" class="nav-link <?php echo routeIs('settings') ? 'active' : ''; ?>">
                <i class="bi bi-gear"></i> <span><?php echo t('settings'); ?></span>
            </a>
            <?php endif; ?>
            <a href="<?php echo url('home'); ?>?preview=1&amp;lang=<?php echo rawurlencode($currentLang); ?>" class="nav-link">
                <i class="bi bi-box-arrow-up-right"></i> <span><?php echo t('front_page'); ?></span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <span class="sidebar-avatar" aria-hidden="true"><?php echo e($accountInitials !== '' ? $accountInitials : 'A'); ?></span>
                <span class="sidebar-user-meta">
                    <span class="sidebar-user-name" title="<?php echo e($accountName); ?>"><?php echo e($accountName); ?></span>
                    <span class="sidebar-user-role"><?php echo e($accountRole); ?></span>
                </span>
            </div>
            <a href="<?php echo url('logout') . $langSuffix; ?>" class="sidebar-logout" title="<?php echo e(t('logout')); ?>" aria-label="<?php echo e(t('logout')); ?>">
                <i class="bi bi-box-arrow-right"></i>
            </a>
        </div>
    </div>

    <!-- Page Content Wrapper -->
    <div id="page-content-wrapper" class="flex-1 min-w-0">
        <!-- Top Navbar -->
        <nav class="topbar">
            <button class="btn btn-outline-secondary md:hidden" onclick="toggleSidebar()" aria-label="Menu">
                <i class="bi bi-list"></i>
            </button>
            <span class="topbar-title"><?php echo isset($pageTitle) ? e($pageTitle) : t('app_name'); ?></span>

            <div class="flex items-center gap-2 ml-auto">
                <!-- Language Switcher -->
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" onclick="toggleDropdown(this)">
                        <i class="bi bi-translate"></i> <?php echo $currentLang === 'bn' ? 'বাংলা' : 'EN'; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item <?php echo $currentLang === 'en' ? 'active' : ''; ?>" href="javascript:void(0)" onclick="setLanguage('en')">
                            <i class="bi bi-check-circle mr-1"></i> <?php echo t('english'); ?>
                        </a></li>
                        <li><a class="dropdown-item <?php echo $currentLang === 'bn' ? 'active' : ''; ?>" href="javascript:void(0)" onclick="setLanguage('bn')">
                            <i class="bi bi-check-circle mr-1"></i> <?php echo t('bengali'); ?>
                        </a></li>
                        <?php if (($user['role'] ?? '') === 'admin'): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><span class="dropdown-item-text small text-muted"><?php echo t('default_language'); ?>: <?php echo $defaultLang === 'bn' ? t('bengali') : t('english'); ?></span></li>
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="setDefaultLanguage('bn')">
                            <i class="bi bi-globe mr-1"></i> <?php echo t('set_bengali_default'); ?>
                        </a></li>
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="setDefaultLanguage('en')">
                            <i class="bi bi-globe mr-1"></i> <?php echo t('set_english_default'); ?>
                        </a></li>
                        <?php endif; ?>
                    </ul>
                </div>

                <!-- User -->
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" onclick="toggleDropdown(this)">
                        <i class="bi bi-person-circle mr-1"></i> <span class="user-name"><?php echo e($accountName); ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text small text-muted"><?php echo e($user['email']); ?></span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?php echo url('logout') . $langSuffix; ?>">
                            <i class="bi bi-box-arrow-right mr-1"></i> <?php echo t('logout'); ?>
                        </a></li>
                    </ul>
                </div>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="main-content">
            <?php
            // Flash messages
            foreach (['success', 'danger', 'warning', 'info'] as $type) {
                if (Session::hasFlash($type)) {
                    $msg = Session::getFlash($type);
                    if (is_array($msg)) {
                        $msg = $msg['message'] ?? '';
                    }
                    if ($msg) {
                        echo '<div class="alert alert-' . $type . ' alert-dismissible" role="alert">'
                           . e($msg)
                           . '<button type="button" class="btn-close" onclick="this.parentElement.remove()"></button></div>';
                    }
                }
            }
            ?>
