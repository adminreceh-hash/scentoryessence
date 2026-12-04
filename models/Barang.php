<?php
class Barang {
    private $conn;
    private $table_name = "barang";

    public $id;
    public $kode_barang;
    public $nama_barang;
    public $kategori_id;
    public $satuan;
    public $harga_beli;
    public $harga_jual;
    public $diskon;
    public $stok;
    public $stok_minimum;
    public $tanggal_expired;
    public $deskripsi;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET kode_barang=:kode_barang, nama_barang=:nama_barang, kategori_id=:kategori_id, 
                      satuan=:satuan, harga_beli=:harga_beli, harga_jual=:harga_jual, 
                      diskon=:diskon, stok=:stok, stok_minimum=:stok_minimum, tanggal_expired=:tanggal_expired, 
                      deskripsi=:deskripsi";

        $stmt = $this->conn->prepare($query);

        $this->kode_barang = htmlspecialchars(strip_tags((string) $this->kode_barang));
        $this->nama_barang = htmlspecialchars(strip_tags((string) $this->nama_barang));
        $this->satuan = htmlspecialchars(strip_tags((string) $this->satuan));
        $this->harga_beli = (float) $this->harga_beli;
        $this->harga_jual = (float) $this->harga_jual;
        $this->diskon = (float) $this->diskon;
        $this->stok = (int) $this->stok;
        $this->stok_minimum = (int) $this->stok_minimum;
        $this->deskripsi = $this->deskripsi !== null ? htmlspecialchars(strip_tags((string) $this->deskripsi)) : null;

        $kategori_id = (!empty($this->kategori_id)) ? (int) $this->kategori_id : null;
        $tanggal_expired = (!empty($this->tanggal_expired)) ? (string) $this->tanggal_expired : null;

        $stmt->bindParam(':kode_barang', $this->kode_barang);
        $stmt->bindParam(':nama_barang', $this->nama_barang);
        if ($kategori_id === null) {
            $stmt->bindValue(':kategori_id', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':kategori_id', $kategori_id, PDO::PARAM_INT);
        }
        $stmt->bindParam(':satuan', $this->satuan);
        $stmt->bindParam(':harga_beli', $this->harga_beli);
        $stmt->bindParam(':harga_jual', $this->harga_jual);
        $stmt->bindParam(':diskon', $this->diskon);
        $stmt->bindParam(':stok', $this->stok);
        $stmt->bindParam(':stok_minimum', $this->stok_minimum);
        if ($tanggal_expired === null) {
            $stmt->bindValue(':tanggal_expired', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':tanggal_expired', $tanggal_expired);
        }
        $stmt->bindParam(':deskripsi', $this->deskripsi);

