<?php
declare(strict_types=1);

/**
 * ResellerPO Model
 * Mengelola siklus Purchase Order Konsinyasi, booking stok pusat, pengiriman, penerimaan, dan reversal
 */
class ResellerPO {
    private PDO $conn;
    private string $table_name = "reseller_purchase_orders";
    private string $items_table = "reseller_po_items";

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function generatePoNo(): string {
        $prefix = "PO-RSL-" . date("Ymd") . "-";
        $stmt = $this->conn->query("SELECT COUNT(*) FROM {$this->table_name} WHERE po_no LIKE '{$prefix}%'");
        $count = (int)$stmt->fetchColumn() + 1;
        return $prefix . str_pad((string)$count, 3, '0', STR_PAD_LEFT);
    }

    public function createPO(int $resellerId, array $items, string $catatan = '', string $initialStatus = 'SUBMITTED'): ?int {
        if (empty($items)) {
            return null;
        }

        $poNo = $this->generatePoNo();
        $this->conn->beginTransaction();
        try {
            // Hitung total items & value
            $totalItems = 0;
            $totalValue = 0.0;

            $validatedItems = [];
            foreach ($items as $it) {
                $pid = (int)($it['product_id'] ?? 0);
                $qty = (int)($it['qty'] ?? 0);
                if ($pid <= 0 || $qty <= 0) {
                    continue;
                }

                // Ambil harga dasar snapshot dari reseller_products
                $stmtRp = $this->conn->prepare("
                    SELECT rp.harga_dasar, p.name as product_name, p.stock as central_stock
                    FROM reseller_products rp
                    JOIN products p ON rp.product_id = p.id
                    WHERE rp.reseller_id = :rid AND rp.product_id = :pid AND rp.status = 'active'
                ");
                $stmtRp->execute([':rid' => $resellerId, ':pid' => $pid]);
                $rp = $stmtRp->fetch(PDO::FETCH_ASSOC);
                if (!$rp) {
                    throw new RuntimeException("Produk ID {$pid} belum diotorisasi atau tidak aktif untuk reseller ini.");
                }

                $hargaDasar = (float)$rp['harga_dasar'];
                $subtotal = $hargaDasar * $qty;
                $totalItems += $qty;
                $totalValue += $subtotal;

                $validatedItems[] = [
                    'product_id' => $pid,
                    'qty_requested' => $qty,
                    'qty_approved' => $qty, // default match requested
                    'harga_dasar_snapshot' => $hargaDasar,
                    'subtotal' => $subtotal
                ];
            }

            if (empty($validatedItems)) {
                throw new RuntimeException("Tidak ada item produk valid dalam permintaan PO.");
            }

            $stmtHeader = $this->conn->prepare("
                INSERT INTO {$this->table_name}
                (po_no, reseller_id, status, total_items, total_estimated_value, catatan)
                VALUES (:po, :rid, :st, :tot_items, :tot_val, :catatan)
            ");
            $stmtHeader->execute([
                ':po' => $poNo,
                ':rid' => $resellerId,
                ':st' => $initialStatus,
                ':tot_items' => $totalItems,
                ':tot_val' => $totalValue,
                ':catatan' => $catatan
            ]);
            $poId = (int)$this->conn->lastInsertId();

            $stmtItem = $this->conn->prepare("
                INSERT INTO {$this->items_table}
                (po_id, product_id, qty_requested, qty_approved, harga_dasar_snapshot, subtotal)
                VALUES (:poid, :pid, :req, :app, :hd, :sub)
            ");
            foreach ($validatedItems as $v) {
                $stmtItem->execute([
                    ':poid' => $poId,
                    ':pid' => $v['product_id'],
                    ':req' => $v['qty_requested'],
                    ':app' => $v['qty_approved'],
                    ':hd' => $v['harga_dasar_snapshot'],
                    ':sub' => $v['subtotal']
                ]);
            }

            $this->conn->commit();
            return $poId;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            error_log("createPO Error: " . $e->getMessage());
            return null;
        }
    }

    public function approvePO(int $poId, int $ownerUserId, ?array $approvedQtys = null, string $notes = ''): bool {
        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare("SELECT * FROM {$this->table_name} WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $poId]);
            $po = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$po || !in_array($po['status'], ['SUBMITTED', 'DRAFT'], true)) {
                throw new RuntimeException("PO tidak dalam status yang dapat disetujui (Status: {$po['status']}).");
            }

            $stmtItems = $this->conn->prepare("SELECT * FROM {$this->items_table} WHERE po_id = :poid FOR UPDATE");
            $stmtItems->execute([':poid' => $poId]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            $newTotalItems = 0;
            $newTotalValue = 0.0;

            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $qtyApp = isset($approvedQtys[$pid]) ? (int)$approvedQtys[$pid] : (int)$it['qty_requested'];
                if ($qtyApp < 0) {
                    $qtyApp = 0;
                }

                // Kunci dan cek stok pusat Owner
                $stmtStock = $this->conn->prepare("SELECT stock FROM products WHERE id = :pid FOR UPDATE");
                $stmtStock->execute([':pid' => $pid]);
                $centralStock = (int)$stmtStock->fetchColumn();

                if ($centralStock < $qtyApp) {
                    throw new RuntimeException("Stok pusat tidak mencukupi untuk Produk ID {$pid}. Tersedia: {$centralStock}, Diminta: {$qtyApp}");
                }

                // 1. Kurangi stok pusat Finished Goods Owner
                $stmtDeduct = $this->conn->prepare("UPDATE products SET stock = stock - :qty WHERE id = :pid");
                $stmtDeduct->execute([':qty' => $qtyApp, ':pid' => $pid]);

                // 2. Tambahkan ke stock_allocated reseller
                $stmtAlloc = $this->conn->prepare("
                    INSERT INTO reseller_stocks (reseller_id, product_id, stock_allocated, stock_consignment, stock_sold)
                    VALUES (:rid, :pid, :qty, 0, 0)
                    ON DUPLICATE KEY UPDATE stock_allocated = stock_allocated + :qty
                ");
                $stmtAlloc->execute([':rid' => $po['reseller_id'], ':pid' => $pid, ':qty' => $qtyApp]);

                // 3. Update qty_approved & subtotal di item PO
                $sub = (float)$it['harga_dasar_snapshot'] * $qtyApp;
                $newTotalItems += $qtyApp;
                $newTotalValue += $sub;

                $stmtUpdItem = $this->conn->prepare("
                    UPDATE {$this->items_table} 
                    SET qty_approved = :app, subtotal = :sub 
                    WHERE id = :iid
                ");
                $stmtUpdItem->execute([':app' => $qtyApp, ':sub' => $sub, ':iid' => $it['id']]);

                // 4. Catat pergerakan stok pusat di ledger
                recordStockMovement(
                    $this->conn,
                    'product',
                    $pid,
                    -(float)$qtyApp,
                    'pcs',
                    'reseller_po_allocated',
                    $poId,
                    "Alokasi stok konsinyasi PO {$po['po_no']} ke Reseller ID {$po['reseller_id']}"
                );
            }

            // Update Header PO ke APPROVED
            $stmtUpdHeader = $this->conn->prepare("
                UPDATE {$this->table_name}
                SET status = 'APPROVED', approved_by = :uid, approved_at = NOW(),
                    total_items = :tot_it, total_estimated_value = :tot_val,
                    catatan = CONCAT(COALESCE(catatan, ''), ' | Approval Notes: ', :notes)
                WHERE id = :id
            ");
            $stmtUpdHeader->execute([
                ':uid' => $ownerUserId,
                ':tot_it' => $newTotalItems,
                ':tot_val' => $newTotalValue,
                ':notes' => $notes,
                ':id' => $poId
            ]);

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            error_log("approvePO Error: " . $e->getMessage());
            return false;
        }
    }

    public function shipPO(int $poId, int $ownerUserId, string $notes = ''): bool {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table_name} WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $poId]);
        $po = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$po || !in_array($po['status'], ['APPROVED', 'PREPARING'], true)) {
            return false;
        }

        $stmtUpd = $this->conn->prepare("
            UPDATE {$this->table_name}
            SET status = 'SHIPPED', shipped_at = NOW(),
                catatan = CONCAT(COALESCE(catatan, ''), ' | Shipping Notes: ', :notes)
            WHERE id = :id
        ");
        return $stmtUpd->execute([':notes' => $notes, ':id' => $poId]);
    }

    public function receivePO(int $poId, int $resellerId): bool {
        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare("
                SELECT * FROM {$this->table_name} 
                WHERE id = :id AND reseller_id = :rid FOR UPDATE
            ");
            $stmt->execute([':id' => $poId, ':rid' => $resellerId]);
            $po = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$po || $po['status'] !== 'SHIPPED') {
                throw new RuntimeException("Hanya PO dengan status SHIPPED yang dapat dikonfirmasi penerimaannya.");
            }

            $stmtItems = $this->conn->prepare("SELECT * FROM {$this->items_table} WHERE po_id = :poid");
            $stmtItems->execute([':poid' => $poId]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $qty = (int)$it['qty_approved'];
                if ($qty <= 0) {
                    continue;
                }

                // Pindahkan dari stock_allocated ke stock_consignment
                $stmtMove = $this->conn->prepare("
                    UPDATE reseller_stocks 
                    SET stock_allocated = stock_allocated - :qty,
                        stock_consignment = stock_consignment + :qty
                    WHERE reseller_id = :rid AND product_id = :pid
                ");
                $stmtMove->execute([':qty' => $qty, ':rid' => $resellerId, ':pid' => $pid]);

                // Catat mutasi penerimaan konsinyasi pada ledger
                recordStockMovement(
                    $this->conn,
                    'reseller_consignment',
                    $pid,
                    (float)$qty,
                    'pcs',
                    'reseller_po_received',
                    $poId,
                    "Penerimaan barang konsinyasi PO {$po['po_no']} ke etalase Reseller ID {$resellerId}"
                );
            }

            // Update status PO ke RECEIVED
            $stmtUpd = $this->conn->prepare("
                UPDATE {$this->table_name} 
                SET status = 'RECEIVED', received_at = NOW() 
                WHERE id = :id
            ");
            $stmtUpd->execute([':id' => $poId]);

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            error_log("receivePO Error: " . $e->getMessage());
            return false;
        }
    }

    public function rejectPO(int $poId, int $ownerUserId, string $reason = ''): bool {
        $stmt = $this->conn->prepare("
            UPDATE {$this->table_name}
            SET status = 'REJECTED', approved_by = :uid, approved_at = NOW(),
                catatan = CONCAT(COALESCE(catatan, ''), ' | Ditolak: ', :reason)
            WHERE id = :id AND status = 'SUBMITTED'
        ");
        return $stmt->execute([':uid' => $ownerUserId, ':reason' => $reason, ':id' => $poId]);
    }

    public function cancelPO(int $poId, int $actorUserId, string $role, string $reason = '', ?int $resellerId = null): bool {
        $this->conn->beginTransaction();
        try {
            // Ownership filter: when a reseller_id is supplied, the PO must belong to
            // that reseller. The controller passes the server-validated session value,
            // never request input. Reseller A cannot resolve or touch Reseller B's PO.
            $sql = "SELECT * FROM {$this->table_name} WHERE id = :id";
            $params = [':id' => $poId];
            if ($resellerId !== null) {
                $sql .= " AND reseller_id = :rid";
                $params[':rid'] = $resellerId;
            }
            $sql .= " FOR UPDATE";

            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            $po = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$po) {
                throw new RuntimeException("Purchase Order tidak ditemukan atau tidak dapat diakses.");
            }

            if ($role === 'reseller') {
                if ($resellerId === null) {
                    throw new RuntimeException("Otorisasi pembatalan tidak lengkap.");
                }
                if (!in_array($po['status'], ['DRAFT', 'SUBMITTED'], true)) {
                    throw new RuntimeException("Reseller hanya dapat membatalkan PO yang belum disetujui Owner.");
                }
            } elseif (in_array($po['status'], ['RECEIVED', 'CANCELLED', 'REJECTED'], true)) {
                throw new RuntimeException("PO dengan status {$po['status']} tidak dapat dibatalkan.");
            }

            // Jika status sudah APPROVED, PREPARING, atau SHIPPED -> kembalikan stok pusat & kurangi stock_allocated
            if (in_array($po['status'], ['APPROVED', 'PREPARING', 'SHIPPED'], true)) {
                $stmtItems = $this->conn->prepare("SELECT * FROM {$this->items_table} WHERE po_id = :poid");
                $stmtItems->execute([':poid' => $poId]);
                $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

                foreach ($items as $it) {
                    $pid = (int)$it['product_id'];
                    $qty = (int)$it['qty_approved'];
                    if ($qty <= 0) {
                        continue;
                    }

                    // 1. Kembalikan stok pusat Finished Goods Owner
                    $stmtReturn = $this->conn->prepare("UPDATE products SET stock = stock + :qty WHERE id = :pid");
                    $stmtReturn->execute([':qty' => $qty, ':pid' => $pid]);

                    // 2. Kurangi stock_allocated reseller
                    $stmtUnalloc = $this->conn->prepare("
                        UPDATE reseller_stocks 
                        SET stock_allocated = stock_allocated - :qty 
                        WHERE reseller_id = :rid AND product_id = :pid
                    ");
                    $stmtUnalloc->execute([':qty' => $qty, ':rid' => $po['reseller_id'], ':pid' => $pid]);

                    // 3. Catat reversal movement pada ledger
                    recordStockMovement(
                        $this->conn,
                        'product',
                        $pid,
                        (float)$qty,
                        'pcs',
                        'reseller_po_reversal',
                        $poId,
                        "Pengembalian stok pembatalan PO {$po['po_no']} dari Reseller ID {$po['reseller_id']}"
                    );
                }
            }

            $stmtUpd = $this->conn->prepare("
                UPDATE {$this->table_name}
                SET status = 'CANCELLED',
                    catatan = CONCAT(COALESCE(catatan, ''), ' | Dibatalkan: ', :reason)
                WHERE id = :id
            ");
            $stmtUpd->execute([':reason' => $reason, ':id' => $poId]);

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            error_log("cancelPO Error: " . $e->getMessage());
            return false;
        }
    }

    public function getPOById(int $poId): ?array {
        $stmt = $this->conn->prepare("
            SELECT po.*, r.nama_reseller, r.kode_reseller, r.telepon, r.alamat, u.username as approver_name
            FROM {$this->table_name} po
            JOIN resellers r ON po.reseller_id = r.id
            LEFT JOIN users u ON po.approved_by = u.id
            WHERE po.id = :id
        ");
        $stmt->execute([':id' => $poId]);
        $header = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$header) {
            return null;
        }

        $stmtItems = $this->conn->prepare("
            SELECT poi.*, p.name as product_name, p.size_ml
            FROM {$this->items_table} poi
            JOIN products p ON poi.product_id = p.id
            WHERE poi.po_id = :poid
        ");
        $stmtItems->execute([':poid' => $poId]);
        $header['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        return $header;
    }

    public function getAllPOs(?int $resellerId = null, string $status = ''): array {
        $sql = "
            SELECT po.*, r.nama_reseller, r.kode_reseller
            FROM {$this->table_name} po
            JOIN resellers r ON po.reseller_id = r.id
            WHERE 1=1
        ";
        $params = [];
        if ($resellerId !== null) {
            $sql .= " AND po.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        if ($status !== '') {
            $sql .= " AND po.status = :st";
            $params[':st'] = $status;
        }
        $sql .= " ORDER BY po.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
