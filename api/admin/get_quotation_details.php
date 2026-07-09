<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$q = $quotationModel->getDetails($id);
$settings = $settingModel->getSettings();

if (!$q) {
    echo '<div class="alert alert-danger">Quotation not found.</div>';
    exit;
}

// Generate the quotation HTML content
?>
<?php
$status = $q['status'] ?? 'New';
$statusClass = 'bg-primary';
if ($status === 'Won') {
    $statusClass = 'bg-success';
} elseif ($status === 'Lost') {
    $statusClass = 'bg-danger';
} elseif ($status === 'On Hold') {
    $statusClass = 'bg-warning text-dark';
} elseif ($status === 'Follow-up') {
    $statusClass = 'bg-info text-dark';
}

$hasPartner = !empty(trim($q['partner_name'] ?? ''));

$remarkText = $q['remark'] ?? '';
$remarkText = is_string($remarkText) ? trim($remarkText) : '';
?>

<div class="container-fluid p-0">
    <!-- Action Buttons -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="../sales/view_pdf.php?id=<?php echo intval($q['id']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-file-pdf me-1"></i>View PDF
        </a>
        <a href="../sales/download_pdf.php?id=<?php echo intval($q['id']); ?>" class="btn btn-sm btn-primary">
            <i class="bi bi-download me-1"></i>Download PDF
        </a>
        <a href="../sales/edit_quotation.php?id=<?php echo intval($q['id']); ?>" class="btn btn-sm btn-outline-success">
            <i class="bi bi-pencil-square me-1"></i>Edit
        </a>
        <a href="view_quotation.php?id=<?php echo intval($q['id']); ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrows-fullscreen me-1"></i>Full View
        </a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div class="d-flex align-items-start gap-3">
                    <div>
                        <?php if (!empty($settings['logo_path'])): ?>
                            <img src="../<?php echo $settings['logo_path']; ?>" alt="Logo" style="max-height: 52px;">
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="fw-bold" style="font-size: 18px; line-height: 1.2;">
                            <?php echo $settings['company_name']; ?>
                        </div>
                        <div class="text-muted small">
                            <?php echo nl2br($settings['company_address']); ?>
                        </div>
                        <div class="text-muted small mt-1">
                            <span class="me-3"><strong>GSTIN:</strong> <?php echo $settings['gst_number']; ?></span>
                            <span class="me-3"><strong>PAN:</strong> <?php echo $settings['pan']; ?></span>
                            <span><strong>CIN:</strong> <?php echo $settings['cin']; ?></span>
                        </div>
                    </div>
                </div>

                <div class="text-end">
                    <div class="d-flex justify-content-end align-items-center gap-2">
                        <span class="badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($status); ?></span>
                        <span class="text-muted small">Created: <?php echo date('d M Y', strtotime($q['created_at'])); ?></span>
                    </div>
                    <div class="fw-bold mt-2" style="font-size: 22px;">Quotation</div>
                    <div class="text-muted">
                        <span class="fw-semibold">#<?php echo $q['quotation_no']; ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-transparent fw-bold">Customer</div>
                <div class="card-body">
                    <?php if (!empty($q['customer_company_name'])): ?>
                    <div class="fw-semibold text-primary mb-1"><?php echo htmlspecialchars($q['customer_company_name']); ?></div>
                    <?php endif; ?>
                    <div class="fw-semibold mb-1"><?php echo htmlspecialchars($q['customer_name']); ?></div>
                    <div class="text-muted small"><?php echo nl2br($q['customer_address']); ?></div>
                    <?php if (!empty(trim($q['customer_phone'] ?? ''))): ?>
                        <div class="text-muted small mt-1"><i class="bi bi-telephone me-1"></i><?php echo htmlspecialchars($q['customer_phone']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty(trim($q['customer_email'] ?? ''))): ?>
                        <div class="text-muted small"><i class="bi bi-envelope me-1"></i><?php echo htmlspecialchars($q['customer_email']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty(trim($q['customer_gstin'] ?? ''))): ?>
                        <div class="text-muted small"><strong>GSTIN:</strong> <?php echo htmlspecialchars($q['customer_gstin']); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-transparent fw-bold">Sales Representative</div>
                <div class="card-body">
                    <div class="fw-semibold mb-1">
                        <?php if (!empty($q['sales_person_id'])): ?>
                            <a href="sales_person_profile.php?sp_id=<?php echo intval($q['sales_person_id']); ?>" class="text-decoration-none">
                                <?php echo htmlspecialchars($q['sales_person_name']); ?>
                            </a>
                        <?php else: ?>
                            <?php echo htmlspecialchars($q['sales_person_name']); ?>
                        <?php endif; ?>
                    </div>
                    <div class="text-muted small">
                        <?php if (!empty($q['sales_person_email'])): ?>
                            <div><i class="bi bi-envelope me-2"></i><?php echo htmlspecialchars($q['sales_person_email']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($q['sales_person_phone'])): ?>
                            <div><i class="bi bi-telephone me-2"></i><?php echo htmlspecialchars($q['sales_person_phone']); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($hasPartner): ?>
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-transparent fw-bold">Partner Details</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-lg-4">
                                <div class="text-muted small">Partner Name</div>
                                <?php if (!empty($q['partner_company_name'])): ?>
                                <div class="fw-semibold text-primary"><?php echo htmlspecialchars($q['partner_company_name']); ?></div>
                                <?php endif; ?>
                                <div class="fw-semibold"><?php echo htmlspecialchars($q['partner_name']); ?></div>
                            </div>
                            <div class="col-lg-4">
                                <div class="text-muted small">Contact</div>
                                <div>
                                    <?php if (!empty(trim($q['partner_phone'] ?? ''))): ?>
                                        <div><i class="bi bi-telephone me-2"></i><?php echo htmlspecialchars($q['partner_phone']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty(trim($q['partner_email'] ?? ''))): ?>
                                        <div><i class="bi bi-envelope me-2"></i><?php echo htmlspecialchars($q['partner_email']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="text-muted small">GSTIN</div>
                                <div class="fw-semibold"><?php echo htmlspecialchars($q['partner_gstin'] ?? ''); ?></div>
                            </div>
                            <?php if (!empty(trim($q['partner_address'] ?? ''))): ?>
                                <div class="col-12">
                                    <div class="text-muted small">Address</div>
                                    <div class="text-muted small"><?php echo nl2br($q['partner_address']); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($remarkText !== ''): ?>
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-transparent fw-bold">Internal Remark</div>
                    <div class="card-body">
                        <div class="text-muted small"><?php echo nl2br(htmlspecialchars($remarkText)); ?></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="col-12">
            <div class="card">
                <div class="card-header bg-transparent fw-bold">Quotation Notes (For Customer)</div>
                    <div class="text-muted small">
                        <?php
                        $notesData = !empty(trim($q['notes'] ?? '')) ? $q['notes'] : "1. Warranty as mentioned in product details.\n2. Product support as applicable.";
                        $notesLines = explode("\n", $notesData);
                        foreach ($notesLines as $line) {
                            if (trim($line)) {
                                echo "<div>" . htmlspecialchars($line) . "</div>";
                            }
                        }
                        ?>
                    </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header bg-transparent fw-bold">Items</div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width:60px;">Sl</th>
                            <th>Product</th>
                            <th style="width:90px;" class="text-center">HSN</th>
                            <th style="width:120px;" class="text-end">Unit</th>
                            <th style="width:80px;" class="text-center">Qty</th>
                            <th style="width:130px;" class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($q['items'] as $index => $item): ?>
                            <tr>
                                <td class="text-muted"><?php echo $index + 1; ?></td>
                                <td>
                                    <div class="fw-semibold"><?php echo htmlspecialchars($item['code']); ?></div>
                                    <div class="text-muted small"><?php echo nl2br($item['description']); ?></div>
                                    <?php if (!empty($item['warranty'])): ?>
                                        <div class="text-muted small"><strong>Warranty:</strong> <?php echo htmlspecialchars($item['warranty']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo htmlspecialchars($item['hsn']); ?></td>
                                <td class="text-end">₹<?php echo number_format($item['unit_price'], 2); ?></td>
                                <td class="text-center"><?php echo intval($item['qty']); ?></td>
                                <td class="text-end fw-semibold">₹<?php echo number_format($item['total'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row justify-content-end mt-3">
                <div class="col-md-5 col-lg-4">
                    <div class="card border">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between">
                                <div class="text-muted">Subtotal</div>
                                <div class="fw-semibold">₹<?php echo number_format($q['subtotal'], 2); ?></div>
                            </div>
                            <?php if (!empty($q['gst_percent']) && $q['gst_percent'] > 0): ?>
                            <div class="d-flex justify-content-between gst-row">
                                <div class="text-muted">GST (<?php echo $q['gst_percent']; ?>%)</div>
                                <div class="fw-semibold">₹<?php echo number_format($q['gst_amount'], 2); ?></div>
                            </div>
                            <?php endif; ?>
                            <hr>
                            <div class="d-flex justify-content-between">
                                <div class="fw-bold">Grand Total</div>
                                <div class="fw-bold">₹<?php echo number_format($q['grand_total'], 2); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header bg-transparent fw-bold">Terms &amp; Bank Details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="text-muted small mb-1">Terms</div>
                    <div class="small">
                        <?php 
                        $taxNote = $q['tax_note'] ?? ($q['gst_percent'] > 0 ? 'Prices are inclusive of taxes (GST included in total).' : 'Prices are exclusive of taxes (GST Extra).');
                        ?>
                        <div><strong>Taxes:</strong> <?php echo htmlspecialchars($taxNote); ?></div>
                        <div class="mt-1"><strong>Validity:</strong> <?php echo intval($q['validity_days']); ?> days</div>
                    </div>
                </div>
                <?php if (($settings['show_bank_details'] ?? 1) && (!empty($settings['bank_name']) || !empty($settings['bank_account_no']) || !empty($settings['bank_branch_ifsc']) || !empty($settings['bank_details']))): ?>
                <div class="col-lg-5">
                    <div class="text-muted small mb-1">Bank Details</div>
                    <div class="small">
                        <?php if (!empty($settings['bank_name'])): ?><div><strong>Bank Name:</strong> <?php echo htmlspecialchars($settings['bank_name']); ?></div><?php endif; ?>
                        <?php if (!empty($settings['bank_account_no'])): ?><div><strong>A/c No.:</strong> <?php echo htmlspecialchars($settings['bank_account_no']); ?></div><?php endif; ?>
                        <?php if (!empty($settings['bank_branch_ifsc'])): ?><div><strong>Branch &amp; IFSC:</strong> <?php echo htmlspecialchars($settings['bank_branch_ifsc']); ?></div><?php endif; ?>
                        <?php if (!empty($settings['bank_details'])): ?><div class="text-muted mt-1"><?php echo nl2br(htmlspecialchars($settings['bank_details'])); ?></div><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