        if ($stmt->execute()) {
            return true;
        }
        return false;
    }

    public function readAll() {
        $query = "SELECT o.*, k.nama_kategori 
                  FROM " . $this->table_name . " o
                  LEFT JOIN kategori_barang k ON o.kategori_id = k.id
                  ORDER BY o.nama_barang";

        $stmt = $this->conn->prepare($query);
        $stmt->execute();

        return $stmt;
    }

    public function readOne() {
        $query = "SELECT o.*, k.nama_kategori 
                  FROM " . $this->table_name . " o
                  LEFT JOIN kategori_barang k ON o.kategori_id = k.id
                  WHERE o.id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $this->id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->kode_barang = $row['kode_barang'];
            $this->nama_barang = $row['nama_barang'];
            $this->kategori_id = $row['kategori_id'];
            $this->satuan = $row['satuan'];
            $this->harga_beli = $row['harga_beli'];
            $this->harga_jual = $row['harga_jual'];
            $this->diskon = $row['diskon'];
            $this->stok = $row['stok'];
            $this->stok_minimum = $row['stok_minimum'];
            $this->tanggal_expired = $row['tanggal_expired'];
            $this->deskripsi = $row['deskripsi'];
            return true;
        }
        return false;
    }

    public function update() {
        $query = "UPDATE " . $this->table_name . "
                  SET kode_barang=:kode_barang, nama_barang=:nama_barang, kategori_id=:kategori_id, 
                      satuan=:satuan, harga_beli=:harga_beli, harga_jual=:harga_jual, 
                      diskon=:diskon, stok=:stok, stok_minimum=:stok_minimum, tanggal_expired=:tanggal_expired, 
                      deskripsi=:deskripsi
                  WHERE id=:id";

        $stmt = $this->conn->prepare($query);

        $this->kode_barang = htmlspecialchars(strip_tags((string) $this->kode_barang));
        $this->nama_barang = htmlspecialchars(strip_tags((string) $this->nama_barang));
        $this->satuan = htmlspecialchars(strip_tags((string) $this->satuan));
        $this->harga_beli = (float) $this->harga_beli;
        $this->harga_jual = (float) $this->harga_jual;
        $this->diskon = (float) $this->diskon;
        $this->stok = (int) $this->stok;
        $this->stok_minimum = (int) $this->stok_minimum;
        $this->deskripsi = $this->deskripsi !== null ? htmlspecialchars(strip_tags((string) $this->deskripsi)) : null;
        $this->id = (int) $this->id;

        $kategori_id = (!empty($this->kategori_id)) ? (int) $this->kategori_id : null;
        $tanggal_expired = (!empty($this->tanggal_expired)) ? (string) $this->tanggal_expired : null;

        $stmt->bindParam(':kode_barang', $this->kode_barang);
        $stmt->bindParam(':nama_barang', $this->nama_barang);
        if ($kategori_id === null) {
            $stmt->bindValue(':kategori_id', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':kategori_id', $kategori_id, PDO::PARAM_INT);
        }
        $stmt->bindParam(':satuan', $this->satuan);
        $stmt->bindParam(':harga_beli', $this->harga_beli);
        $stmt->bindParam(':harga_jual', $this->harga_jual);
        $stmt->bindParam(':diskon', $this->diskon);
        $stmt->bindParam(':stok', $this->stok);
        $stmt->bindParam(':stok_minimum', $this->stok_minimum);
        if ($tanggal_expired === null) {
            $stmt->bindValue(':tanggal_expired', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':tanggal_expired', $tanggal_expired);
        }
        $stmt->bindParam(':deskripsi', $this->deskripsi);
        $stmt->bindParam(':id', $this->id, PDO::PARAM_INT);

        if ($stmt->execute()) {
            return true;
        }
        return false;
    }

    public function delete() {
        $query = "DELETE FROM " . $this->table_name . " WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        $this->id = htmlspecialchars(strip_tags($this->id));
        $stmt->bindParam(':id', $this->id);

        if ($stmt->execute()) {
            return true;
        }
        return false;
    }

    public function updateStok($barang_id, $jumlah) {
        $query = "UPDATE " . $this->table_name . " SET stok = stok + :jumlah WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':jumlah', $jumlah);
        $stmt->bindParam(':id', $barang_id);

        if ($stmt->execute()) {
            return true;
        }
        return false;
    }

    public function getTotalbarang() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name;
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }

    public function getbarangExpired() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name . " 
                  WHERE tanggal_expired <= CURDATE()";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }

    public function getStokMinimum() {
        $query = "SELECT COUNT(*) as total FROM " . $this->table_name . " 
                  WHERE stok <= stok_minimum";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }

    public function search($keyword) {
        $query = "SELECT o.*, k.nama_kategori 
                  FROM " . $this->table_name . " o
                  LEFT JOIN kategori_barang k ON o.kategori_id = k.id
                  WHERE o.nama_barang LIKE :keyword OR o.kode_barang LIKE :keyword
                  ORDER BY o.nama_barang";

        $stmt = $this->conn->prepare($query);
        $keyword = "%{$keyword}%";
        $stmt->bindParam(':keyword', $keyword);
        $stmt->execute();

        return $stmt;
    }
}
?>
