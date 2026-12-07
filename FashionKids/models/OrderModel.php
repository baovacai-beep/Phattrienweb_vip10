<?php
/**
 * Lá»›p Model ÄÆ¡n HĂ ng (models/OrderModel.php)
 * Äáº£m nhiá»‡m: tgb_ (Tráº§n Gia Báº£o) & lnkt_ (LĂª Nguyá»…n KhĂ¡nh TrĂ¬nh)
 * Khá»›p chuáº©n 100% vá»›i CSDL phpMyAdmin (lnkt_don_hang & tgb_chi_tiet_don_hang)
 * TĂ­ch há»£p Stored Procedure: sp_tgb_tao_don_hang_va_chi_tiet & sp_lnkt_cap_nhat_trang_thai_don_hang
 * ÄĂ£ bá»• sung $stmt->closeCursor() Ä‘á»ƒ triá»‡t tiĂªu lá»—i PDO 2014 unbuffered queries.
 */

require_once __DIR__ . '/../core/Model.php';
require_once __DIR__ . '/entities/DonHang.php';
require_once __DIR__ . '/entities/ChiTietDonHang.php';

class OrderModel extends Model {

    /**
     * Táº¡o Ä‘Æ¡n hĂ ng tá»± Ä‘á»™ng trá»« kho qua sp_tgb_tao_don_hang_va_chi_tiet
     */
    public function taoDonHang(
        ?int $maNguoiDung,
        string $tenNhan,
        string $sdtNhan,
        string $emailNhan,
        string $diaChi,
        string $tinhThanh,
        string $quanHuyen,
        int $maSanPham,
        string $kichCo,
        int $soLuong
    ): int {
        if ($this->hasConnection()) {
            try {
                $sql = "CALL sp_tgb_tao_don_hang_va_chi_tiet(
                    :ma_user, :ten_nhan, :sdt, :email, :dia_chi, :tinh, :huyen, :ma_sp, :kich_co, :sl, @ma_don_moi
                )";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([
                    ':ma_user'  => $maNguoiDung,
                    ':ten_nhan' => $tenNhan,
                    ':sdt'      => $sdtNhan,
                    ':email'    => $emailNhan,
                    ':dia_chi'  => $diaChi,
                    ':tinh'     => $tinhThanh,
                    ':huyen'    => $quanHuyen,
                    ':ma_sp'    => $maSanPham,
                    ':kich_co'  => $kichCo,
                    ':sl'       => $soLuong
                ]);

                // ÄĂ³ng con trá» truy váº¥n trÆ°á»›c khi láº¥y biáº¿n output Ä‘á»ƒ trĂ¡nh lá»—i PDO 2014
                $stmt->closeCursor();

                $res = $this->db->query("SELECT @ma_don_moi AS ma_don_hang")->fetch();
                return (int)($res['ma_don_hang'] ?? 0);
            } catch (PDOException $e) {
                error_log("Loi tao don hang: " . $e->getMessage());
                throw $e;
            }
        }

        throw new RuntimeException('Khong the tao don hang. Vui long thu lai.');
    }

    public function taoDonHangV3(
        ?int $maNguoiDung,
        string $tenNhan,
        string $sdtNhan,
        string $emailNhan,
        string $diaChi,
        string $tinhThanh,
        string $quanHuyen,
        array $danhSachSanPham,
        string $phuongThuc,
        string $ghiChu = ''
    ): int {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Khong the ket noi co so du lieu.');
        }

        if (empty($danhSachSanPham)) {
            throw new InvalidArgumentException('Gio hang dang trong.');
        }

        $jsonSanPham = json_encode(
            $danhSachSanPham,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        try {
            $stmt = $this->db->prepare(
                "CALL sp_tgb_tao_don_hang_va_chi_tiet_v3(
                    :ma_user, :ten_nhan, :sdt, :email, :dia_chi,
                    :tinh, :huyen, :danh_sach, :phuong_thuc,
                    :ghi_chu, @ma_don_v3
                )"
            );

            $stmt->execute([
                ':ma_user' => $maNguoiDung,
                ':ten_nhan' => $tenNhan,
                ':sdt' => $sdtNhan,
                ':email' => $emailNhan,
                ':dia_chi' => $diaChi,
                ':tinh' => $tinhThanh,
                ':huyen' => $quanHuyen,
                ':danh_sach' => $jsonSanPham,
                ':phuong_thuc' => strtolower(trim($phuongThuc)),
                ':ghi_chu' => $ghiChu
            ]);

            $stmt->closeCursor();

            $result = $this->db->query(
                "SELECT @ma_don_v3 AS ma_don_hang"
            )->fetch(PDO::FETCH_ASSOC);

            $orderId = (int)($result['ma_don_hang'] ?? 0);

            if ($orderId <= 0) {
                throw new RuntimeException('Ma don hang khong hop le.');
            }

            return $orderId;
        } catch (Throwable $e) {
            error_log('Loi tao don hang V3: ' . $e->getMessage());
            throw $e;
        }
    }

    public function createOrder(array $order, array $items): int {
        $first = $items[0] ?? [];
        return $this->taoDonHang(
            $order['user_id'] ?? null,
            $order['receiver_name'],
            $order['receiver_phone'],
            $order['receiver_email'] ?? '',
            $order['shipping_address'],
            $order['province'],
            $order['district'],
            (int)($first['product_id'] ?? 1),
            (string)($first['size'] ?? 'Size 2 (2-3T)'),
            (int)($first['quantity'] ?? 1)
        );
    }

    /**
     * NhĂ¢n viĂªn duyá»‡t Ä‘Æ¡n qua sp_lnkt_cap_nhat_trang_thai_don_hang
     */
    public function capNhatTrangThai(int $maDonHang, int $maNhanVien, string $trangThaiMoi): void {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Khong the ket noi co so du lieu.');
        }
        try {
            $stmt = $this->db->prepare("CALL sp_lnkt_cap_nhat_trang_thai_don_hang(:ma_don, :ma_nv, :trang_thai)");
            $stmt->execute([
                ':ma_don'     => $maDonHang,
                ':ma_nv'      => $maNhanVien,
                ':trang_thai' => $trangThaiMoi
            ]);
            $stmt->closeCursor();
        } catch (PDOException $e) {
            error_log("Loi cap nhat trang thai don: " . $e->getMessage());
            throw $e;
        }
    }

    public function updateStatus(int $orderId, string $newStatus, int $handledBy): bool {
        try {
            $this->capNhatTrangThai($orderId, $handledBy, $newStatus);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function getOrderById(int $orderId): ?array {
        if ($this->hasConnection()) {
            try {
                $stmt = $this->db->prepare("SELECT dh.*, nv.ho_va_ten AS ten_nhan_vien_xu_ly
                    FROM lnkt_don_hang dh
                    LEFT JOIN hgb_nguoi_dung nv
                        ON dh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                    WHERE dh.ma_don_hang = :id");
                $stmt->execute([':id' => $orderId]);
                $order = $stmt->fetch();
                if ($order) {
                    $itemStmt = $this->db->prepare("SELECT ct.*, sp.ten_san_pham, sp.duong_dan_anh 
                                                    FROM tgb_chi_tiet_don_hang ct 
                                                    JOIN lbn_san_pham sp ON ct.ma_san_pham = sp.ma_san_pham 
                                                    WHERE ct.ma_don_hang = :id");
                    $itemStmt->execute([':id' => $orderId]);
                    $order['items'] = $itemStmt->fetchAll();
                    return $order;
                }
            } catch (PDOException $e) {}
        }
        return null;
    }
}
