<?php

require_once __DIR__ . '/../core/Database.php';

class CassoService
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Xử lý giao dịch từ Casso.
     * Chống xử lý trùng bằng ID giao dịch.
     */
    public function processTransaction(array $transaction): array
    {
        $transactionId = trim((string)($transaction['id'] ?? ''));
        $bankReference = trim((string)($transaction['tid'] ?? ''));
        $description = trim((string)($transaction['description'] ?? ''));
        $rawAmount = $transaction['amount'] ?? null;
        $amount = is_numeric($rawAmount) ? round((float)$rawAmount, 2) : 0.0;

        if ($transactionId === '' || !is_finite($amount) || $amount <= 0) {
            throw new InvalidArgumentException('Giao dich khong hop le.');
        }

        if (!preg_match('/(?:^|[^A-Z0-9])FK\s*0*([1-9]\d*)(?![0-9])/i', $description, $matches)) {
            throw new InvalidArgumentException('Khong tim thay ma don hang trong noi dung.');
        }

        $orderId = (int)$matches[1];
        $startedTx = false;

        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $startedTx = true;
            }

            $stmt = $this->db->prepare(
                "SELECT ma_don_hang, tong_tien_thanh_toan,
                        so_tien_da_nhan, cac_ma_giao_dich,
                        ma_giao_dich_ngan_hang, phuong_thuc_thanh_toan,
                        trang_thai_thanh_toan, trang_thai_don_hang
                 FROM lnkt_don_hang
                 WHERE ma_don_hang = ?
                 FOR UPDATE"
            );

            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                throw new RuntimeException('Don hang khong ton tai.');
            }

            if (($order['trang_thai_don_hang'] ?? '') === 'da_huy') {
                throw new RuntimeException('Don hang da bi huy.');
            }

            if (($order['phuong_thuc_thanh_toan'] ?? '') !== 'vietqr') {
                throw new RuntimeException('Don hang khong su dung VietQR.');
            }

            $processedIds = json_decode(
                $order['cac_ma_giao_dich'] ?? '[]',
                true
            );

            if (!is_array($processedIds)) {
                $processedIds = [];
            }
            $processedIds = array_values(array_map('strval', $processedIds));

            if (
                in_array($transactionId, $processedIds, true) ||
                ($bankReference !== '' && in_array($bankReference, $processedIds, true))
            ) {
                if ($startedTx && $this->db->inTransaction()) {
                    $this->db->commit();
                }
                return [
                    'success' => true,
                    'duplicate' => true,
                    'message' => 'Giao dich da duoc xu ly truoc do.'
                ];
            }

            if (($order['trang_thai_thanh_toan'] ?? '') === 'da_thanh_toan') {
                if ($startedTx && $this->db->inTransaction()) {
                    $this->db->commit();
                }
                return [
                    'success' => true,
                    'duplicate' => true,
                    'message' => 'Don hang da thanh toan du.'
                ];
            }

            $total = round((float)($order['tong_tien_thanh_toan'] ?? 0), 2);
            if ($total <= 0) {
                throw new RuntimeException('Tong tien don hang khong hop le.');
            }

            $received = round((float)($order['so_tien_da_nhan'] ?? 0) + $amount, 2);

            $processedIds[] = $transactionId;
            if ($bankReference !== '' && $bankReference !== $transactionId) {
                $processedIds[] = $bankReference;
            }

            $paymentStatus = $received >= $total
                ? 'da_thanh_toan'
                : 'cho_chuyen_khoan';

            $firstReference = $order['ma_giao_dich_ngan_hang']
                ?: ($bankReference !== '' ? $bankReference : null);

            $update = $this->db->prepare(
                "UPDATE lnkt_don_hang
                 SET so_tien_da_nhan = ?,
                     cac_ma_giao_dich = ?,
                     ma_giao_dich_ngan_hang = ?,
                     trang_thai_thanh_toan = ?,
                     thoi_gian_thanh_toan = CASE
                         WHEN ? = 'da_thanh_toan' THEN NOW()
                         ELSE thoi_gian_thanh_toan
                     END
                 WHERE ma_don_hang = ?"
            );

            $update->execute([
                $received,
                json_encode($processedIds, JSON_UNESCAPED_UNICODE),
                $firstReference,
                $paymentStatus,
                $paymentStatus,
                $orderId
            ]);

            if ($startedTx && $this->db->inTransaction()) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'duplicate' => false,
                'order_id' => $orderId,
                'received' => $received,
                'total' => $total,
                'payment_status' => $paymentStatus
            ];

        } catch (Throwable $e) {
            if ($startedTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }
}
