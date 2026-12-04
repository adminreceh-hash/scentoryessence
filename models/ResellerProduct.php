<?php
declare(strict_types=1);

/**
 * ResellerProduct Model
 * Mengelola otorisasi produk katalog, penetapan harga dasar, harga jual, dan pengajuan harga
 */
class ResellerProduct {
    private PDO $conn;
    private string $table_name = "reseller_products";

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function authorizeProduct(int $resellerId, int $productId, float $hargaDasar, float $hargaJual, string $status = 'active'): bool {
        $query = "INSERT INTO {$this->table_name} (reseller_id, product_id, harga_dasar, harga_jual, status)
                  VALUES (:rid, :pid, :hd, :hj, :st)
                  ON DUPLICATE KEY UPDATE 
                     harga_dasar = VALUES(harga_dasar),
                     harga_jual = VALUES(harga_jual),
                     status = VALUES(status)";
        
        $stmt = $this->conn->prepare($query);
        $res = $stmt->execute([
            ':rid' => $resellerId,
            ':pid' => $productId,
            ':hd' => $hargaDasar,
            ':hj' => $hargaJual,
            ':st' => $status
        ]);

        // Pastikan record di reseller_stocks juga diinisialisasi
        if ($res) {
            $stmtStk = $this->conn->prepare("
                INSERT IGNORE INTO reseller_stocks (reseller_id, product_id, stock_allocated, stock_consignment, stock_sold)
                VALUES (:rid, :pid, 0, 0, 0)
            ");
            $stmtStk->execute([':rid' => $resellerId, ':pid' => $productId]);
        }

        return $res;
    }

    public function removeAuthorization(int $resellerId, int $productId): bool {
        $stmt = $this->conn->prepare("DELETE FROM {$this->table_name} WHERE reseller_id = :rid AND product_id = :pid");
        return $stmt->execute([':rid' => $resellerId, ':pid' => $productId]);
    }

    public function updateBasePrice(int $resellerId, int $productId, float $hargaDasar): bool {
        $stmt = $this->conn->prepare("UPDATE {$this->table_name} SET harga_dasar = :hd WHERE reseller_id = :rid AND product_id = :pid");
        return $stmt->execute([':hd' => $hargaDasar, ':rid' => $resellerId, ':pid' => $productId]);
    }

    public function updateSellingPrice(int $resellerId, int $productId, float $hargaJual): bool {
        $stmt = $this->conn->prepare("UPDATE {$this->table_name} SET harga_jual = :hj WHERE reseller_id = :rid AND product_id = :pid");
        return $stmt->execute([':hj' => $hargaJual, ':rid' => $resellerId, ':pid' => $productId]);
    }

    public function getResellerEtalase(int $resellerId, bool $activeOnly = true): array {
        $sql = "
            SELECT rp.id as rp_id, rp.reseller_id, rp.product_id, rp.harga_dasar, rp.harga_jual, rp.status as rp_status,
                   p.name as product_name, p.size_ml, p.deskripsi, p.stock as owner_central_stock,
                   COALESCE(rs.stock_consignment, 0) as stock_consignment,
                   COALESCE(rs.stock_allocated, 0) as stock_allocated,
                   COALESCE(rs.stock_sold, 0) as stock_sold,
                   (rp.harga_jual - rp.harga_dasar) as reseller_margin
            FROM {$this->table_name} rp
            JOIN products p ON rp.product_id = p.id
            LEFT JOIN reseller_stocks rs ON (rp.reseller_id = rs.reseller_id AND rp.product_id = rs.product_id)
            WHERE rp.reseller_id = :rid
        ";
        if ($activeOnly) {
            $sql .= " AND rp.status = 'active'";
        }
        $sql .= " ORDER BY p.name ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':rid' => $resellerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getProductForReseller(int $resellerId, int $productId): ?array {
        $sql = "
            SELECT rp.*, p.name as product_name, p.size_ml, p.stock as owner_central_stock,
                   COALESCE(rs.stock_consignment, 0) as stock_consignment,
                   COALESCE(rs.stock_allocated, 0) as stock_allocated,
                   COALESCE(rs.stock_sold, 0) as stock_sold
            FROM {$this->table_name} rp
            JOIN products p ON rp.product_id = p.id
            LEFT JOIN reseller_stocks rs ON (rp.reseller_id = rs.reseller_id AND rp.product_id = rs.product_id)
            WHERE rp.reseller_id = :rid AND rp.product_id = :pid
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':rid' => $resellerId, ':pid' => $productId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // --- PROPOSAL PERUBAHAN HARGA ---
    public function proposePriceChange(int $resellerId, int $productId, float $hargaDiajukan, string $alasan): bool {
        // Ambil harga lama
        $cur = $this->getProductForReseller($resellerId, $productId);
        if (!$cur) {
            return false;
        }
        $hargaLama = (float)$cur['harga_jual'];

        $stmt = $this->conn->prepare("
            INSERT INTO reseller_price_proposals 
            (reseller_id, product_id, harga_lama, harga_diajukan, alasan, status)
            VALUES (:rid, :pid, :hl, :hd, :als, 'pending')
        ");
        return $stmt->execute([
            ':rid' => $resellerId,
            ':pid' => $productId,
            ':hl' => $hargaLama,
            ':hd' => $hargaDiajukan,
            ':als' => $alasan
        ]);
    }

    public function getPendingProposals(?int $resellerId = null): array {
        $sql = "
            SELECT rpp.*, r.nama_reseller, r.kode_reseller, p.name as product_name,
                   rp.harga_dasar, (rpp.harga_diajukan - rp.harga_dasar) as proposed_margin
            FROM reseller_price_proposals rpp
            JOIN resellers r ON rpp.reseller_id = r.id
            JOIN products p ON rpp.product_id = p.id
            LEFT JOIN reseller_products rp ON (rpp.reseller_id = rp.reseller_id AND rpp.product_id = rp.product_id)
            WHERE rpp.status = 'pending'
        ";
        $params = [];
        if ($resellerId !== null) {
            $sql .= " AND rpp.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        $sql .= " ORDER BY rpp.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function reviewPriceProposal(int $proposalId, bool $approve, int $ownerUserId, string $notes = ''): bool {
        $stmt = $this->conn->prepare("SELECT * FROM reseller_price_proposals WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $proposalId]);
        $prop = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prop || $prop['status'] !== 'pending') {
            return false;
        }

        $newStatus = $approve ? 'approved' : 'rejected';
        
        $this->conn->beginTransaction();
        try {
            $updProp = $this->conn->prepare("
                UPDATE reseller_price_proposals
                SET status = :st, approved_by = :uid, approved_at = NOW(), owner_notes = :notes
                WHERE id = :id
            ");
            $updProp->execute([
                ':st' => $newStatus,
                ':uid' => $ownerUserId,
                ':notes' => $notes,
                ':id' => $proposalId
            ]);

            // Jika diapprove, update harga_jual di reseller_products
            if ($approve) {
                $updRp = $this->conn->prepare("
                    UPDATE reseller_products 
                    SET harga_jual = :hj 
                    WHERE reseller_id = :rid AND product_id = :pid
                ");
                $updRp->execute([
                    ':hj' => $prop['harga_diajukan'],
                    ':rid' => $prop['reseller_id'],
                    ':pid' => $prop['product_id']
                ]);
            }

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            return false;
        }
    }
}
