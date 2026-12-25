<?php
// Print Receipts - several receipts on one A4 page.
$currentLang = $currentLang ?? Lang::current();
$isBn = $currentLang === 'bn';
$fontFamily = $isBn
    ? "'Noto Serif Bengali', 'SolaimanLipi', serif"
    : "'Helvetica Neue', Helvetica, Arial, sans-serif";
$perPage = $perPage ?? 'all';
$copyType = $copyType ?? 'original';
$copySuffix = $copyType === 'tenant' ? '&copy=tenant' : '';
$selectedIds = $selectedIds ?? array_map(function ($i) { return (int)$i['receipt']['id']; }, $items);
$idsQuery = implode(',', $selectedIds);

if (!function_exists('fmtAmtPrint')) {
    function fmtAmtPrint($value, $isBn) {
        $formatted = number_format((float)$value, 2);
        return $isBn ? bnNumeral($formatted) : $formatted;
    }
}

// How many receipts go on each A4 sheet.
$totalItems = count($items);
$perSheet = $perPage === 'all' ? max(1, $totalItems) : (int)$perPage;
$pages = array_chunk($items, $perSheet);

// A4 = 210 x 297 mm. Page padding 8 mm, 3 mm gap between receipts.
$pageInnerHeight = 297 - 16; // 281 mm
$cellGap = 8;                // mm
$cellHeight = ($pageInnerHeight - ($perSheet - 1) * $cellGap) / $perSheet;
// Each receipt is designed at 194 x 92 mm and scaled down to fit its cell.
$designHeight = 92;
$scale = min(1, $cellHeight / $designHeight);
$designWidth = 194;
$scaledHeight = $designHeight * $scale;
$topOffset = max(0, ($cellHeight - $scaledHeight) / 2);
$leftOffset = max(0, ($designWidth - $designWidth * $scale) / 2);
?>
<!DOCTYPE html>
<html lang="<?php echo $isBn ? 'bn' : 'en'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('print_receipts'); ?> - <?php echo t('app_name'); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Serif+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo asset('assets/css/style.css'); ?>" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @page { size: A4 portrait; margin: 0; }
        html, body { margin: 0; padding: 0; }
        body {
            background: #eef2f7;
            font-family: <?php echo $fontFamily; ?>;
            color: #333;
            font-size: 12px;
            line-height: 1.35;
        }
        .toolbar {
            width: 210mm;
            max-width: calc(100% - 16px);
            margin: 20px auto 10px;
            padding: 0;
            justify-content: flex-start;
        }
        .toolbar-actions {
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        .toolbar .btn-tool { min-width: 0; }
        .page {
            width: 210mm;
            height: 297mm;
            box-sizing: border-box;
            padding: 8mm;
            margin: 0 auto 18px;
            background: #fff;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
            page-break-after: always;
            break-after: page;
            overflow: hidden;
        }
        .page:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .cell {
            position: relative;
            width: 100%;
            overflow: hidden;
        }
        .cell + .cell { margin-top: <?php echo $cellGap; ?>mm; }
        .cut-line {
            height: <?php echo $cellGap; ?>mm;
            display: flex;
            align-items: center;
        }
        .cut-line span {
            display: block;
            width: 100%;
            border-top: 1px dotted #6b7280;
        }
        .receipt-inner {
            position: absolute;
            width: <?php echo $designWidth; ?>mm;
            height: <?php echo $designHeight; ?>mm;
            box-sizing: border-box;
            border: 2.5px double #007c47;
            border-radius: 3px;
            padding: 1.5mm 6mm 3mm 6mm;
            background: #fff;
            overflow: hidden;
            transform-origin: top left;
            transform: scale(<?php echo rtrim(rtrim(number_format($scale, 4, '.', ''), '0'), '.'); ?>);
        }
        .r-content { position: relative; z-index: 2; height: 100%; }
        .r-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1px solid #d1d5db;
            padding-bottom: 1.5mm;
            margin-bottom: 1mm;
        }
        .r-title { font-size: 23px; font-weight: 700; color: #007c47; margin: 0; line-height: 1.1; }
        .r-type {
            display: inline-block;
            background: #007c47;
            color: #fff;
            padding: <?php echo $isBn ? '2px 14px' : '1px 12px'; ?>;
            border-radius: 12px;
            font-size: <?php echo $isBn ? '12px' : '11px'; ?>;
            font-weight: 600;
            margin-top: <?php echo $isBn ? '6px' : '2px'; ?>;
            letter-spacing: <?php echo $isBn ? '0' : '0.5px'; ?>;
        }
        .r-meta { text-align: right; font-size: <?php echo $isBn ? '12.5px' : '12px'; ?>; line-height: 1.2; }
        .r-meta .copy { color: #DC2626; font-weight: 700; font-size: <?php echo $isBn ? '13.5px' : '13px'; ?>; }
        .r-grid { display: flex; gap: 6mm; }
        .r-col { flex: 1; min-width: 0; }
        .r-grid .r-col:first-child { flex: 1.35; }
        .r-grid .r-col:last-child { flex: 1; }
        .r-row { display: flex; align-items: baseline; gap: 4px; padding: 0.8px 0; }
        .r-label { 
            white-space: nowrap; 
            font-weight: 600; 
            color: #374151; 
            font-size: <?php echo $isBn ? '15px' : '13.5px'; ?>; 
        }
        .r-val {
            flex: 1;
            min-width: 0;
            border-bottom: 1px dotted #9ca3af;
            color: #007c47;
            font-weight: 600;
            font-size: <?php echo $isBn ? '15.5px' : '14px'; ?>;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .r-val-wrap {
            white-space: normal;
            overflow: visible;
            text-overflow: clip;
            line-height: 1.25;
            font-size: <?php echo $isBn ? '15.5px' : '14px'; ?>;
        }
        .r-total {
            display: flex;
            justify-content: flex-start;
            align-items: baseline;
            gap: 8px;
            margin-top: 0.3mm;
            padding-top: 0.5mm;
            border-top: 1px solid #d1d5db;
        }
        .r-total .lbl { font-weight: 700; font-size: <?php echo $isBn ? '14px' : '13px'; ?>; white-space: nowrap; }
        .r-total .amt { font-size: <?php echo $isBn ? '20px' : '19px'; ?>; font-weight: 700; color: #007c47; }
        .r-words { margin-top: 1mm; font-size: <?php echo $isBn ? '12px' : '11px'; ?>; line-height: 1.2; }
        .r-words .val { font-size: <?php echo $isBn ? '14px' : '13px'; ?>; font-weight: 600; }
        .r-words small { font-weight: 700; }
        .r-words small { font-weight: 700; }
        .r-note { margin-top: 1mm; font-size: 11px; }
        .r-sign { position: absolute; right: 0; bottom: 0; text-align: center; z-index: 2; max-height: 15mm; overflow: visible; }
        .r-sign img { max-height: 10mm; max-width: 45mm; width: auto; height: auto; display: block; margin: 0 auto 0.5mm; object-fit: contain; }
        .r-sign .line {
            border-top: 1px dashed #333;
            padding-top: 1px;
            font-size: 11.5px;
            font-weight: 700;
            color: #555;
            min-width: 38mm;
        }
        .r-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-30deg);
            font-size: 76px;
            font-weight: 900;
            white-space: nowrap;
            pointer-events: none;
            z-index: 1;
            letter-spacing: <?php echo $isBn ? '0' : '3px'; ?>;
            <?php if (!$isBn): ?>text-transform: uppercase;<?php endif; ?>
            user-select: none;
        }

        @media print {
            body { background: #fff; }
            .toolbar, .no-print { display: none !important; }
            .page {
                margin: 0;
                box-shadow: none;
            }
        }
    </style>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>
<body>

    <!-- Toolbar (hidden when printing) -->
    <div class="toolbar no-print flex flex-wrap items-center gap-2">
        <a href="<?php echo url('print-receipts') . '?lang=' . rawurlencode($currentLang); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left mr-1"></i><?php echo t('back'); ?>
        </a>
        <div class="toolbar-actions flex flex-wrap items-center gap-2">
            <span class="text-muted small"><?php echo $totalItems; ?> <?php echo t('receipts_to_print'); ?></span>
            <select class="form-select form-select-sm" style="max-width: 170px; width: 170px;"
                    onchange="location='<?php echo url('print-receipts'); ?>?ids=<?php echo e($idsQuery); ?>&per_page='+this.value+'&lang=<?php echo rawurlencode($currentLang); ?><?php echo $copySuffix; ?>'">
                <option value="all" <?php echo $perPage === 'all' ? 'selected' : ''; ?>><?php echo $isBn ? 'সব রশিদ এক পাতায়' : 'All on one page'; ?></option>
                <option value="2" <?php echo $perPage === '2' ? 'selected' : ''; ?>><?php echo $isBn ? 'প্রতি পাতায় ২টি' : '2 per page'; ?></option>
                <option value="3" <?php echo $perPage === '3' ? 'selected' : ''; ?>><?php echo $isBn ? 'প্রতি পাতায় ৩টি' : '3 per page'; ?></option>
                <option value="4" <?php echo $perPage === '4' ? 'selected' : ''; ?>><?php echo $isBn ? 'প্রতি পাতায় ৪টি' : '4 per page'; ?></option>
            </select>
            <?php if ($isBn): ?>
                <a class="btn btn-outline-dark btn-sm btn-tool" href="<?php echo url('print-receipts') . '?lang=en&per_page=' . rawurlencode($perPage) . '&ids=' . e($idsQuery) . $copySuffix; ?>"><i class="bi bi-translate mr-1"></i>English</a>
            <?php else: ?>
                <a class="btn btn-outline-dark btn-sm btn-tool" href="<?php echo url('print-receipts') . '?lang=bn&per_page=' . rawurlencode($perPage) . '&ids=' . e($idsQuery) . $copySuffix; ?>"><i class="bi bi-translate mr-1"></i>বাংলা</a>
            <?php endif; ?>
            <?php if ($copyType === 'original'): ?>
                <a class="btn btn-outline-warning btn-sm btn-tool" href="<?php echo url('print-receipts') . '?ids=' . e($idsQuery) . '&per_page=' . rawurlencode($perPage) . '&lang=' . rawurlencode($currentLang) . '&copy=tenant'; ?>"><i class="bi bi-files mr-1"></i><?php echo $isBn ? 'ভাড়াটিয়া কপি' : 'Tenant Copy'; ?></a>
            <?php else: ?>
                <a class="btn btn-outline-secondary btn-sm btn-tool" href="<?php echo url('print-receipts') . '?ids=' . e($idsQuery) . '&per_page=' . rawurlencode($perPage) . '&lang=' . rawurlencode($currentLang); ?>"><i class="bi bi-file-earmark mr-1"></i><?php echo $isBn ? 'মূল কপি' : 'Original'; ?></a>
            <?php endif; ?>
            <button class="btn btn-primary btn-sm btn-tool" onclick="printReceipts()"><i class="bi bi-printer mr-1"></i><?php echo t('print'); ?></button>
            <button class="btn btn-outline-secondary btn-sm btn-tool" onclick="downloadPDF()"><i class="bi bi-file-earmark-pdf mr-1"></i><?php echo t('download_pdf'); ?></button>
        </div>
    </div>

    <div id="printArea">
    <?php foreach ($pages as $pageItems): ?>
    <div class="page">
        <?php foreach ($pageItems as $itemIdx => $item): ?>
        <?php
            $receipt = $item['receipt'];
            $receiptNo = $item['receiptNo'];
            $totalAmount = $item['totalAmount'];
            $amountWords = $item['amountWords'];
            $cur = $item['cur'];
            $monthLabel = $item['monthLabel'];
            $monthNameBn = $item['monthNameBn'];
            $formattedDate = $item['formattedDate'];
            $propertyType = $item['propertyType'];
            $isCommercialFloor = $item['isCommercialFloor'];
            $receiptType = $item['receiptType'];
            $propertyLabelEn = $item['propertyLabelEn'];
            $propertyLabelBn = $item['propertyLabelBn'];
            $typeLabel = $item['typeLabel'];
            $feeRowLabel = $item['feeRowLabel'];
            $holdingLabel = $item['holdingLabel'];
            $holdingLabelBn = $item['holdingLabelBn'];
            $shopName = $item['shopName'];
            $holdingNo = $item['holdingNo'];
            $landownerName = $item['landownerName'];
            $noteStyle = $item['noteStyle'];
            $paymentStatus = $item['paymentStatus'];
            $watermarkText = $item['watermarkText'];
            $watermarkColor = $item['watermarkColor'];
            $paidAmountDisplay = $item['paidAmountDisplay'];
            $balanceDisplay = $item['balanceDisplay'];
            $sigSrc = $item['sigSrc'];
            $copyLabel = $item['copyLabel'];
        ?>
        <div class="cell" style="height: <?php echo rtrim(rtrim(number_format($cellHeight, 2, '.', ''), '0'), '.'); ?>mm;">
            <div class="receipt-inner" style="top: <?php echo rtrim(rtrim(number_format($topOffset, 2, '.', ''), '0'), '.'); ?>mm; left: <?php echo rtrim(rtrim(number_format($leftOffset, 2, '.', ''), '0'), '.'); ?>mm;">
                <div class="r-watermark" style="color: <?php echo $watermarkColor; ?>;"><?php echo e($watermarkText); ?></div>
                <div class="r-content">
                    <div class="r-head">
                        <div>
                            <h1 class="r-title"><?php echo t('money_receipt'); ?></h1>
                            <div class="r-type"><?php echo $isBn ? e($typeLabel) : e(strtoupper($typeLabel)); ?></div>
                        </div>
                        <div class="r-meta">
                            <div class="copy" style="<?php echo $copyType === 'tenant' ? 'color:#b45309;' : ''; ?>"><?php echo e($copyLabel); ?></div>
                            <div><?php echo t('receipt_no_short'); ?>: <?php echo e(bnNumeral($receiptNo)); ?></div>
                            <div><?php echo t('date'); ?>: <?php echo e(bnNumeral($formattedDate)); ?></div>
                            <div style="font-weight:700; color:<?php echo $paymentStatus === 'paid' ? '#15803d' : ($paymentStatus === 'partial' ? '#b45309' : '#b91c1c'); ?>;">
                                <?php echo e($watermarkText); ?>
                            </div>
                        </div>
                    </div>

                    <div class="r-grid">
                        <div class="r-col">
                            <?php if ($propertyType === 'shop'): ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? ($isCommercialFloor ? 'বাণিজ্যিক স্থানের নাম' : 'দোকানের নাম') : ($isCommercialFloor ? 'Commercial Space Name' : 'Shop Name'); ?> :</span>
                                <span class="r-val"><?php echo e(localizeText($shopName !== '' ? $shopName : '—')); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? ($isCommercialFloor ? 'ইউনিট নং' : 'দোকান নং') : ($isCommercialFloor ? 'Unit No' : 'Shop No'); ?> :</span>
                                <span class="r-val"><?php echo e(bnFlatCode($receipt['flat_no'])); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'ভবন' : 'Building'; ?> :</span>
                                <span class="r-val"><?php echo e(localizeText($receipt['building_name'])); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'হোল্ডিং নং' : 'Holding No'; ?> :</span>
                                <span class="r-val"><?php echo e($holdingNo !== '' ? bnFlatCode($holdingNo) : '—'); ?></span>
                            </div>
                            <?php else: ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? e($propertyLabelBn) . ' নাম' : 'Property / ' . e($propertyLabelEn) . ' Name'; ?> :</span>
                                <span class="r-val"><?php echo e(localizeText($receipt['building_name'])); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? e($holdingLabelBn) : e($holdingLabel); ?> :</span>
                                <span class="r-val"><?php echo e(bnFlatCode($receipt['flat_no'])); ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'ঠিকানা' : 'Address'; ?> :</span>
                                <span class="r-val r-val-wrap"><?php echo e(localizeText($receipt['building_address'])); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'মালিকের নাম' : 'Landlord Name'; ?> :</span>
                                <span class="r-val"><?php echo e(localizeName($landownerName !== '' ? $landownerName : '—')); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'ভাড়াটিয়ার নাম' : 'Tenant Name'; ?> :</span>
                                <span class="r-val"><?php echo e(localizeName($receipt['tenant_name'])); ?></span>
                            </div>
                            <?php if ($receipt['tenant_phone']): ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'ফোন' : 'Phone'; ?> :</span>
                                <span class="r-val"><?php echo e(bnNumeral(enDigits($receipt['tenant_phone']))); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="r-col">
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'সাল' : 'Year'; ?> :</span>
                                <span class="r-val"><?php echo e(bnNumeral($receipt['year'])); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'মাস' : 'Month'; ?> :</span>
                                <span class="r-val"><?php echo e($isBn ? $monthNameBn : $monthLabel); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo e($feeRowLabel); ?></span>
                                <span class="r-val"><?php echo $cur . ' ' . fmtAmtPrint($receipt['amount'], $isBn); ?></span>
                            </div>
                            <?php if ($propertyType !== 'shop' && $receiptType === 'rent'): ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'পার্কিং বিল' : 'Parking Bill'; ?> :</span>
                                <span class="r-val"><?php echo $cur . ' ' . fmtAmtPrint($receipt['parking_amount'], $isBn); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'গ্যাস বিল' : 'Gas Bill'; ?> :</span>
                                <span class="r-val"><?php echo $cur . ' ' . fmtAmtPrint($receipt['gas_amount'], $isBn); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'বর্জ্য ব্যবস্থাপনা বিল' : 'Waste Management Bill'; ?> :</span>
                                <span class="r-val"><?php echo $cur . ' ' . fmtAmtPrint($receipt['waste_fee'], $isBn); ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'পানি বিল' : 'Water Bill'; ?> :</span>
                                <span class="r-val"><?php echo $cur . ' ' . fmtAmtPrint($receipt['water_fee'], $isBn); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ((float)$receipt['arrears'] > 0): ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo t('arrears'); ?> :</span>
                                <span class="r-val"><?php echo $cur . ' ' . fmtAmtPrint($receipt['arrears'], $isBn); ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="r-row">
                                <span class="r-label"><?php echo $isBn ? 'পেমেন্ট পদ্ধতি' : 'Payment Method'; ?> :</span>
                                <span class="r-val"><?php echo e(t($receipt['payment_method'] ?? '', ucfirst((string)($receipt['payment_method'] ?? '')))); ?></span>
                            </div>
                            <?php if ($paymentStatus === 'partial'): ?>
                            <div class="r-row">
                                <span class="r-label" style="color:#b45309;"><?php echo $isBn ? 'পরিশোধিত' : 'Paid'; ?> :</span>
                                <span class="r-val" style="color:#b45309;"><?php echo $cur . ' ' . $paidAmountDisplay; ?></span>
                            </div>
                            <div class="r-row">
                                <span class="r-label" style="color:#dc2626;"><?php echo $isBn ? 'বকেয়া' : 'Balance Due'; ?> :</span>
                                <span class="r-val" style="color:#dc2626;"><?php echo $cur . ' ' . $balanceDisplay; ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="r-total">
                        <span class="lbl"><?php echo $isBn ? 'মোট পরিমাণ' : 'Total Amount'; ?> :</span>
                        <span class="amt"><?php echo $cur . ' ' . fmtAmtPrint($totalAmount, $isBn); ?> /- <?php echo t('taka_only'); ?></span>
                    </div>

                    <div class="r-words">
                        <strong><?php echo $isBn ? 'কথায়' : 'Amount in Words'; ?>:</strong>
                        <span class="val"><?php echo e($amountWords); ?></span>
                        <small class="text-uppercase text-muted"><?php echo t('taka_only'); ?></small>
                    </div>

                    <?php if ($propertyType !== 'shop' && !empty($receipt['note'])): ?>
                    <div class="r-note">
                        <strong><?php echo t('note'); ?>:</strong>
                        <span style="<?php echo $noteStyle; ?>"><?php echo e(localizeText($receipt['note'])); ?></span>
                    </div>
                    <?php endif; ?>

                    <div class="r-sign">
                        <img src="<?php echo e($sigSrc); ?>" alt="Owner Signature">
                        <div class="line"><?php echo $isBn ? 'মালিকের স্বাক্ষর' : "Owner's Signature"; ?></div>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($itemIdx < count($pageItems) - 1): ?>
        <div class="cut-line"><span></span></div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    </div>

    <?php
        $pdfFirst = $items[0]['receipt'] ?? [];
        $pdfLast = $items[count($items) - 1]['receipt'] ?? $pdfFirst;
        $pdfTenant = trim((string)($pdfFirst['tenant_name'] ?? 'Tenant'));
        if ($isBn) { $pdfTenant = localizeName($pdfTenant); }
        $pdfShortMonth = function ($m) use ($isBn) {
            if ($m < 1 || $m > 12) { return ''; }
            if ($isBn) {
                $bnShort = [1 => 'জানু', 2 => 'ফেব্রু', 3 => 'মার্চ', 4 => 'এপ্রি', 5 => 'মে', 6 => 'জুন',
                            7 => 'জুলা', 8 => 'আগ', 9 => 'সেপ্টে', 10 => 'অক্টো', 11 => 'নভে', 12 => 'ডিসে'];
                return $bnShort[(int)$m];
            }
            return date('M', mktime(0, 0, 0, (int)$m, 1));
        };
        $pdfYear = function ($y) use ($isBn) {
            return $isBn ? bnNumeral((string)(int)$y) : (string)(int)$y;
        };
        $pdfFromMonth = $pdfShortMonth($pdfFirst['month'] ?? 0);
        $pdfFromYear = $pdfYear($pdfFirst['year'] ?? 0);
        $pdfToMonth = $pdfShortMonth($pdfLast['month'] ?? 0);
        $pdfToYear = $pdfYear($pdfLast['year'] ?? 0);
        $pdfPrefix = trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '_', $pdfTenant), '_');
        if ($pdfPrefix === '') { $pdfPrefix = $isBn ? 'ভাড়াটিয়া' : 'Tenant'; }
        if ($pdfFromMonth === $pdfToMonth && $pdfFromYear === $pdfToYear) {
            $pdfRange = $pdfFromMonth . '_' . $pdfFromYear;
        } elseif ($pdfFromYear === $pdfToYear) {
            $pdfRange = $pdfFromMonth . '_থেকে_' . $pdfToMonth . '_' . $pdfFromYear;
            if (!$isBn) { $pdfRange = $pdfFromMonth . '_to_' . $pdfToMonth . '_' . $pdfFromYear; }
        } else {
            $pdfRange = $pdfFromMonth . '_' . $pdfFromYear . '_থেকে_' . $pdfToMonth . '_' . $pdfToYear;
            if (!$isBn) { $pdfRange = $pdfFromMonth . '_' . $pdfFromYear . '_to_' . $pdfToMonth . '_' . $pdfToYear; }
        }
        $pdfName = $pdfPrefix . '_' . $pdfRange;
    ?>
    <script>
    var pdfBaseName = '<?php echo e($pdfName); ?>';
    var pdfIsBn = <?php echo $isBn ? 'true' : 'false'; ?>;
    var originalTitle = document.title;
    function bnDigits(s) {
        if (!pdfIsBn) { return s; }
        var map = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        return String(s).replace(/[0-9]/g, function (d) { return map[+d]; });
    }
    function buildPdfFileName() {
        var now = new Date();
        var p2 = function (n) { return String(n).padStart(2, '0'); };
        var time = bnDigits(p2(now.getHours()) + p2(now.getMinutes()) + p2(now.getSeconds()));
        return pdfBaseName + '_' + time + '.pdf';
    }
    function printReceipts() {
        document.title = buildPdfFileName().replace(/\.pdf$/i, '');
        window.print();
    }
    window.addEventListener('beforeprint', function () {
        document.title = buildPdfFileName().replace(/\.pdf$/i, '');
    });
    window.addEventListener('afterprint', function () {
        document.title = originalTitle;
    });
    function downloadPDF() {
        if (typeof html2pdf === 'undefined') {
            alert('PDF generation library not loaded. Please refresh the page.');
            return;
        }
        var pages = document.querySelectorAll('#printArea .page');
        pages.forEach(function (p) {
            p.style.margin = '0';
            p.style.boxShadow = 'none';
            p.style.height = '296.5mm';
            p.style.pageBreakAfter = 'auto';
            p.style.breakAfter = 'auto';
        });
        var opt = {
            margin: 0,
            filename: buildPdfFileName(),
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, logging: false, backgroundColor: '#fff' },
            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
            pagebreak: { mode: ['css', 'legacy'] }
        };
        html2pdf().set(opt).from(document.getElementById('printArea')).save().finally(function () {
            pages.forEach(function (p) {
                p.style.margin = '';
                p.style.boxShadow = '';
                p.style.height = '';
                p.style.pageBreakAfter = '';
                p.style.breakAfter = '';
            });
        });
    }
    </script>

</body>
</html>
