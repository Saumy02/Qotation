<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

require_login();

$quotationModel = new Quotation($pdo);
$settingModel   = new Setting($pdo);

$id       = isset($_GET['id']) ? intval($_GET['id']) : 0;
$q        = $quotationModel->getDetails($id);
$settings = $settingModel->getSettings();

if (!$q) {
    die("Quotation not found.");
}

$remarkText = $q['remark'] ?? '';
$remarkText = is_string($remarkText) ? trim($remarkText) : '';

if (!has_role('admin') && $q['user_id'] != $_SESSION['user_id']) {
    die("Unauthorized access.");
}

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Quotation – <?php echo $q['quotation_no']; ?></title>
<style>
/* Global reset */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

/* Page settings – A4 with comfortable margins */
@page {
    size: A4;
    margin: 12mm 10mm 15mm 10mm;
}

body {
    background: white;
    font-family: 'DejaVu Sans', Arial, sans-serif;
    font-size: 11px;
    line-height: 1.4;
    color: #333;
}

/* Main container – uses 100% of available page width */
.container {
    width: 100%;
    max-width: 100%;
}

/* Blocks – prevent overflow, avoid page breaks inside */
.box {
    border: 1px solid #222;
    margin-bottom: 6px;
    width: 100%;
    overflow: hidden;
    page-break-inside: avoid;
    break-inside: avoid;
}

.box-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;  /* helps control column widths */
}

.box-table td, 
.box-table th {
    border: 1px solid #222;
    padding: 4px 5px;
    font-size: 11px;
    vertical-align: top;
    word-wrap: break-word;
}

.box-table th {
    background: #f2f2f2;
    font-weight: 700;
    text-align: left;
}

/* Company header */
.company-name {
    font-weight: 700;
    font-size: 13px;
}

.text-right {
    text-align: right;
}

.text-center {
    text-align: center;
}

/* Items table – column widths in percentage to fit A4 */
.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 6px;
    table-layout: fixed;
}

.items-table th,
.items-table td {
    border: 1px solid #222;
    padding: 4px 5px;
    font-size: 11px;
    vertical-align: top;
    word-wrap: break-word;
}

.items-table thead th {
    background: #f2f2f2;
    font-weight: 700;
}

.items-separator {
    height: 3px;
    background: #ff6a00;
    padding: 0 !important;
    border: 0 !important;
}

.product-code {
    font-weight: 700;
}

.subtle {
    font-size: 9px;
    line-height: 1.2;
}

.logo-img {
    max-height: 45px;
    max-width: 150px;
}

/* Footer (no flex, just normal flow) */
.footer {
    text-align: center;
    font-size: 8px;
    color: #b04000;
    border-top: 1px solid #ddd;
    padding-top: 4px;
    margin-top: 8px;
}

/* Items table: allow page breaks so it never gets dropped */
.items-table {
    page-break-inside: auto;
}

/* But try to keep each individual item row together */
.items-table tbody tr {
    page-break-inside: avoid;
    break-inside: avoid;
}

/* Totals table inside terms+totals box */
.totals-table {
    width: 100%;
    border-collapse: collapse;
}
.totals-table td {
    padding: 3px 5px;
    font-size: 11px;
    border: 1px solid #ccc;
}
.totals-table tr:last-child td {
    background: #f0f0f0;
    font-weight: 700;
    border-top: 2px solid #555;
}
</style>
</head>
<body>

