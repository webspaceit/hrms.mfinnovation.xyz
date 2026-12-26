<?php
// Dashboard view - data: stats, chartData, recentPayments, availableFlatsList, ...
$pageTitle = t('dashboard');
require dirname(__DIR__) . '/partials/header.php';
?>

<!-- Stat Cards Row 1 -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 fade-in">
    <div>
        <div class="stat-card bg-primary-c">
            <i class="bi bi-cash-stack stat-icon"></i>
            <div class="stat-value"><?php echo money($monthlyIncome); ?></div>
            <div class="stat-label"><?php echo t('this_month'); ?> · <?php echo t('rent_collection'); ?></div>
        </div>
    </div>
    <div>
        <div class="stat-card bg-success-c">
            <i class="bi bi-people stat-icon"></i>
            <div class="stat-value"><?php echo bnNumeral($totalTenants); ?></div>
            <div class="stat-label"><?php echo t('total_tenants'); ?></div>
        </div>
    </div>
    <div>
        <div class="stat-card bg-info-c">
            <i class="bi bi-buildings stat-icon"></i>
            <div class="stat-value"><?php echo bnNumeral($totalBuildings); ?></div>
            <div class="stat-label"><?php echo t('total_buildings'); ?></div>
        </div>
    </div>
    <div>
        <div class="stat-card bg-purple-c">
            <i class="bi bi-file-earmark-text stat-icon"></i>
            <div class="stat-value"><?php echo bnNumeral($activeLeases); ?></div>
            <div class="stat-label"><?php echo t('active_leases'); ?></div>
        </div>
    </div>
</div>

<!-- Stat Cards Row 2 -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 fade-in">
    <div>
        <div class="stat-card bg-warning-c">
            <i class="bi bi-door-open stat-icon"></i>
            <div class="stat-value"><?php echo bnNumeral($totalFlats + $totalShops + $totalCommercialFloors); ?> <small class="fs-6">/ <?php echo bnNumeral($occupiedFlats); ?></small>
                <?php if ($totalShops > 0): ?><small class="d-block fs-6"><?php echo bnNumeral($totalShops); ?> <?php echo plural($totalShops, t('shop'), t('shops')); ?></small><?php endif; ?>
                <?php if ($totalCommercialFloors > 0): ?><small class="d-block fs-6"><?php echo bnNumeral($totalCommercialFloors); ?> <?php echo t('commercial_floor'); ?></small><?php endif; ?>
            </div>
            <div class="stat-label"><?php echo t('total_flats'); ?> · <?php echo t('occupied_flats'); ?></div>
        </div>
    </div>
    <div>
        <div class="stat-card bg-danger-c">
            <i class="bi bi-door-closed stat-icon"></i>
            <div class="stat-value"><?php echo bnNumeral($availableFlats); ?></div>
            <div class="stat-label"><?php echo t('available_flats'); ?></div>
        </div>
    </div>
    <div>
        <div class="stat-card bg-indigo-c">
            <i class="bi bi-receipt stat-icon"></i>
            <div class="stat-value"><?php echo money($monthlyExpenses); ?></div>
            <div class="stat-label"><?php echo t('total_expenses'); ?> · <?php echo t('this_month'); ?></div>
        </div>
    </div>
    <div>
        <div class="stat-card" style="background: linear-gradient(135deg,#14b8a6,#0d9488);">
            <i class="bi bi-graph-up-arrow stat-icon"></i>
            <div class="stat-value"><?php echo money($netIncome); ?></div>
            <div class="stat-label"><?php echo t('net_income'); ?></div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-3 mb-4">
    <div class="lg:col-span-8">
        <div class="card">
            <div class="card-header flex items-center justify-between">
                <span><i class="bi bi-bar-chart mr-1"></i> <?php echo t('monthly_stats'); ?></span>
                <span class="badge bg-light text-muted"><?php echo bnNumeral($year - 1); ?> - <?php echo bnNumeral($year); ?></span>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="monthlyChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="lg:col-span-4">
        <div class="card h-full">
            <div class="card-header"><i class="bi bi-pie-chart mr-1"></i> <?php echo t('overview'); ?></div>
            <div class="card-body">
                <div class="chart-container-sm">
                    <canvas id="statusChart"></canvas>
                </div>
                <div class="mt-3 text-center">
                    <div class="grid grid-cols-2 gap-2 text-center">
                        <div>
                            <div class="p-2 bg-light rounded">
                                <div class="small text-muted"><?php echo t('occupied_flats'); ?></div>
                                <div class="fs-5 fw-bold text-info"><?php echo bnNumeral($occupiedFlats); ?></div>
                            </div>
                        </div>
                        <div>
                            <div class="p-2 bg-light rounded">
                                <div class="small text-muted"><?php echo t('available_flats'); ?></div>
                                <div class="fs-5 fw-bold text-success"><?php echo bnNumeral($availableFlats); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($isAdmin)): ?>
