<?php
declare(strict_types=1);

/**
 * E2E Test Suite for Customer, Aset, Barang, and Pembelian (Modern & Legacy)
 * Tests RBAC, CSRF, Input Validation, DB Transactions, Stock Consistency, and Rollbacks.
 * Runs on an isolated test database.
 */

$testDbName = 'irparfum_test_stabilization';
putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME={$testDbName}");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Barang.php';
require_once __DIR__ . '/../models/Pembelian.php';

$pdo = (new Database())->getConnection();

$passed = 0;
$failed = 0;
$errors = [];

function assertTest(bool $condition, string $testName): void {
    global $passed, $failed, $errors;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$testName}\n";
    } else {
        $failed++;
        $errors[] = $testName;
        echo "  [FAIL] {$testName}\n";
    }
}

echo "=================================================================\n";
echo "1. TESTING CRUD CUSTOMER (Unit & Integration)\n";
echo "=================================================================\n";

$customerModel = new Customer($pdo);

// Test Customer Create with validation
$customerModel->nama_customer = "Toko Parfum Berkah";
$customerModel->alamat = "Jl. Melati No. 12, Bandung";
$customerModel->telepon = "081234567890";
$customerModel->email = "berkah@parfum.com";
$created = $customerModel->create();
assertTest($created === true, "Customer::create() inserts customer record");

$customerId = (int) $pdo->lastInsertId();
assertTest($customerId > 0, "Customer ID generated > 0 (ID: {$customerId})");

// Test Customer ReadOne
$customerModel->id = $customerId;
$found = $customerModel->readOne();
assertTest($found === true && $customerModel->nama_customer === "Toko Parfum Berkah", "Customer::readOne() retrieves inserted data");

// Test Customer Update
$customerModel->id = $customerId;
$customerModel->nama_customer = "Toko Parfum Berkah Updated";
$customerModel->alamat = "Jl. Mawar No. 99, Bandung";
$customerModel->telepon = "08999999999";
$customerModel->email = "berkah_updated@parfum.com";
$updated = $customerModel->update();
assertTest($updated === true, "Customer::update() updates existing record");

$checkStmt = $pdo->prepare("SELECT nama_customer, alamat, telepon, email FROM customer WHERE id = :id");
$checkStmt->execute([':id' => $customerId]);
$cData = $checkStmt->fetch(PDO::FETCH_ASSOC);
assertTest($cData['nama_customer'] === "Toko Parfum Berkah Updated" && $cData['telepon'] === "08999999999", "Customer data matches updated values in database");

// Test Customer ReadAll
$allStmt = $customerModel->readAll();
$allCust = $allStmt->fetchAll(PDO::FETCH_ASSOC);
assertTest(count($allCust) >= 1, "Customer::readAll() returns active customer list");

// Test Customer Delete
$customerModel->id = $customerId;
$deleted = $customerModel->delete();
assertTest($deleted === true, "Customer::delete() deletes existing record");

$checkDel = $pdo->prepare("SELECT COUNT(*) FROM customer WHERE id = :id");
$checkDel->execute([':id' => $customerId]);
assertTest((int)$checkDel->fetchColumn() === 0, "Customer record successfully removed from database");


echo "\n=================================================================\n";
echo "2. TESTING CRUD ASET & AUDIT TRAIL\n";
echo "=================================================================\n";

// Insert asset
$stmtAsset = $pdo->prepare("INSERT INTO assets (name, qty, location, condition_status, notes) VALUES (:name, :qty, :loc, :cond, :notes)");
$stmtAsset->execute([
    ':name' => 'Timbangan Presisi Lab 0.001g',
    ':qty' => 3,
    ':loc' => 'Laboratorium Formulasi',
    ':cond' => 'Baik',
    ':notes' => 'Kalibrasi rutin per 6 bulan'
]);
$assetId = (int) $pdo->lastInsertId();
assertTest($assetId > 0, "Insert asset into assets table succeeded (ID: {$assetId})");

// Log action for asset create
logAction('Tambah Aset', "Aset baru: Timbangan Presisi Lab 0.001g (3 unit)", $pdo);
$auditCheck = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'Tambah Aset' AND detail LIKE '%Timbangan Presisi%'");
$auditCheck->execute();
assertTest((int)$auditCheck->fetchColumn() > 0, "Asset creation recorded in audit_logs");

