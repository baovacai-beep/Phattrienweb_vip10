<?php
/**
 * Lớp Model Đơn Hàng (models/OrderModel.php)
 * Đảm nhiệm: tgb_ (Trần Gia Bảo) & lnkt_ (Lê Nguyễn Khánh Trình)
 * Khớp chuẩn 100% với CSDL phpMyAdmin (lnkt_don_hang & tgb_chi_tiet_don_hang)
 * Tích hợp ACID Transaction, Row Locking (FOR UPDATE) và các Stored Routines:
 *  - sp_tgb_tao_don_hang_va_chi_tiet
 *  - sp_lnkt_cap_nhat_trang_thai_don_hang
 *  - fn_hgb_tinh_phan_tram_giam_gia
 *  - sp_hgb_tich_diem_nang_hang
 */

require_once __DIR__ . '/../core/Model.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../core/CassoService.php';
require_once __DIR__ . '/../core/ShippingService.php';
require_once __DIR__ . '/entities/DonHang.php';
require_once __DIR__ . '/entities/ChiTietDonHang.php';
require_once __DIR__ . '/entities/ThanhToanVietQR.php';
require_once __DIR__ . '/entities/ThanhToanCOD.php';

class OrderModel extends Model {
    private static bool $schemaChecked = false;
    private static bool $returnSchemaChecked = false;
    private static bool $voucherSchemaChecked = false;
    private static bool $expirySweptThisRequest = false;
    private ?CassoService $cassoService = null;

    public const VALID_STATUSES = ['cho_duyet', 'da_xac_nhan', 'dang_giao', 'hoan_tat', 'da_huy'];
    public const VALID_RETURN_STATUSES = ['cho_duyet_hoan', 'da_duyet_hoan', 'dang_thu_hoi', 'hoan_tat_hoan', 'tu_choi_hoan'];

    public function __construct(?CassoService $cassoService = null) {
        parent::__construct();
        $this->cassoService = $cassoService;
        $this->ensureOrderSchema();
        $this->ensureVoucherSchema();
        $this->ensureReturnSchema();
    }

    public function setCassoService(?CassoService $service): void {
        $this->cassoService = $service;
    }

    public function getCassoService(): CassoService {
        if ($this->cassoService === null) {
            $this->cassoService = new CassoService();
        }
        return $this->cassoService;
    }