<!-- Active Users: who is signed in / using the app right now -->
<div class="card fade-in mb-4" id="presenceCard" data-presence-widget="1">
    <div class="card-header flex items-center justify-between">
        <span><i class="bi bi-broadcast mr-1"></i> <?php echo t('presence_title', 'Active Users'); ?>
            <span class="presence-live" title="<?php echo e(t('presence_live_hint', 'Updates automatically every few seconds')); ?>"><span class="presence-live-dot"></span><?php echo t('presence_live', 'Live'); ?></span>
        </span>
        <span class="presence-summary">
            <span class="badge bg-success-subtle text-success-emphasis">
                <span class="presence-dot presence-dot-online"></span>
                <span id="presenceOnlineCount"><?php echo bnNumeral($presenceOnline ?? 0); ?></span>
                <?php echo t('presence_online', 'Online'); ?>
            </span>
            <span class="badge bg-warning-subtle text-warning-emphasis">
                <span class="presence-dot presence-dot-away"></span>
                <span id="presenceAwayCount"><?php echo bnNumeral($presenceAway ?? 0); ?></span>
                <?php echo t('presence_away', 'Away'); ?>
            </span>
        </span>
    </div>
    <div class="card-body p-0">
        <div id="presenceList" class="presence-list">
            <?php
            $presenceRows = $presenceRows ?? [];
            include dirname(__DIR__) . '/partials/presence_list.php';
            ?>
        </div>
    </div>
    <div class="presence-foot small text-muted">
        <?php echo t('presence_hint', 'Signed-in accounts and portal tenants using the app right now. Updates automatically.'); ?>
    </div>
</div>
<?php endif; ?>