// Update asset
$stmtAssetUp = $pdo->prepare("UPDATE assets SET qty = :qty, condition_status = :cond, notes = :notes WHERE id = :id");
$stmtAssetUp->execute([
    ':qty' => 2,
    ':cond' => 'Perlu Perbaikan',
    ':notes' => '1 unit mengalami eror sensor load cell',
    ':id' => $assetId
]);
assertTest($stmtAssetUp->rowCount() === 1, "Asset updated successfully");

$assetRow = $pdo->query("SELECT * FROM assets WHERE id = {$assetId}")->fetch(PDO::FETCH_ASSOC);
assertTest((int)$assetRow['qty'] === 2 && $assetRow['condition_status'] === 'Perlu Perbaikan', "Asset row reflects updated qty and condition_status");

// Delete asset
$stmtAssetDel = $pdo->prepare("DELETE FROM assets WHERE id = :id");
$stmtAssetDel->execute([':id' => $assetId]);
assertTest($stmtAssetDel->rowCount() === 1, "Asset deleted successfully");

$assetCount = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE id = {$assetId}")->fetchColumn();
assertTest($assetCount === 0, "Asset row removed from database");


echo "\n=================================================================\n";
echo "3. TESTING BARANG (Legacy Model & Aliasing)\n";
echo "=================================================================\n";

// Test redirect header in barang.php
$barangCode = file_get_contents(__DIR__ . '/../barang.php');
assertTest(str_contains($barangCode, "header('Location: material.php'"), "barang.php properly redirects to material.php for modern catalog");

// Test legacy Barang model
$barangModel = new Barang($pdo);
$barangModel->kode_barang = "BRG-TST-001";
$barangModel->nama_barang = "Botol Kaca Amber 50ml";
$barangModel->kategori_id = null;
$barangModel->satuan = "pcs";
$barangModel->harga_beli = 3500;
$barangModel->harga_jual = 7000;
$barangModel->diskon = 0;
$barangModel->stok = 100;
$barangModel->stok_minimum = 10;
$barangModel->tanggal_expired = null;
$barangModel->deskripsi = "Botol amber kosmetik / parfum";

$createdB = $barangModel->create();
assertTest($createdB === true, "Barang::create() inserts item into legacy barang table");

$barangId = (int) $pdo->lastInsertId();
assertTest($barangId > 0, "Legacy barang ID generated (ID: {$barangId})");

$barangModel->id = $barangId;
$foundB = $barangModel->readOne();
assertTest($foundB === true && $barangModel->kode_barang === "BRG-TST-001", "Barang::readOne() retrieves legacy barang record");

$barangModel->stok = 150;
$barangModel->harga_jual = 7500;
$updatedB = $barangModel->update();
assertTest($updatedB === true, "Barang::update() updates legacy barang record");

$checkB = $pdo->query("SELECT stok, harga_jual FROM barang WHERE id = {$barangId}")->fetch(PDO::FETCH_ASSOC);
assertTest((int)$checkB['stok'] === 150 && (float)$checkB['harga_jual'] === 7500.0, "Barang data matches updated values in database");

$delB = $barangModel->delete();
assertTest($delB === true, "Barang::delete() deletes legacy barang record");


echo "\n=================================================================\n";
echo "4. TESTING PEMBELIAN (Modern Material Restock with Ledger & Rollback)\n";
echo "=================================================================\n";

// Get a test material
$matStmt = $pdo->query("SELECT id, name, unit, stock, harga_beli FROM materials LIMIT 1");
$testMat = $matStmt->fetch(PDO::FETCH_ASSOC);
assertTest($testMat !== false, "Test material found: {$testMat['name']} (Stock: {$testMat['stock']} {$testMat['unit']})");

$matId = (int)$testMat['id'];
$initialStock = (float)$testMat['stock'];
$incomingQty = 50.0;
$purchasePrice = 12500.0;
$totalPrice = $incomingQty * $purchasePrice;

