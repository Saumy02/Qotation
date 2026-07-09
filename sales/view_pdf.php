<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_login();

$quotationModel = new Quotation($pdo);
$settingModel   = new Setting($pdo);

$id       = isset($_GET['id']) ? intval($_GET['id']) : 0;
$q        = $quotationModel->getDetails($id);
$settings = $settingModel->getSettings();

if (!$q) { die("Quotation not found."); }

$remarkText = $q['remark'] ?? '';
$remarkText = is_string($remarkText) ? trim($remarkText) : '';

if (!has_role('admin') && $q['user_id'] != $_SESSION['user_id']) {
    die("Unauthorized access.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Quotation – <?php echo $q['quotation_no']; ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
<style>
* { margin:0; padding:0; box-sizing:border-box; }

body {
    background: #c8c8c8;
    font-family: Arial, sans-serif;
    font-size: 12px;
    line-height: 1.4;
    color: #333;
    padding: 20px;
}

.action-bar {
    width: 210mm;
    margin: 0 auto 12px;
    display: flex;
    gap: 10px;
    justify-content: center;
}

/*
  A4 page: fixed 297mm height so the spacer can push footer to bottom.
  padding: 12mm top/bottom, 10mm sides — matches @page margins in PDF.
*/
.a4-page {
    background: #fff;
    width: 210mm;
    height: 297mm;
    margin: 0 auto;
    padding: 10mm 10mm;
    box-shadow: 0 4px 32px rgba(0,0,0,.2);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

/* content area grows; footer uses margin-top:auto to stick to bottom */
.a4-body {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-height: 0;
}

.doc-footer {
    margin-top: auto;    /* pushes footer to bottom of flex container */
    padding-top: 5px;
    border-top: 1px solid #ddd;
    text-align: center;
    font-size: 9px;
    color: #b04000;
    flex-shrink: 0;
}

/* ── Document styles (same as PDF) ── */
.box { border:1px solid #222; margin-bottom:5px; }
.box-table { width:100%; border-collapse:collapse; }
.box-table td, .box-table th {
    border:1px solid #222; padding:4px 6px;
    font-size:12px; vertical-align:top;
}
.box-table th { background:#f2f2f2; font-weight:700; text-align:left; }

.company-name { font-weight:700; font-size:13px; }
.text-right  { text-align:right; }
.text-center { text-align:center; }

.items-table { width:100%; border-collapse:collapse; margin-bottom:5px; }
.items-table th, .items-table td {
    border:1px solid #222; padding:4px 6px;
    font-size:12px; vertical-align:top;
}
.items-table thead th { background:#f2f2f2; font-weight:700; }

.items-separator {
    height:3px; background:#ff6a00; padding:0 !important;
    border-left:1px solid #222; border-right:1px solid #222;
    border-bottom:1px solid #222; border-top:0;
}
.product-code { font-weight:700; }
.subtle { font-size:10px; line-height:1.2; }
.logo-img { max-height:50px; }

/* ── Print ── */
@media print {
    @page {
        size:A4;
        margin: 0;
    }
    body { background:white; padding:0; }
    .a4-page {
        box-shadow:none; border:none;
        width:100%; height:auto; min-height:277mm;
        padding:8mm; margin:0;
    }
    .action-bar { display:none !important; }
}
</style>
</head>
<body>

<div class="action-bar">
    <button onclick="window.print()" class="btn btn-success btn-lg">
        <i class="bi bi-file-earmark-pdf me-2"></i>Download PDF
    </button>
    <a href="dashboard.php" class="btn btn-outline-secondary btn-lg">Back to Dashboard</a>
</div>

<div class="a4-page">
<div class="a4-body">

    <!-- ① Header -->
    <div class="box">
        <table class="box-table">
            <tr>
                <td style="width:40%;vertical-align:middle;padding:5px 7px;">
                    <?php if ($settings['logo_path']): ?>
                        <img src="../<?php echo $settings['logo_path']; ?>" class="logo-img" alt="Logo">
                    <?php else: ?>
                        <span class="company-name"><?php echo $settings['company_name']; ?></span>
                    <?php endif; ?>
                </td>
                <td style="width:60%;padding:5px 7px;" class="text-right">
                    <div class="company-name"><?php echo $settings['company_name']; ?></div>
                    <div class="subtle"><?php echo nl2br($settings['company_address']); ?></div>
                    <?php if (($settings['show_company_phone']??1) && !empty($settings['company_phone'])): ?>
                        <div class="subtle"><strong>Ph:</strong> <?php echo $settings['company_phone']; ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_company_email']??1) && !empty($settings['company_email'])): ?>
                        <div class="subtle"><strong>Email:</strong> <?php echo $settings['company_email']; ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_gstin']??1) && !empty($settings['gst_number'])): ?>
                        <div class="subtle"><strong>GSTIN:</strong> <?php echo $settings['gst_number']; ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_pan']??1) && !empty($settings['pan'])): ?>
                        <div class="subtle"><strong>PAN:</strong> <?php echo $settings['pan']; ?></div>
                    <?php endif; ?>
                    <?php if (($settings['show_cin']??0) && !empty($settings['cin'])): ?>
                        <div class="subtle"><strong>CIN:</strong> <?php echo $settings['cin']; ?></div>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
    </div>

    <!-- ② Customer / Quotation Details -->
    <div class="box">
        <table class="box-table">
            <tr>
                <th style="width:60%;">Customer Details</th>
                <th style="width:40%;">Quotation Details</th>
            </tr>
            <tr>
                <td style="padding:4px 6px;">
                    <?php if (!empty(trim($q['customer_company_name']??''))): ?>
                        <div><strong><?php echo htmlspecialchars($q['customer_company_name']); ?></strong></div>
                    <?php endif; ?>
                    <div><strong><?php echo $q['customer_name']; ?></strong></div>
                    <div><?php echo nl2br($q['customer_address']); ?></div>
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
                        <div style="margin-top:5px;padding-top:5px;border-top:1px solid #ddd;">
                            <?php if (!empty(trim($q['partner_company_name']??''))): ?>
                                <div><strong><?php echo htmlspecialchars($q['partner_company_name']); ?></strong></div>
                            <?php endif; ?>
                            <div><strong>Partner: <?php echo htmlspecialchars($q['partner_name']); ?></strong></div>
                            <?php if (!empty(trim($q['partner_address']??''))): ?>
                                <div><?php echo nl2br($q['partner_address']); ?></div>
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
                <td style="padding:4px 6px;">
                    <div><strong>QUOTATION NO</strong> <?php echo $q['quotation_no']; ?></div>
                    <div><strong>SALES PERSON</strong> <?php echo $q['sales_person_name']; ?></div>
                    <div><strong>E-mail</strong> <?php echo $q['sales_person_email']; ?></div>
                    <?php if (!empty(trim($q['sales_person_phone']??''))): ?>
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
                <th style="width:36px;">Sl No</th>
                <th>Product Description</th>
                <th style="width:68px;" class="text-center">HSN/SAC</th>
                <th style="width:88px;" class="text-right">Unit Price</th>
                <th style="width:36px;" class="text-center">Qty</th>
                <th style="width:88px;" class="text-right">Total</th>
            </tr>
            <tr><td class="items-separator" colspan="6"></td></tr>
        </thead>
        <tbody>
            <?php foreach ($q['items'] as $i => $item): ?>
            <tr>
                <td class="text-center"><?php echo $i+1; ?></td>
                <td>
                    <div class="product-code"><?php echo $item['code']; ?></div>
                    <?php if (strtoupper($item['code'])==='BUYBACK'): ?>
                        <div><strong style="color:#dc3545;">Buy Back</strong></div>
                    <?php endif; ?>
                    <div><?php echo nl2br($item['description']); ?></div>
                    <?php if ($item['warranty']): ?>
                        <div class="subtle"><strong>Warranty:</strong> <?php echo $item['warranty']; ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-center"><?php echo $item['hsn']; ?></td>
                <td class="text-right">₹ <?php echo number_format($item['unit_price'],2); ?></td>
                <td class="text-center"><?php echo $item['qty']; ?></td>
                <td class="text-right">₹ <?php echo number_format($item['total'],2); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- ④ Terms & Totals -->
    <div class="box">
        <table class="box-table">
            <tr>
                <td style="width:55%;vertical-align:top;border-right:1px solid #222;padding:4px 6px;">
                    <div style="font-size:11px;line-height:1.4;">
                        <strong>Terms &amp; Conditions</strong><br>
                        <?php
                        $taxNote = !empty(trim($q['tax_note']??'')) ? trim($q['tax_note'])
                                 : ($q['gst_percent']>0 ? 'Prices are inclusive of taxes (GST included in total).'
                                                        : 'Prices are exclusive of taxes (GST Extra).');
                        ?>
                        <div><strong>Taxes:</strong> <?php echo htmlspecialchars($taxNote); ?></div>
                        <div><strong>Validity:</strong> <?php echo intval($q['validity_days']); ?> days</div>
                        <div><strong>Payment:</strong> <?php echo nl2br($q['payment_terms']?:'100% Advance along with Purchase Order.'); ?></div>
                        <div><strong>Delivery:</strong> <?php echo htmlspecialchars($q['delivery_timeline']?:''); ?></div>
                    </div>
                </td>
                <td style="width:45%;vertical-align:top;background:#fafafa;padding:0;">
                    <table style="width:100%;border-collapse:collapse;font-size:11px;">
                        <tr>
                            <td style="padding:4px 8px;text-align:right;font-weight:600;border-bottom:1px solid #eee;">Subtotal</td>
                            <td style="padding:4px 8px;text-align:right;width:48%;border-bottom:1px solid #eee;">₹ <?php echo number_format($q['subtotal'],2); ?></td>
                        </tr>
                        <tr>
                            <td style="padding:4px 8px;text-align:right;font-weight:600;border-bottom:1px solid #eee;">GST</td>
                            <td style="padding:4px 8px;text-align:right;border-bottom:1px solid #eee;">₹ <?php echo number_format($q['gst_amount'],2); ?></td>
                        </tr>
                        <tr style="background:#f0f0f0;font-weight:700;">
                            <td style="padding:5px 8px;text-align:right;">Grand Total</td>
                            <td style="padding:5px 8px;text-align:right;">₹ <?php echo number_format($q['grand_total'],2); ?></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- ⑤ Notes -->
    <div class="box" style="margin-top:4px;">
        <table class="box-table">
            <tr><th style="padding:4px 6px;">Note</th></tr>
            <tr>
                <td style="padding:3px 6px;">
                    <div style="font-size:11px;">
                        <?php
                        $notesData  = !empty(trim($q['notes']??'')) ? $q['notes'] : "1. Warranty as mentioned in product details.\n2. Product support as applicable.";
                        $notesLines = explode("\n", $notesData);
                        echo "<ol style='margin:0;padding-left:16px;'>";
                        foreach ($notesLines as $line) {
                            $line = trim($line);
                            if ($line) {
                                $line = preg_replace('/^(\d+\.|-|\*)\s*/', '', $line);
                                echo "<li style='margin-bottom:2px;'>".htmlspecialchars($line)."</li>";
                            }
                        }
                        echo "</ol>";
                        ?>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <!-- ⑥ Bank Details -->
    <?php if (($settings['show_bank_details']??1) && (!empty($settings['bank_name'])||!empty($settings['bank_account_no'])||!empty($settings['bank_branch_ifsc'])||!empty($settings['bank_details']))): ?>
    <div class="box" style="margin-top:4px;">
        <table class="box-table">
            <tr>
                <td style="padding:4px 6px;">
                    <strong>Company's Bank Details</strong><br>
                    <?php if (!empty($settings['bank_name'])): ?><strong>Bank Name:</strong> <?php echo $settings['bank_name']; ?><br><?php endif; ?>
                    <?php if (!empty($settings['bank_account_no'])): ?><strong>A/c No.:</strong> <?php echo $settings['bank_account_no']; ?><br><?php endif; ?>
                    <?php if (!empty($settings['bank_branch_ifsc'])): ?><strong>Branch &amp; IFS Code:</strong> <?php echo $settings['bank_branch_ifsc']; ?><br><?php endif; ?>
                    <?php if (!empty($settings['bank_details'])): ?><?php echo nl2br($settings['bank_details']); ?><?php endif; ?>
                </td>
            </tr>
        </table>
    </div>
    <?php endif; ?>

    <!-- Footer — margin-top:auto pushes it to the bottom of the flex container -->
    <div class="doc-footer"><?php echo $settings['company_name']; ?> Proprietary</div>

</div><!-- /a4-body -->
</div><!-- /a4-page -->

<script>
<?php if (!empty($_GET['autoprint'])): ?>
window.addEventListener('load', function() { window.print(); });
<?php endif; ?>
</script>
</body>
</html>
