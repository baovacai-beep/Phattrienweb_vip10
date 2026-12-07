<?php
/**
 * Lớp Thanh toán VietQR Napas 247 (models/entities/ThanhToanVietQR.php)
 * Hiện thực hóa interface IPhuongThucThanhToan - Sinh mã QR thanh toán động
 */

require_once __DIR__ . '/../interfaces/IPhuongThucThanhToan.php';
require_once __DIR__ . '/../../core/Env.php';

class ThanhToanVietQR implements IPhuongThucThanhToan {
    private string $bankId;
    private string $accountNo;
    private string $accountName;

    public function __construct() {
        $this->bankId      = trim(Env::get('VIETQR_BANK_ID'));
        $this->accountNo   = trim(Env::get('VIETQR_ACCOUNT_NO'));
        $this->accountName = trim(Env::get('VIETQR_ACCOUNT_NAME'));
    }

    public function thucHienThanhToan(int $maDonHang, float $soTien): array {
        if ($this->bankId === '' || $this->accountNo === '') {
            throw new RuntimeException('Cau hinh VietQR chua duoc thiet lap trong moi truong (VIETQR_BANK_ID, VIETQR_ACCOUNT_NO).');
        }

        $noiDung = "FK" . $maDonHang;
        $amount  = max(0, (int)round($soTien));
        $qrUrl   = "https://img.vietqr.io/image/"
            . rawurlencode($this->bankId) . "-" . rawurlencode($this->accountNo)
            . "-compact2.png?amount={$amount}&addInfo=" . urlencode($noiDung);

        if ($this->accountName !== '') {
            $qrUrl .= "&accountName=" . urlencode($this->accountName);
        }

        return [
            'phuong_thuc'            => 'VietQR',
            'trang_thai'             => 'cho_chuyen_khoan',
            'qr_image'               => $qrUrl,
            'noi_dung_chuyen_khoan'  => $noiDung,
            'so_tien'                => $amount,
            'thong_tin'              => "Quét mã VietQR và nhập đúng nội dung chuyển khoản {$noiDung} để hệ thống tự động đối soát."
        ];
    }
}
