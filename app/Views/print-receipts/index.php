<?php
// Print Receipts - select paid receipts of several months and print
// them on separate A4 pages.
$pageTitle = t('print_receipts');
require dirname(__DIR__) . '/partials/header.php';

$langSuffix = '?lang=' . rawurlencode($currentLang);
$filterQuery = '';
if ($filterBuilding) {
    $filterQuery .= '&building=' . (int)$filterBuilding;
}
if ($filterYear) {
    $filterQuery .= '&year=' . (int)$filterYear;
}
?>

<div class="flex flex-wrap items-center justify-between gap-2 mb-4 fade-in">
    <div>
        <h4 class="mb-0"><i class="bi bi-printer mr-2"></i><?php echo t('print_receipts'); ?></h4>
        <small class="text-muted"><?php echo t('print_receipts_hint'); ?></small>
    </div>
</div>

<form method="get" action="<?php echo url('print-receipts'); ?>" id="printReceiptsForm" class="fade-in">
    <?php if (!empty($currentLang)): ?>
    <input type="hidden" name="lang" value="<?php echo e($currentLang); ?>">
    <?php endif; ?>

    <!-- Filter bar -->
    <div class="filter-bar mb-3 flex flex-wrap items-center gap-2">
        <span class="filter-label"><i class="bi bi-funnel mr-1"></i> <?php echo t('filter'); ?></span>
        <select class="form-select form-select-sm" style="max-width: 240px;"
                onchange="location='<?php echo url('print-receipts'); ?>?year=<?php echo (int)$filterYear; ?>&building='+this.value+'&tenant=0&lang=<?php echo rawurlencode($currentLang); ?>'">
            <option value="0"><?php echo t('all'); ?> <?php echo t('buildings'); ?></option>
            <?php foreach ($buildingOptions as $bid => $bname): ?>
                <option value="<?php echo (int)$bid; ?>" <?php echo $filterBuilding == $bid ? 'selected' : ''; ?>><?php echo e($bname); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($filterBuilding): ?>
        <select class="form-select form-select-sm" style="max-width: 240px;"
                onchange="location='<?php echo url('print-receipts'); ?>?building=<?php echo (int)$filterBuilding; ?>&year=<?php echo (int)$filterYear; ?>&tenant='+this.value+'&lang=<?php echo rawurlencode($currentLang); ?>'">
            <option value="0"><?php echo t('all'); ?> <?php echo t('tenants'); ?></option>
            <?php foreach ($tenantOptions as $tid => $tname): ?>
                <option value="<?php echo (int)$tid; ?>" <?php echo $filterTenant == $tid ? 'selected' : ''; ?>><?php echo e($tname); ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <select class="form-select form-select-sm" style="max-width: 140px;"
                onchange="location='<?php echo url('print-receipts'); ?>?building=<?php echo (int)$filterBuilding; ?>&year='+this.value+'&tenant=<?php echo (int)$filterTenant; ?>&lang=<?php echo rawurlencode($currentLang); ?>'">
            <option value="0"><?php echo t('all'); ?> <?php echo t('payment_year'); ?></option>
            <?php foreach ($yearOptions as $yr): ?>
                <option value="<?php echo (int)$yr; ?>" <?php echo $filterYear == $yr ? 'selected' : ''; ?>><?php echo bnNumeral($yr); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" class="form-control form-control-sm" style="max-width: 280px;" id="receiptSearch"
               placeholder="<?php echo e(t('receipt_search_placeholder')); ?>"
               oninput="filterReceiptRows(this.value)">
        <span class="text-muted small ml-auto" id="selectedCount">0 <?php echo t('records'); ?></span>
        <button type="submit" class="btn btn-primary btn-sm" id="printSelectedBtn">
            <i class="bi bi-printer mr-1"></i><?php echo t('print_selected_receipts'); ?>
        </button>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0" id="receiptsTable">
                    <thead>
                        <tr>
                            <th style="width:40px;">
                                <input type="checkbox" id="checkAllReceipts" onclick="toggleAllReceipts(this.checked)" title="<?php echo e(t('select_all')); ?>">
                            </th>
                            <th><?php echo t('receipt_no'); ?></th>
                            <th><?php echo t('payment_month'); ?></th>
                            <th><?php echo t('tenant_name'); ?></th>
                            <th><?php echo t('buildings'); ?></th>
                            <th><?php echo t('payment_method'); ?></th>
                            <th><?php echo t('date'); ?></th>
                            <th class="text-end"><?php echo t('amount'); ?></th>
                            <th><?php echo t('status'); ?></th>
                            <th class="text-end"><?php echo t('actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4"><?php echo t('no_data'); ?></td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                        <?php
                            $unitLabel = unitTypeLabel($row['unit_type']);
                            $searchText = strtolower(implode(' ', [
                                $row['receipt_no'],
                                monthName($row['month'], 'en') . ' ' . $row['year'],
                                $row['tenant_name'],
                                $row['building_name'],
                                $row['flat_no'],
                            ]));
                            $statusClass = $row['status'] === 'paid' ? 'status-badge-paid' : ($row['status'] === 'partial' ? 'status-badge-partial' : 'status-badge-unpaid');
                            $statusLabel = $row['status'] === 'paid' ? t('status_paid') : ($row['status'] === 'partial' ? t('status_partial') : t('status_unpaid'));
                        ?>
                        <tr data-search="<?php echo e($searchText); ?>">
                            <td>
                                <input type="checkbox" class="receipt-check" name="ids[]" value="<?php echo (int)$row['id']; ?>" onchange="updateSelectedCount()">
                            </td>
                            <td><strong><?php echo e(bnNumeral($row['receipt_no'])); ?></strong></td>
                            <td><?php echo e(bnNumeral(monthName($row['month']) . ' ' . $row['year'])); ?></td>
                            <td><?php echo e(localizeName($row['tenant_name'])); ?></td>
                            <td><?php echo e(localizeText($row['building_name'])); ?> - <?php echo e(bnFlatCode($row['flat_no'])); ?> <small class="text-muted">(<?php echo e($unitLabel); ?>)</small></td>
                            <td><?php echo e(t($row['payment_method'] ?? '', ucfirst((string)($row['payment_method'] ?? '')))); ?></td>
                            <td><?php echo e(bnNumeral(date('d-m-Y', strtotime($row['payment_date'])))); ?></td>
                            <td class="text-end"><?php echo money($row['amount']); ?></td>
                            <td><span class="badge <?php echo $statusClass; ?>"><?php echo e($statusLabel); ?></span></td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="<?php echo url('receipt') . '?id=' . (int)$row['id'] . '&lang=' . rawurlencode($currentLang); ?>">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</form>

<style>
    .status-badge-paid    { background:#dcfce7; color:#15803d; border:1px solid #86efac; }
    .status-badge-partial { background:#fef3c7; color:#b45309; border:1px solid #fcd34d; }
    .status-badge-unpaid  { background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; }
</style>

<script>
function toggleAllReceipts(checked) {
    var visible = document.querySelectorAll('#receiptsTable tbody tr');
    visible.forEach(function (tr) {
        if (tr.style.display === 'none') return;
        var cb = tr.querySelector('.receipt-check');
        if (cb) cb.checked = checked;
    });
    updateSelectedCount();
}

function updateSelectedCount() {
    var count = document.querySelectorAll('.receipt-check:checked').length;
    var el = document.getElementById('selectedCount');
    if (el) el.textContent = count + ' ' + <?php echo json_encode(t('records')); ?>;
}

function filterReceiptRows(query) {
    query = (query || '').toLowerCase().trim();
    document.querySelectorAll('#receiptsTable tbody tr[data-search]').forEach(function (tr) {
        tr.style.display = (!query || tr.getAttribute('data-search').indexOf(query) !== -1) ? '' : 'none';
    });
    updateSelectedCount();
}

document.getElementById('printReceiptsForm').addEventListener('submit', function (e) {
    if (document.querySelectorAll('.receipt-check:checked').length === 0) {
        e.preventDefault();
        alert(<?php echo json_encode(t('no_receipts_selected')); ?>);
    }
});
</script>

<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