<div class="container">
    <!-- ① Header -->
    <div class="box">
        <table class="box-table">
            <tr>
                <td style="width: 35%; vertical-align: middle;">
                    <?php 
                    // Logo as base64
                    $logoHtml = '';
                    if (!empty($settings['logo_path'])) {
                        $logoRelPath = ltrim($settings['logo_path'], '/');
                        $logoPath = $_SERVER['DOCUMENT_ROOT'] . '/' . $logoRelPath;
                        if (!file_exists($logoPath)) {
                            $logoPath = __DIR__ . '/../' . $logoRelPath;
                        }
                        if (file_exists($logoPath)) {
                            $logoData = base64_encode(file_get_contents($logoPath));
                            $logoExt  = pathinfo($logoPath, PATHINFO_EXTENSION);
                            $logoHtml = '<img src="data:image/' . $logoExt . ';base64,' . $logoData . '" class="logo-img" alt="Logo">';
                        }
                    }
                    echo $logoHtml ?: '<span class="company-name">' . htmlspecialchars($settings['company_name']) . '</span>';
                    ?>
                 </td>
                <td style="width: 65%; text-align: right;">
                    <div class="company-name"><?php echo htmlspecialchars($settings['company_name']); ?></div>
                    <div class="subtle"><?php echo nl2br(htmlspecialchars($settings['company_address'])); ?></div>
                    <?php if (($settings['show_company_phone']??1) && !empty($settings['company_phone'])): ?>
                        <div class="subtle"><strong>Ph:</strong> <?php echo htmlspecialchars($settings['company_phone']); ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_company_email']??1) && !empty($settings['company_email'])): ?>
                        <div class="subtle"><strong>Email:</strong> <?php echo htmlspecialchars($settings['company_email']); ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_gstin']??1) && !empty($settings['gst_number'])): ?>
                        <div class="subtle"><strong>GSTIN:</strong> <?php echo htmlspecialchars($settings['gst_number']); ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_pan']??1) && !empty($settings['pan'])): ?>
                        <div class="subtle"><strong>PAN:</strong> <?php echo htmlspecialchars($settings['pan']); ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_cin']??0) && !empty($settings['cin'])): ?>
                        <div class="subtle"><strong>CIN:</strong> <?php echo htmlspecialchars($settings['cin']); ?></div>
                    <?php endif; ?>
                 </td>
            <tr>
        </table>
    </div>

    <!-- ② Customer + Quotation Details -->
    <div class="box">
        <table class="box-table">
            <tr>
                <th style="width: 60%;">Customer Details</th>
                <th style="width: 40%;">Quotation Details</th>
            </tr>
            <tr>
                <td>
                    <?php if (!empty(trim($q['customer_company_name']??''))): ?>
                        <div><strong><?php echo htmlspecialchars($q['customer_company_name']); ?></strong></div>
                    <?php endif; ?>
                    <div><strong><?php echo htmlspecialchars($q['customer_name']); ?></strong></div>
                    <div><?php echo nl2br(htmlspecialchars($q['customer_address'])); ?></div>
                    <?php if (!empty(trim($q['customer_phone']??''))): ?>
                        <div><strong>Phone:</strong> <?php echo htmlspecialchars($q['customer_phone']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty(trim($q['customer_email']??''))): ?>
                        <div><strong>Email:</strong> <?php echo htmlspecialchars($q['customer_email']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty(trim($q['customer_gstin']??''))): ?>
                        <div><strong>GSTIN:</strong> <?php echo htmlspecialchars($q['customer_gstin']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty(trim($q['partner_name']??''))): ?>
                        <div style="margin-top:4px; padding-top:4px; border-top:1px solid #ddd;">
                            <?php if (!empty(trim($q['partner_company_name']??''))): ?>
                                <div><strong><?php echo htmlspecialchars($q['partner_company_name']); ?></strong></div>
                            <?php endif; ?>
                            <div><strong>Partner: <?php echo htmlspecialchars($q['partner_name']); ?></strong></div>
                            <?php if (!empty(trim($q['partner_address']??''))): ?>
                                <div><?php echo nl2br(htmlspecialchars($q['partner_address'])); ?></div>
                            <?php endif; ?>
                            <?php if (!empty(trim($q['partner_phone']??''))): ?>
                                <div><strong>Phone:</strong> <?php echo htmlspecialchars($q['partner_phone']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty(trim($q['partner_email']??''))): ?>
                                <div><strong>Email:</strong> <?php echo htmlspecialchars($q['partner_email']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty(trim($q['partner_gstin']??''))): ?>
                                <div><strong>GSTIN:</strong> <?php echo htmlspecialchars($q['partner_gstin']); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td>
                    <div><strong>QUOTATION NO</strong> <?php echo htmlspecialchars($q['quotation_no']); ?></div>
                    <div><strong>SALES PERSON</strong> <?php echo htmlspecialchars($q['sales_person_name']); ?></div>
                    <div><strong>E-mail</strong> <?php echo htmlspecialchars($q['sales_person_email']); ?></div>
                    <?php if (!empty(trim($q['sales_person_phone'] ?? ''))): ?>
                        <div><strong>Phone</strong> <?php echo htmlspecialchars($q['sales_person_phone']); ?></div>
                    <?php endif; ?>
                    <div><strong>DATE</strong> <?php echo date('d F Y', strtotime($q['created_at'])); ?></div>
                 </td>
            </tr>
            <?php if ($remarkText !== ''): ?>
                <tr><th colspan="2">Remark</th></tr>
                <tr><td colspan="2"><?php echo nl2br(htmlspecialchars($remarkText)); ?></td></tr>
            <?php endif; ?>
        </table>
    </div>

    <!-- ③ Items Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width:36px; text-align:center;">Sl No</th>
                <th>Product Description</th>
                <th style="width:68px; text-align:center;">HSN/SAC</th>
                <th style="width:88px; text-align:right;">Unit Price</th>
                <th style="width:36px; text-align:center;">Qty</th>
                <th style="width:88px; text-align:right;">Total</th>
            </tr>
            <tr><td class="items-separator" colspan="6"></td></tr>
        </thead>
        <tbody>
            <?php foreach ($q['items'] as $i => $item): ?>
            <tr>
                <td style="text-align:center;"><?php echo $i+1; ?></td>
                <td>
                    <div class="product-code"><?php echo htmlspecialchars($item['code']); ?></div>
                    <?php if (strtoupper($item['code']) === 'BUYBACK' || $item['unit_price'] < 0): ?>
                        <div><strong style="color:#dc3545;">Buy Back</strong></div>
                    <?php endif; ?>
                    <div><?php echo nl2br(htmlspecialchars($item['description'])); ?></div>
                    <?php if ($item['warranty']): ?>
                        <div class="subtle"><strong>Warranty:</strong> <?php echo htmlspecialchars($item['warranty']); ?></div>
                    <?php endif; ?>
                </td>
                <td style="text-align:center;"><?php echo htmlspecialchars($item['hsn']); ?></td>
                <td style="text-align:right;">₹ <?php echo number_format($item['unit_price'], 2); ?></td>
                <td style="text-align:center;"><?php echo $item['qty']; ?></td>
                <td style="text-align:right;">₹ <?php echo number_format($item['total'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- ④ Terms & Totals -->
    <div class="box">
        <table class="box-table">
            <tr>
                <td style="width: 55%; vertical-align: top;">
                    <div style="font-size: 10px;">
                        <strong>Terms &amp; Conditions</strong><br>
                        <?php
                        $taxNote = !empty(trim($q['tax_note']??'')) ? trim($q['tax_note'])
                                 : ($q['gst_percent'] > 0 ? 'Prices are inclusive of taxes (GST included in total).'
                                                         : 'Prices are exclusive of taxes (GST Extra).');
                        ?>
                        <div><strong>Taxes:</strong> <?php echo htmlspecialchars($taxNote); ?></div>
                        <div><strong>Validity:</strong> <?php echo intval($q['validity_days']); ?> days</div>
                        <div><strong>Payment:</strong> <?php echo nl2br(htmlspecialchars($q['payment_terms'] ?: '100% Advance along with Purchase Order.')); ?></div>
                        <div><strong>Delivery:</strong> <?php echo htmlspecialchars($q['delivery_timeline'] ?: ''); ?></div>
                    </div>
                </td>
                <td style="width: 45%; vertical-align: top; background: #fafafa;">
                    <table class="totals-table">
                        <tr>
                            <td style="font-weight:600;">Subtotal</td>
                            <td class="text-right">₹ <?php echo number_format($q['subtotal'], 2); ?></td>
                        </tr>
                        <?php if (!empty($q['buy_back_cost']) && floatval($q['buy_back_cost']) > 0): ?>
                        <tr>
                            <td style="font-weight:600; color:#dc3545;">Buy Back Deduction</td>
                            <td class="text-right" style="color:#dc3545;">- ₹ <?php echo number_format(floatval($q['buy_back_cost']), 2); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!empty($q['gst_percent']) && floatval($q['gst_percent']) > 0): ?>
                        <tr>
                            <td style="font-weight:600;">GST (<?php echo $q['gst_percent']; ?>%)</td>
                            <td class="text-right">₹ <?php echo number_format($q['gst_amount'], 2); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <td>Grand Total</td>
                            <td class="text-right">₹ <?php echo number_format($q['grand_total'], 2); ?></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- ⑤ Notes -->
    <div class="box">
        <table class="box-table">
            <tr><th>Note</th></tr>
            <tr>
                <td>
                    <?php
                    $notesData = !empty(trim($q['notes']??'')) ? $q['notes'] : "1. Warranty as mentioned in product details.\n2. Product support as applicable.";
                    $notesLines = explode("\n", $notesData);
                    echo "<ol style='margin:0; padding-left: 16px;'>";
                    foreach ($notesLines as $line) {
                        $line = trim($line);
                        if ($line) {
                            $line = preg_replace('/^(\d+\.|-|\*)\s*/', '', $line);
                            echo "<li style='margin-bottom: 2px;'>" . htmlspecialchars($line) . "</li>";
                        }
                    }
                    echo "</ol>";
                    ?>
                </td>
            </tr>
        </table>
    </div>

    <!-- ⑥ Bank Details -->
    <?php if (($settings['show_bank_details']??1) && (!empty($settings['bank_name']) || !empty($settings['bank_account_no']) || !empty($settings['bank_branch_ifsc']) || !empty($settings['bank_details']))): ?>
    <div class="box">
        <table class="box-table">
            <tr><td>
                <strong>Company's Bank Details</strong><br>
                <?php if (!empty($settings['bank_name'])): ?>
                    <strong>Bank Name:</strong> <?php echo htmlspecialchars($settings['bank_name']); ?><br>
                <?php endif; ?>
                <?php if (!empty($settings['bank_account_no'])): ?>
                    <strong>A/c No.:</strong> <?php echo htmlspecialchars($settings['bank_account_no']); ?><br>
                <?php endif; ?>
                <?php if (!empty($settings['bank_branch_ifsc'])): ?>
                    <strong>Branch &amp; IFS Code:</strong> <?php echo htmlspecialchars($settings['bank_branch_ifsc']); ?><br>
                <?php endif; ?>
                <?php if (!empty($settings['bank_details'])): ?>
                    <?php echo nl2br(htmlspecialchars($settings['bank_details'])); ?>
                <?php endif; ?>
            </td></tr>
        </table>
    </div>
    <?php endif; ?>

    <!-- Footer (normal flow, no flex) -->
    <div class="footer"><?php echo htmlspecialchars($settings['company_name']); ?> Proprietary</div>
</div>

</body>
</html>
<?php
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');
$options->set('dpi', 96);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename = 'Quotation-' . str_replace('/', '-', $q['quotation_no']) . '.pdf';
$dompdf->stream($filename, ['Attachment' => true]);
exit;