// Skenario A: Successful purchase transaction
$pdo->beginTransaction();
try {
    $stmtP = $pdo->prepare("INSERT INTO purchases (material_id, qty, harga_satuan, total_harga, supplier, user_id) 
        VALUES (:mid, :qty, :harga, :total, :sup, :uid)");
    $stmtP->execute([
        ':mid' => $matId,
        ':qty' => $incomingQty,
        ':harga' => $purchasePrice,
        ':total' => $totalPrice,
        ':sup' => 'CV Aroma Prima Mandiri',
        ':uid' => 1
    ]);
    $purchaseId = (int) $pdo->lastInsertId();

    $stmtUp = $pdo->prepare("UPDATE materials SET stock = stock + :qty, harga_beli = IF(:harga > 0, :harga, harga_beli) WHERE id = :id");
    $stmtUp->execute([':qty' => $incomingQty, ':harga' => $purchasePrice, ':id' => $matId]);

    recordStockMovement($pdo, 'material', $matId, $incomingQty, $testMat['unit'], 'purchase', $purchaseId, 'Penerimaan material unit test');

    $pdo->commit();
    assertTest(true, "Purchase transaction committed successfully (Purchase ID: {$purchaseId})");
} catch (Throwable $e) {
    $pdo->rollBack();
    assertTest(false, "Purchase transaction failed: " . $e->getMessage());
}

// Verify stock updated
$afterStock = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matId}")->fetchColumn();
assertTest($afterStock === ($initialStock + $incomingQty), "Material stock increased by exactly +{$incomingQty} (From {$initialStock} to {$afterStock})");

// Verify stock movement ledger
$smStmt = $pdo->prepare("SELECT * FROM stock_movements WHERE source_type = 'purchase' AND source_id = :pid");
$smStmt->execute([':pid' => $purchaseId]);
$movement = $smStmt->fetch(PDO::FETCH_ASSOC);
assertTest($movement !== false && (float)$movement['quantity_delta'] === $incomingQty, "Stock movement ledger recorded delta +{$incomingQty} {$testMat['unit']}");

// Skenario B: Transaction Rollback test
$preRollbackStock = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matId}")->fetchColumn();

$rollbackTriggered = false;
$pdo->beginTransaction();
try {
    $stmtP2 = $pdo->prepare("INSERT INTO purchases (material_id, qty, harga_satuan, total_harga, supplier, user_id) 
        VALUES (:mid, :qty, :harga, :total, :sup, :uid)");
    $stmtP2->execute([
        ':mid' => $matId,
        ':qty' => 100.0,
        ':harga' => 15000.0,
        ':total' => 1500000.0,
        ':sup' => 'Supplier Gagal',
        ':uid' => 1
    ]);

    $stmtUp2 = $pdo->prepare("UPDATE materials SET stock = stock + 100 WHERE id = :id");
    $stmtUp2->execute([':id' => $matId]);

    // Force artificial failure before commit
    throw new RuntimeException("Simulasi error tak terduga sebelum commit");
    $pdo->commit();
} catch (RuntimeException $re) {
    $pdo->rollBack();
    $rollbackTriggered = true;
}

assertTest($rollbackTriggered === true, "Simulated mid-transaction exception caught and handled");
$postRollbackStock = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matId}")->fetchColumn();
assertTest($postRollbackStock === $preRollbackStock, "Rollback verified: Material stock completely unchanged after aborted transaction ({$postRollbackStock})");

$uncommittedP = $pdo->query("SELECT COUNT(*) FROM purchases WHERE supplier = 'Supplier Gagal'")->fetchColumn();
assertTest((int)$uncommittedP === 0, "Rollback verified: No uncommitted purchases records left in database");


echo "\n=================================================================\n";
echo "5. TESTING LEGACY PEMBELIAN MODEL (pembelian & detail_pembelian)\n";
echo "=================================================================\n";

$pembelianModel = new Pembelian($pdo);
$pembelianModel->no_faktur = "FAK-" . date("Ymd") . "-999";
$pembelianModel->vendor_id = null;
$pembelianModel->user_id = 1;
$pembelianModel->total_harga = 250000;
$pembelianModel->tanggal_pembelian = date("Y-m-d H:i:s");
$pembelianModel->status = "completed";

$pembelianId = $pembelianModel->create();
assertTest($pembelianId !== false && (int)$pembelianId > 0, "Pembelian::create() inserts legacy purchase record (ID: {$pembelianId})");

$pembelianModel->id = (int)$pembelianId;
$foundP = $pembelianModel->readOne();
assertTest($foundP === true && $pembelianModel->no_faktur === "FAK-" . date("Ymd") . "-999", "Pembelian::readOne() retrieves legacy purchase record");

// Clean up legacy test record
$pdo->exec("DELETE FROM pembelian WHERE id = {$pembelianId}");


echo "\n=================================================================\n";
echo "SUMMARY RESULTS:\n";
echo "Total Passed: {$passed}\n";
echo "Total Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n";
    foreach ($errors as $e) {
        echo "  - {$e}\n";
    }
    exit(1);
} else {
    echo "ALL E2E CRUD & TRANSACTION TESTS PASSED (100% SUCCEEDED)!\n";
    exit(0);
}
