<?php
// ============================================================
// Print Receipts - print several months' paid receipts on
// separate A4 pages. Admin selects the receipts from a list
// and the print view renders one receipt per A4 sheet.
// ============================================================

namespace App\Controllers;

use App\Core\Controller;

class PrintReceiptsController extends Controller {

    public function index(): void {
        \Auth::requireLogin();

        // Optional per-request language override: print-receipts?lang=bn
        if (isset($_GET['lang'])) {
            \Lang::override($_GET['lang']);
        }

        // Selected receipt ids (ids[]=1&ids[]=2)
        $rawIds = $_GET['ids'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = explode(',', (string)$rawIds);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function ($v) {
            return $v > 0;
        })));

        if (!empty($ids)) {
            $this->renderPrint($ids);
            return;
        }

        $paymentModel = new \Payment();
        $payments = $paymentModel->allWithDetails();

        $filterBuilding = isset($_GET['building']) ? (int)$_GET['building'] : 0;
        $filterYear = isset($_GET['year']) ? (int)$_GET['year'] : 0;
        $filterTenant = isset($_GET['tenant']) ? (int)$_GET['tenant'] : 0;

        // Tenants of the selected building
        $tenantOptions = [];
        if ($filterBuilding) {
            foreach ($payments as $p) {
                if ((int)($p['building_id'] ?? 0) !== $filterBuilding) {
                    continue;
                }
                $tid = (int)($p['tenant_id'] ?? 0);
                if ($tid && !isset($tenantOptions[$tid])) {
                    $label = localizeName($p['tenant_name'] ?? '');
                    if (!empty($p['flat_no'])) {
                        $label .= ' - ' . bnFlatCode($p['flat_no']);
                    }
                    $tenantOptions[$tid] = $label;
                }
            }
            ksort($tenantOptions);
        }

        // Options for the filter dropdowns
        $buildingOptions = [];
        $yearOptions = [];
        foreach ($payments as $p) {
            $bid = (int)($p['building_id'] ?? 0);
            if ($bid && !isset($buildingOptions[$bid])) {
                $buildingOptions[$bid] = localizeText($p['building_name'] ?? '');
            }
            $yr = (int)($p['year'] ?? 0);
            if ($yr) {
                $yearOptions[$yr] = true;
            }
        }
        ksort($buildingOptions);
        krsort($yearOptions);

        // Apply filters
        $rows = [];
        foreach ($payments as $p) {
            if ($filterBuilding && (int)($p['building_id'] ?? 0) !== $filterBuilding) {
                continue;
            }
            if ($filterYear && (int)($p['year'] ?? 0) !== $filterYear) {
                continue;
            }
            if ($filterTenant && (int)($p['tenant_id'] ?? 0) !== $filterTenant) {
                continue;
            }
            $status = strtolower((string)($p['inv_status_effective'] ?? $p['payment_status'] ?? ''));
            if (!in_array($status, ['paid', 'partial', 'unpaid'], true)) {
                $status = 'paid';
            }
            $rows[] = [
                'id'            => (int)$p['id'],
                'receipt_no'    => 'RMS-' . str_pad((string)$p['id'], 4, '0', STR_PAD_LEFT),
                'month'         => (int)$p['month'],
                'year'          => (int)$p['year'],
                'tenant_name'   => $p['tenant_name'] ?? '',
                'building_name' => $p['building_name'] ?? '',
                'flat_no'       => $p['flat_no'] ?? '',
                'unit_type'     => $p['unit_type'] ?? 'flat',
                'amount'        => (float)($p['total_amount'] ?? $p['amount'] ?? 0),
                'payment_date'  => $p['payment_date'] ?? '',
                'status'        => $status,
            ];
        }

        // Newest period first in the list
        usort($rows, function ($a, $b) {
            return [$b['year'], $b['month'], $b['id']] <=> [$a['year'], $a['month'], $a['id']];
        });

        $this->view('print-receipts/index', [
            'rows'            => $rows,
            'buildingOptions' => $buildingOptions,
            'yearOptions'     => array_keys($yearOptions),
            'tenantOptions'   => $tenantOptions,
            'filterBuilding'  => $filterBuilding,
            'filterYear'      => $filterYear,
            'filterTenant'    => $filterTenant,
            'currentLang'     => \Lang::current(),
        ]);
    }

    /**
     * Render every selected receipt, one per A4 page.
     */
    private function renderPrint(array $ids): void {
        $paymentModel = new \Payment();
        $receipts = [];
        foreach ($ids as $id) {
            $r = $paymentModel->getReceiptData($id);
            if ($r) {
                $receipts[] = $r;
            }
        }
        if (empty($receipts)) {
            \Session::setFlash('danger', t('access_denied'));
            redirect('print-receipts');
        }

        // Keep the sheets in period order (oldest month first).
        usort($receipts, function ($a, $b) {
            return [(int)$a['year'], (int)$a['month'], (int)$a['id']] <=> [(int)$b['year'], (int)$b['month'], (int)$b['id']];
        });

        // Copy type: original (default) or tenant copy.
        $copyType = (($_GET['copy'] ?? '') === 'tenant') ? 'tenant' : 'original';

        $items = [];
        foreach ($receipts as $r) {
            $items[] = $this->buildItem($r, $copyType);
        }

        // Receipts per A4 page: 'all' fits every selected receipt on one
        // sheet, or a fixed count (2, 3, 4) per sheet.
        $perPage = (string)($_GET['per_page'] ?? 'all');
        if (!in_array($perPage, ['all', '2', '3', '4'], true)) {
            $perPage = 'all';
        }

        $this->view('print-receipts/print', [
            'items'       => $items,
            'currentLang' => \Lang::current(),
            'perPage'     => $perPage,
            'copyType'    => $copyType,
            'selectedIds' => array_map(function ($r) { return (int)$r['id']; }, $receipts),
        ]);
    }

    /**
     * Compute the labels and derived values one receipt needs.
     */
    private function buildItem(array $receipt, string $copyType = 'original'): array {
        $currentLang = \Lang::current();
        $receiptNo = 'RMS-' . str_pad((string)$receipt['id'], 4, '0', STR_PAD_LEFT);
        $totalAmount = (float)$receipt['total_amount'];
        $amountWords = numberToWords((int)$totalAmount);
        $cur = CURRENCY;
        $monthLabel = monthName($receipt['month']);
        $monthNameBn = monthName($receipt['month'], 'bn');
        $formattedDate = date('d-m-Y', strtotime($receipt['payment_date']));

        $isShopLike = isShopLikeUnit($receipt['unit_type'] ?? 'flat');
        $isCommercialFloor = ($receipt['unit_type'] ?? '') === 'commercial_floor';
        $propertyType = $isShopLike ? 'shop' : 'apartment';
        $allowedTypes = ['rent', 'parking', 'gas', 'water', 'waste'];
        $receiptType = in_array($receipt['receipt_type'] ?? 'rent', $allowedTypes, true)
            ? $receipt['receipt_type']
            : 'rent';
        if ($isShopLike) {
            $receiptType = 'rent';
        }
        $propertyLabelEn = $isCommercialFloor ? 'Commercial Floor' : ($propertyType === 'shop' ? 'Shop' : 'Flat');
        $propertyLabelBn = $isCommercialFloor ? 'বাণিজ্যিক তলা' : ($propertyType === 'shop' ? 'দোকান' : 'অ্যাপার্টমেন্ট');
        $typeLabel = $currentLang === 'bn'
            ? ($receiptType === 'parking' ? 'পার্কিং বিল' : ($receiptType === 'gas' ? 'গ্যাস বিল' : ($isCommercialFloor ? 'বাণিজ্যিক তলার ভাড়া' : ($propertyType === 'shop' ? 'দোকান ভাড়া' : 'অ্যাপার্টমেন্ট ভাড়া'))))
            : ($receiptType === 'parking' ? 'Parking Bill' : ($receiptType === 'gas' ? 'Gas Bill' : ($isCommercialFloor ? 'Commercial Floor Rent' : ($propertyType === 'shop' ? 'Shop Rent' : 'Flat Rent'))));
        $feeRowLabel = $currentLang === 'bn'
            ? ($receiptType === 'parking' ? 'পার্কিং ফি :' : ($receiptType === 'gas' ? 'গ্যাস ফি :' : 'মাসিক ভাড়া :'))
            : ($receiptType === 'parking' ? 'Parking Fee :' : ($receiptType === 'gas' ? 'Gas Fee :' : 'Monthly Rent :'));
        $holdingLabel = $isCommercialFloor ? t('unit_no') : ($propertyType === 'shop' ? t('shop_no') : t('flat_no'));
        $holdingLabelBn = $isCommercialFloor ? 'ইউনিট নং' : ($propertyType === 'shop' ? 'দোকান নং' : 'ফ্ল্যাট নং');

        $shopName = $isShopLike ? trim((string)($receipt['shop_name'] ?? '')) : '';
        $holdingNo = $isShopLike ? trim((string)($receipt['building_holding_no'] ?? '')) : '';
        $landownerName = trim((string)($receipt['landowner_name'] ?? ''));

        // Resolve {sc} / {m} / {y} note codes for the chosen service charge month.
        $scMonths = monthList($receipt['service_charge_month'] ?? '');
        $scYearSel = (int)($receipt['service_charge_year'] ?? 0);
        $receipt['note'] = applyNoteCodes($receipt['note'] ?? '', $scMonths, $scYearSel, $currentLang);

        $noteStyle = '';
        if (!empty($receipt['note_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$receipt['note_color'])) {
            $noteStyle .= ' color:' . $receipt['note_color'] . ';';
        }
        if (!empty($receipt['note_font']) && array_key_exists($receipt['note_font'], NOTE_FONT_CHOICES)) {
            $noteStyle .= ' font-family:' . $receipt['note_font'] . ';';
        }

        // Payment status from the invoice (mirrors ReceiptController).
        $db = \Database::getInstance()->getConnection();
        $invStmt = $db->prepare(\Database::prefix(
            "SELECT id, total_due, paid_amount, payment_status, payment_status_override FROM invoices WHERE lease_id = :l AND month = :m AND year = :y LIMIT 1"
        ));
        $invStmt->execute([
            'l' => (int)$receipt['lease_id'],
            'm' => (int)$receipt['month'],
            'y' => (int)$receipt['year'],
        ]);
        $invoice = $invStmt->fetch(\PDO::FETCH_ASSOC);

        if ($invoice) {
            $invoiceDue = (float)$invoice['total_due'];
            $totalPaid = (float)$invoice['paid_amount'];
            $paymentStatus = !empty($invoice['payment_status_override'])
                ? $invoice['payment_status_override']
                : ($invoice['payment_status'] ?? 'unpaid');
        } else {
            $invoiceDue = 0;
            $totalPaid = $totalAmount;
            $paymentStatus = 'paid';
        }
        if (!in_array($paymentStatus, ['paid', 'partial', 'unpaid'], true)) {
            $paymentStatus = 'paid';
        }

        $watermarkLabels = $currentLang === 'bn'
            ? ['paid' => 'পরিশোধিত', 'partial' => 'আংশিক পরিশোধিত', 'unpaid' => 'অপরিশোধিত']
            : ['paid' => 'PAID', 'partial' => 'PARTIAL', 'unpaid' => 'UNPAID'];
        $watermarkText = $watermarkLabels[$paymentStatus];
        $watermarkColor = $paymentStatus === 'paid'
            ? 'rgba(0,150,60,0.18)'
            : ($paymentStatus === 'partial' ? 'rgba(217,119,6,0.20)' : 'rgba(220,38,38,0.18)');
        $balanceDue = max(0, $invoiceDue - $totalPaid);
        $paidAmountDisplay = $currentLang === 'bn'
            ? bnNumeral(number_format($totalPaid, 2))
            : number_format($totalPaid, 2);
        $balanceDisplay = $currentLang === 'bn'
            ? bnNumeral(number_format($balanceDue, 2))
            : number_format($balanceDue, 2);

        $sigSrc = (!empty($receipt['signature']) && file_exists(dirname(__DIR__, 2) . '/' . $receipt['signature']))
            ? BASE_URL . 'file.php?f=' . urlencode($receipt['signature'])
            : BASE_URL . 'assets/images/signature.jpg';

        $copyLabel = $copyType === 'tenant'
            ? ($currentLang === 'bn' ? 'ভাড়াটিয়া কপি' : 'TENANT COPY')
            : ($currentLang === 'bn' ? 'মূল কপি' : 'ORIGINAL COPY');

        return [
            'receipt'           => $receipt,
            'receiptNo'         => $receiptNo,
            'totalAmount'       => $totalAmount,
            'amountWords'       => $amountWords,
            'cur'               => $cur,
            'monthLabel'        => $monthLabel,
            'monthNameBn'       => $monthNameBn,
            'formattedDate'     => $formattedDate,
            'propertyType'      => $propertyType,
            'isCommercialFloor' => $isCommercialFloor,
            'receiptType'       => $receiptType,
            'propertyLabelEn'   => $propertyLabelEn,
            'propertyLabelBn'   => $propertyLabelBn,
            'typeLabel'         => $typeLabel,
            'feeRowLabel'       => $feeRowLabel,
            'holdingLabel'      => $holdingLabel,
            'holdingLabelBn'    => $holdingLabelBn,
            'shopName'          => $shopName,
            'holdingNo'         => $holdingNo,
            'landownerName'     => $landownerName,
            'noteStyle'         => $noteStyle,
            'paymentStatus'     => $paymentStatus,
            'watermarkText'     => $watermarkText,
            'watermarkColor'    => $watermarkColor,
            'paidAmountDisplay' => $paidAmountDisplay,
            'balanceDisplay'    => $balanceDisplay,
            'sigSrc'            => $sigSrc,
            'copyLabel'         => $copyLabel,
            'currentLang'       => $currentLang,
        ];
    }
}
