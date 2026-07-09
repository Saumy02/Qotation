<?php
// Quotation Model

class Quotation
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Generate auto quotation number (Format: PREFIX/YYYY-YY/XXX)
     */
    public function generateQuotationNumber()
    {
        $year = date('Y');
        $nextYear = date('y', strtotime('+1 year'));

        // Read prefix from settings, fallback to TACIT
        try {
            $ps = $this->db->query("SELECT quotation_prefix FROM settings WHERE id = 1 LIMIT 1")->fetch();
            $prefixBase = (!empty($ps['quotation_prefix']) ? strtoupper(trim($ps['quotation_prefix'])) : 'TACIT');
        } catch (Exception $e) {
            $prefixBase = 'TACIT';
        }
        $prefix = "$prefixBase/$year-$nextYear/";

        $stmt = $this->db->prepare("SELECT quotation_no FROM quotations WHERE quotation_no LIKE ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$prefix . '%']);
        $last = $stmt->fetch();

        if ($last) {
            $parts = explode('/', $last['quotation_no']);
            $num = intval(end($parts)) + 1;
        } else {
            $num = 1;
        }

        // Ensure unique number (check for duplicates)
        $maxAttempts = 100;
        $attempts = 0;
        while ($attempts < $maxAttempts) {
            $newNumber = $prefix . str_pad($num, 3, '0', STR_PAD_LEFT);
            
            // Check if this number already exists
            $checkStmt = $this->db->prepare("SELECT COUNT(*) FROM quotations WHERE quotation_no = ?");
            $checkStmt->execute([$newNumber]);
            $exists = $checkStmt->fetchColumn() > 0;
            
            if (!$exists) {
                return $newNumber;
            }
            
            // Number exists, increment and try again
            $num++;
            $attempts++;
        }

        // Fallback: use timestamp to ensure uniqueness
        return $prefix . str_pad($num, 3, '0', STR_PAD_LEFT) . '-' . time();
    }

    /**
     * Generate revision quotation number (Format: TACIT/YYYY-YY/XXX-R1)
     */
    public function generateRevisionNumber($oldNo)
    {
        $baseNo = preg_replace('/-R\d+$/', '', $oldNo);

        $stmt = $this->db->prepare("SELECT quotation_no FROM quotations WHERE quotation_no LIKE ? ORDER BY LENGTH(quotation_no) DESC, quotation_no DESC LIMIT 1");
        $stmt->execute([$baseNo . '%']);
        $last = $stmt->fetch();

        if ($last && preg_match('/-R(\d+)$/', $last['quotation_no'], $matches)) {
            $rev = intval($matches[1]) + 1;
            return $baseNo . '-R' . $rev;
        } else {
            return $baseNo . '-R1';
        }
    }

    /**
     * Create new quotation
     */
    public function create($data, $items)
    {
        try {
            $this->db->beginTransaction();

            $existingColumns = [];
            try {
                $cols = $this->db->query("SHOW COLUMNS FROM quotations")->fetchAll();
                foreach ($cols as $c) {
                    if (isset($c['Field'])) {
                        $existingColumns[$c['Field']] = true;
                    }
                }
            } catch (Exception $e) {
                $existingColumns = [];
            }

            $columns = [];
            $values = [];
            $params = [];

            $add = function ($column, $value) use (&$columns, &$values, &$params, $existingColumns) {
                if (!empty($existingColumns) && !isset($existingColumns[$column])) {
                    return;
                }
                $columns[] = $column;
                $values[] = '?';
                $params[] = $value;
            };

            $add('quotation_no', $data['quotation_no']);
            $add('customer_name', $data['customer_name']);
            $add('customer_address', $data['customer_address']);
            $add('customer_company_name', $data['customer_company_name'] ?? null);
	    $add('customer_phone', $data['customer_phone'] ?? null);
	    $add('customer_email', $data['customer_email'] ?? null);
	    $add('customer_gstin', $data['customer_gstin'] ?? null);
            $add('partner_name', $data['partner_name'] ?? null);
            $add('partner_company_name', $data['partner_company_name'] ?? null);
            $add('partner_address', $data['partner_address'] ?? null);
            $add('partner_phone', $data['partner_phone'] ?? null);
            $add('partner_email', $data['partner_email'] ?? null);
            $add('partner_gstin', $data['partner_gstin'] ?? null);
            $add('remark', $data['remark'] ?? null);
            $add('status', $data['status'] ?? 'New');
            $add('crm_stage', $data['crm_stage'] ?? null);
            $add('probability', $data['probability'] ?? null);
            $add('expected_close_date', $data['expected_close_date'] ?? null);
            $add('last_interacted_at', $data['last_interacted_at'] ?? null);
            $add('next_step', $data['next_step'] ?? null);
            $add('contact_name', $data['contact_name'] ?? null);
            $add('contact_email', $data['contact_email'] ?? null);
            $add('sales_person_id', $data['sales_person_id'] ?? null);
            $add('user_id', $data['user_id'] ?? null);
            $add('subtotal', $data['subtotal']);
            $add('gst_percent', $data['gst_percent']);
            $add('gst_amount', $data['gst_amount']);
            $add('grand_total', $data['grand_total']);
            $add('validity_days', $data['validity_days']);
            $add('payment_terms', $data['payment_terms'] ?? null);
            $add('delivery_timeline', $data['delivery_timeline'] ?? null);
            $add('notes', $data['notes'] ?? null);
            $add('tax_note', $data['tax_note'] ?? null);
            $add('buy_back_enabled', $data['buy_back_enabled'] ?? 0);
            $add('buy_back_percent', $data['buy_back_percent'] ?? 0);
            $add('buy_back_cost', $data['buy_back_cost'] ?? 0);

            $sql = "INSERT INTO quotations (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ")";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);

            $quotationId = $this->db->lastInsertId();

            // Check if item detail columns exist
            $itemColumnsExist = false;
            try {
                $checkItemCols = $this->db->query("SHOW COLUMNS FROM quotation_items LIKE 'description'");
                $itemColumnsExist = ($checkItemCols && $checkItemCols->rowCount() > 0);
            } catch (Exception $e) {
                $itemColumnsExist = false;
            }

            if ($itemColumnsExist) {
                // Save with item details
                $itemSql = "INSERT INTO quotation_items (quotation_id, product_id, qty, unit_price, total, code, description, hsn, warranty) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $itemStmt = $this->db->prepare($itemSql);

                foreach ($items as $item) {
                    $itemStmt->execute([
                        $quotationId,
                        $item['product_id'],
                        $item['qty'],
                        $item['unit_price'],
                        $item['total'],
                        $item['code'] ?? null,
                        $item['description'] ?? null,
                        $item['hsn'] ?? null,
                        $item['warranty'] ?? null
                    ]);
                }
            } else {
                // Fallback to old query without new columns
                $itemSql = "INSERT INTO quotation_items (quotation_id, product_id, qty, unit_price, total) VALUES (?, ?, ?, ?, ?)";
                $itemStmt = $this->db->prepare($itemSql);

                foreach ($items as $item) {
                    $itemStmt->execute([
                        $quotationId,
                        $item['product_id'],
                        $item['qty'],
                        $item['unit_price'],
                        $item['total']
                    ]);
                }
            }

            $this->db->commit();
            return $quotationId;
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log('Quotation::create failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if quotation number already exists (excluding current quotation)
     */
    public function quotationNoExists($quotationNo, $excludeId = null)
    {
        $sql = "SELECT COUNT(*) FROM quotations WHERE quotation_no = ?";
        $params = [$quotationNo];
        if ($excludeId) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() > 0;
    }

    /**
     * Update existing quotation
     */
    public function update($id, $data, $items)
    {
        try {
            $this->db->beginTransaction();

            $existingColumns = [];
            try {
                $cols = $this->db->query("SHOW COLUMNS FROM quotations")->fetchAll();
                foreach ($cols as $c) {
                    if (isset($c['Field'])) {
                        $existingColumns[$c['Field']] = true;
                    }
                }
            } catch (Exception $e) {
                $existingColumns = [];
            }

            $sets = [];
            $params = [];

            $add = function ($column, $value) use (&$sets, &$params, $existingColumns) {
                if (!empty($existingColumns) && !isset($existingColumns[$column])) {
                    return;
                }
                $sets[] = $column . ' = ?';
                $params[] = $value;
            };

            $add('quotation_no', $data['quotation_no']);
            $add('customer_name', $data['customer_name']);
            $add('customer_address', $data['customer_address']);
            $add('customer_company_name', $data['customer_company_name'] ?? null);
            $add('customer_phone', $data['customer_phone'] ?? null);
            $add('customer_email', $data['customer_email'] ?? null);
            $add('customer_gstin', $data['customer_gstin'] ?? null);
            $add('partner_name', $data['partner_name'] ?? null);
            $add('partner_company_name', $data['partner_company_name'] ?? null);
            $add('partner_address', $data['partner_address'] ?? null);
            $add('partner_phone', $data['partner_phone'] ?? null);
            $add('partner_email', $data['partner_email'] ?? null);
            $add('partner_gstin', $data['partner_gstin'] ?? null);
            $add('remark', $data['remark'] ?? null);
            $add('status', $data['status'] ?? null);
            $add('sales_person_id', $data['sales_person_id'] ?? null);
            $add('subtotal', $data['subtotal']);
            $add('gst_percent', $data['gst_percent']);
            $add('gst_amount', $data['gst_amount']);
            $add('grand_total', $data['grand_total']);
            $add('validity_days', $data['validity_days']);
            $add('payment_terms', $data['payment_terms'] ?? null);
            $add('delivery_timeline', $data['delivery_timeline'] ?? null);
            $add('notes', $data['notes'] ?? null);
            $add('tax_note', $data['tax_note'] ?? null);
            $add('buy_back_enabled', $data['buy_back_enabled'] ?? 0);
            $add('buy_back_percent', $data['buy_back_percent'] ?? 0);
            $add('buy_back_cost', $data['buy_back_cost'] ?? 0);

            $params[] = $id;

            $sql = "UPDATE quotations SET " . implode(', ', $sets) . " WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);

            // Delete old items
            $stmt = $this->db->prepare("DELETE FROM quotation_items WHERE quotation_id = ?");
            $stmt->execute([$id]);

            // Check if item detail columns exist
            $itemColumnsExist = false;
            try {
                $checkItemCols = $this->db->query("SHOW COLUMNS FROM quotation_items LIKE 'description'");
                $itemColumnsExist = ($checkItemCols && $checkItemCols->rowCount() > 0);
            } catch (Exception $e) {
                $itemColumnsExist = false;
            }

            if ($itemColumnsExist) {
                // Insert new items with details
                $itemSql = "INSERT INTO quotation_items (quotation_id, product_id, qty, unit_price, total, code, description, hsn, warranty) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $itemStmt = $this->db->prepare($itemSql);

                foreach ($items as $item) {
                    $itemStmt->execute([
                        $id,
                        $item['product_id'],
                        $item['qty'],
                        $item['unit_price'],
                        $item['total'],
                        $item['code'] ?? null,
                        $item['description'] ?? null,
                        $item['hsn'] ?? null,
                        $item['warranty'] ?? null
                    ]);
                }
            } else {
                // Fallback to old query without new columns
                $itemSql = "INSERT INTO quotation_items (quotation_id, product_id, qty, unit_price, total) VALUES (?, ?, ?, ?, ?)";
                $itemStmt = $this->db->prepare($itemSql);

                foreach ($items as $item) {
                    $itemStmt->execute([
                        $id,
                        $item['product_id'],
                        $item['qty'],
                        $item['unit_price'],
                        $item['total']
                    ]);
                }
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log('Quotation::update failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all quotations for Admin with product details
     */
    public function getAll($filters = [])
    {
        $sql = "SELECT q.*, u.name as created_by, s.name as sales_person_name,
                       COALESCE(GROUP_CONCAT(p.code SEPARATOR ', '), 'No products') as product_names
                FROM quotations q 
                LEFT JOIN users u ON q.user_id = u.id 
                LEFT JOIN sales_persons s ON q.sales_person_id = s.id 
                LEFT JOIN quotation_items qi ON q.id = qi.quotation_id
                LEFT JOIN products p ON qi.product_id = p.id
                WHERE 1=1 ";
        $params = [];

        if (!empty($filters['customer_name'])) {
            $sql .= " AND q.customer_name LIKE ? ";
            $params[] = '%' . $filters['customer_name'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND DATE(q.created_at) >= ? ";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND DATE(q.created_at) <= ? ";
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['sales_person_id'])) {
            $sql .= " AND q.sales_person_id = ? ";
            $params[] = $filters['sales_person_id'];
        }

        if (!empty($filters['crm_stage'])) {
            $sql .= " AND q.crm_stage = ? ";
            $params[] = $filters['crm_stage'];
        }

        $sql .= " GROUP BY q.id ORDER BY q.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get quotations for a specific Sales User
     */
    public function getByUserId($userId, $salesPersonId = null)
    {
        if ($salesPersonId) {
            $stmt = $this->db->prepare("SELECT q.*, s.name as sales_person_name 
                                        FROM quotations q 
                                        LEFT JOIN sales_persons s ON q.sales_person_id = s.id 
                                        WHERE q.user_id = ? OR q.sales_person_id = ?
                                        ORDER BY q.created_at DESC");
            $stmt->execute([$userId, $salesPersonId]);
        } else {
            $stmt = $this->db->prepare("SELECT q.*, s.name as sales_person_name 
                                        FROM quotations q 
                                        LEFT JOIN sales_persons s ON q.sales_person_id = s.id 
                                        WHERE q.user_id = ? 
                                        ORDER BY q.created_at DESC");
            $stmt->execute([$userId]);
        }
        return $stmt->fetchAll();
    }

    /**
     * Get full details of a quotation
     */
    public function getDetails($id)
    {
        $stmt = $this->db->prepare("SELECT q.*, u.name as created_by, s.name as sales_person_name, s.email as sales_person_email, s.phone as sales_person_phone 
                                    FROM quotations q 
                                    LEFT JOIN users u ON q.user_id = u.id 
                                    LEFT JOIN sales_persons s ON q.sales_person_id = s.id 
                                    WHERE q.id = ?");
        $stmt->execute([$id]);
        $quotation = $stmt->fetch();

        if ($quotation) {
            // Use item-specific details from quotation_items, fallback to product table if null
            $stmt = $this->db->prepare("SELECT qi.*,
                                        COALESCE(NULLIF(qi.code, ''), p.code) as code,
                                        COALESCE(NULLIF(qi.description, ''), p.description) as description,
                                        COALESCE(NULLIF(qi.hsn, ''), p.hsn) as hsn,
                                        COALESCE(NULLIF(qi.warranty, ''), p.warranty) as warranty
                                        FROM quotation_items qi
                                        LEFT JOIN products p ON qi.product_id = p.id
                                        WHERE qi.quotation_id = ?");
            $stmt->execute([$id]);
            $quotation['items'] = $stmt->fetchAll();
        }

        return $quotation;
    }

    public function getPartnerSuggestionsByUserId($userId, $limit = 20)
    {
        $stmt = $this->db->prepare(
            "SELECT partner_name, partner_address, partner_phone, partner_email, partner_gstin
             FROM quotations
             WHERE user_id = ? AND partner_name IS NOT NULL AND TRIM(partner_name) <> ''
             GROUP BY partner_name, partner_address, partner_phone, partner_email, partner_gstin
             ORDER BY MAX(created_at) DESC
             LIMIT " . intval($limit)
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function updateStatusBySalesUser($quotationId, $userId, $status, $salesPersonId = null)
    {
        $hasCrmStage = false;
        try {
            $colStmt = $this->db->query("SHOW COLUMNS FROM quotations LIKE 'crm_stage'");
            $hasCrmStage = (bool) $colStmt->fetch();
        } catch (Exception $e) { $hasCrmStage = false; }

        // Status to CRM Stage mapping for synchronization
        $statusToCrmMap = [
            'New' => 'Lead',
            'Lead' => 'Lead',
            'Follow-up' => 'Follow up',
            'Demo' => 'Demo',
            'Won' => 'Won',
            'Lost' => 'Lost',
            'On Hold' => 'Hold'
        ];

        $sql = "UPDATE quotations SET status = ?";
        $params = [$status];

        // Sync crm_stage with status
        if ($hasCrmStage && isset($statusToCrmMap[$status])) {
            $sql .= ", crm_stage = ?";
            $params[] = $statusToCrmMap[$status];
        }

        $sql .= " WHERE id = ? AND (user_id = ?";
        $params[] = $quotationId;
        $params[] = $userId;

        if ($salesPersonId) {
            $sql .= " OR sales_person_id = ?";
            $params[] = $salesPersonId;
        }
        $sql .= ")";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    public function updateRemarkBySalesUser($quotationId, $userId, $remark, $salesPersonId = null)
    {
        $sql = "UPDATE quotations SET remark = ? WHERE id = ? AND (user_id = ?";
        if ($salesPersonId) {
            $sql .= " OR sales_person_id = ?";
        }
        $sql .= ")";
        
        $params = [$remark, $quotationId, $userId];
        if ($salesPersonId) { $params[] = $salesPersonId; }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    public function updateCrmFieldsByAdmin($quotationId, $data)
    {
        $existingColumns = [];
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM quotations")->fetchAll();
            foreach ($cols as $c) {
                if (isset($c['Field'])) {
                    $existingColumns[$c['Field']] = true;
                }
            }
        } catch (Exception $e) {
            $existingColumns = [];
        }

        $sets = [];
        $params = [];

        $add = function ($column, $value) use (&$sets, &$params, $existingColumns) {
            if (!empty($existingColumns) && !isset($existingColumns[$column])) {
                return;
            }
            $sets[] = $column . ' = ?';
            $params[] = $value;
        };

        // CRM Stage to Status mapping for synchronization
        $crmToStatusMap = [
            'Lead' => 'Lead',
            'Follow up' => 'Follow-up',
            'Demo' => 'Demo',
            'Won' => 'Won',
            'Lost' => 'Lost',
            'Hold' => 'On Hold'
        ];

        $add('crm_stage', $data['crm_stage'] ?? null);
        $add('status', $data['status'] ?? null);
        $add('probability', $data['probability'] ?? null);
        $add('expected_close_date', $data['expected_close_date'] ?? null);
        $add('last_interacted_at', $data['last_interacted_at'] ?? null);
        $add('next_step', $data['next_step'] ?? null);
        $add('contact_name', $data['contact_name'] ?? null);
        $add('contact_email', $data['contact_email'] ?? null);

        // Sync status with crm_stage if crm_stage is being updated
        if (!empty($data['crm_stage']) && isset($crmToStatusMap[$data['crm_stage']])) {
            // Check if status is NOT already in the update or is different
            if (empty($data['status']) || $data['status'] !== $crmToStatusMap[$data['crm_stage']]) {
                $add('status', $crmToStatusMap[$data['crm_stage']]);
            }
        }

        if (empty($sets)) {
            return false;
        }

        $params[] = $quotationId;
        $sql = 'UPDATE quotations SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function updateCrmFieldsBySalesUser($quotationId, $userId, $data, $salesPersonId = null)
    {
        $existingColumns = [];
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM quotations")->fetchAll();
            foreach ($cols as $c) {
                if (isset($c['Field'])) { $existingColumns[$c['Field']] = true; }
            }
        } catch (Exception $e) { $existingColumns = []; }

        $sets = [];
        $params = [];
        $add = function ($column, $value) use (&$sets, &$params, $existingColumns) {
            if (!empty($existingColumns) && !isset($existingColumns[$column])) { return; }
            $sets[] = $column . ' = ?';
            $params[] = $value;
        };

        // CRM Stage to Status mapping for synchronization
        $crmToStatusMap = [
            'New' => 'New',
            'Lead' => 'Lead',
            'Follow up' => 'Follow-up',
            'Demo' => 'Demo',
            'Won' => 'Won',
            'Lost' => 'Lost',
            'Hold' => 'On Hold'
        ];

        $add('crm_stage', $data['crm_stage'] ?? null);
        $add('status', $data['status'] ?? null);
        $add('probability', $data['probability'] ?? null);
        $add('expected_close_date', $data['expected_close_date'] ?? null);
        $add('last_interacted_at', $data['last_interacted_at'] ?? null);
        $add('next_step', $data['next_step'] ?? null);
        $add('contact_name', $data['contact_name'] ?? null);
        $add('contact_email', $data['contact_email'] ?? null);

        // Sync status with crm_stage if crm_stage is being updated
        if (!empty($data['crm_stage']) && isset($crmToStatusMap[$data['crm_stage']])) {
            if (empty($data['status']) || $data['status'] !== $crmToStatusMap[$data['crm_stage']]) {
                $add('status', $crmToStatusMap[$data['crm_stage']]);
            }
        }

        if (empty($sets)) { return false; }

        $sql = 'UPDATE quotations SET ' . implode(', ', $sets) . ' WHERE id = ? AND (user_id = ?';
        $params[] = $quotationId;
        $params[] = $userId;
        if ($salesPersonId) {
            $sql .= ' OR sales_person_id = ?';
            $params[] = $salesPersonId;
        }
        $sql .= ')';
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM quotations WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Sync customer data across all quotations with same customer name
     */
    public function syncCustomerData($customerName, $fields)
    {
        if (empty($customerName) || empty($fields)) {
            return false;
        }

        $existingColumns = [];
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM quotations")->fetchAll();
            foreach ($cols as $c) {
                if (isset($c['Field'])) {
                    $existingColumns[$c['Field']] = true;
                }
            }
        } catch (Exception $e) {
            $existingColumns = [];
        }

        $sets = [];
        $params = [];

        $fieldMapping = [
            'company_name' => 'customer_company_name',
            'phone' => 'customer_phone',
            'alt_phone' => 'customer_alt_phone',
            'email' => 'customer_email',
            'gstin' => 'customer_gstin',
            'address' => 'customer_address',
            'lead_source' => 'customer_lead_source',
            'product_phase' => 'customer_product_phase',
            'follow_up_date' => 'customer_follow_up_date',
            'next_action' => 'customer_next_action',
            'last_contacted_date' => 'customer_last_contacted_date'
        ];

        foreach ($fields as $key => $value) {
            $column = $fieldMapping[$key] ?? $key;
            if (!empty($existingColumns) && !isset($existingColumns[$column])) {
                continue;
            }
            $sets[] = $column . ' = ?';
            $params[] = $value;
        }

        if (empty($sets)) {
            return false;
        }

        $params[] = $customerName;
        $sql = 'UPDATE quotations SET ' . implode(', ', $sets) . ' WHERE customer_name = ?';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Sync partner data across all quotations with same partner name
     */
    public function syncPartnerData($partnerName, $fields)
    {
        if (empty($partnerName) || empty($fields)) {
            return false;
        }

        $existingColumns = [];
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM quotations")->fetchAll();
            foreach ($cols as $c) {
                if (isset($c['Field'])) {
                    $existingColumns[$c['Field']] = true;
                }
            }
        } catch (Exception $e) {
            $existingColumns = [];
        }

        $sets = [];
        $params = [];

        $fieldMapping = [
            'company_name' => 'partner_company_name',
            'phone' => 'partner_phone',
            'alt_phone' => 'partner_alt_phone',
            'email' => 'partner_email',
            'gstin' => 'partner_gstin',
            'address' => 'partner_address',
            'lead_source' => 'partner_lead_source',
            'product_phase' => 'partner_product_phase',
            'follow_up_date' => 'partner_follow_up_date',
            'next_action' => 'partner_next_action',
            'last_contacted_date' => 'partner_last_contacted_date'
        ];

        foreach ($fields as $key => $value) {
            $column = $fieldMapping[$key] ?? $key;
            if (!empty($existingColumns) && !isset($existingColumns[$column])) {
                continue;
            }
            $sets[] = $column . ' = ?';
            $params[] = $value;
        }

        if (empty($sets)) {
            return false;
        }

        $params[] = $partnerName;
        $sql = 'UPDATE quotations SET ' . implode(', ', $sets) . ' WHERE partner_name = ?';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }
}
?>
