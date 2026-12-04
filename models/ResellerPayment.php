<?php
declare(strict_types=1);

/**
 * ResellerPayment Model
 * Mengelola pencatatan pembayaran konsinyasi dan alokasi pelunasan tagihan secara presisi
 */
class ResellerPayment {
    private PDO $conn;
    private string $table_name = "reseller_payments";
    private string $alloc_table = "reseller_payment_allocations";

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function generatePaymentNo(): string {
        $prefix = "PAY-RSL-" . date("Ymd") . "-";
        $stmt = $this->conn->query("SELECT COUNT(*) FROM {$this->table_name} WHERE payment_no LIKE '{$prefix}%'");
        $count = (int)$stmt->fetchColumn() + 1;
        return $prefix . str_pad((string)$count, 4, '0', STR_PAD_LEFT);
    }

    public function recordPayment(
        int $resellerId, 
        float $amount, 
        string $paymentMethod = 'Transfer Bank', 
        string $paymentDate = '', 
        ?string $referenceNo = null, 
        string $catatan = '', 
        ?array $manualAllocations = null, 
        ?int $createdByUserId = null
    ): ?int {
        if ($amount <= 0) {
            return null;
        }

        if ($paymentDate === '') {
            $paymentDate = date('Y-m-d');
        }

        $paymentNo = $this->generatePaymentNo();

        $this->conn->beginTransaction();
        try {
            // 1. Catat Header Pembayaran
            $stmtHead = $this->conn->prepare("
                INSERT INTO {$this->table_name}
                (payment_no, reseller_id, amount, payment_method, reference_no, catatan, payment_date, created_by)
                VALUES (:pno, :rid, :amount, :method, :ref, :catatan, :pdate, :uid)
            ");
            $stmtHead->execute([
                ':pno' => $paymentNo,
                ':rid' => $resellerId,
                ':amount' => $amount,
                ':method' => $paymentMethod,
                ':ref' => $referenceNo,
                ':catatan' => $catatan,
                ':pdate' => $paymentDate,
                ':uid' => $createdByUserId
            ]);
            $paymentId = (int)$this->conn->lastInsertId();

            // 2. Alokasikan pembayaran ke tagihan-tagihan reseller
            $remainingToAllocate = $amount;

            $stmtAlloc = $this->conn->prepare("
                INSERT INTO {$this->alloc_table} (payment_id, invoice_id, allocated_amount)
                VALUES (:pid, :invid, :alloc)
            ");

            $stmtUpdInv = $this->conn->prepare("
                UPDATE reseller_invoices
                SET paid_amount = paid_amount + :alloc,
                    status = IF(paid_amount + :alloc >= amount, 'PAID', 'PARTIALLY_PAID')
                WHERE id = :invid
            ");

            if (!empty($manualAllocations)) {
                // Alokasi manual spesifik
                $totalAllocatedManual = 0.0;
                foreach ($manualAllocations as $invid => $allocAmt) {
                    $allocAmt = (float)$allocAmt;
                    if ($allocAmt <= 0) {
                        continue;
                    }

                    // Kunci invoice
                    $stmtLock = $this->conn->prepare("
                        SELECT id, amount, paid_amount 
                        FROM reseller_invoices 
                        WHERE id = :id AND reseller_id = :rid FOR UPDATE
                    ");
                    $stmtLock->execute([':id' => $invid, ':rid' => $resellerId]);
                    $inv = $stmtLock->fetch(PDO::FETCH_ASSOC);
                    if (!$inv) {
                        continue;
                    }

                    $sisaTagihan = (float)$inv['amount'] - (float)$inv['paid_amount'];
                    if ($allocAmt > $sisaTagihan) {
                        $allocAmt = $sisaTagihan; // cap at invoice balance
                    }

                    if ($totalAllocatedManual + $allocAmt > $amount) {
                        $allocAmt = $amount - $totalAllocatedManual;
                    }

                    if ($allocAmt > 0) {
                        $stmtAlloc->execute([':pid' => $paymentId, ':invid' => $invid, ':alloc' => $allocAmt]);
                        $stmtUpdInv->execute([':alloc' => $allocAmt, ':invid' => $invid]);
                        $totalAllocatedManual += $allocAmt;
                    }

                    if ($totalAllocatedManual >= $amount) {
                        break;
                    }
                }
            } else {
                // Auto-allocation FIFO ke tagihan yang belum lunas
                $stmtUnpaid = $this->conn->prepare("
                    SELECT id, amount, paid_amount 
                    FROM reseller_invoices 
                    WHERE reseller_id = :rid AND status IN ('UNPAID', 'PARTIALLY_PAID')
                    ORDER BY id ASC FOR UPDATE
                ");
                $stmtUnpaid->execute([':rid' => $resellerId]);
                $unpaidInvoices = $stmtUnpaid->fetchAll(PDO::FETCH_ASSOC);

                foreach ($unpaidInvoices as $inv) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }

                    $sisa = (float)$inv['amount'] - (float)$inv['paid_amount'];
                    if ($sisa <= 0) {
                        continue;
                    }

                    $allocAmt = min($remainingToAllocate, $sisa);
                    $stmtAlloc->execute([':pid' => $paymentId, ':invid' => $inv['id'], ':alloc' => $allocAmt]);
                    $stmtUpdInv->execute([':alloc' => $allocAmt, ':invid' => $inv['id']]);
                    $remainingToAllocate -= $allocAmt;
                }
            }

            $this->conn->commit();
            return $paymentId;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            error_log("recordPayment Error: " . $e->getMessage());
            return null;
        }
    }

    public function getPaymentById(int $paymentId): ?array {
        $stmt = $this->conn->prepare("
            SELECT p.*, r.nama_reseller, r.kode_reseller, u.username as creator_name
            FROM {$this->table_name} p
            JOIN resellers r ON p.reseller_id = r.id
            LEFT JOIN users u ON p.created_by = u.id
            WHERE p.id = :id
        ");
        $stmt->execute([':id' => $paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            return null;
        }

        $stmtAlloc = $this->conn->prepare("
            SELECT rpa.*, inv.invoice_no, inv.amount as invoice_amount, inv.status as invoice_status, s.sale_no
            FROM {$this->alloc_table} rpa
            JOIN reseller_invoices inv ON rpa.invoice_id = inv.id
            JOIN reseller_sales s ON inv.sale_id = s.id
            WHERE rpa.payment_id = :pid
        ");
        $stmtAlloc->execute([':pid' => $paymentId]);
        $payment['allocations'] = $stmtAlloc->fetchAll(PDO::FETCH_ASSOC);

        return $payment;
    }

    public function getAllPayments(?int $resellerId = null): array {
        $sql = "
            SELECT p.*, r.nama_reseller, r.kode_reseller, u.username as creator_name,
                   COUNT(rpa.id) as total_invoices_settled
            FROM {$this->table_name} p
            JOIN resellers r ON p.reseller_id = r.id
            LEFT JOIN users u ON p.created_by = u.id
            LEFT JOIN {$this->alloc_table} rpa ON p.id = rpa.payment_id
            WHERE 1=1
        ";
        $params = [];
        if ($resellerId !== null) {
            $sql .= " AND p.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        $sql .= " GROUP BY p.id ORDER BY p.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