<!-- Recent Payments + Available Flats -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
    <div class="lg:col-span-7">
        <div class="card">
            <div class="card-header flex items-center justify-between">
                <span><i class="bi bi-clock-history mr-1"></i> <?php echo t('recent_payments'); ?></span>
                <a href="<?php echo url('payments'); ?>" class="btn btn-sm btn-outline-primary"><?php echo t('view'); ?> <i class="bi bi-arrow-right ml-1"></i></a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-sm">
                        <thead>
                            <tr>
                                <th><?php echo t('tenant_name'); ?></th>
                                <th><?php echo t('flat_no'); ?></th>
                                <th><?php echo t('payment_month'); ?></th>
                                <th><?php echo t('amount'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentPayments)): ?>
                                <tr><td colspan="4" class="text-muted py-3"><?php echo t('no_data'); ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($recentPayments as $p): ?>
                                    <tr>
                                        <td><?php echo e(localizeName($p['tenant_name'])); ?></td>
                                        <td><span class="badge bg-info-subtle text-info-emphasis"><?php echo e(bnFlatCode($p['flat_no'])); ?></span></td>
                                        <td><?php echo monthName($p['month']) . ' ' . bnNumeral($p['year']); ?></td>
                                        <td class="fw-semibold text-success"><?php echo money($p['total_amount']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="lg:col-span-5">
        <div class="card h-full">
            <div class="card-header flex items-center justify-between">
                <span><i class="bi bi-door-open mr-1"></i> <?php echo t('available_flats'); ?></span>
                <a href="<?php echo url('flats'); ?>" class="btn btn-sm btn-outline-success"><?php echo t('view'); ?> <i class="bi bi-arrow-right ml-1"></i></a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-sm">
                        <thead>
                            <tr>
                                <th><?php echo t('flat_no'); ?></th>
                                <th><?php echo t('building_name'); ?></th>
                                <th><?php echo t('rent_amount'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($availableFlatsList)): ?>
                                <tr><td colspan="3" class="text-muted py-3"><?php echo t('no_data'); ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($availableFlatsList as $f): ?>
                                    <tr>
                                        <td><span class="badge bg-success-subtle text-success-emphasis"><?php echo e(bnFlatCode($f['flat_no'])); ?></span></td>
                                        <td><?php echo e(localizeText($f['building_name'])); ?></td>
                                        <td><?php echo money($f['rent_amount']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($isAdmin)): ?>
<!-- Assign tenants to landlords (admin only) -->
<div class="card fade-in mt-4">
    <div class="card-header flex items-center justify-between">
        <span><i class="bi bi-person-check mr-1"></i> <?php echo t('assign_tenants_to_landlords'); ?></span>
        <a href="<?php echo url('tenants'); ?>" class="btn btn-sm btn-outline-primary"><?php echo t('view'); ?> <i class="bi bi-arrow-right ml-1"></i></a>
    </div>
    <div class="card-body p-0">
        <?php if (empty($assignTenants)): ?>
            <div class="p-4 text-muted"><?php echo t('no_data'); ?></div>
        <?php elseif (empty($assignUsers)): ?>
            <div class="p-4 text-muted"><?php echo t('no_users_for_assignment'); ?></div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead>
                    <tr>
                        <th><?php echo t('tenant_name'); ?></th>
                        <th><?php echo t('phone'); ?></th>
                        <th><?php echo t('flat_shop_no'); ?></th>
                        <th><?php echo t('entered_by'); ?></th>
                        <th class="text-end" style="min-width:230px;"><?php echo t('assign'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignTenants as $tn): ?>
                    <tr>
                        <td><?php echo e(localizeName($tn['name'])); ?></td>
                        <td><?php echo e(bnNumeral(enDigits($tn['phone'] ?? ''))); ?></td>
                        <td>
                            <?php if (!empty($tn['flat_id']) && !empty($tn['flat_no'])): ?>
                                <span class="badge bg-info-subtle text-info-emphasis"><?php echo e(bnFlatCode($tn['flat_no'])); ?></span>
                                <?php if (!empty($tn['building_name'])): ?><small class="text-muted ms-1"><?php echo e(localizeText($tn['building_name'])); ?></small><?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span id="owner-name-<?php echo (int)$tn['id']; ?>" class="badge <?php echo !empty($tn['created_by_name']) ? 'bg-secondary-subtle text-secondary-emphasis' : 'bg-warning-subtle text-warning-emphasis'; ?>">
                                <?php echo !empty($tn['created_by_name']) ? e(displayUserName($tn['created_by_name'], $tn['created_by_username'] ?? '')) : t('unassigned'); ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <select class="form-select form-select-sm w-auto d-inline-block text-start"
                                    data-assign-tenant="<?php echo (int)$tn['id']; ?>"
                                    data-current="<?php echo (int)($tn['created_by'] ?? 0); ?>">
                                <option value="0"><?php echo t('unassigned'); ?></option>
                                <?php foreach ($assignUsers as $u): ?>
                                    <option value="<?php echo (int)$u['id']; ?>"<?php echo (int)$u['id'] === (int)($tn['created_by'] ?? 0) ? ' selected' : ''; ?>>
                                        <?php echo e(displayUserName($u['full_name'], $u['username'])); ?> (<?php echo e(t($u['role'], $u['role'])); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php
$extraJs = '
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Monthly Chart - separate flat vs shop income
    const labels = ' . json_encode($chartData['labels']) . ';
    const flatIncome = ' . json_encode($chartData['flatIncome']) . ';
    const shopIncome = ' . json_encode($chartData['shopIncome']) . ';
    const commercialFloorIncome = ' . json_encode($chartData['commercialFloorIncome']) . ';
    const expense = ' . json_encode($chartData['expense']) . ';
    const flatLabel = ' . json_encode(t('flat_income', 'Flat Income')) . ';
    const shopLabel = ' . json_encode(t('shop_income', 'Shop Income')) . ';
    const commercialFloorLabel = ' . json_encode(t('commercial_floor_income', 'Commercial Floor Income')) . ';
    const expenseLabel = ' . json_encode(t('expense')) . ';
    const statusLabels = ' . json_encode([t('occupied_flats'), t('available_flats'), t('maintenance')]) . ';

    const monthlyCtx = document.getElementById("monthlyChart");
    if (monthlyCtx) {
        new Chart(monthlyCtx, {
            type: "bar",
            data: {
                labels: labels,
                datasets: [
                    {
                        label: flatLabel,
                        data: flatIncome,
                        backgroundColor: "rgba(1, 124, 71, 0.7)",
                        borderColor: "#005a33",
                        borderWidth: 1,
                        borderRadius: 4
                    },
                    {
                        label: shopLabel,
                        data: shopIncome,
                        backgroundColor: "rgba(59, 130, 246, 0.7)",
                        borderColor: "#2563eb",
                        borderWidth: 1,
                        borderRadius: 4
                    },
                    {
                        label: commercialFloorLabel,
                        data: commercialFloorIncome,
                        backgroundColor: "rgba(14, 165, 233, 0.7)",
                        borderColor: "#0284c7",
                        borderWidth: 1,
                        borderRadius: 4
                    },
                    {
                        label: expenseLabel,
                        data: expense,
                        backgroundColor: "rgba(239, 68, 68, 0.7)",
                        borderColor: "#dc2626",
                        borderWidth: 1,
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: "top" } },
                scales: {
                    y: { beginAtZero: true, ticks: { callback: v => formatMoney(v) } }
                }
            }
        });
    }

    // Status Pie Chart
    const statusCtx = document.getElementById("statusChart");
    if (statusCtx) {
        new Chart(statusCtx, {
            type: "doughnut",
            data: {
                labels: statusLabels,
                datasets: [{
                    data: [' . (int)$occupiedFlats . ', ' . (int)$availableFlats . ', ' . (int)$maintenanceCount . '],
                    backgroundColor: ["#007c47", "#2ea06a", "#f59e0b"],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: "bottom" } }
            }
        });
    }
});

// Admin: quick tenant -> landlord assignment (dashboard widget)
document.querySelectorAll("[data-assign-tenant]").forEach(function (sel) {
    sel.addEventListener("change", function () {
        if (this.value === this.dataset.current) return;
        const tenantId = this.dataset.assignTenant;
        const select = this;
        const params = new URLSearchParams();
        params.append("id", tenantId);
        params.append("created_by", this.value);
        params.append("csrf_token", CSRF_TOKEN);
        fetch(BASE_URL + "ajax/tenant_assign.php", { method: "POST", body: params })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.success) {
                    select.dataset.current = select.value;
                    const badge = document.getElementById("owner-name-" + tenantId);
                    if (badge) {
                        badge.textContent = select.options[select.selectedIndex].text;
                        badge.className = "badge " + (select.value == 0
                            ? "bg-warning-subtle text-warning-emphasis"
                            : "bg-secondary-subtle text-secondary-emphasis");
                    }
                    showToast(res.message, "success");
                } else {
                    showToast(res.message || "Request failed", "danger");
                }
            })
            .catch(function () { showToast("Request failed", "danger"); });
    });
});
</script>';
require dirname(__DIR__) . '/partials/footer.php';
?>