    /**
     * Đảm bảo bảng lnkt_don_hang có đủ các cột đối soát ngân hàng Casso, hạn thanh toán 24h & ghi chú.
     * Dùng SHOW COLUMNS trước khi ALTER TABLE để tương thích cả MySQL 8 và MariaDB.
     */
    public function ensureOrderSchema(): void {
        if (self::$schemaChecked || !$this->hasConnection()) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $cols = [];
            $stmt = $this->db->query("SHOW COLUMNS FROM `lnkt_don_hang`");
            foreach ($stmt->fetchAll() as $col) {
                if (!empty($col['Field'])) {
                    $cols[$col['Field']] = true;
                }
            }
            $stmt->closeCursor();

            if (!isset($cols['phuong_thuc_thanh_toan'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `phuong_thuc_thanh_toan` ENUM('cod', 'vietqr') NOT NULL DEFAULT 'cod' AFTER `tong_tien_thanh_toan`");
            }
            if (!isset($cols['trang_thai_thanh_toan'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `trang_thai_thanh_toan` ENUM('chua_thanh_toan', 'cho_chuyen_khoan', 'da_thanh_toan') NOT NULL DEFAULT 'chua_thanh_toan' AFTER `phuong_thuc_thanh_toan`");
            }
            if (!isset($cols['ma_giao_dich_ngan_hang'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `ma_giao_dich_ngan_hang` VARCHAR(100) NULL DEFAULT NULL AFTER `trang_thai_thanh_toan`");
            }
            if (!isset($cols['cac_ma_giao_dich'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `cac_ma_giao_dich` TEXT NULL DEFAULT NULL AFTER `ma_giao_dich_ngan_hang`");
            }
            if (!isset($cols['so_tien_da_nhan'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `so_tien_da_nhan` DECIMAL(12,2) NULL DEFAULT NULL AFTER `cac_ma_giao_dich`");
            }
            if (!isset($cols['thoi_gian_thanh_toan'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `thoi_gian_thanh_toan` DATETIME NULL DEFAULT NULL AFTER `so_tien_da_nhan`");
            }
            if (!isset($cols['han_thanh_toan'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `han_thanh_toan` DATETIME NULL DEFAULT NULL AFTER `thoi_gian_thanh_toan`");
            }
            if (!isset($cols['noi_dung_chuyen_khoan'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `noi_dung_chuyen_khoan` VARCHAR(50) NULL DEFAULT NULL AFTER `han_thanh_toan`");
            }
            if (!isset($cols['phuong_xa'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `phuong_xa` VARCHAR(100) NULL DEFAULT NULL AFTER `quan_huyen`");
            }
            if (!isset($cols['dich_vu_van_chuyen'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `dich_vu_van_chuyen` VARCHAR(30) NOT NULL DEFAULT 'standard' AFTER `phuong_xa`");
            }
            if (!isset($cols['phi_van_chuyen'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `phi_van_chuyen` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `tien_giam_gia`");
            }
            if (!isset($cols['trong_luong_gram'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `trong_luong_gram` INT NOT NULL DEFAULT 300 AFTER `phi_van_chuyen`");
            }
            if (!isset($cols['ma_voucher'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `ma_voucher` VARCHAR(50) NULL DEFAULT NULL AFTER `trong_luong_gram`");
            }
            if (!isset($cols['tien_giam_voucher'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `tien_giam_voucher` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `ma_voucher`");
            }
            if (!isset($cols['ghi_chu'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `ghi_chu` VARCHAR(255) NULL AFTER `noi_dung_chuyen_khoan`");
            }
            if (!isset($cols['don_vi_van_chuyen'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `don_vi_van_chuyen` VARCHAR(50) NULL DEFAULT NULL AFTER `ghi_chu`");
            }
            if (!isset($cols['ma_van_don_hang_vc'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `ma_van_don_hang_vc` VARCHAR(100) NULL DEFAULT NULL AFTER `don_vi_van_chuyen`");
            }
            if (!isset($cols['ngay_cap_nhat'])) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD COLUMN `ngay_cap_nhat` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `ngay_dat_hang`");
            }

            $idxStmt = $this->db->query("SHOW INDEX FROM `lnkt_don_hang` WHERE Key_name = 'uq_lnkt_ma_gd_ngan_hang'");
            $hasIdx = $idxStmt->fetch();
            $idxStmt->closeCursor();
            if (!$hasIdx) {
                $this->db->exec("ALTER TABLE `lnkt_don_hang` ADD UNIQUE INDEX `uq_lnkt_ma_gd_ngan_hang` (`ma_giao_dich_ngan_hang`)");
            }

            $ttlHours = defined('VIETQR_PAYMENT_TTL_HOURS') ? (int)VIETQR_PAYMENT_TTL_HOURS : 24;
            $this->db->exec("
                UPDATE `lnkt_don_hang`
                SET `han_thanh_toan` = DATE_ADD(`ngay_dat_hang`, INTERVAL {$ttlHours} HOUR)
                WHERE `phuong_thuc_thanh_toan` = 'vietqr'
                  AND `han_thanh_toan` IS NULL
            ");
            $prefix = defined('VIETQR_TRANSFER_PREFIX') ? VIETQR_TRANSFER_PREFIX : 'FK';
            $bfStmt = $this->db->prepare("
                UPDATE `lnkt_don_hang`
                SET `noi_dung_chuyen_khoan` = CONCAT(:prefix, `ma_don_hang`)
                WHERE `noi_dung_chuyen_khoan` IS NULL OR `noi_dung_chuyen_khoan` = ''
            ");
            $bfStmt->execute([':prefix' => $prefix]);
        } catch (PDOException $e) {
            error_log('[lnkt] ensureOrderSchema: ' . $e->getMessage());
        }
    }

    /**
     * Đảm bảo bảng yêu cầu hoàn hàng / trả hàng lnkt_yeu_cau_hoan_hang tồn tại trong CSDL.
     */
    public function ensureReturnSchema(): void {
        if (self::$returnSchemaChecked || !$this->hasConnection()) {
            return;
        }
        self::$returnSchemaChecked = true;
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `lnkt_yeu_cau_hoan_hang` (
                    `ma_hoan_hang` INT AUTO_INCREMENT PRIMARY KEY,
                    `ma_don_hang` INT NOT NULL,
                    `ma_nguoi_dung` INT NOT NULL,
                    `ma_nhan_vien_xu_ly` INT NULL,
                    `ly_do_hoan` VARCHAR(255) NOT NULL,
                    `mo_ta_chi_tiet` TEXT NULL,
                    `hinh_anh_minh_chung` TEXT NULL,
                    `so_tien_hoan` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `thong_tin_nhan_tien` VARCHAR(255) NULL,
                    `trang_thai_hoan` ENUM('cho_duyet_hoan', 'da_duyet_hoan', 'dang_thu_hoi', 'hoan_tat_hoan', 'tu_choi_hoan') NOT NULL DEFAULT 'cho_duyet_hoan',
                    `ghi_chu_xu_ly` TEXT NULL,
                    `ngay_yeu_cau` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `ngay_cap_nhat` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_lnkt_hoan_don_hang` (`ma_don_hang`),
                    CONSTRAINT `kn_hoan_don_hang`
                        FOREIGN KEY (`ma_don_hang`) REFERENCES `lnkt_don_hang`(`ma_don_hang`)
                        ON DELETE CASCADE ON UPDATE CASCADE,
                    CONSTRAINT `kn_hoan_nguoi_dung`
                        FOREIGN KEY (`ma_nguoi_dung`) REFERENCES `hgb_nguoi_dung`(`ma_nguoi_dung`)
                        ON DELETE CASCADE ON UPDATE CASCADE,
                    CONSTRAINT `kn_hoan_nhan_vien`
                        FOREIGN KEY (`ma_nhan_vien_xu_ly`) REFERENCES `hgb_nguoi_dung`(`ma_nguoi_dung`)
                        ON DELETE SET NULL ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (PDOException $e) {
            error_log('[lnkt] ensureReturnSchema: ' . $e->getMessage());
        }
    }

    /**
     * Đảm bảo bảng mã giảm giá lnkt_ma_giam_gia tồn tại & có seed chuẩn
     */
    public function ensureVoucherSchema(): void {
        if (self::$voucherSchemaChecked || !$this->hasConnection()) {
            return;
        }
        self::$voucherSchemaChecked = true;
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `lnkt_ma_giam_gia` (
                    `ma_voucher` INT AUTO_INCREMENT PRIMARY KEY,
                    `ma_code` VARCHAR(50) NOT NULL UNIQUE,
                    `mo_ta` VARCHAR(255) NOT NULL,
                    `loai_giam` ENUM('percent', 'fixed', 'freeship') NOT NULL DEFAULT 'fixed',
                    `gia_tri_giam` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `giam_toi_da` DECIMAL(12,2) NULL DEFAULT NULL,
                    `don_toi_thieu` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `gioi_han_luot` INT NULL DEFAULT NULL,
                    `da_su_dung` INT NOT NULL DEFAULT 0,
                    `ngay_bat_dau` DATETIME NULL DEFAULT NULL,
                    `ngay_het_han` DATETIME NULL DEFAULT NULL,
                    `trang_thai` TINYINT(1) NOT NULL DEFAULT 1,
                    `ngay_tao` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $ins = $this->db->prepare("
                INSERT IGNORE INTO `lnkt_ma_giam_gia`
                    (`ma_code`, `mo_ta`, `loai_giam`, `gia_tri_giam`, `giam_toi_da`, `don_toi_thieu`, `gioi_han_luot`, `da_su_dung`, `ngay_bat_dau`, `ngay_het_han`, `trang_thai`)
                VALUES
                    (:code, :desc, :type, :val, :cap, :min, :limit, 0, '2025-01-01 00:00:00', '2028-12-31 23:59:59', 1)
            ");
            foreach ($this->getDefaultVouchersSeed() as $v) {
                $ins->execute([
                    ':code'  => $v['ma_code'],
                    ':desc'  => $v['mo_ta'],
                    ':type'  => $v['loai_giam'],
                    ':val'   => $v['gia_tri_giam'],
                    ':cap'   => $v['giam_toi_da'],
                    ':min'   => $v['don_toi_thieu'],
                    ':limit' => $v['gioi_han_luot'],
                ]);
            }
        } catch (PDOException $e) {
            error_log('[lnkt] ensureVoucherSchema: ' . $e->getMessage());
        }
    }

    private function getDefaultVouchersSeed(): array {
        return [
            [
                'ma_code'       => 'FASHION10',
                'mo_ta'         => 'Giảm 10% tối đa 50.000đ cho đơn từ 200.000đ',
                'loai_giam'     => 'percent',
                'gia_tri_giam'  => 10.0,
                'giam_toi_da'   => 50000.0,
                'don_toi_thieu' => 200000.0,
                'gioi_han_luot' => 500,
                'da_su_dung'    => 0,
                'trang_thai'    => 1,
            ],
            [
                'ma_code'       => 'SOITRE30K',
                'mo_ta'         => 'Giảm trực tiếp 30.000đ cho đơn từ 250.000đ',
                'loai_giam'     => 'fixed',
                'gia_tri_giam'  => 30000.0,
                'giam_toi_da'   => 30000.0,
                'don_toi_thieu' => 250000.0,
                'gioi_han_luot' => 300,
                'da_su_dung'    => 0,
                'trang_thai'    => 1,
            ],
            [
                'ma_code'       => 'FREESHIPFK',
                'mo_ta'         => 'Miễn phí vận chuyển GHN (tối đa 35.000đ) đơn từ 150.000đ',
                'loai_giam'     => 'freeship',
                'gia_tri_giam'  => 35000.0,
                'giam_toi_da'   => 35000.0,
                'don_toi_thieu' => 150000.0,
                'gioi_han_luot' => 1000,
                'da_su_dung'    => 0,
                'trang_thai'    => 1,
            ],
        ];
    }

    public function getAvailableVouchers(): array {
        if ($this->hasConnection()) {
            try {
                $stmt = $this->db->query("
                    SELECT *
                    FROM `lnkt_ma_giam_gia`
                    WHERE `trang_thai` = 1
                      AND (`ngay_bat_dau` IS NULL OR NOW() >= `ngay_bat_dau`)
                      AND (`ngay_het_han` IS NULL OR NOW() <= `ngay_het_han`)
                      AND (`gioi_han_luot` IS NULL OR `da_su_dung` < `gioi_han_luot`)
                    ORDER BY `don_toi_thieu` ASC
                ");
                $rows = $stmt->fetchAll();
                $stmt->closeCursor();
                if (!empty($rows)) {
                    return $rows;
                }
            } catch (PDOException $e) {
                error_log('[lnkt] getAvailableVouchers: ' . $e->getMessage());
            }
        }
        return $this->getDefaultVouchersSeed();
    }

    /**
     * Kiểm tra tính hợp lệ của Voucher & tính toán mức giảm thực tế
     */
    public function kiemTraMaGiamGia(string $rawCode, float $subtotal, float $shippingFee = 0.0): array {
        $code = strtoupper(trim($rawCode));
        if ($code === '') {
            return ['valid' => false, 'code' => '', 'discount_amount' => 0.0, 'message' => 'Vui lòng nhập mã giảm giá cần áp dụng.'];
        }

        $voucher = null;
        if ($this->hasConnection()) {
            try {
                $stmt = $this->db->prepare("SELECT * FROM `lnkt_ma_giam_gia` WHERE UPPER(`ma_code`) = :code LIMIT 1");
                $stmt->execute([':code' => $code]);
                $voucher = $stmt->fetch();
                $stmt->closeCursor();
            } catch (PDOException $e) {
                error_log('[lnkt] kiemTraMaGiamGia: ' . $e->getMessage());
            }
        } else {
            foreach ($this->getDefaultVouchersSeed() as $sv) {
                if (strcasecmp($sv['ma_code'], $code) === 0) {
                    $voucher = $sv;
                    break;
                }
            }
        }

        if (!$voucher) {
            return ['valid' => false, 'code' => $code, 'discount_amount' => 0.0, 'message' => 'Mã giảm giá "' . $code . '" không tồn tại hoặc đã bị gỡ bỏ.'];
        }
        if ((int)($voucher['trang_thai'] ?? 0) !== 1) {
            return ['valid' => false, 'code' => $code, 'discount_amount' => 0.0, 'message' => 'Mã giảm giá "' . $code . '" hiện đang tạm ngưng áp dụng.'];
        }
        $now = time();
        if (!empty($voucher['ngay_bat_dau']) && strtotime((string)$voucher['ngay_bat_dau']) > $now) {
            return ['valid' => false, 'code' => $code, 'discount_amount' => 0.0, 'message' => 'Mã giảm giá "' . $code . '" chưa đến thời gian áp dụng.'];
        }
        if (!empty($voucher['ngay_het_han']) && strtotime((string)$voucher['ngay_het_han']) < $now) {
            return ['valid' => false, 'code' => $code, 'discount_amount' => 0.0, 'message' => 'Mã giảm giá "' . $code . '" đã hết hạn sử dụng.'];
        }
        if ($voucher['gioi_han_luot'] !== null && (int)$voucher['da_su_dung'] >= (int)$voucher['gioi_han_luot']) {
            return ['valid' => false, 'code' => $code, 'discount_amount' => 0.0, 'message' => 'Mã giảm giá "' . $code . '" đã hết lượt sử dụng trong đợt này.'];
        }

        $minOrder = (float)($voucher['don_toi_thieu'] ?? 0);
        if ($subtotal < $minOrder) {
            return [
                'valid'           => false,
                'code'            => $code,
                'discount_amount' => 0.0,
                'message'         => 'Đơn hàng cần tối thiểu ' . number_format($minOrder, 0, ',', '.') . ' đ để dùng mã "' . $code . '".',
            ];
        }

        $type = strtolower((string)($voucher['loai_giam'] ?? 'fixed'));
        $val  = (float)($voucher['gia_tri_giam'] ?? 0);
        $cap  = ($voucher['giam_toi_da'] !== null && (float)$voucher['giam_toi_da'] > 0) ? (float)$voucher['giam_toi_da'] : null;

        if ($type === 'percent') {
            $discount = round(($subtotal * $val) / 100.0, 0);
            if ($cap !== null) {
                $discount = min($discount, $cap);
            }
            $discount = min($subtotal, max(0.0, $discount));
        } elseif ($type === 'freeship') {
            $maxShipCut = $cap !== null ? $cap : $val;
            $discount   = min(max(0.0, $shippingFee), $maxShipCut);
        } else {
            $discount = min($subtotal, max(0.0, $val));
        }

        return [
            'valid'           => true,
            'code'            => (string)$voucher['ma_code'],
            'type'            => $type,
            'description'     => (string)($voucher['mo_ta'] ?? ''),
            'discount_amount' => round($discount, 0),
            'voucher'         => $voucher,
            'message'         => 'Áp dụng mã ' . $voucher['ma_code'] . ' thành công (-' . number_format($discount, 0, ',', '.') . ' đ).',
        ];
    }

    /**
     * Chuẩn hóa alias trạng thái cũ về đúng ENUM chuẩn của CSDL lnkt_don_hang
     */
    public function normalizeStatus(string $status): string {
        $s = strtolower(trim($status));
        $aliases = [
            'cho_xac_nhan'   => 'cho_duyet',
            'dang_dong_goi'  => 'da_xac_nhan',
            'dang_giao_hang' => 'dang_giao',
        ];
        return $aliases[$s] ?? $s;
    }

    /**
     * Siêu dữ liệu hiển thị cho 5 trạng thái đơn hàng
     */
    public function getStatusMeta(string $status): array {
        $normalized = $this->normalizeStatus($status);
        $map = [
            'cho_duyet' => [
                'code'        => 'cho_duyet',
                'step'        => 1,
                'label'       => 'Chờ duyệt',
                'badge_class' => 'badge-gold',
                'icon'        => 'fa-clock',
                'description' => 'Đơn hàng mới tạo thành công, đang chờ nhân viên tiếp nhận'
            ],
            'da_xac_nhan' => [
                'code'        => 'da_xac_nhan',
                'step'        => 2,
                'label'       => 'Đã xác nhận',
                'badge_class' => 'badge-sky',
                'icon'        => 'fa-box-open',
                'description' => 'Nhân viên đã kiểm kho và đóng gói sản phẩm'
            ],
            'dang_giao' => [
                'code'        => 'dang_giao',
                'step'        => 3,
                'label'       => 'Đang giao',
                'badge_class' => 'badge-sky',
                'icon'        => 'fa-truck-fast',
                'description' => 'Bưu tá đang trên đường giao tận tay phụ huynh'
            ],
            'hoan_tat' => [
                'code'        => 'hoan_tat',
                'step'        => 4,
                'label'       => 'Hoàn tất',
                'badge_class' => 'badge-mint',
                'icon'        => 'fa-circle-check',
                'description' => 'Giao hàng thành công & đã cộng điểm VIP cho tài khoản'
            ],
            'da_huy' => [
                'code'        => 'da_huy',
                'step'        => 5,
                'label'       => 'Đã hủy',
                'badge_class' => 'badge-danger',
                'icon'        => 'fa-ban',
                'description' => 'Đơn hàng đã hủy & hoàn trả tồn kho tự động'
            ],
        ];
        return $map[$normalized] ?? $map['cho_duyet'];
    }

    public function formatTrackingCode(int $orderId): string {
        return 'FK-ORD-' . str_pad((string)$orderId, 6, '0', STR_PAD_LEFT);
    }

    private function cleanSqlErrorMessage(PDOException $e): string {
        $msg = $e->getMessage();
        $msg = preg_replace('/^SQLSTATE\[[^\]]+\]:.*?:\s*\d+\s*/u', '', $msg);
        return trim((string)$msg) ?: 'Không thể xử lý giao dịch đơn hàng lúc này.';
    }

    private function isRoutineBusinessError(PDOException $e): bool {
        $sqlState = (string)($e->errorInfo[0] ?? $e->getCode() ?? '');
        $driverErr = (int)($e->errorInfo[1] ?? 0);
        return ($sqlState === '45000' || $driverErr === 1644);
    }

    /**
     * Cộng hoặc trừ điểm tích lũy và tự động tính lại hạng thẻ VIP (dùng trong fallback không gọi SP)
     */
    private function awardVipPointsAndUpgradeTier(int $userId, int $pointsDelta): void {
        if ($userId <= 0 || $pointsDelta === 0) {
            return;
        }
        $uStmt = $this->db->prepare("SELECT COALESCE(`diem_tich_luy`, 0) AS pts FROM `hgb_nguoi_dung` WHERE `ma_nguoi_dung` = :uid FOR UPDATE");
        $uStmt->execute([':uid' => $userId]);
        $uRow = $uStmt->fetch();
        $uStmt->closeCursor();
        if (!$uRow) {
            return;
        }
        $newPoints = max(0, (int)$uRow['pts'] + $pointsDelta);
        $tierStmt = $this->db->prepare("
            SELECT `ma_hang`
            FROM `hgb_hang_thanh_vien`
            WHERE `diem_toi_thieu` <= :pts
            ORDER BY `diem_toi_thieu` DESC
            LIMIT 1
        ");
        $tierStmt->execute([':pts' => $newPoints]);
        $newTier = $tierStmt->fetchColumn();
        $tierStmt->closeCursor();

        $updUser = $this->db->prepare("
            UPDATE `hgb_nguoi_dung`
            SET `diem_tich_luy` = :pts,
                `ma_hang_thanh_vien` = :tier
            WHERE `ma_nguoi_dung` = :uid
        ");
        $updUser->execute([
            ':pts'  => $newPoints,
            ':tier' => ($newTier !== false && $newTier !== null) ? (int)$newTier : null,
            ':uid'  => $userId,
        ]);
    }

    /**
     * Fallback cập nhật trạng thái đơn hàng bằng PDO Transaction thuần (dành cho Shared Hosting chặn EXECUTE Routine #1370)
     */
    private function executeUpdateOrderStatusFallback(int $maDonHang, int $maNhanVien, string $normalizedNew): void {
        $ordStmt = $this->db->prepare("
            SELECT `trang_thai_don_hang`, `ma_nguoi_dung`, `tong_tien_thanh_toan`
            FROM `lnkt_don_hang`
            WHERE `ma_don_hang` = :id
            LIMIT 1
        ");
        $ordStmt->execute([':id' => $maDonHang]);
        $orderRow = $ordStmt->fetch();
        $ordStmt->closeCursor();

        if (!$orderRow) {
            throw new RuntimeException('Lỗi [LNKT_ERR_04]: Đơn hàng cần xử lý không tồn tại!');
        }
        $oldStatus = $this->normalizeStatus((string)$orderRow['trang_thai_don_hang']);
        if (in_array($oldStatus, ['hoan_tat', 'da_huy'], true)) {
            throw new RuntimeException('Lỗi [LNKT_ERR_05]: Đơn hàng đã hoàn tất hoặc đã hủy không thể chỉnh sửa trạng thái!');
        }

        $nvStmt = $this->db->prepare("SELECT `vai_tro` FROM `hgb_nguoi_dung` WHERE `ma_nguoi_dung` = :uid LIMIT 1");
        $nvStmt->execute([':uid' => $maNhanVien]);
        $role = strtolower(trim((string)($nvStmt->fetchColumn() ?: '')));
        $nvStmt->closeCursor();
        if (!in_array($role, ['nhan_vien', 'quan_tri'], true)) {
            throw new RuntimeException('Lỗi [LNKT_ERR_06]: Người xử lý đơn hàng phải có thẩm quyền Nhân viên hoặc Quản trị!');
        }

        $startedTx = !$this->db->inTransaction();
        if ($startedTx) {
            $this->db->beginTransaction();
        }
        try {
            if ($normalizedNew === 'da_huy') {
                $restock = $this->db->prepare("
                    UPDATE `lbn_san_pham` sp
                    JOIN `tgb_chi_tiet_don_hang` ct ON sp.`ma_san_pham` = ct.`ma_san_pham`
                    SET sp.`so_luong_ton_kho` = sp.`so_luong_ton_kho` + ct.`so_luong`
                    WHERE ct.`ma_don_hang` = :id
                ");
                $restock->execute([':id' => $maDonHang]);
            }

            if ($normalizedNew === 'hoan_tat' && !empty($orderRow['ma_nguoi_dung'])) {
                $pointsAdd = (int)floor(((float)$orderRow['tong_tien_thanh_toan']) / 10000);
                if ($pointsAdd > 0) {
                    $this->awardVipPointsAndUpgradeTier((int)$orderRow['ma_nguoi_dung'], $pointsAdd);
                }
            }

            $updOrd = $this->db->prepare("
                UPDATE `lnkt_don_hang`
                SET `trang_thai_don_hang` = :st,
                    `ma_nhan_vien_xu_ly`  = :nv
                WHERE `ma_don_hang` = :id
            ");
            $updOrd->execute([
                ':st' => $normalizedNew,
                ':nv' => $maNhanVien,
                ':id' => $maDonHang,
            ]);

            if ($startedTx && $this->db->inTransaction()) {
                $this->db->commit();
            }
        } catch (Throwable $ex) {
            if ($startedTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($ex instanceof RuntimeException) {
                throw $ex;
            }
            throw new RuntimeException('Không thể cập nhật trạng thái đơn hàng: ' . $ex->getMessage(), 0, $ex);
        }
    }

    /**
     * Tạo đơn hàng 1 sản phẩm trực tiếp qua sp_tgb_tao_don_hang_va_chi_tiet (giữ tương thích API cũ)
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
        if (!$this->hasConnection()) {
            throw new RuntimeException('Hệ thống chưa kết nối được cơ sở dữ liệu đơn hàng.');
        }

        $safeSize = mb_substr(trim($kichCo) ?: 'Size 2 (2-3T)', 0, 20, 'UTF-8');
        try {
            $sql = "CALL sp_tgb_tao_don_hang_va_chi_tiet(
                :ma_user, :ten_nhan, :sdt, :email, :dia_chi, :tinh, :huyen, :ma_sp, :kich_co, :sl, @ma_don_moi
            )";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':ma_user'  => $maNguoiDung,
                ':ten_nhan' => trim($tenNhan),
                ':sdt'      => trim($sdtNhan),
                ':email'    => trim($emailNhan),
                ':dia_chi'  => trim($diaChi),
                ':tinh'     => trim($tinhThanh),
                ':huyen'    => trim($quanHuyen),
                ':ma_sp'    => $maSanPham,
                ':kich_co'  => $safeSize,
                ':sl'       => $soLuong
            ]);
            $stmt->closeCursor();

            $res = $this->db->query("SELECT @ma_don_moi AS ma_don_hang")->fetch();
            $orderId = (int)($res['ma_don_hang'] ?? 0);
            if ($orderId <= 0) {
                throw new RuntimeException('Không nhận được mã đơn hàng mới từ hệ thống.');
            }
            return $orderId;
        } catch (PDOException $e) {
            error_log("Lỗi tạo đơn qua sp_tgb_tao_don_hang_va_chi_tiet: " . $e->getMessage());
            throw new RuntimeException($this->cleanSqlErrorMessage($e), 0, $e);
        }
    }

    public function createOrder(array $order, array $items): int {
        $result = $this->taoDonHangHoanChinh($order, $items);
        return (int)$result['ma_don_hang'];
    }

    /**
     * Luồng tạo đơn hàng hoàn chỉnh chuẩn ACID cho cả giỏ hàng 1 sản phẩm và nhiều sản phẩm.
     * - Mọi đơn giá, tồn kho và % giảm giá VIP được tính hoàn toàn phía Server từ DB.
     * - 1 sản phẩm: gọi sp_tgb_tao_don_hang_va_chi_tiet (NGOÀI PDO transaction vì SP tự mở transaction).
     * - Nhiều sản phẩm: chạy PDO transaction khóa hàng FOR UPDATE theo thứ tự tăng dần mã SP tránh deadlock.
     */
    public function taoDonHangHoanChinh(array $payload, array $items): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Không thể kết nối cơ sở dữ liệu để khởi tạo đơn hàng.');
        }

        $userId          = !empty($payload['user_id']) ? (int)$payload['user_id'] : null;
        $name            = trim((string)($payload['receiver_name'] ?? ''));
        $phone           = trim((string)($payload['receiver_phone'] ?? ''));
        $email           = trim((string)($payload['receiver_email'] ?? ''));
        $address         = trim((string)($payload['shipping_address'] ?? ''));
        $province        = trim((string)($payload['province'] ?? ''));
        $district        = trim((string)($payload['district'] ?? ''));
        $ward            = trim((string)($payload['ward'] ?? ''));
        $shippingService = (strtolower(trim((string)($payload['shipping_service'] ?? 'standard'))) === 'express') ? 'express' : 'standard';
        $voucherCode     = strtoupper(trim((string)($payload['voucher_code'] ?? '')));
        $note            = mb_substr(trim((string)($payload['note'] ?? '')), 0, 255, 'UTF-8');

        $rawMethod = strtolower(trim((string)($payload['payment_method'] ?? 'cod')));
        $paymentMethod = ($rawMethod === 'vietqr') ? 'vietqr' : 'cod';
        $paymentStatus = ($paymentMethod === 'vietqr') ? 'cho_chuyen_khoan' : 'chua_thanh_toan';

        if ($name === '' || $phone === '' || $address === '') {
            throw new InvalidArgumentException('Lỗi [TGB_ERR_01]: Tên người nhận, SĐT và địa chỉ giao hàng không được để trống!');
        }
        if ($province === '' || $district === '') {
            throw new InvalidArgumentException('Vui lòng chọn đầy đủ Tỉnh / Thành phố và Quận / Huyện giao hàng!');
        }
        if (empty($items)) {
            throw new InvalidArgumentException('Giỏ hàng của bạn đang trống, vui lòng chọn sản phẩm trước khi đặt hàng!');
        }

        // Chuẩn hóa danh sách dòng hàng & gom tổng số lượng theo từng ma_san_pham (nhiều size cùng 1 sản phẩm)
        $normalizedItems = [];
        $qtyByProduct = [];
        $totalUnitsCount = 0;
        foreach ($items as $it) {
            $pid  = (int)($it['product_id'] ?? $it['ma_san_pham'] ?? 0);
            $qty  = (int)($it['quantity'] ?? $it['so_luong'] ?? 0);
            $size = mb_substr(trim((string)($it['size'] ?? $it['kich_co_chon'] ?? 'Size 2 (2-3T)')), 0, 20, 'UTF-8');
            if ($size === '') {
                $size = 'Size 2 (2-3T)';
            }
            if ($pid <= 0 || $qty <= 0) {
                throw new InvalidArgumentException('Lỗi [TGB_ERR_02]: Số lượng sản phẩm đặt mua phải từ 1 trở lên!');
            }
            $normalizedItems[] = [
                'product_id' => $pid,
                'quantity'   => $qty,
                'size'       => $size,
            ];
            $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $qty;
            $totalUnitsCount   += $qty;
        }
        ksort($qtyByProduct);
        $weightGram = max(250, $totalUnitsCount * 250);

        $shippingCalc = ShippingService::calculateFee($province, $district, $ward, $weightGram, $shippingService, 0.0);
        $shippingFee  = (float)($shippingCalc['shipping_fee'] ?? 0.0);
        $appliedVoucherCode     = null;
        $appliedVoucherDiscount = 0.0;

        $orderId = 0;
        $usePhpTransaction = (count($normalizedItems) !== 1);

        if (!$usePhpTransaction) {
            // 1 dòng sản phẩm -> Ưu tiên Stored Procedure sp_tgb_tao_don_hang_va_chi_tiet (tự động fallback nếu Hosting thiếu SP)
            try {
                $single = $normalizedItems[0];
                $orderId = $this->taoDonHang(
                    $userId,
                    $name,
                    $phone,
                    $email,
                    $address,
                    $province,
                    $district,
                    $single['product_id'],
                    $single['size'],
                    $single['quantity']
                );

                // Đọc tạm tính & giảm giá VIP do SP vừa tính để cộng phí vận chuyển + voucher chính xác tuyệt đối
                $spRowStmt = $this->db->prepare("SELECT `tien_hang_tam_tinh`, `tien_giam_gia` FROM `lnkt_don_hang` WHERE `ma_don_hang` = :id LIMIT 1");
                $spRowStmt->execute([':id' => $orderId]);
                $spRow = $spRowStmt->fetch();
                $spRowStmt->closeCursor();

                $spSubtotal = (float)($spRow['tien_hang_tam_tinh'] ?? 0);
                $spVipDisc  = (float)($spRow['tien_giam_gia'] ?? 0);
                $shippingCalc = ShippingService::calculateFee($province, $district, $ward, $weightGram, $shippingService, $spSubtotal);
                $shippingFee  = (float)($shippingCalc['shipping_fee'] ?? 0.0);

                if ($voucherCode !== '') {
                    $vCheck = $this->kiemTraMaGiamGia($voucherCode, $spSubtotal, $shippingFee);
                    if (!empty($vCheck['valid'])) {
                        $appliedVoucherCode     = $vCheck['code'];
                        $appliedVoucherDiscount = (float)$vCheck['discount_amount'];
                    }
                }
                $finalSpTotal = max(0.0, round($spSubtotal - $spVipDisc - $appliedVoucherDiscount + $shippingFee, 2));

                $transferMemo = (defined('VIETQR_TRANSFER_PREFIX') ? VIETQR_TRANSFER_PREFIX : 'FK') . $orderId;
                $ttlHours     = defined('VIETQR_PAYMENT_TTL_HOURS') ? (int)VIETQR_PAYMENT_TTL_HOURS : 24;
                $updStmt = $this->db->prepare("
                    UPDATE `lnkt_don_hang`
                    SET `phuong_xa`              = :ward,
                        `dich_vu_van_chuyen`     = :svc,
                        `phi_van_chuyen`         = :ship_fee,
                        `trong_luong_gram`       = :weight_g,
                        `ma_voucher`             = :vcode,
                        `tien_giam_voucher`      = :vdisc,
                        `tong_tien_thanh_toan`   = :final_total,
                        `phuong_thuc_thanh_toan` = :pm,
                        `trang_thai_thanh_toan`  = :ps,
                        `han_thanh_toan`         = CASE WHEN :is_vqr = 1 THEN DATE_ADD(`ngay_dat_hang`, INTERVAL {$ttlHours} HOUR) ELSE NULL END,
                        `noi_dung_chuyen_khoan`  = :memo,
                        `ghi_chu`                = :note,
                        `ngay_cap_nhat`          = NOW()
                    WHERE `ma_don_hang` = :id
                ");
                $updStmt->execute([
                    ':ward'        => ($ward !== '' ? $ward : null),
                    ':svc'         => $shippingService,
                    ':ship_fee'    => $shippingFee,
                    ':weight_g'    => $weightGram,
                    ':vcode'       => $appliedVoucherCode,
                    ':vdisc'       => $appliedVoucherDiscount,
                    ':final_total' => $finalSpTotal,
                    ':pm'          => $paymentMethod,
                    ':ps'          => $paymentStatus,
                    ':is_vqr'      => ($paymentMethod === 'vietqr' ? 1 : 0),
                    ':memo'        => $transferMemo,
                    ':note'        => ($note !== '' ? $note : null),
                    ':id'          => $orderId,
                ]);

                if ($appliedVoucherCode !== null) {
                    $this->db->prepare("
                        UPDATE `lnkt_ma_giam_gia`
                        SET `da_su_dung` = `da_su_dung` + 1
                        WHERE `ma_code` = :c AND (`gioi_han_luot` IS NULL OR `da_su_dung` < `gioi_han_luot`)
                    ")->execute([':c' => $appliedVoucherCode]);
                }
            } catch (Throwable $spEx) {
                $prev = $spEx->getPrevious();
                $sqlState = ($prev instanceof PDOException) ? ($prev->errorInfo[0] ?? '') : '';
                if ($sqlState === '45000' || strpos($spEx->getMessage(), 'TGB_ERR_') !== false) {
                    throw $spEx;
                }
                error_log('[tgb] Fallback PHP ACID transaction for 1-item order: ' . $spEx->getMessage());
                $usePhpTransaction = true;
            }
        }

        if ($usePhpTransaction) {
            // Nhiều dòng sản phẩm -> Explicit ACID Transaction + FOR UPDATE row locking
            try {
                $this->db->beginTransaction();

                $lockStmt = $this->db->prepare("
                    SELECT `ma_san_pham`, `ten_san_pham`, `gia_ban`, `so_luong_ton_kho`
                    FROM `lbn_san_pham`
                    WHERE `ma_san_pham` = :id
                    FOR UPDATE
                ");
                $lockedProducts = [];
                foreach ($qtyByProduct as $pid => $neededQty) {
                    $lockStmt->execute([':id' => $pid]);
                    $prodRow = $lockStmt->fetch();
                    $lockStmt->closeCursor();

                    if (!$prodRow) {
                        throw new RuntimeException('Lỗi [TGB_ERR_03]: Sản phẩm khách chọn không tồn tại!');
                    }
                    $available = (int)$prodRow['so_luong_ton_kho'];
                    if ($available < $neededQty) {
                        throw new RuntimeException(
                            'Lỗi [TGB_ERR_04]: Số lượng hàng trong kho của "' . $prodRow['ten_san_pham'] . '" chỉ còn ' . $available . ' sản phẩm, không đủ đáp ứng (' . $neededQty . ')!'
                        );
                    }
                    $lockedProducts[$pid] = $prodRow;
                }

                // Tính tổng tạm tính hoàn toàn theo giá bán trong DB
                $subtotal = 0.0;
                foreach ($normalizedItems as $line) {
                    $unitPrice = (float)$lockedProducts[$line['product_id']]['gia_ban'];
                    $subtotal += $unitPrice * $line['quantity'];
                }

                $shippingCalc = ShippingService::calculateFee($province, $district, $ward, $weightGram, $shippingService, $subtotal);
                $shippingFee  = (float)($shippingCalc['shipping_fee'] ?? 0.0);

                // Gọi Stored Function fn_hgb_tinh_phan_tram_giam_gia tính % VIP tự động từ DB (kèm fallback nếu thiếu Routine)
                $discountPct = 0.0;
                if ($userId !== null && $userId > 0) {
                    try {
                        $vipStmt = $this->db->prepare("SELECT `fn_hgb_tinh_phan_tram_giam_gia`(:uid) AS phan_tram");
                        $vipStmt->execute([':uid' => $userId]);
                        $vipRes = $vipStmt->fetch();
                        $vipStmt->closeCursor();
                        $discountPct = (float)($vipRes['phan_tram'] ?? 0.0);
                    } catch (PDOException $vipEx) {
                        $vipFb = $this->db->prepare("
                            SELECT COALESCE(h.phan_tram_giam_gia, 0) AS phan_tram
                            FROM `hgb_nguoi_dung` u
                            LEFT JOIN `hgb_hang_thanh_vien` h ON u.ma_hang_thanh_vien = h.ma_hang
                            WHERE u.ma_nguoi_dung = :uid
                            LIMIT 1
                        ");
                        $vipFb->execute([':uid' => $userId]);
                        $discountPct = (float)($vipFb->fetchColumn() ?: 0.0);
                        $vipFb->closeCursor();
                    }
                }

                $discountAmount = round(($subtotal * $discountPct) / 100.0, 2);

                if ($voucherCode !== '') {
                    $vCheck = $this->kiemTraMaGiamGia($voucherCode, $subtotal, $shippingFee);
                    if (!empty($vCheck['valid'])) {
                        $appliedVoucherCode     = $vCheck['code'];
                        $appliedVoucherDiscount = (float)$vCheck['discount_amount'];
                    }
                }

                $totalAmount = max(0.0, round($subtotal - $discountAmount - $appliedVoucherDiscount + $shippingFee, 2));
                $ttlHours    = defined('VIETQR_PAYMENT_TTL_HOURS') ? (int)VIETQR_PAYMENT_TTL_HOURS : 24;

                $insOrder = $this->db->prepare("
                    INSERT INTO `lnkt_don_hang` (
                        `ma_nguoi_dung`, `ma_nhan_vien_xu_ly`, `ten_nguoi_nhan`,
                        `so_dien_thoai_nhan`, `thu_dien_tu_nhan`, `dia_chi_giao_hang`,
                        `tinh_thanh_pho`, `quan_huyen`, `phuong_xa`, `dich_vu_van_chuyen`,
                        `tien_hang_tam_tinh`, `tien_giam_gia`, `phi_van_chuyen`, `trong_luong_gram`,
                        `ma_voucher`, `tien_giam_voucher`, `tong_tien_thanh_toan`,
                        `phuong_thuc_thanh_toan`, `trang_thai_thanh_toan`, `han_thanh_toan`,
                        `ghi_chu`, `trang_thai_don_hang`, `ngay_dat_hang`, `ngay_cap_nhat`
                    ) VALUES (
                        :uid, NULL, :ten,
                        :sdt, :email, :diachi,
                        :tinh, :huyen, :ward, :svc,
                        :tam_tinh, :giam_gia, :ship_fee, :weight_g,
                        :vcode, :vdisc, :tong_tien,
                        :pm, :ps, CASE WHEN :is_vqr = 1 THEN DATE_ADD(NOW(), INTERVAL {$ttlHours} HOUR) ELSE NULL END,
                        :note, 'cho_duyet', NOW(), NOW()
                    )
                ");
                $insOrder->execute([
                    ':uid'       => $userId,
                    ':ten'       => $name,
                    ':sdt'       => $phone,
                    ':email'     => $email,
                    ':diachi'    => $address,
                    ':tinh'      => $province,
                    ':huyen'     => $district,
                    ':ward'      => ($ward !== '' ? $ward : null),
                    ':svc'       => $shippingService,
                    ':tam_tinh'  => $subtotal,
                    ':giam_gia'  => $discountAmount,
                    ':ship_fee'  => $shippingFee,
                    ':weight_g'  => $weightGram,
                    ':vcode'     => $appliedVoucherCode,
                    ':vdisc'     => $appliedVoucherDiscount,
                    ':tong_tien' => $totalAmount,
                    ':pm'        => $paymentMethod,
                    ':ps'        => $paymentStatus,
                    ':is_vqr'    => ($paymentMethod === 'vietqr' ? 1 : 0),
                    ':note'      => ($note !== '' ? $note : null),
                ]);

                $orderId = (int)$this->db->lastInsertId();
                $transferMemo = (defined('VIETQR_TRANSFER_PREFIX') ? VIETQR_TRANSFER_PREFIX : 'FK') . $orderId;
                $memoStmt = $this->db->prepare("UPDATE `lnkt_don_hang` SET `noi_dung_chuyen_khoan` = :memo WHERE `ma_don_hang` = :id");
                $memoStmt->execute([':memo' => $transferMemo, ':id' => $orderId]);

                if ($appliedVoucherCode !== null) {
                    $this->db->prepare("
                        UPDATE `lnkt_ma_giam_gia`
                        SET `da_su_dung` = `da_su_dung` + 1
                        WHERE `ma_code` = :c AND (`gioi_han_luot` IS NULL OR `da_su_dung` < `gioi_han_luot`)
                    ")->execute([':c' => $appliedVoucherCode]);
                }

                $insDetail = $this->db->prepare("
                    INSERT INTO `tgb_chi_tiet_don_hang` (
                        `ma_don_hang`, `ma_san_pham`, `kich_co_chon`, `so_luong`, `don_gia_mua`
                    ) VALUES (
                        :order_id, :pid, :size, :qty, :price
                    )
                ");
                foreach ($normalizedItems as $line) {
                    $insDetail->execute([
                        ':order_id' => $orderId,
                        ':pid'      => $line['product_id'],
                        ':size'     => $line['size'],
                        ':qty'      => $line['quantity'],
                        ':price'    => (float)$lockedProducts[$line['product_id']]['gia_ban'],
                    ]);
                }

                $deductStmt = $this->db->prepare("
                    UPDATE `lbn_san_pham`
                    SET `so_luong_ton_kho` = `so_luong_ton_kho` - :qty
                    WHERE `ma_san_pham` = :pid
                ");
                foreach ($qtyByProduct as $pid => $deductQty) {
                    $deductStmt->execute([
                        ':qty' => $deductQty,
                        ':pid' => $pid,
                    ]);
                }

                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                if ($e instanceof PDOException) {
                    throw new RuntimeException($this->cleanSqlErrorMessage($e), 0, $e);
                }
                throw $e;
            }
        }

        // Xóa session stock override cũ nếu có để UI đọc tồn kho thật từ DB
        if (isset($_SESSION['lbn_stock_overrides']) && is_array($_SESSION['lbn_stock_overrides'])) {
            foreach (array_keys($qtyByProduct) as $pid) {
                unset($_SESSION['lbn_stock_overrides'][$pid]);
            }
        }

        // Lấy lại toàn bộ thông tin đơn hàng chính xác đã lưu trong DB
        $orderRow = $this->getOrderById($orderId);
        $finalTotal    = (float)($orderRow['tong_tien_thanh_toan'] ?? 0);
        $finalSubtotal = (float)($orderRow['tien_hang_tam_tinh'] ?? $finalTotal);
        $finalDiscount = (float)($orderRow['tien_giam_gia'] ?? 0);
        $finalShipFee  = (float)($orderRow['phi_van_chuyen'] ?? $shippingFee);
        $finalVDisc    = (float)($orderRow['tien_giam_voucher'] ?? $appliedVoucherDiscount);
        $appliedPct    = $finalSubtotal > 0 ? round(($finalDiscount / $finalSubtotal) * 100, 1) : 0.0;

        $paymentProvider = ($paymentMethod === 'vietqr') ? new ThanhToanVietQR() : new ThanhToanCOD();
        $paymentResult   = $paymentProvider->thucHienThanhToan($orderId, $finalTotal);
        $qrUrl           = $paymentResult['qr_image'] ?? null;

        return [
            'ma_don_hang'           => $orderId,
            'ma_van_don'            => $this->formatTrackingCode($orderId),
            'tien_hang_tam_tinh'    => $finalSubtotal,
            'phan_tram_giam'        => $appliedPct,
            'tien_giam_vip'         => $finalDiscount,
            'phi_van_chuyen'        => $finalShipFee,
            'ma_voucher'            => $orderRow['ma_voucher'] ?? $appliedVoucherCode,
            'tien_giam_voucher'     => $finalVDisc,
            'phuong_xa'             => $orderRow['phuong_xa'] ?? $ward,
            'dich_vu_van_chuyen'    => $orderRow['dich_vu_van_chuyen'] ?? $shippingService,
            'shipping_meta'         => $shippingCalc,
            'tong_tien'             => $finalTotal,
            'phuong_thuc'           => $paymentMethod,
            'trang_thai_thanh_toan' => $paymentStatus,
            'han_thanh_toan'        => $orderRow['han_thanh_toan'] ?? null,
            'han_thanh_toan_ts'     => $orderRow['han_thanh_toan_ts'] ?? 0,
            'noi_dung_chuyen_khoan' => $orderRow['noi_dung_chuyen_khoan'] ?? ((defined('VIETQR_TRANSFER_PREFIX') ? VIETQR_TRANSFER_PREFIX : 'FK') . $orderId),
            'qr_url'                => $qrUrl,
            'payment_result'        => $paymentResult,
            'order'                 => $orderRow,
        ];
    }

    /**
     * Nhân viên duyệt đơn qua sp_lnkt_cap_nhat_trang_thai_don_hang (có fallback SQL thuần khi Hosting chặn EXECUTE)
     */
    public function capNhatTrangThai(int $maDonHang, int $maNhanVien, string $trangThaiMoi): void {
        if ($this->hasConnection()) {
            $normalizedNew = $this->normalizeStatus($trangThaiMoi);
            try {
                $stmt = $this->db->prepare("CALL sp_lnkt_cap_nhat_trang_thai_don_hang(:ma_don, :ma_nv, :trang_thai)");
                $stmt->execute([
                    ':ma_don'     => $maDonHang,
                    ':ma_nv'      => $maNhanVien,
                    ':trang_thai' => $normalizedNew
                ]);
                $stmt->closeCursor();
            } catch (PDOException $e) {
                if ($this->isRoutineBusinessError($e)) {
                    error_log("Lỗi cập nhật trạng thái đơn: " . $e->getMessage());
                    throw new RuntimeException($this->cleanSqlErrorMessage($e), 0, $e);
                }
                error_log("Fallback SQL cập nhật trạng thái đơn (Hosting không cho EXECUTE SP): " . $e->getMessage());
                $this->executeUpdateOrderStatusFallback($maDonHang, $maNhanVien, $normalizedNew);
            }

            if ($normalizedNew === 'hoan_tat') {
                $payUpd = $this->db->prepare("
                    UPDATE `lnkt_don_hang`
                    SET `trang_thai_thanh_toan` = 'da_thanh_toan',
                        `so_tien_da_nhan`       = COALESCE(`so_tien_da_nhan`, `tong_tien_thanh_toan`),
                        `thoi_gian_thanh_toan`  = COALESCE(`thoi_gian_thanh_toan`, NOW()),
                        `ngay_cap_nhat`         = NOW()
                    WHERE `ma_don_hang` = :id
                ");
                $payUpd->execute([':id' => $maDonHang]);
            } else {
                $tsUpd = $this->db->prepare("UPDATE `lnkt_don_hang` SET `ngay_cap_nhat` = NOW() WHERE `ma_don_hang` = :id");
                $tsUpd->execute([':id' => $maDonHang]);
            }
        }
    }

    /**
     * Nối thẻ ghi chú nghiệp vụ mà không vượt giới hạn 255 ký tự và không lặp thẻ
     */
    private function appendOrderNote(string $existing, string $tag): string {
        $existingTrim = trim($existing);
        $tagTrim      = trim($tag);
        if ($tagTrim === '') {
            return $existingTrim;
        }
        if ($existingTrim === '') {
            return mb_substr($tagTrim, 0, 255, 'UTF-8');
        }
        if (strpos($existingTrim, $tagTrim) !== false) {
            return $existingTrim;
        }
        $combined = $existingTrim . ' ' . $tagTrim;
        if (mb_strlen($combined, 'UTF-8') > 255) {
            return mb_substr($tagTrim . ' | ' . $existingTrim, 0, 255, 'UTF-8');
        }
        return $combined;
    }

    /**
     * Gắn siêu dữ liệu thanh toán chuẩn hóa (số tiền cần thu hộ COD, hạn 24h, thông tin MB Bank)
     */
    public function hydrateOrderPaymentMeta(array $row): array {
        $oid = (int)($row['ma_don_hang'] ?? 0);
        $pm  = strtolower((string)($row['phuong_thuc_thanh_toan'] ?? 'cod'));
        $pm  = ($pm === 'vietqr') ? 'vietqr' : 'cod';
        $ps  = strtolower((string)($row['trang_thai_thanh_toan'] ?? 'chua_thanh_toan'));
        $st  = $this->normalizeStatus((string)($row['trang_thai_don_hang'] ?? 'cho_duyet'));

        $row['phuong_thuc_thanh_toan'] = $pm;
        $row['trang_thai_thanh_toan']  = $ps;
        $row['trang_thai_don_hang']    = $st;
        $row['ma_van_don']             = $this->formatTrackingCode($oid);
        $row['status_meta']            = $this->getStatusMeta($st);

        $prefix = defined('VIETQR_TRANSFER_PREFIX') ? VIETQR_TRANSFER_PREFIX : 'FK';
        $row['noi_dung_chuyen_khoan'] = !empty($row['noi_dung_chuyen_khoan'])
            ? (string)$row['noi_dung_chuyen_khoan']
            : ($prefix . $oid);

        $ttlSec    = defined('VIETQR_PAYMENT_TTL_SECONDS') ? (int)VIETQR_PAYMENT_TTL_SECONDS : 86400;
        $createdTs = !empty($row['ngay_dat_hang']) ? strtotime((string)$row['ngay_dat_hang']) : time();

        $deadlineStr = !empty($row['han_thanh_toan']) ? (string)$row['han_thanh_toan'] : '';
        if ($deadlineStr === '' && $pm === 'vietqr') {
            $deadlineStr = date('Y-m-d H:i:s', $createdTs + $ttlSec);
            $row['han_thanh_toan'] = $deadlineStr;
        }
        $deadlineTs = $deadlineStr !== '' ? (int)strtotime($deadlineStr) : 0;

        $isPaid    = ($ps === 'da_thanh_toan');
        $isExpired = (
            ($pm === 'vietqr' && !$isPaid && $deadlineTs > 0 && time() > $deadlineTs)
            || ($st === 'da_huy' && strpos((string)($row['ghi_chu'] ?? ''), 'Quá hạn TT 24h') !== false)
        );
        $remainingSec = ($pm === 'vietqr' && !$isPaid && $st === 'cho_duyet' && $deadlineTs > 0)
            ? max(0, $deadlineTs - time())
            : 0;

        $totalAmount = (float)($row['tong_tien_thanh_toan'] ?? 0);
        // Nếu đã thanh toán qua chuyển khoản/thu tiền -> bưu tá thu 0 đồng; nếu hủy -> 0 đồng; còn lại thu đúng tổng đơn
        $codCollectAmount = ($isPaid || $st === 'da_huy') ? 0.0 : $totalAmount;

        $row['created_ts']            = $createdTs;
        $row['han_thanh_toan_ts']     = $deadlineTs;
        $row['remaining_seconds']     = $remainingSec;
        $row['is_paid']               = $isPaid;
        $row['is_payment_expired']    = $isExpired;
        $row['cod_collect_amount']    = $codCollectAmount;
        $row['bank_info']             = [
            'bank_id'       => defined('VIETQR_BANK_ID') ? VIETQR_BANK_ID : 'MB',
            'bank_name'     => defined('VIETQR_BANK_NAME') ? VIETQR_BANK_NAME : 'MB Bank',
            'account_no'    => defined('VIETQR_ACCOUNT_NO') ? VIETQR_ACCOUNT_NO : '0913672861',
            'account_name'  => defined('VIETQR_ACCOUNT_NAME') ? VIETQR_ACCOUNT_NAME : 'HO GIA BAO',
            'transfer_code' => $row['noi_dung_chuyen_khoan'],
        ];

        if ($isPaid) {
            $row['payment_collection_text'] = '0 đ (Đã thanh toán' . ($pm === 'vietqr' ? ' VietQR' : '') . ')';
            $row['payment_display_label']   = ($pm === 'vietqr' ? 'Chuyển khoản VietQR MB Bank' : 'Tiền mặt (COD)') . ' (Đã thanh toán • Thu hộ 0 đ)';
        } elseif ($st === 'da_huy') {
            $row['payment_collection_text'] = $isExpired ? 'Hết hạn 24h - Đã hủy' : 'Đơn đã hủy';
            $row['payment_display_label']   = $isExpired ? 'Đã tự động hủy (Quá hạn thanh toán 24h)' : 'Đơn hàng đã hủy';
        } elseif ($pm === 'vietqr') {
            $row['payment_collection_text'] = number_format($totalAmount, 0, ',', '.') . ' đ (Chờ CK VietQR)';
            $row['payment_display_label']   = 'Chuyển khoản VietQR MB Bank (Chờ thanh toán 24h)';
        } else {
            $row['payment_collection_text'] = number_format($totalAmount, 0, ',', '.') . ' đ (Thu hộ tiền mặt COD)';
            $row['payment_display_label']   = 'Thanh toán tiền mặt khi nhận hàng (Thu hộ ' . number_format($totalAmount, 0, ',', '.') . ' đ)';
        }

        if ($pm === 'vietqr') {
            $qr = new ThanhToanVietQR();
            $res = $qr->thucHienThanhToan($oid, $totalAmount);
            $row['qr_url'] = $res['qr_image'];
        } else {
            $row['qr_url'] = null;
        }

        return $row;
    }

    /**
     * Tự động hủy & hoàn kho các đơn VietQR chưa thanh toán quá 24 giờ kể từ hạn thanh toán.
     */
    public function autoExpireOverdueVietQrOrders(?int $specificOrderId = null, bool $forceSweep = false): int {
        if (!$this->hasConnection()) {
            return 0;
        }
        if ($specificOrderId === null) {
            if (self::$expirySweptThisRequest && !$forceSweep) {
                return 0;
            }
            self::$expirySweptThisRequest = true;
        }

        $ttlHours = defined('VIETQR_PAYMENT_TTL_HOURS') ? (int)VIETQR_PAYMENT_TTL_HOURS : 24;
        $expiredCount = 0;

        try {
            if ($specificOrderId !== null && $specificOrderId > 0) {
                $findStmt = $this->db->prepare("
                    SELECT `ma_don_hang`
                    FROM `lnkt_don_hang`
                    WHERE `ma_don_hang` = :id
                      AND `phuong_thuc_thanh_toan` = 'vietqr'
                      AND `trang_thai_thanh_toan` != 'da_thanh_toan'
                      AND `trang_thai_don_hang` = 'cho_duyet'
                      AND NOW() > COALESCE(`han_thanh_toan`, DATE_ADD(`ngay_dat_hang`, INTERVAL {$ttlHours} HOUR))
                ");
                $findStmt->execute([':id' => $specificOrderId]);
            } else {
                $findStmt = $this->db->query("
                    SELECT `ma_don_hang`
                    FROM `lnkt_don_hang`
                    WHERE `phuong_thuc_thanh_toan` = 'vietqr'
                      AND `trang_thai_thanh_toan` != 'da_thanh_toan'
                      AND `trang_thai_don_hang` = 'cho_duyet'
                      AND NOW() > COALESCE(`han_thanh_toan`, DATE_ADD(`ngay_dat_hang`, INTERVAL {$ttlHours} HOUR))
                ");
            }
            $ids = $findStmt->fetchAll(PDO::FETCH_COLUMN);
            $findStmt->closeCursor();

            foreach ($ids as $rawId) {
                $oid = (int)$rawId;
                if ($oid <= 0) {
                    continue;
                }
                $this->db->beginTransaction();
                try {
                    $lockStmt = $this->db->prepare("
                        SELECT `ma_don_hang`, `trang_thai_don_hang`, `phuong_thuc_thanh_toan`,
                               `trang_thai_thanh_toan`, `ghi_chu`, `ngay_dat_hang`, `han_thanh_toan`
                        FROM `lnkt_don_hang`
                        WHERE `ma_don_hang` = :id
                        FOR UPDATE
                    ");
                    $lockStmt->execute([':id' => $oid]);
                    $row = $lockStmt->fetch();
                    $lockStmt->closeCursor();

                    if (
                        !$row ||
                        $row['phuong_thuc_thanh_toan'] !== 'vietqr' ||
                        $row['trang_thai_thanh_toan'] === 'da_thanh_toan' ||
                        $this->normalizeStatus((string)$row['trang_thai_don_hang']) !== 'cho_duyet'
                    ) {
                        $this->db->commit();
                        continue;
                    }

                    $restStmt = $this->db->prepare("
                        UPDATE `lbn_san_pham` sp
                        JOIN `tgb_chi_tiet_don_hang` ct ON sp.`ma_san_pham` = ct.`ma_san_pham`
                        SET sp.`so_luong_ton_kho` = sp.`so_luong_ton_kho` + ct.`so_luong`
                        WHERE ct.`ma_don_hang` = :id
                    ");
                    $restStmt->execute([':id' => $oid]);

                    $newNote = $this->appendOrderNote(
                        (string)($row['ghi_chu'] ?? ''),
                        '[Quá hạn TT 24h - Tự động hủy đơn & không xác nhận]'
                    );
                    $updStmt = $this->db->prepare("
                        UPDATE `lnkt_don_hang`
                        SET `trang_thai_don_hang` = 'da_huy',
                            `ghi_chu`             = :note,
                            `ngay_cap_nhat`       = NOW()
                        WHERE `ma_don_hang` = :id
                    ");
                    $updStmt->execute([':note' => $newNote, ':id' => $oid]);
                    $this->db->commit();
                    $expiredCount++;

                    if (session_status() === PHP_SESSION_NONE) {
                        @session_start();
                    }
                    unset($_SESSION['lnkt_order_status_overrides'][$oid], $_SESSION['lbn_stock_overrides']);
                } catch (Throwable $innerE) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    error_log('[lnkt] autoExpire order #' . $oid . ': ' . $innerE->getMessage());
                }
            }
        } catch (PDOException $e) {
            error_log('[lnkt] autoExpireOverdueVietQrOrders: ' . $e->getMessage());
        }

        return $expiredCount;
    }

    /**
     * Lấy danh sách toàn bộ mã giao dịch ngân hàng đã sử dụng trên các đơn hàng khác (chống replay)
     */
    private function getUsedBankTxKeysExcept(int $excludeOrderId): array {
        $stmt = $this->db->prepare("
            SELECT `ma_giao_dich_ngan_hang`, `cac_ma_giao_dich`
            FROM `lnkt_don_hang`
            WHERE `ma_don_hang` != :oid
              AND (
                    (`ma_giao_dich_ngan_hang` IS NOT NULL AND `ma_giao_dich_ngan_hang` != '')
                    OR (`cac_ma_giao_dich` IS NOT NULL AND `cac_ma_giao_dich` != '')
                  )
        ");
        $stmt->execute([':oid' => $excludeOrderId]);
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();

        $keys = [];
        foreach ($rows as $r) {
            if (!empty($r['ma_giao_dich_ngan_hang'])) {
                $keys[] = trim((string)$r['ma_giao_dich_ngan_hang']);
            }
            if (!empty($r['cac_ma_giao_dich'])) {
                $decoded = json_decode((string)$r['cac_ma_giao_dich'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $k) {
                        $kt = trim((string)$k);
                        if ($kt !== '') {
                            $keys[] = $kt;
                        }
                    }
                }
            }
        }
        return array_values(array_unique(array_filter($keys)));
    }

    /**
     * Đối soát giao dịch MB Bank qua Casso cho 1 đơn hàng VietQR.
     * - KHÔNG tin tưởng xác nhận mù từ trình duyệt.
     * - Tự động cập nhật `trang_thai_thanh_toan = 'da_thanh_toan'` nếu Casso xác nhận đủ tiền.
     */
    public function checkAndReconcileVietQr(
        int $orderId,
        int $userId = 0,
        bool $isStaffOrAdmin = false,
        bool $manualSync = false,
        ?array $overrideRecords = null,
        bool $systemBypassOwnership = false
    ): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu.');
        }

        $stmt = $this->db->prepare("SELECT * FROM `lnkt_don_hang` WHERE `ma_don_hang` = :id LIMIT 1");
        $stmt->execute([':id' => $orderId]);
        $row = $stmt->fetch();
        $stmt->closeCursor();

        if (!$row) {
            throw new RuntimeException('Không tìm thấy đơn hàng #' . $orderId . '.');
        }
        if (!$systemBypassOwnership && !$isStaffOrAdmin && (int)($row['ma_nguoi_dung'] ?? 0) !== $userId) {
            throw new RuntimeException('Bạn không có quyền kiểm tra thanh toán cho đơn hàng này.');
        }

        $statusKey = $this->normalizeStatus((string)($row['trang_thai_don_hang'] ?? 'cho_duyet'));
        $payMethod = strtolower((string)($row['phuong_thuc_thanh_toan'] ?? 'cod'));
        $payStatus = strtolower((string)($row['trang_thai_thanh_toan'] ?? 'chua_thanh_toan'));

        if ($payStatus === 'da_thanh_toan') {
            return [
                'paid'         => true,
                'already_paid' => true,
                'status'       => 'paid',
                'tx_key'       => $row['ma_giao_dich_ngan_hang'] ?? null,
                'amount'       => (float)($row['so_tien_da_nhan'] ?? $row['tong_tien_thanh_toan']),
                'paid_at'      => $row['thoi_gian_thanh_toan'] ?? $row['ngay_cap_nhat'],
                'order'        => $this->getOrderById($orderId),
                'message'      => 'Đơn hàng #' . $orderId . ' đã được xác nhận thanh toán thành công (Thu hộ khi giao: 0 đ).',
            ];
        }

        if ($statusKey === 'da_huy') {
            $expiredFlag = (strpos((string)($row['ghi_chu'] ?? ''), '24h') !== false);
            return [
                'paid'    => false,
                'status'  => $expiredFlag ? 'expired' : 'cancelled',
                'expired' => $expiredFlag,
                'order'   => $this->getOrderById($orderId),
                'message' => $expiredFlag
                    ? ('Đơn hàng #' . $orderId . ' đã quá hạn thanh toán 24 giờ nên đã bị hủy tự động.')
                    : ('Đơn hàng #' . $orderId . ' đã ở trạng thái Đã hủy.'),
            ];
        }

        if ($payMethod !== 'vietqr') {
            return [
                'paid'    => false,
                'status'  => 'cod',
                'order'   => $this->getOrderById($orderId),
                'message' => 'Đơn hàng #' . $orderId . ' hiện dùng hình thức Tiền mặt (COD).',
            ];
        }

        $casso      = $this->getCassoService();
        $syncResult = ['ok' => true, 'synced' => false, 'skipped' => true, 'message' => ''];
        $apiError   = null;

        if ($overrideRecords !== null) {
            $records = $overrideRecords;
        } else {
            $syncResult = $casso->triggerSync($manualSync);
            $fromDate   = !empty($row['ngay_dat_hang'])
                ? date('Y-m-d', strtotime((string)$row['ngay_dat_hang'] . ' -1 day'))
                : null;
            $txResp = $casso->fetchTransactions(40, $fromDate, !$manualSync);
            if (!$txResp['ok']) {
                $apiError = $txResp['error'] ?? 'Không thể kết nối Casso lúc này.';
                $records  = [];
            } else {
                $records = $txResp['records'];
            }
        }

        $usedTxKeys  = $this->getUsedBankTxKeysExcept($orderId);
        $matchResult = $casso->matchOrderTransactions($row, $records, $usedTxKeys);

        if (!empty($matchResult['matched'])) {
            $txKey  = (string)$matchResult['tx_key'];
            $txKeys = !empty($matchResult['tx_keys']) && is_array($matchResult['tx_keys'])
                ? array_values(array_unique(array_filter(array_map('strval', $matchResult['tx_keys']))))
                : [$txKey];
            $recAmt = (float)$matchResult['amount'];
            $paidAt = (string)$matchResult['paid_at'];

            $this->db->beginTransaction();
            try {
                $lockStmt = $this->db->prepare("SELECT * FROM `lnkt_don_hang` WHERE `ma_don_hang` = :id FOR UPDATE");
                $lockStmt->execute([':id' => $orderId]);
                $locked = $lockStmt->fetch();
                $lockStmt->closeCursor();

                if ($locked && $this->normalizeStatus((string)$locked['trang_thai_don_hang']) !== 'da_huy') {
                    if ($locked['trang_thai_thanh_toan'] !== 'da_thanh_toan') {
                        $usedInsideTx = $this->getUsedBankTxKeysExcept($orderId);
                        foreach ($txKeys as $candidateKey) {
                            if (in_array($candidateKey, $usedInsideTx, true)) {
                                throw new RuntimeException('Mã giao dịch ngân hàng ' . $candidateKey . ' đã được gán cho đơn hàng khác.');
                            }
                        }

                        $newNote = $this->appendOrderNote(
                            (string)($locked['ghi_chu'] ?? ''),
                            '[Đã thanh toán VietQR MB Bank: ' . $txKey . ']'
                        );

                        $upd = $this->db->prepare("
                            UPDATE `lnkt_don_hang`
                            SET `trang_thai_thanh_toan`  = 'da_thanh_toan',
                                `ma_giao_dich_ngan_hang` = :txk,
                                `cac_ma_giao_dich`       = :tx_json,
                                `so_tien_da_nhan`        = :amt,
                                `thoi_gian_thanh_toan`   = :paid_at,
                                `ghi_chu`                = :note,
                                `ngay_cap_nhat`          = NOW()
                            WHERE `ma_don_hang` = :id
                        ");
                        $upd->execute([
                            ':txk'     => $txKey,
                            ':tx_json' => json_encode($txKeys, JSON_UNESCAPED_UNICODE),
                            ':amt'     => $recAmt,
                            ':paid_at' => $paidAt,
                            ':note'    => $newNote,
                            ':id'      => $orderId,
                        ]);
                    }
                }
                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $e;
            }

            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            unset($_SESSION['lnkt_order_status_overrides'][$orderId]);

            return [
                'paid'       => true,
                'newly_paid' => true,
                'status'     => 'paid',
                'tx_key'     => $txKey,
                'amount'     => $recAmt,
                'paid_at'    => $paidAt,
                'order'      => $this->getOrderById($orderId),
                'message'    => 'Thanh toán thành công! Đã đối soát nhận đủ ' . number_format($recAmt, 0, ',', '.') . ' đ qua MB Bank (Mã GD: ' . $txKey . '). Số tiền cần thanh toán khi giao hàng: 0 đồng.',
            ];
        }

        // Chưa khớp thanh toán -> kiểm tra xem đã quá hạn 24 giờ chưa để tự động hủy
        $expiredNow = $this->autoExpireOverdueVietQrOrders($orderId);
        if ($expiredNow > 0) {
            return [
                'paid'    => false,
                'status'  => 'expired',
                'expired' => true,
                'order'   => $this->getOrderById($orderId),
                'message' => 'Đơn hàng #' . $orderId . ' đã hết thời hạn thanh toán 24 giờ và chưa nhận đủ tiền chuyển khoản nên hệ thống đã tự động hủy đơn & hoàn kho.',
            ];
        }

        if (($matchResult['status'] ?? '') === 'underpaid') {
            return [
                'paid'            => false,
                'status'          => 'underpaid',
                'received_amount' => (float)($matchResult['received_amount'] ?? 0),
                'expected_amount' => (float)($matchResult['expected_amount'] ?? 0),
                'shortage'        => (float)($matchResult['shortage'] ?? 0),
                'order'           => $this->getOrderById($orderId),
                'message'         => (string)$matchResult['message'],
            ];
        }

        return [
            'paid'        => false,
            'status'      => $apiError ? 'api_error' : 'pending',
            'api_error'   => $apiError,
            'sync_result' => $syncResult,
            'order'       => $this->getOrderById($orderId),
            'message'     => $apiError
                ? ('Chưa thể kết nối Casso để đối soát lúc này (' . $apiError . '). Hệ thống sẽ tự kiểm tra lại sau vài giây hoặc bạn có thể đổi sang COD.')
                : (string)($matchResult['message'] ?? 'Chưa phát hiện giao dịch chuyển khoản mới. Nếu bạn vừa chuyển tiền, vui lòng chờ 5–15 giây để MB Bank đồng bộ.'),
        ];
    }

    /**
     * Đối soát hàng loạt từ Casso Webhook v2
     */
    public function reconcilePendingFromWebhook(array $records): array {
        if (!$this->hasConnection() || empty($records)) {
            return ['checked' => 0, 'confirmed_ids' => []];
        }
        $stmt = $this->db->query("
            SELECT `ma_don_hang`
            FROM `lnkt_don_hang`
            WHERE `phuong_thuc_thanh_toan` = 'vietqr'
              AND `trang_thai_thanh_toan` != 'da_thanh_toan'
              AND `trang_thai_don_hang` = 'cho_duyet'
            ORDER BY `ma_don_hang` DESC
            LIMIT 50
        ");
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt->closeCursor();

        $confirmed = [];
        foreach ($ids as $oidRaw) {
            $oid = (int)$oidRaw;
            if ($oid <= 0) {
                continue;
            }
            $res = $this->checkAndReconcileVietQr($oid, 0, true, false, $records, true);
            if (!empty($res['newly_paid']) || !empty($res['paid'])) {
                $confirmed[] = $oid;
            }
        }
        return [
            'checked'       => count($ids),
            'confirmed_ids' => $confirmed,
        ];
    }

    /**
     * Đồng bộ hàng loạt toàn bộ đơn VietQR đang chờ chuyển khoản từ Casso API v2
     * (chỉ gọi Casso khi thực sự có đơn VietQR chưa thanh toán đang ở trạng thái 'cho_duyet').
     */
    public function reconcileAllPendingVietQrFromCasso(bool $manualSync = false): array {
        if (!$this->hasConnection()) {
            return ['checked' => 0, 'confirmed_ids' => [], 'expired_count' => 0, 'api_error' => null];
        }

        $expiredCount = $this->autoExpireOverdueVietQrOrders();

        $stmt = $this->db->query("
            SELECT `ma_don_hang`, `ngay_dat_hang`
            FROM `lnkt_don_hang`
            WHERE `phuong_thuc_thanh_toan` = 'vietqr'
              AND `trang_thai_thanh_toan` != 'da_thanh_toan'
              AND `trang_thai_don_hang` = 'cho_duyet'
            ORDER BY `ma_don_hang` DESC
            LIMIT 50
        ");
        $pendingRows = $stmt->fetchAll();
        $stmt->closeCursor();

        if (empty($pendingRows)) {
            return ['checked' => 0, 'confirmed_ids' => [], 'expired_count' => $expiredCount, 'api_error' => null];
        }

        $oldestTs = time();
        foreach ($pendingRows as $pr) {
            if (!empty($pr['ngay_dat_hang'])) {
                $ts = strtotime((string)$pr['ngay_dat_hang']);
                if ($ts !== false && $ts < $oldestTs) {
                    $oldestTs = $ts;
                }
            }
        }
        $fromDate = date('Y-m-d', $oldestTs - 86400);

        $casso = $this->getCassoService();
        $casso->triggerSync($manualSync);
        $txResp = $casso->fetchTransactions(50, $fromDate, !$manualSync);
        if (!$txResp['ok']) {
            return [
                'checked'       => count($pendingRows),
                'confirmed_ids' => [],
                'expired_count' => $expiredCount,
                'api_error'     => $txResp['error'] ?? 'Không thể kết nối Casso.',
            ];
        }

        $reconciled = $this->reconcilePendingFromWebhook($txResp['records']);
        return [
            'checked'       => (int)($reconciled['checked'] ?? count($pendingRows)),
            'confirmed_ids' => $reconciled['confirmed_ids'] ?? [],
            'expired_count' => $expiredCount,
            'api_error'     => null,
        ];
    }

    /**
     * Cho phép khách hàng / nhân viên đổi phương thức thanh toán (VietQR <-> COD) khi đơn chưa thanh toán & đang 'cho_duyet'
     */
    public function switchPaymentMethod(int $orderId, int $userId, string $newMethod, bool $isStaffOrAdmin = false): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu.');
        }

        $targetMethod = strtolower(trim($newMethod));
        if (!in_array($targetMethod, ['cod', 'vietqr'], true)) {
            throw new InvalidArgumentException('Phương thức thanh toán mới không hợp lệ (chỉ hỗ trợ COD hoặc VietQR).');
        }

        $this->autoExpireOverdueVietQrOrders($orderId);

        $this->db->beginTransaction();
        try {
            $lockStmt = $this->db->prepare("SELECT * FROM `lnkt_don_hang` WHERE `ma_don_hang` = :id FOR UPDATE");
            $lockStmt->execute([':id' => $orderId]);
            $row = $lockStmt->fetch();
            $lockStmt->closeCursor();

            if (!$row) {
                throw new RuntimeException('Không tìm thấy đơn hàng #' . $orderId . '.');
            }
            if (!$isStaffOrAdmin && (int)($row['ma_nguoi_dung'] ?? 0) !== $userId) {
                throw new RuntimeException('Bạn không có quyền thay đổi phương thức thanh toán cho đơn hàng này.');
            }
            if (strtolower((string)$row['trang_thai_thanh_toan']) === 'da_thanh_toan') {
                throw new RuntimeException('Đơn hàng đã được thanh toán hoàn tất, không thể đổi phương thức khác.');
            }
            $st = $this->normalizeStatus((string)$row['trang_thai_don_hang']);
            if ($st === 'da_huy' && strpos((string)($row['ghi_chu'] ?? ''), '24h') !== false) {
                throw new RuntimeException('Đơn hàng #' . $orderId . ' đã quá hạn thanh toán 24 giờ và tự động hủy, không thể đổi phương thức thanh toán.');
            }
            if ($st !== 'cho_duyet') {
                throw new RuntimeException('Chỉ có thể đổi phương thức thanh toán khi đơn hàng đang ở trạng thái "Chờ duyệt".');
            }

            $curMethod = strtolower((string)$row['phuong_thuc_thanh_toan']);
            if ($curMethod === $targetMethod) {
                $this->db->commit();
                return $this->getOrderById($orderId) ?? [];
            }

            $prefix       = defined('VIETQR_TRANSFER_PREFIX') ? VIETQR_TRANSFER_PREFIX : 'FK';
            $ttlHours     = defined('VIETQR_PAYMENT_TTL_HOURS') ? (int)VIETQR_PAYMENT_TTL_HOURS : 24;
            $transferMemo = $prefix . $orderId;

            if ($targetMethod === 'cod') {
                $newNote = $this->appendOrderNote((string)($row['ghi_chu'] ?? ''), '[Đổi sang Tiền mặt COD]');
                $upd = $this->db->prepare("
                    UPDATE `lnkt_don_hang`
                    SET `phuong_thuc_thanh_toan` = 'cod',
                        `trang_thai_thanh_toan`  = 'chua_thanh_toan',
                        `ghi_chu`                = :note,
                        `ngay_cap_nhat`          = NOW()
                    WHERE `ma_don_hang` = :id
                ");
                $upd->execute([':note' => $newNote, ':id' => $orderId]);
            } else {
                $newNote = $this->appendOrderNote((string)($row['ghi_chu'] ?? ''), '[Đổi sang Chuyển khoản VietQR]');
                $upd = $this->db->prepare("
                    UPDATE `lnkt_don_hang`
                    SET `phuong_thuc_thanh_toan` = 'vietqr',
                        `trang_thai_thanh_toan`  = 'cho_chuyen_khoan',
                        `han_thanh_toan`         = COALESCE(`han_thanh_toan`, DATE_ADD(NOW(), INTERVAL {$ttlHours} HOUR)),
                        `noi_dung_chuyen_khoan`  = :memo,
                        `ghi_chu`                = :note,
                        `ngay_cap_nhat`          = NOW()
                    WHERE `ma_don_hang` = :id
                ");
                $upd->execute([
                    ':memo' => $transferMemo,
                    ':note' => $newNote,
                    ':id'   => $orderId,
                ]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $this->getOrderById($orderId) ?? [];
    }

    /**
     * Cập nhật tiến trình đơn hàng qua AJAX (MH 10) sử dụng sp_lnkt_cap_nhat_trang_thai_don_hang
     * - Tự động hủy đơn VietQR nếu đã quá hạn thanh toán 24 giờ.
     * - CHẶN xác nhận đơn VietQR chưa được Casso đối soát thanh toán ('da_thanh_toan').
     * - Tự động tích điểm 10.000đ = 1 điểm & nâng hạng VIP khi đạt 'hoan_tat', hoàn kho khi 'da_huy'.
     */
    public function capNhatTrangThaiDonHangChiTiet(int $maDonHang, int $maNhanVien, string $trangThaiMoi): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu đơn hàng.');
        }

        $normalizedNew = $this->normalizeStatus($trangThaiMoi);
        if (!in_array($normalizedNew, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException('Trạng thái đơn hàng không hợp lệ! Chỉ chấp nhận: Chờ duyệt, Đã xác nhận, Đang giao, Hoàn tất, Đã hủy.');
        }

        $expiredNow = $this->autoExpireOverdueVietQrOrders($maDonHang);

        $chkStmt = $this->db->prepare("
            SELECT `trang_thai_don_hang`, `ma_nguoi_dung`, `tong_tien_thanh_toan`,
                   `phuong_thuc_thanh_toan`, `trang_thai_thanh_toan`, `han_thanh_toan`, `ghi_chu`
            FROM `lnkt_don_hang`
            WHERE `ma_don_hang` = :id
            LIMIT 1
        ");
        $chkStmt->execute([':id' => $maDonHang]);
        $existing = $chkStmt->fetch();
        $chkStmt->closeCursor();

        if (!$existing) {
            throw new RuntimeException('Lỗi [LNKT_ERR_04]: Đơn hàng #' . $maDonHang . ' không tồn tại trên hệ thống!');
        }

        if ($expiredNow > 0) {
            throw new RuntimeException('Đơn hàng #' . $maDonHang . ' đã quá hạn thanh toán 24 giờ nên hệ thống vừa tự động hủy và hoàn kho, shop không xác nhận đơn quá hạn.');
        }

        $currentStatus = $this->normalizeStatus((string)$existing['trang_thai_don_hang']);
        if (in_array($currentStatus, ['hoan_tat', 'da_huy'], true)) {
            throw new RuntimeException('Lỗi [LNKT_ERR_05]: Đơn hàng đã hoàn tất hoặc đã hủy không thể chỉnh sửa trạng thái!');
        }

        // Khóa xác nhận đơn VietQR nếu chưa có tiền về ngân hàng
        if (
            strtolower((string)$existing['phuong_thuc_thanh_toan']) === 'vietqr' &&
            strtolower((string)$existing['trang_thai_thanh_toan']) !== 'da_thanh_toan' &&
            $normalizedNew !== 'da_huy'
        ) {
            $reconcile = $this->checkAndReconcileVietQr($maDonHang, $maNhanVien, true, false, null, true);
            if (empty($reconcile['paid'])) {
                if (!empty($reconcile['expired'])) {
                    throw new RuntimeException('Đơn hàng #' . $maDonHang . ' đã quá hạn thanh toán 24 giờ và tự động hủy. Nhân viên không được xác nhận đơn quá hạn.');
                }
                $bankAcc = defined('VIETQR_ACCOUNT_NO') ? VIETQR_ACCOUNT_NO : '0913672861';
                throw new RuntimeException(
                    'Đơn hàng chuyển khoản VietQR #' . $maDonHang . ' CHƯA nhận được tiền tại MB Bank (' . $bankAcc . '). ' .
                    'Hệ thống chặn xác nhận cho đến khi đối soát Casso thành công hoặc khách hàng chuyển sang COD!'
                );
            }
        }

        $pointsAdded = 0;
        $orderUserId = !empty($existing['ma_nguoi_dung']) ? (int)$existing['ma_nguoi_dung'] : 0;
        if ($normalizedNew === 'hoan_tat' && $orderUserId > 0) {
            $pointsAdded = (int)floor(((float)$existing['tong_tien_thanh_toan']) / 10000);
        }

        try {
            $stmt = $this->db->prepare("CALL sp_lnkt_cap_nhat_trang_thai_don_hang(:ma_don, :ma_nv, :trang_thai)");
            $stmt->execute([
                ':ma_don'     => $maDonHang,
                ':ma_nv'      => $maNhanVien,
                ':trang_thai' => $normalizedNew
            ]);
            $stmt->closeCursor();
        } catch (PDOException $e) {
            if ($this->isRoutineBusinessError($e)) {
                error_log("Lỗi sp_lnkt_cap_nhat_trang_thai_don_hang: " . $e->getMessage());
                throw new RuntimeException($this->cleanSqlErrorMessage($e), 0, $e);
            }
            error_log("Fallback SQL capNhatTrangThaiDonHangChiTiet (Hosting chặn EXECUTE SP): " . $e->getMessage());
            $this->executeUpdateOrderStatusFallback($maDonHang, $maNhanVien, $normalizedNew);
        }

        if ($normalizedNew === 'hoan_tat') {
            $payUpd = $this->db->prepare("
                UPDATE `lnkt_don_hang`
                SET `trang_thai_thanh_toan` = 'da_thanh_toan',
                    `so_tien_da_nhan`       = COALESCE(`so_tien_da_nhan`, `tong_tien_thanh_toan`),
                    `thoi_gian_thanh_toan`  = COALESCE(`thoi_gian_thanh_toan`, NOW()),
                    `ngay_cap_nhat`         = NOW()
                WHERE `ma_don_hang` = :id
            ");
            $payUpd->execute([':id' => $maDonHang]);
        } else {
            $tsUpd = $this->db->prepare("UPDATE `lnkt_don_hang` SET `ngay_cap_nhat` = NOW() WHERE `ma_don_hang` = :id");
            $tsUpd->execute([':id' => $maDonHang]);
        }

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        unset($_SESSION['lnkt_order_status_overrides'][$maDonHang], $_SESSION['lbn_stock_overrides']);

        $updatedOrder = $this->getOrderById($maDonHang);
        $meta = $this->getStatusMeta($normalizedNew);

        $customerTier = null;
        $customerPoints = null;
        if ($orderUserId > 0) {
            $uStmt = $this->db->prepare("
                SELECT u.diem_tich_luy, COALESCE(h.ten_hang, 'Đồng (Bronze)') AS ten_hang
                FROM hgb_nguoi_dung u
                LEFT JOIN hgb_hang_thanh_vien h ON u.ma_hang_thanh_vien = h.ma_hang
                WHERE u.ma_nguoi_dung = :uid LIMIT 1
            ");
            $uStmt->execute([':uid' => $orderUserId]);
            $uInfo = $uStmt->fetch();
            $uStmt->closeCursor();
            if ($uInfo) {
                $customerPoints = (int)$uInfo['diem_tich_luy'];
                $customerTier   = (string)$uInfo['ten_hang'];
            }
        }

        return [
            'order_id'              => $maDonHang,
            'ma_van_don'            => $this->formatTrackingCode($maDonHang),
            'handled_by'            => $maNhanVien,
            'handled_by_name'       => $updatedOrder['nhan_vien_phu_trach'] ?? ($_SESSION['user']['ho_va_ten'] ?? 'Nhân viên FashionKids'),
            'old_status'            => $currentStatus,
            'new_status'            => $normalizedNew,
            'status_label'          => $meta['label'],
            'badge_class'           => $meta['badge_class'],
            'icon'                  => $meta['icon'],
            'trang_thai_thanh_toan' => $updatedOrder['trang_thai_thanh_toan'] ?? 'chua_thanh_toan',
            'cod_collect_amount'    => $updatedOrder['cod_collect_amount'] ?? 0,
            'points_added'          => $pointsAdded,
            'customer_points'       => $customerPoints,
            'customer_tier'         => $customerTier,
            'counts'                => $this->getOrderStatusCounts(),
            'order'                 => $updatedOrder,
            'routine'               => 'sp_lnkt_cap_nhat_trang_thai_don_hang',
            'updated_at'            => date('d/m/Y H:i')
        ];
    }

    public function updateStatus(int $orderId, string $newStatus, int $handledBy): bool {
        $this->capNhatTrangThai($orderId, $handledBy, $newStatus);
        return true;
    }

    /**
     * Hydrate thông tin đơn hàng đầy đủ kèm chi tiết sản phẩm, nhân viên xử lý & trạng thái thanh toán/đối soát
     */
    public function getOrderById(int $orderId): ?array {
        if (!$this->hasConnection() || $orderId <= 0) {
            return null;
        }
        try {
            $this->autoExpireOverdueVietQrOrders($orderId);

            $stmt = $this->db->prepare("
                SELECT dh.*,
                       nv.ho_va_ten AS nhan_vien_phu_trach,
                       kh.thu_dien_tu AS khach_hang_email,
                       kh.diem_tich_luy AS khach_hang_diem,
                       COALESCE(h.ten_hang, 'Đồng (Bronze)') AS khach_hang_hang,
                       COALESCE(h.phan_tram_giam_gia, 0) AS khach_hang_giam_gia
                FROM lnkt_don_hang dh
                LEFT JOIN hgb_nguoi_dung nv ON dh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                LEFT JOIN hgb_nguoi_dung kh ON dh.ma_nguoi_dung = kh.ma_nguoi_dung
                LEFT JOIN hgb_hang_thanh_vien h ON kh.ma_hang_thanh_vien = h.ma_hang
                WHERE dh.ma_don_hang = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $orderId]);
            $order = $stmt->fetch();
            $stmt->closeCursor();

            if (!$order) {
                return null;
            }

            $itemStmt = $this->db->prepare("
                SELECT ct.*, sp.ten_san_pham, sp.duong_dan_anh, sp.ma_danh_muc,
                       dg.ma_danh_gia, dg.so_sao_danh_gia, dg.noi_dung_danh_gia
                FROM tgb_chi_tiet_don_hang ct
                JOIN lbn_san_pham sp ON ct.ma_san_pham = sp.ma_san_pham
                LEFT JOIN tgb_danh_gia_san_pham dg
                    ON dg.ma_don_hang = ct.ma_don_hang
                   AND dg.ma_san_pham = ct.ma_san_pham
                   AND dg.ma_nguoi_dung = :uid
                WHERE ct.ma_don_hang = :id
                ORDER BY ct.ma_chi_tiet_don ASC
            ");
            $itemStmt->execute([
                ':id'  => $orderId,
                ':uid' => !empty($order['ma_nguoi_dung']) ? (int)$order['ma_nguoi_dung'] : 0
            ]);
            $items = $itemStmt->fetchAll();
            $itemStmt->closeCursor();

            foreach ($items as &$it) {
                $img = trim((string)($it['duong_dan_anh'] ?? ''));
                if ($img !== '' && strpos($img, '/') === false) {
                    $img = '/FashionKids/images/' . $img;
                }
                $it['image'] = $img !== '' ? $img : '/FashionKids/images/vay-cong-chua-hoa-cuc.jpg';
                $it['da_danh_gia'] = !empty($it['ma_danh_gia']);
            }
            unset($it);

            $order['items'] = $items;
            $order['return_request'] = $this->getReturnRequestByOrderId($orderId);
            return $this->hydrateOrderPaymentMeta($order);
        } catch (PDOException $e) {
            error_log('[lnkt] getOrderById: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Tra cứu đơn hàng theo Mã vận đơn (#FK-ORD-000014 / 14 / FK14) hoặc Số điện thoại
     */
    public function findOrderForTracking(string $query): ?array {
        if (!$this->hasConnection()) {
            return null;
        }
        $clean = trim($query);
        if ($clean === '') {
            return null;
        }

        // 1. Thử khớp mã đơn số (VD: #FK-ORD-000014, FK-ORD-14, FK14, 14)
        $upper = strtoupper($clean);
        if (preg_match('/^(?:#?FK-?ORD-?|#?FK|#)?0*(\d+)$/i', $upper, $m)) {
            $id = (int)$m[1];
            if ($id > 0) {
                $byId = $this->getOrderById($id);
                if ($byId) {
                    return $byId;
                }
            }
        }

        // 2. Thử khớp theo SĐT (chỉ khi độ dài >= 8 số)
        $digitsOnly = preg_replace('/\D+/', '', $clean);
        if ($digitsOnly !== '' && strlen($digitsOnly) >= 8) {
            try {
                $stmt = $this->db->prepare("
                    SELECT `ma_don_hang`
                    FROM `lnkt_don_hang`
                    WHERE `so_dien_thoai_nhan` = :phone
                    ORDER BY `ma_don_hang` DESC
                    LIMIT 1
                ");
                $stmt->execute([':phone' => $digitsOnly]);
                $row = $stmt->fetch();
                $stmt->closeCursor();
                if ($row && !empty($row['ma_don_hang'])) {
                    return $this->getOrderById((int)$row['ma_don_hang']);
                }
            } catch (PDOException $e) {}
        }

        return null;
    }

    /**
     * Gán mã vận đơn đơn vị vận chuyển (GHN) & tự động chuyển sang Đang giao nếu đang Chờ duyệt / Đã xác nhận
     */
    public function updateCarrierTracking(int $orderId, int $staffId, string $carrierName, string $trackingCode): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu.');
        }
        $order = $this->getOrderById($orderId);
        if (!$order) {
            throw new RuntimeException('Không tìm thấy đơn hàng #' . $orderId);
        }
        $curStatus = $this->normalizeStatus((string)($order['trang_thai_don_hang'] ?? 'cho_duyet'));
        if (in_array($curStatus, ['da_huy', 'hoan_tat'], true)) {
            throw new RuntimeException('Đơn hàng đã hoàn tất hoặc đã hủy, không thể tạo vận đơn mới.');
        }

        // Nếu đang ở cho_duyet -> ưu tiên nâng lên dang_giao (hoặc qua da_xac_nhan trước nếu VietQR đã thanh toán/COD)
        if ($curStatus === 'cho_duyet' || $curStatus === 'da_xac_nhan') {
            $this->capNhatTrangThaiDonHangChiTiet($orderId, $staffId, 'dang_giao');
        }

        $upd = $this->db->prepare("
            UPDATE `lnkt_don_hang`
            SET `don_vi_van_chuyen`  = :carrier,
                `ma_van_don_hang_vc` = :tcode,
                `ngay_cap_nhat`      = NOW()
            WHERE `ma_don_hang` = :id
        ");
        $upd->execute([
            ':carrier' => mb_substr($carrierName, 0, 50, 'UTF-8'),
            ':tcode'   => mb_substr($trackingCode, 0, 100, 'UTF-8'),
            ':id'      => $orderId,
        ]);

        return $this->getOrderById($orderId) ?? $order;
    }

    /**
     * Tìm ID đơn hàng theo mã vận đơn đối tác GHN hoặc FK-ORD-xxxxxx (dùng cho Webhook vận chuyển)
     */
    public function findOrderIdByCarrierCode(string $code): int {
        $clean = trim($code);
        if ($clean === '' || !$this->hasConnection()) {
            return 0;
        }
        if (preg_match('/^(?:#?FK-?ORD-?|#?FK|#)?0*(\d+)$/i', $clean, $m)) {
            return (int)$m[1];
        }
        try {
            $stmt = $this->db->prepare("SELECT `ma_don_hang` FROM `lnkt_don_hang` WHERE `ma_van_don_hang_vc` = :code LIMIT 1");
            $stmt->execute([':code' => $clean]);
            $id = (int)($stmt->fetchColumn() ?: 0);
            $stmt->closeCursor();
            return $id;
        } catch (PDOException $e) {
            return 0;
        }
    }

    /**
     * Lấy danh sách đơn hàng gần nhất của một Khách hàng (hiển thị lịch sử nhanh trên Tra cứu đơn)
     */
    public function getOrdersByUserId(int $userId, int $limit = 10): array {
        if (!$this->hasConnection() || $userId <= 0) {
            return [];
        }
        try {
            $this->autoExpireOverdueVietQrOrders();

            $stmt = $this->db->prepare("
                SELECT dh.*,
                       (SELECT COUNT(*) FROM tgb_chi_tiet_don_hang ct WHERE ct.ma_don_hang = dh.ma_don_hang) AS item_count
                FROM lnkt_don_hang dh
                WHERE dh.ma_nguoi_dung = :uid
                ORDER BY dh.ma_don_hang DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();

            foreach ($rows as &$r) {
                $r = $this->hydrateOrderPaymentMeta($r);
            }
            unset($r);
            return $rows;
        } catch (PDOException $e) {
            error_log('[lnkt] getOrdersByUserId: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Lấy danh sách đơn hàng phục vụ Cổng Nhân viên (MH 10) từ CSDL thực tế
     */
    public function getAllOrdersForStaff(string $statusFilter = 'all', string $keyword = ''): array {
        if (!$this->hasConnection()) {
            return [];
        }
        try {
            $this->autoExpireOverdueVietQrOrders();

            $sql = "
                SELECT dh.*,
                       nv.ho_va_ten AS nhan_vien_phu_trach,
                       COALESCE(GROUP_CONCAT(CONCAT(sp.ten_san_pham, ' (', ct.kich_co_chon, ' x', ct.so_luong, ')') SEPARATOR ' + '), 'Sản phẩm FashionKids') AS item_summary,
                       COUNT(ct.ma_chi_tiet_don) AS item_lines,
                       COALESCE(SUM(ct.so_luong), 0) AS total_qty
                FROM lnkt_don_hang dh
                LEFT JOIN hgb_nguoi_dung nv ON dh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                LEFT JOIN tgb_chi_tiet_don_hang ct ON dh.ma_don_hang = ct.ma_don_hang
                LEFT JOIN lbn_san_pham sp ON ct.ma_san_pham = sp.ma_san_pham
                WHERE 1=1
            ";
            $params = [];
            $normFilter = $this->normalizeStatus($statusFilter);
            if ($statusFilter !== 'all' && $statusFilter !== '' && in_array($normFilter, self::VALID_STATUSES, true)) {
                $sql .= " AND dh.trang_thai_don_hang = :st";
                $params[':st'] = $normFilter;
            }
            if (trim($keyword) !== '') {
                $kw = '%' . trim($keyword) . '%';
                $sql .= " AND (dh.ten_nguoi_nhan LIKE :kw1 OR dh.so_dien_thoai_nhan LIKE :kw2 OR CAST(dh.ma_don_hang AS CHAR) LIKE :kw3)";
                $params[':kw1'] = $kw;
                $params[':kw2'] = $kw;
                $params[':kw3'] = $kw;
            }
            $sql .= " GROUP BY dh.ma_don_hang ORDER BY dh.ma_don_hang DESC LIMIT 100";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();

            foreach ($rows as &$r) {
                $r = $this->hydrateOrderPaymentMeta($r);
            }
            unset($r);
            return $rows;
        } catch (PDOException $e) {
            error_log('[lnkt] getAllOrdersForStaff: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Đếm số lượng đơn hàng theo 5 trạng thái từ lnkt_don_hang
     */
    public function getOrderStatusCounts(): array {
        $counts = [
            'all'         => 0,
            'cho_duyet'   => 0,
            'da_xac_nhan' => 0,
            'dang_giao'   => 0,
            'hoan_tat'    => 0,
            'da_huy'      => 0,
        ];
        if (!$this->hasConnection()) {
            return $counts;
        }
        try {
            $rows = $this->db->query("SELECT trang_thai_don_hang, COUNT(*) AS cnt FROM lnkt_don_hang GROUP BY trang_thai_don_hang")->fetchAll();
            foreach ($rows as $r) {
                $st = $this->normalizeStatus((string)$r['trang_thai_don_hang']);
                $cnt = (int)$r['cnt'];
                if (isset($counts[$st])) {
                    $counts[$st] += $cnt;
                }
                $counts['all'] += $cnt;
            }
        } catch (PDOException $e) {
            error_log('[lnkt] getOrderStatusCounts: ' . $e->getMessage());
        }
        return $counts;
    }

    /**
     * Polling đơn hàng mới & đồng bộ trạng thái thanh toán/hết hạn 24h cho Cổng Nhân viên (4 giây/lần)
     */
    public function getNewOrdersSince(int $lastOrderId): array {
        if (!$this->hasConnection()) {
            return [
                'new_orders'        => [],
                'pending_sync_rows' => [],
                'max_order_id'      => $lastOrderId,
                'counts'            => $this->getOrderStatusCounts(),
            ];
        }
        try {
            $this->autoExpireOverdueVietQrOrders(null, true);

            $maxStmt = $this->db->query("SELECT COALESCE(MAX(ma_don_hang), 0) AS max_id FROM lnkt_don_hang");
            $maxId = (int)($maxStmt->fetch()['max_id'] ?? 0);
            $maxStmt->closeCursor();

            $newOrders = [];
            if ($lastOrderId > 0 && $maxId > $lastOrderId) {
                $stmt = $this->db->prepare("
                    SELECT dh.*,
                           nv.ho_va_ten AS nhan_vien_phu_trach,
                           COALESCE(GROUP_CONCAT(CONCAT(sp.ten_san_pham, ' (', ct.kich_co_chon, ' x', ct.so_luong, ')') SEPARATOR ' + '), 'Sản phẩm FashionKids') AS item_summary,
                           COALESCE(SUM(ct.so_luong), 0) AS total_qty
                    FROM lnkt_don_hang dh
                    LEFT JOIN hgb_nguoi_dung nv ON dh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                    LEFT JOIN tgb_chi_tiet_don_hang ct ON dh.ma_don_hang = ct.ma_don_hang
                    LEFT JOIN lbn_san_pham sp ON ct.ma_san_pham = sp.ma_san_pham
                    WHERE dh.ma_don_hang > :last_id
                    GROUP BY dh.ma_don_hang
                    ORDER BY dh.ma_don_hang DESC
                ");
                $stmt->execute([':last_id' => $lastOrderId]);
                $newOrders = $stmt->fetchAll();
                $stmt->closeCursor();
                foreach ($newOrders as &$r) {
                    $r = $this->hydrateOrderPaymentMeta($r);
                }
                unset($r);
            }

            $syncRows = [];
            $syncStmt = $this->db->query("
                SELECT dh.*,
                       nv.ho_va_ten AS nhan_vien_phu_trach
                FROM lnkt_don_hang dh
                LEFT JOIN hgb_nguoi_dung nv ON dh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                ORDER BY dh.ma_don_hang DESC
                LIMIT 60
            ");
            foreach ($syncStmt->fetchAll() as $sr) {
                $h = $this->hydrateOrderPaymentMeta($sr);
                $syncRows[] = [
                    'ma_don_hang'            => (int)$h['ma_don_hang'],
                    'ma_van_don'             => $h['ma_van_don'],
                    'trang_thai_don_hang'    => $h['trang_thai_don_hang'],
                    'status_meta'            => $h['status_meta'],
                    'phuong_thuc_thanh_toan' => $h['phuong_thuc_thanh_toan'],
                    'trang_thai_thanh_toan'  => $h['trang_thai_thanh_toan'],
                    'ma_giao_dich_ngan_hang' => $h['ma_giao_dich_ngan_hang'] ?? null,
                    'so_tien_da_nhan'        => isset($h['so_tien_da_nhan']) && $h['so_tien_da_nhan'] !== null ? (float)$h['so_tien_da_nhan'] : null,
                    'thoi_gian_thanh_toan'   => $h['thoi_gian_thanh_toan'] ?? null,
                    'han_thanh_toan'         => $h['han_thanh_toan'] ?? null,
                    'han_thanh_toan_ts'      => (int)$h['han_thanh_toan_ts'],
                    'remaining_seconds'      => (int)$h['remaining_seconds'],
                    'is_paid'                => (bool)$h['is_paid'],
                    'is_payment_expired'     => (bool)$h['is_payment_expired'],
                    'cod_collect_amount'     => (float)$h['cod_collect_amount'],
                    'payment_collection_text'=> $h['payment_collection_text'],
                    'payment_display_label'  => $h['payment_display_label'],
                    'nhan_vien_phu_trach'    => $h['nhan_vien_phu_trach'] ?? null,
                    'ghi_chu'                => $h['ghi_chu'] ?? '',
                    'phuong_xa'              => $h['phuong_xa'] ?? '',
                    'phi_van_chuyen'         => (float)($h['phi_van_chuyen'] ?? 0),
                    'ma_voucher'             => $h['ma_voucher'] ?? null,
                    'tien_giam_voucher'      => (float)($h['tien_giam_voucher'] ?? 0),
                    'don_vi_van_chuyen'      => $h['don_vi_van_chuyen'] ?? null,
                    'ma_van_don_hang_vc'     => $h['ma_van_don_hang_vc'] ?? null,
                    'tong_tien_thanh_toan'   => (float)$h['tong_tien_thanh_toan'],
                    'tien_hang_tam_tinh'     => (float)$h['tien_hang_tam_tinh'],
                ];
            }
            $syncStmt->closeCursor();

            return [
                'new_orders'        => $newOrders,
                'pending_sync_rows' => $syncRows,
                'max_order_id'      => $maxId,
                'counts'            => $this->getOrderStatusCounts(),
            ];
        } catch (PDOException $e) {
            error_log('[lnkt] getNewOrdersSince: ' . $e->getMessage());
            return [
                'new_orders'        => [],
                'pending_sync_rows' => [],
                'max_order_id'      => $lastOrderId,
                'counts'            => $this->getOrderStatusCounts(),
            ];
        }
    }

    /**
     * Đối soát thanh toán VietQR qua Casso thật (thay thế hoàn toàn logic tự đánh dấu mù trước đây)
     */
    public function confirmVietQrPaid(int $orderId, int $userId, bool $isStaffOrAdmin = false): array {
        $res = $this->checkAndReconcileVietQr($orderId, $userId, $isStaffOrAdmin, true);
        if (empty($res['paid'])) {
            throw new RuntimeException((string)($res['message'] ?? ('Chưa nhận được giao dịch chuyển khoản VietQR hợp lệ cho đơn #' . $orderId . '.')));
        }
        return [
            'order_id'               => $orderId,
            'trang_thai_thanh_toan'  => 'da_thanh_toan',
            'ma_giao_dich_ngan_hang' => $res['tx_key'] ?? null,
            'so_tien_da_nhan'        => $res['amount'] ?? null,
            'thoi_gian_thanh_toan'   => $res['paid_at'] ?? null,
            'ghi_chu'                => $res['order']['ghi_chu'] ?? '',
            'order'                  => $res['order'] ?? null,
            'message'                => $res['message'] ?? '',
        ];
    }

    /**
     * Khách hàng tự hủy đơn hàng của mình (CHỈ khi đơn đang ở trạng thái 'cho_duyet')
     * Tự động hoàn trả tồn kho trong giao dịch ACID.
     */
    public function cancelOrderByOwner(int $orderId, int $userId): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu.');
        }

        try {
            $this->db->beginTransaction();

            $chkStmt = $this->db->prepare("
                SELECT `ma_don_hang`, `ma_nguoi_dung`, `trang_thai_don_hang`
                FROM `lnkt_don_hang`
                WHERE `ma_don_hang` = :id
                FOR UPDATE
            ");
            $chkStmt->execute([':id' => $orderId]);
            $row = $chkStmt->fetch();
            $chkStmt->closeCursor();

            if (!$row) {
                throw new RuntimeException('Đơn hàng không tồn tại.');
            }
            if ((int)($row['ma_nguoi_dung'] ?? 0) !== $userId) {
                throw new RuntimeException('Bạn không có quyền hủy đơn hàng này.');
            }
            if ($this->normalizeStatus((string)$row['trang_thai_don_hang']) !== 'cho_duyet') {
                throw new RuntimeException('Chỉ có thể hủy đơn hàng khi đơn đang ở trạng thái "Chờ duyệt". Vui lòng liên hệ CSKH nếu cần hỗ trợ.');
            }

            $restStmt = $this->db->prepare("
                UPDATE `lbn_san_pham` sp
                JOIN `tgb_chi_tiet_don_hang` ct ON sp.`ma_san_pham` = ct.`ma_san_pham`
                SET sp.`so_luong_ton_kho` = sp.`so_luong_ton_kho` + ct.`so_luong`
                WHERE ct.`ma_don_hang` = :id
            ");
            $restStmt->execute([':id' => $orderId]);

            $updStmt = $this->db->prepare("
                UPDATE `lnkt_don_hang`
                SET `trang_thai_don_hang` = 'da_huy',
                    `ngay_cap_nhat`       = NOW()
                WHERE `ma_don_hang` = :id
            ");
            $updStmt->execute([':id' => $orderId]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        unset($_SESSION['lnkt_order_status_overrides'][$orderId], $_SESSION['lbn_stock_overrides']);

        return [
            'order_id'   => $orderId,
            'new_status' => 'da_huy',
            'counts'     => $this->getOrderStatusCounts(),
        ];
    }

    /**
     * Tổng hợp dữ liệu thực cho Bảng điều khiển Quản trị (MH 12)
     */
    public function getAdminDashboardData(): array {
        if ($this->hasConnection()) {
            $this->autoExpireOverdueVietQrOrders();
        }

        $data = [
            'completed_revenue'  => 0.0,
            'pipeline_revenue'   => 0.0,
            'total_orders'       => 0,
            'pending_orders'     => 0,
            'completed_orders'   => 0,
            'total_customers'    => 0,
            'total_kol_profiles' => 0,
            'low_stock_count'    => 0,
            'low_stock_products' => [],
            'recent_orders'      => [],
            'status_counts'      => $this->getOrderStatusCounts(),
            'return_counts'      => $this->getReturnStatusCounts(),
            'revenue_7_days'     => [],
            'category_breakdown' => [],
        ];

        if (!$this->hasConnection()) {
            return $data;
        }

        try {
            $revRow = $this->db->query("
                SELECT
                    COALESCE(SUM(CASE WHEN trang_thai_don_hang = 'hoan_tat' THEN tong_tien_thanh_toan ELSE 0 END), 0) AS completed_rev,
                    COALESCE(SUM(CASE WHEN trang_thai_don_hang != 'da_huy' THEN tong_tien_thanh_toan ELSE 0 END), 0) AS pipeline_rev
                FROM lnkt_don_hang
            ")->fetch();
            $data['completed_revenue'] = (float)($revRow['completed_rev'] ?? 0);
            $data['pipeline_revenue']  = (float)($revRow['pipeline_rev'] ?? 0);

            $counts = $data['status_counts'];
            $data['total_orders']     = (int)($counts['all'] ?? 0);
            $data['pending_orders']   = (int)($counts['cho_duyet'] ?? 0);
            $data['completed_orders'] = (int)($counts['hoan_tat'] ?? 0);

            $custRow = $this->db->query("SELECT COUNT(*) AS cnt FROM hgb_nguoi_dung WHERE vai_tro = 'khach_hang'")->fetch();
            $data['total_customers'] = (int)($custRow['cnt'] ?? 0);

            $kolRow = $this->db->query("SELECT COUNT(*) AS cnt FROM lnkt_dang_ky_kol_nhi")->fetch();
            $data['total_kol_profiles'] = (int)($kolRow['cnt'] ?? 0);

            $lowRows = $this->db->query("
                SELECT sp.ma_san_pham, sp.ten_san_pham, sp.so_luong_ton_kho, sp.gia_ban, sp.duong_dan_anh,
                       COALESCE(dm.ten_danh_muc, 'Thời trang trẻ em') AS ten_danh_muc
                FROM lbn_san_pham sp
                LEFT JOIN lbn_danh_muc dm ON sp.ma_danh_muc = dm.ma_danh_muc
                WHERE sp.ma_san_pham >= 101 AND sp.so_luong_ton_kho <= 5
                ORDER BY sp.so_luong_ton_kho ASC, sp.ma_san_pham ASC
            ")->fetchAll();
            $data['low_stock_products'] = $lowRows;
            $data['low_stock_count']    = count($lowRows);

            $recent = $this->getAllOrdersForStaff('all', '');
            $data['recent_orders'] = array_slice($recent, 0, 8);

            // Biểu đồ doanh thu 7 ngày gần nhất
            $daysMap = [];
            for ($i = 6; $i >= 0; $i--) {
                $d = date('Y-m-d', strtotime("-{$i} days"));
                $daysMap[$d] = [
                    'date'    => $d,
                    'label'   => date('d/m', strtotime($d)),
                    'revenue' => 0.0,
                    'orders'  => 0,
                ];
            }
            $dayStmt = $this->db->query("
                SELECT DATE(ngay_dat_hang) AS d,
                       COUNT(*) AS orders_cnt,
                       COALESCE(SUM(CASE WHEN trang_thai_don_hang != 'da_huy' THEN tong_tien_thanh_toan ELSE 0 END), 0) AS rev
                FROM lnkt_don_hang
                WHERE ngay_dat_hang >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                GROUP BY DATE(ngay_dat_hang)
            ");
            foreach ($dayStmt->fetchAll() as $dr) {
                $key = (string)$dr['d'];
                if (isset($daysMap[$key])) {
                    $daysMap[$key]['revenue'] = (float)$dr['rev'];
                    $daysMap[$key]['orders']  = (int)$dr['orders_cnt'];
                }
            }
            $data['revenue_7_days'] = array_values($daysMap);

            // Biểu đồ cơ cấu doanh số theo danh mục từ tgb_chi_tiet_don_hang
            $catRows = $this->db->query("
                SELECT dm.ten_danh_muc,
                       COALESCE(SUM(ct.so_luong), 0) AS qty,
                       COALESCE(SUM(ct.so_luong * ct.don_gia_mua), 0) AS revenue
                FROM lbn_danh_muc dm
                LEFT JOIN lbn_san_pham sp ON sp.ma_danh_muc = dm.ma_danh_muc
                LEFT JOIN tgb_chi_tiet_don_hang ct ON ct.ma_san_pham = sp.ma_san_pham
                LEFT JOIN lnkt_don_hang dh ON ct.ma_don_hang = dh.ma_don_hang AND dh.trang_thai_don_hang != 'da_huy'
                GROUP BY dm.ma_danh_muc, dm.ten_danh_muc
                ORDER BY dm.ma_danh_muc ASC
            ")->fetchAll();
            $data['category_breakdown'] = $catRows;
        } catch (PDOException $e) {
            error_log('[lnkt] getAdminDashboardData: ' . $e->getMessage());
        }

        return $data;
    }

    /**
     * Siêu dữ liệu hiển thị cho 5 trạng thái Yêu cầu Hoàn hàng / Trả hàng (lnkt_yeu_cau_hoan_hang)
     */
    public function getReturnStatusMeta(string $status): array {
        $s = strtolower(trim($status));
        $map = [
            'cho_duyet_hoan' => [
                'code'        => 'cho_duyet_hoan',
                'step'        => 1,
                'label'       => 'Chờ duyệt hoàn hàng',
                'badge_class' => 'badge-gold',
                'icon'        => 'fa-hourglass-half',
                'description' => 'Shop đã tiếp nhận yêu cầu hoàn trả của ba mẹ và đang kiểm tra minh chứng.'
            ],
            'da_duyet_hoan' => [
                'code'        => 'da_duyet_hoan',
                'step'        => 2,
                'label'       => 'Đã duyệt hoàn hàng',
                'badge_class' => 'badge-sky',
                'icon'        => 'fa-circle-check',
                'description' => 'Yêu cầu hợp lệ — FashionKids đang sắp xếp bưu tá đến thu hồi đơn hàng.'
            ],
            'dang_thu_hoi' => [
                'code'        => 'dang_thu_hoi',
                'step'        => 3,
                'label'       => 'Đang thu hồi hàng',
                'badge_class' => 'badge-sky',
                'icon'        => 'fa-truck-arrow-right',
                'description' => 'Bưu tá đang đến nhận hoặc đang vận chuyển kiện hàng hoàn về kho FashionKids.'
            ],
            'hoan_tat_hoan' => [
                'code'        => 'hoan_tat_hoan',
                'step'        => 4,
                'label'       => 'Đã hoàn tiền & Nhập kho',
                'badge_class' => 'badge-mint',
                'icon'        => 'fa-hand-holding-dollar',
                'description' => 'Đã nhập lại kho, hoàn tiền cho ba mẹ và điều chỉnh điểm VIP tương ứng.'
            ],
            'tu_choi_hoan' => [
                'code'        => 'tu_choi_hoan',
                'step'        => 0,
                'label'       => 'Từ chối hoàn hàng',
                'badge_class' => 'badge-danger',
                'icon'        => 'fa-circle-xmark',
                'description' => 'Yêu cầu hoàn hàng không đáp ứng điều kiện chính sách đổi trả của FashionKids.'
            ],
        ];
        return $map[$s] ?? $map['cho_duyet_hoan'];
    }

    private function hydrateReturnRow(array $row): array {
        $rawImgs = trim((string)($row['hinh_anh_minh_chung'] ?? ''));
        $imgs = [];
        if ($rawImgs !== '') {
            $decoded = json_decode($rawImgs, true);
            if (is_array($decoded)) {
                foreach ($decoded as $p) {
                    $pt = trim((string)$p);
                    if ($pt !== '') {
                        if (strpos($pt, '/') === false) {
                            $pt = '/FashionKids/public/uploads/returns/' . $pt;
                        }
                        $imgs[] = $pt;
                    }
                }
            } else {
                foreach (explode(',', $rawImgs) as $p) {
                    $pt = trim((string)$p);
                    if ($pt !== '') {
                        if (strpos($pt, '/') === false) {
                            $pt = '/FashionKids/public/uploads/returns/' . $pt;
                        }
                        $imgs[] = $pt;
                    }
                }
            }
        }

        $rid = (int)($row['ma_hoan_hang'] ?? 0);
        $oid = (int)($row['ma_don_hang'] ?? 0);
        $refundAmt = (float)($row['so_tien_hoan'] ?? 0);
        $statusKey = (string)($row['trang_thai_hoan'] ?? 'cho_duyet_hoan');

        $row['ma_hoan_hang']             = $rid;
        $row['ma_hoan_code']             = 'FK-RET-' . str_pad((string)$rid, 5, '0', STR_PAD_LEFT);
        $row['ma_don_hang']              = $oid;
        $row['ma_van_don']               = $this->formatTrackingCode($oid);
        $row['so_tien_hoan']             = $refundAmt;
        $row['so_tien_hoan_formatted']   = number_format($refundAmt, 0, ',', '.') . ' đ';
        $row['hinh_anh_list']            = $imgs;
        $row['trang_thai_hoan']          = $statusKey;
        $row['status_meta']              = $this->getReturnStatusMeta($statusKey);
        $row['ngay_yeu_cau_formatted']   = !empty($row['ngay_yeu_cau']) ? date('d/m/Y H:i', strtotime((string)$row['ngay_yeu_cau'])) : '--:--';
        $row['ngay_cap_nhat_formatted']  = !empty($row['ngay_cap_nhat']) ? date('d/m/Y H:i', strtotime((string)$row['ngay_cap_nhat'])) : $row['ngay_yeu_cau_formatted'];

        return $row;
    }

    /**
     * Lấy yêu cầu hoàn hàng (nếu có) theo Mã đơn hàng
     */
    public function getReturnRequestByOrderId(int $orderId): ?array {
        if (!$this->hasConnection() || $orderId <= 0) {
            return null;
        }
        try {
            $stmt = $this->db->prepare("
                SELECT hh.*,
                       nv.ho_va_ten AS nhan_vien_xu_ly_ten,
                       kh.ho_va_ten AS khach_hang_ten,
                       kh.so_dien_thoai AS khach_hang_sdt,
                       dh.ten_nguoi_nhan,
                       dh.so_dien_thoai_nhan,
                       dh.tong_tien_thanh_toan,
                       dh.ngay_dat_hang
                FROM lnkt_yeu_cau_hoan_hang hh
                LEFT JOIN hgb_nguoi_dung nv ON hh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                LEFT JOIN hgb_nguoi_dung kh ON hh.ma_nguoi_dung = kh.ma_nguoi_dung
                LEFT JOIN lnkt_don_hang dh ON hh.ma_don_hang = dh.ma_don_hang
                WHERE hh.ma_don_hang = :oid
                LIMIT 1
            ");
            $stmt->execute([':oid' => $orderId]);
            $row = $stmt->fetch();
            $stmt->closeCursor();
            return $row ? $this->hydrateReturnRow($row) : null;
        } catch (PDOException $e) {
            error_log('[lnkt] getReturnRequestByOrderId: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Lấy chi tiết 1 yêu cầu hoàn hàng theo ID yêu cầu
     */
    public function getReturnRequestById(int $returnId): ?array {
        if (!$this->hasConnection() || $returnId <= 0) {
            return null;
        }
        try {
            $stmt = $this->db->prepare("
                SELECT hh.*,
                       nv.ho_va_ten AS nhan_vien_xu_ly_ten,
                       kh.ho_va_ten AS khach_hang_ten,
                       kh.so_dien_thoai AS khach_hang_sdt,
                       dh.ten_nguoi_nhan,
                       dh.so_dien_thoai_nhan,
                       dh.tong_tien_thanh_toan,
                       dh.ngay_dat_hang
                FROM lnkt_yeu_cau_hoan_hang hh
                LEFT JOIN hgb_nguoi_dung nv ON hh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                LEFT JOIN hgb_nguoi_dung kh ON hh.ma_nguoi_dung = kh.ma_nguoi_dung
                LEFT JOIN lnkt_don_hang dh ON hh.ma_don_hang = dh.ma_don_hang
                WHERE hh.ma_hoan_hang = :rid
                LIMIT 1
            ");
            $stmt->execute([':rid' => $returnId]);
            $row = $stmt->fetch();
            $stmt->closeCursor();
            return $row ? $this->hydrateReturnRow($row) : null;
        } catch (PDOException $e) {
            error_log('[lnkt] getReturnRequestById: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Tạo yêu cầu hoàn hàng qua Stored Procedure sp_lnkt_tao_yeu_cau_hoan_hang
     */
    public function createReturnRequest(
        int $orderId,
        int $userId,
        string $reason,
        string $description,
        array $imagePaths,
        string $bankInfo
    ): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu.');
        }

        $encodedImages = !empty($imagePaths)
            ? json_encode(array_values($imagePaths), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : '';

        $newReturnId = 0;
        try {
            $stmt = $this->db->prepare("
                CALL sp_lnkt_tao_yeu_cau_hoan_hang(:oid, :uid, :reason, :descr, :imgs, :bank, @new_return_id)
            ");
            $stmt->execute([
                ':oid'    => $orderId,
                ':uid'    => $userId,
                ':reason' => trim($reason),
                ':descr'  => trim($description),
                ':imgs'   => $encodedImages,
                ':bank'   => trim($bankInfo),
            ]);
            $stmt->closeCursor();

            $outRow = $this->db->query("SELECT @new_return_id AS new_id")->fetch();
            $newReturnId = (int)($outRow['new_id'] ?? 0);
        } catch (PDOException $e) {
            if ($this->isRoutineBusinessError($e)) {
                error_log('[lnkt] createReturnRequest: ' . $e->getMessage());
                throw new RuntimeException($this->cleanSqlErrorMessage($e), 0, $e);
            }
            error_log('[lnkt] Fallback SQL createReturnRequest: ' . $e->getMessage());
            $cleanReason = trim($reason);
            if ($cleanReason === '') {
                throw new RuntimeException('Lỗi [LNKT_RET_01]: Vui lòng chọn lý do hoàn hàng / trả hàng!');
            }
            $chkOrd = $this->db->prepare("
                SELECT `trang_thai_don_hang`, `tong_tien_thanh_toan`
                FROM `lnkt_don_hang`
                WHERE `ma_don_hang` = :oid AND `ma_nguoi_dung` = :uid
                LIMIT 1
            ");
            $chkOrd->execute([':oid' => $orderId, ':uid' => $userId]);
            $ordInfo = $chkOrd->fetch();
            $chkOrd->closeCursor();
            if (!$ordInfo) {
                throw new RuntimeException('Lỗi [LNKT_RET_02]: Bạn không sở hữu đơn hàng này hoặc đơn hàng không tồn tại!');
            }
            if (strtolower(trim((string)$ordInfo['trang_thai_don_hang'])) !== 'hoan_tat') {
                throw new RuntimeException('Lỗi [LNKT_RET_03]: Chỉ đơn hàng đã giao thành công (hoàn tất) mới được gửi yêu cầu hoàn hàng!');
            }
            $dupChk = $this->db->prepare("SELECT 1 FROM `lnkt_yeu_cau_hoan_hang` WHERE `ma_don_hang` = :oid LIMIT 1");
            $dupChk->execute([':oid' => $orderId]);
            $already = (bool)$dupChk->fetchColumn();
            $dupChk->closeCursor();
            if ($already) {
                throw new RuntimeException('Lỗi [LNKT_RET_04]: Đơn hàng này đã gửi yêu cầu hoàn hàng / trả hàng trước đó!');
            }

            $cleanDesc = trim($description);
            $cleanBank = trim($bankInfo);
            $ins = $this->db->prepare("
                INSERT INTO `lnkt_yeu_cau_hoan_hang`
                    (`ma_don_hang`, `ma_nguoi_dung`, `ma_nhan_vien_xu_ly`, `ly_do_hoan`, `mo_ta_chi_tiet`, `hinh_anh_minh_chung`, `so_tien_hoan`, `thong_tin_nhan_tien`, `trang_thai_hoan`, `ngay_yeu_cau`)
                VALUES
                    (:oid, :uid, NULL, :reason, :descr, :imgs, :amt, :bank, 'cho_duyet_hoan', NOW())
            ");
            $ins->execute([
                ':oid'    => $orderId,
                ':uid'    => $userId,
                ':reason' => $cleanReason,
                ':descr'  => ($cleanDesc !== '' ? $cleanDesc : null),
                ':imgs'   => ($encodedImages !== '' ? $encodedImages : null),
                ':amt'    => (float)($ordInfo['tong_tien_thanh_toan'] ?? 0),
                ':bank'   => ($cleanBank !== '' ? $cleanBank : null),
            ]);
            $newReturnId = (int)$this->db->lastInsertId();
        }

        $created = $this->getReturnRequestById($newReturnId) ?: $this->getReturnRequestByOrderId($orderId);
        return $created ?? [];
    }

    /**
     * Lấy danh sách yêu cầu hoàn hàng / trả hàng cho Nhân viên & Admin
     */
    public function getAllReturnRequests(string $statusFilter = 'all', string $keyword = ''): array {
        if (!$this->hasConnection()) {
            return [];
        }
        try {
            $sql = "
                SELECT hh.*,
                       nv.ho_va_ten AS nhan_vien_xu_ly_ten,
                       kh.ho_va_ten AS khach_hang_ten,
                       kh.so_dien_thoai AS khach_hang_sdt,
                       dh.ten_nguoi_nhan,
                       dh.so_dien_thoai_nhan,
                       dh.tong_tien_thanh_toan,
                       dh.ngay_dat_hang,
                       COALESCE(GROUP_CONCAT(CONCAT(sp.ten_san_pham, ' (', ct.kich_co_chon, ' x', ct.so_luong, ')') SEPARATOR ' + '), 'Sản phẩm FashionKids') AS item_summary
                FROM lnkt_yeu_cau_hoan_hang hh
                LEFT JOIN hgb_nguoi_dung nv ON hh.ma_nhan_vien_xu_ly = nv.ma_nguoi_dung
                LEFT JOIN hgb_nguoi_dung kh ON hh.ma_nguoi_dung = kh.ma_nguoi_dung
                LEFT JOIN lnkt_don_hang dh ON hh.ma_don_hang = dh.ma_don_hang
                LEFT JOIN tgb_chi_tiet_don_hang ct ON dh.ma_don_hang = ct.ma_don_hang
                LEFT JOIN lbn_san_pham sp ON ct.ma_san_pham = sp.ma_san_pham
                WHERE 1=1
            ";
            $params = [];
            $cleanStatus = strtolower(trim($statusFilter));
            if ($cleanStatus !== '' && $cleanStatus !== 'all' && in_array($cleanStatus, self::VALID_RETURN_STATUSES, true)) {
                $sql .= " AND hh.trang_thai_hoan = :st";
                $params[':st'] = $cleanStatus;
            }
            $kwClean = trim($keyword);
            if ($kwClean !== '') {
                $kw = '%' . $kwClean . '%';
                $sql .= " AND (
                    dh.ten_nguoi_nhan LIKE :kw1
                    OR dh.so_dien_thoai_nhan LIKE :kw2
                    OR kh.ho_va_ten LIKE :kw3
                    OR hh.ly_do_hoan LIKE :kw4
                    OR CAST(hh.ma_don_hang AS CHAR) LIKE :kw5
                    OR CAST(hh.ma_hoan_hang AS CHAR) LIKE :kw6
                )";
                $params[':kw1'] = $kw;
                $params[':kw2'] = $kw;
                $params[':kw3'] = $kw;
                $params[':kw4'] = $kw;
                $params[':kw5'] = $kw;
                $params[':kw6'] = $kw;
            }
            $sql .= " GROUP BY hh.ma_hoan_hang ORDER BY hh.ma_hoan_hang DESC LIMIT 100";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();

            foreach ($rows as &$r) {
                $r = $this->hydrateReturnRow($r);
            }
            unset($r);
            return $rows;
        } catch (PDOException $e) {
            error_log('[lnkt] getAllReturnRequests: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Đếm số lượng yêu cầu hoàn hàng theo từng trạng thái
     */
    public function getReturnStatusCounts(): array {
        $counts = [
            'all'            => 0,
            'cho_duyet_hoan' => 0,
            'da_duyet_hoan'  => 0,
            'dang_thu_hoi'   => 0,
            'hoan_tat_hoan'  => 0,
            'tu_choi_hoan'   => 0,
        ];
        if (!$this->hasConnection()) {
            return $counts;
        }
        try {
            $rows = $this->db->query("SELECT trang_thai_hoan, COUNT(*) AS cnt FROM lnkt_yeu_cau_hoan_hang GROUP BY trang_thai_hoan")->fetchAll();
            foreach ($rows as $r) {
                $st  = strtolower(trim((string)$r['trang_thai_hoan']));
                $cnt = (int)$r['cnt'];
                if (isset($counts[$st])) {
                    $counts[$st] += $cnt;
                }
                $counts['all'] += $cnt;
            }
        } catch (PDOException $e) {
            error_log('[lnkt] getReturnStatusCounts: ' . $e->getMessage());
        }
        return $counts;
    }

    /**
     * Xử lý hoàn hàng / trả hàng qua Stored Procedure sp_lnkt_xu_ly_hoan_hang
     * - Khi đạt 'hoan_tat_hoan': hoàn tồn kho + trừ điểm VIP & tính lại hạng thẻ tự động (ACID).
     */
    public function processReturnRequest(int $returnId, int $staffId, string $newStatus, string $note = ''): array {
        if (!$this->hasConnection()) {
            throw new RuntimeException('Chưa kết nối cơ sở dữ liệu.');
        }

        $cleanStatus = strtolower(trim($newStatus));
        if (!in_array($cleanStatus, ['da_duyet_hoan', 'dang_thu_hoi', 'hoan_tat_hoan', 'tu_choi_hoan'], true)) {
            throw new InvalidArgumentException('Trạng thái xử lý hoàn hàng không hợp lệ!');
        }

        try {
            $stmt = $this->db->prepare("CALL sp_lnkt_xu_ly_hoan_hang(:rid, :sid, :st, :note)");
            $stmt->execute([
                ':rid'  => $returnId,
                ':sid'  => $staffId,
                ':st'   => $cleanStatus,
                ':note' => trim($note),
            ]);
            $stmt->closeCursor();
        } catch (PDOException $e) {
            if ($this->isRoutineBusinessError($e)) {
                error_log('[lnkt] processReturnRequest: ' . $e->getMessage());
                throw new RuntimeException($this->cleanSqlErrorMessage($e), 0, $e);
            }
            error_log('[lnkt] Fallback SQL processReturnRequest: ' . $e->getMessage());

            $nvStmt = $this->db->prepare("SELECT `vai_tro` FROM `hgb_nguoi_dung` WHERE `ma_nguoi_dung` = :sid LIMIT 1");
            $nvStmt->execute([':sid' => $staffId]);
            $role = strtolower(trim((string)($nvStmt->fetchColumn() ?: '')));
            $nvStmt->closeCursor();
            if (!in_array($role, ['quan_tri', 'nhan_vien'], true)) {
                throw new RuntimeException('Lỗi [LNKT_RET_05]: Chỉ Nhân viên hoặc Quản trị viên mới được phép xử lý yêu cầu hoàn hàng!');
            }

            $retStmt = $this->db->prepare("
                SELECT `ma_don_hang`, `ma_nguoi_dung`, `so_tien_hoan`, `trang_thai_hoan`
                FROM `lnkt_yeu_cau_hoan_hang`
                WHERE `ma_hoan_hang` = :rid
                LIMIT 1
            ");
            $retStmt->execute([':rid' => $returnId]);
            $retRow = $retStmt->fetch();
            $retStmt->closeCursor();

            if (!$retRow) {
                throw new RuntimeException('Lỗi [LNKT_RET_07]: Không tìm thấy yêu cầu hoàn hàng cần xử lý!');
            }
            $oldRetStatus = strtolower(trim((string)$retRow['trang_thai_hoan']));
            if (in_array($oldRetStatus, ['hoan_tat_hoan', 'tu_choi_hoan'], true)) {
                throw new RuntimeException('Lỗi [LNKT_RET_08]: Yêu cầu hoàn hàng đã kết thúc, không thể thay đổi trạng thái!');
            }
            $cleanNote = trim($note);
            if ($cleanStatus === 'tu_choi_hoan' && $cleanNote === '') {
                throw new RuntimeException('Lỗi [LNKT_RET_09]: Vui lòng nhập lý do/ghi chú xử lý khi từ chối yêu cầu hoàn hàng!');
            }
            if ($cleanStatus === 'dang_thu_hoi' && $oldRetStatus !== 'da_duyet_hoan') {
                throw new RuntimeException('Lỗi [LNKT_RET_10]: Phải duyệt hoàn hàng trước khi chuyển sang bước đang thu hồi hàng!');
            }
            if ($cleanStatus === 'hoan_tat_hoan' && !in_array($oldRetStatus, ['da_duyet_hoan', 'dang_thu_hoi'], true)) {
                throw new RuntimeException('Lỗi [LNKT_RET_11]: Chỉ có thể hoàn tất hoàn tiền sau khi đã duyệt và thu hồi hàng!');
            }

            $startedTx = false;
            if ($cleanStatus === 'hoan_tat_hoan') {
                $startedTx = !$this->db->inTransaction();
                if ($startedTx) {
                    $this->db->beginTransaction();
                }
            }
            try {
                $updRet = $this->db->prepare("
                    UPDATE `lnkt_yeu_cau_hoan_hang`
                    SET `trang_thai_hoan`    = :st,
                        `ma_nhan_vien_xu_ly` = :sid,
                        `ghi_chu_xu_ly`      = COALESCE(:noteVal, `ghi_chu_xu_ly`),
                        `ngay_cap_nhat`      = NOW()
                    WHERE `ma_hoan_hang` = :rid
                ");
                $updRet->execute([
                    ':st'      => $cleanStatus,
                    ':sid'     => $staffId,
                    ':noteVal' => ($cleanNote !== '' ? $cleanNote : null),
                    ':rid'     => $returnId,
                ]);

                if ($cleanStatus === 'hoan_tat_hoan') {
                    $retOrderId = (int)$retRow['ma_don_hang'];
                    $restock = $this->db->prepare("
                        UPDATE `lbn_san_pham` sp
                        JOIN `tgb_chi_tiet_don_hang` ct ON sp.`ma_san_pham` = ct.`ma_san_pham`
                        SET sp.`so_luong_ton_kho` = sp.`so_luong_ton_kho` + ct.`so_luong`
                        WHERE ct.`ma_don_hang` = :oid
                    ");
                    $restock->execute([':oid' => $retOrderId]);

                    $retUid = !empty($retRow['ma_nguoi_dung']) ? (int)$retRow['ma_nguoi_dung'] : 0;
                    $diemTru = (int)floor(((float)($retRow['so_tien_hoan'] ?? 0)) / 10000);
                    if ($retUid > 0 && $diemTru > 0) {
                        $this->awardVipPointsAndUpgradeTier($retUid, -$diemTru);
                    }
                    if ($startedTx && $this->db->inTransaction()) {
                        $this->db->commit();
                    }
                }
            } catch (Throwable $ex) {
                if ($startedTx && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw new RuntimeException('Không thể xử lý yêu cầu hoàn hàng: ' . $ex->getMessage(), 0, $ex);
            }
        }

        unset($_SESSION['lbn_stock_overrides']);

        $updated = $this->getReturnRequestById($returnId);
        $uid = (int)($updated['ma_nguoi_dung'] ?? 0);
        $customerPoints = null;
        $customerTier = null;
        if ($uid > 0) {
            $uStmt = $this->db->prepare("
                SELECT u.diem_tich_luy, COALESCE(h.ten_hang, 'Đồng (Bronze)') AS ten_hang
                FROM hgb_nguoi_dung u
                LEFT JOIN hgb_hang_thanh_vien h ON u.ma_hang_thanh_vien = h.ma_hang
                WHERE u.ma_nguoi_dung = :uid LIMIT 1
            ");
            $uStmt->execute([':uid' => $uid]);
            $uInfo = $uStmt->fetch();
            $uStmt->closeCursor();
            if ($uInfo) {
                $customerPoints = (int)$uInfo['diem_tich_luy'];
                $customerTier   = (string)$uInfo['ten_hang'];
            }
        }

        return [
            'return_request'  => $updated,
            'counts'          => $this->getReturnStatusCounts(),
            'customer_points' => $customerPoints,
            'customer_tier'   => $customerTier,
            'routine'         => 'sp_lnkt_xu_ly_hoan_hang',
        ];
    }
}
