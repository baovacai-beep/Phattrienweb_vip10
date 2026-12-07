<?php
/**
 * Lá»›p OrderController (controllers/OrderController.php)
 * Äiá»u phá»‘i Giá» hĂ ng, Checkout, vĂ  Äáº·t hĂ ng tá»± Ä‘á»™ng qua Stored Procedure (MH 05)
 */

require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../core/Csrf.php';
require_once __DIR__ . '/../models/OrderModel.php';
require_once __DIR__ . '/../models/ReviewModel.php';
require_once __DIR__ . '/../models/ProductModel.php';
require_once __DIR__ . '/../models/entities/ThanhToanVietQR.php';
require_once __DIR__ . '/../models/entities/ThanhToanCOD.php';

class OrderController extends Controller {
    private OrderModel $orderModel;
    private ProductModel $productModel;
    private ReviewModel $reviewModel;

    public function __construct() {
        $this->orderModel   = new OrderModel();
        $this->productModel = new ProductModel();
        $this->reviewModel = new ReviewModel();
    }

    /**
     * Hiá»ƒn thá»‹ mĂ n hĂ¬nh Checkout (MH 05)
     */
    public function checkout(): void {
        $productId = (int)($_GET['product_id'] ?? 101);
        $product   = $this->productModel->layChiTietSanPham($productId);

        $this->view('pages/checkout', [
            'page_title' => 'Giá» HĂ ng & Thanh ToĂ¡n ÄÆ¡n HĂ ng',
            'product'    => $product,
            'user'       => $_SESSION['user'] ?? null
        ]);
    }

    /**
     * Xá»­ lĂ½ ná»™p Ä‘Æ¡n hĂ ng qua Form POST truyá»n thá»‘ng
     */
    public function processCheckout(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php");
            exit;
        }

        $userId      = $_SESSION['user']['ma_nguoi_dung'] ?? null;
        $name        = trim($_POST['ten_nguoi_nhan'] ?? '');
        $phone       = trim($_POST['so_dien_thoai_nhan'] ?? '');
        $email       = trim($_POST['thu_dien_tu_nhan'] ?? '');
        $address     = trim($_POST['dia_chi_giao_hang'] ?? '');
        $province    = trim($_POST['tinh_thanh_pho'] ?? '');
        $district    = trim($_POST['quan_huyen'] ?? '');
        $productId   = (int)($_POST['ma_san_pham'] ?? 101);
        $size        = trim($_POST['kich_co_chon'] ?? 'Size 2 (2-3T)');
        $quantity    = (int)($_POST['so_luong'] ?? 1);
        $paymentType = strtolower(trim($_POST['phuong_thuc_thanh_toan'] ?? 'cod'));
        if (!in_array($paymentType, ['cod', 'vietqr'], true)) {
            $paymentType = 'cod';
        }
        $note = trim($_POST['ghi_chu'] ?? '');

        try {
            // 1. Gá»i Model cháº¡y Stored Procedure táº¡o Ä‘Æ¡n vĂ  trá»« kho
            $orderId = $this->orderModel->taoDonHangV3(
                $userId !== null ? (int)$userId : null,
                $name,
                $phone,
                $email,
                $address,
                $province,
                $district,
                [[
                    'product_id' => $productId,
                    'size'       => $size,
                    'quantity'   => $quantity
                ]],
                $paymentType,
                $note
            );

            $order = $this->orderModel->getOrderById($orderId);
            $totalAmount = (float)($order['tong_tien_thanh_toan'] ?? 0);
            if ($totalAmount <= 0) {
                throw new RuntimeException('Tong tien don hang khong hop le.');
            }

            // 2. á»¨ng dá»¥ng Abstraction: Xá»­ lĂ½ phÆ°Æ¡ng thá»©c thanh toĂ¡n tÆ°Æ¡ng á»©ng
            $paymentMethod = ($paymentType === 'vietqr') ? new ThanhToanVietQR() : new ThanhToanCOD();
            $paymentResult = $paymentMethod->thucHienThanhToan($orderId, $totalAmount);

            // 3. LÆ°u thĂ´ng tin Ä‘Æ¡n vá»«a táº¡o vĂ o session vĂ  chuyá»ƒn hÆ°á»›ng sang trang hoĂ n táº¥t
            $_SESSION['recent_order'] = [
                'order_id'       => $orderId,
                'payment_result' => $paymentResult
            ];

            header("Location: index.php?c=order&a=success");
            exit;
        } catch (Exception $e) {
            die("Lá»—i xá»­ lĂ½ Ä‘áº·t hĂ ng: " . htmlspecialchars($e->getMessage()));
        }
    }

    /**
     * MĂ n hĂ¬nh thĂ´ng bĂ¡o hoĂ n táº¥t vĂ  theo dĂµi tiáº¿n trĂ¬nh Ä‘Æ¡n hĂ ng (MH 06)
     */
    public function success(): void {
        $orderData = $_SESSION['recent_order'] ?? null;

        if (!$orderData || empty($orderData['order_id'])) {
            header("Location: index.php");
            exit;
        }

        $order = $this->orderModel->getOrderById((int)$orderData['order_id']);

        if (!$order) {
            header("Location: index.php");
            exit;
        }

        $orderData['order'] = $order;

        $this->view('pages/order-tracking', [
            'page_title' => 'Tra Cá»©u Váº­n ÄÆ¡n - ÄÆ¡n HĂ ng #' . $orderData['order_id'],
            'orderData' => $orderData
        ]);
    }
    /**
     * API AJAX Táº¡o Ä‘Æ¡n hĂ ng (dĂ nh cho client gá»­i JSON)
     */
    /**
     * API AJAX tao don hang bang Stored Procedure V3.
     */
    public function ajaxCreateOrder(): void {
        try {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true);

            if (!is_array($data)) {
                $data = $_POST;
            }

            $name = trim($data['receiver_name'] ?? $data['ten_nguoi_nhan'] ?? '');
            $phone = trim($data['receiver_phone'] ?? $data['so_dien_thoai_nhan'] ?? '');
            $email = trim($data['receiver_email'] ?? $data['thu_dien_tu_nhan'] ?? '');
            $address = trim($data['shipping_address'] ?? $data['dia_chi_giao_hang'] ?? '');
            $province = trim($data['province'] ?? $data['tinh_thanh_pho'] ?? '');
            $district = trim($data['district'] ?? $data['quan_huyen'] ?? '');
            $paymentType = strtolower(trim(
                $data['payment_type'] ??
                $data['paymentType'] ??
                $data['phuong_thuc_thanh_toan'] ??
                'cod'
            ));
            $note = trim($data['note'] ?? $data['ghi_chu'] ?? '');

            if ($name === '' || $phone === '' || $address === '' ||
                $province === '' || $district === '') {
                $this->jsonResponse([
                    'status' => 'error',
                    'message' => 'Vui long dien day du thong tin giao hang.'
                ], 400);
                return;
            }

            if (!in_array($paymentType, ['cod', 'vietqr'], true)) {
                $this->jsonResponse([
                    'status' => 'error',
                    'message' => 'Phuong thuc thanh toan khong hop le.'
                ], 400);
                return;
            }

            // Ho tro gio hang nhieu san pham va payload mot san pham cu.
            $items = $data['items'] ?? [];

            if (empty($items) && !empty($data['product_id'])) {
                $items = [[
                    'product_id' => $data['product_id'],
                    'size' => $data['size'] ?? '',
                    'quantity' => $data['quantity'] ?? 1
                ]];
            }

            if (!is_array($items) || count($items) === 0) {
                $this->jsonResponse([
                    'status' => 'error',
                    'message' => 'Gio hang dang trong.'
                ], 400);
                return;
            }

            $products = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Du lieu san pham khong hop le.');
                }

                $productId = (int)($item['product_id'] ?? 0);
                $size = trim($item['size'] ?? '');
                $quantity = (int)($item['quantity'] ?? 0);

                if ($productId <= 0 || $size === '' || $quantity <= 0) {
                    throw new InvalidArgumentException('Ma san pham, kich co hoac so luong khong hop le.');
                }

                $products[] = [
                    'product_id' => $productId,
                    'size' => $size,
                    'quantity' => $quantity
                ];
            }

            $userId = $_SESSION['user']['ma_nguoi_dung']
                ?? $_SESSION['user_id']
                ?? null;

            $orderId = $this->orderModel->taoDonHangV3(
                $userId !== null ? (int)$userId : null,
                $name,
                $phone,
                $email,
                $address,
                $province,
                $district,
                $products,
                $paymentType,
                $note
            );

            // Lay tong tien da tinh tu database, khong lay tu request.
            $order = $this->orderModel->getOrderById($orderId);

            if (!$order) {
                throw new RuntimeException('Khong tim thay don hang vua tao.');
            }

            $totalAmount = (float)($order['tong_tien_thanh_toan'] ?? 0);

            if ($totalAmount <= 0) {
                throw new RuntimeException('Tong tien don hang khong hop le.');
            }

            $paymentMethod = ($paymentType === 'vietqr')
                ? new ThanhToanVietQR()
                : new ThanhToanCOD();

            $paymentResult = $paymentMethod->thucHienThanhToan(
                $orderId,
                $totalAmount
            );

            $_SESSION['recent_order'] = [
                'order_id' => $orderId,
                'payment_result' => $paymentResult
            ];

            $this->jsonResponse([
                'status' => 'success',
                'order_id' => $orderId,
                'total_amount' => $totalAmount,
                'payment_type' => $paymentType,
                'payment_result' => $paymentResult,
                'message' => 'Tao don hang thanh cong.'
            ]);
        } catch (Throwable $e) {
            error_log('Loi ajaxCreateOrder V3: ' . $e->getMessage());

            $this->jsonResponse([
                'status' => 'error',
                'message' => 'Khong the tao don hang. Vui long kiem tra thong tin va thu lai.'
            ], 400);
        }
    }

public function ajaxSubmitReview(): void {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        $sessionUser = $_SESSION['user'] ?? [];
        $userId = (int)($sessionUser['ma_nguoi_dung'] ?? ($_SESSION['user_id'] ?? 0));
        $role   = (string)($sessionUser['vai_tro'] ?? ($_SESSION['role'] ?? ''));

        if ($userId <= 0) {
            $this->jsonResponse([
                'status' => 'error',
                'data' => null,
                'message' => 'Vui lòng đăng nhập tài khoản thành viên để gửi đánh giá sản phẩm!'
            ], 401);
        }
        if ($role !== 'khach_hang') {
            $this->jsonResponse([
                'status' => 'error',
                'data' => null,
                'message' => 'Chỉ tài khoản khách hàng mới có thể gửi đánh giá sản phẩm!'
            ], 403);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->jsonResponse(['status' => 'error', 'data' => null, 'message' => 'Phương thức không hợp lệ!'], 405);
        }
        if (!Csrf::validate()) {
            $this->jsonResponse(['status' => 'error', 'data' => null, 'message' => 'Phiên gửi biểu mẫu không hợp lệ. Vui lòng tải lại trang!'], 403);
        }

        if (!$this->reviewModel->hasConnection()) {
            $this->jsonResponse([
                'status' => 'error',
                'data' => null,
                'message' => 'Há»‡ thá»‘ng hiá»‡n khĂ´ng thá»ƒ káº¿t ná»‘i cÆ¡ sá»Ÿ dá»¯ liá»‡u. Vui lĂ²ng thá»­ láº¡i sau!'
            ], 503);
        }

        $data      = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $productId = (int)($data['product_id'] ?? 0);
        $rating    = (int)($data['rating_score'] ?? 5);
        $content   = trim((string)($data['review_content'] ?? ''));
        $orderId   = (int)($data['order_id'] ?? 0);
        $userName  = (string)($sessionUser['ho_va_ten'] ?? 'Phụ huynh thành viên');

        if ($productId <= 0) {
            $this->jsonResponse(['status' => 'error', 'data' => null, 'message' => 'KhĂ´ng xĂ¡c Ä‘á»‹nh Ä‘Æ°á»£c sáº£n pháº©m cáº§n Ä‘Ă¡nh giĂ¡.'], 422);
        }
        if ($rating < 1 || $rating > 5) {
            $this->jsonResponse(['status' => 'error', 'data' => null, 'message' => 'Vui lĂ²ng chá»n sá»‘ sao Ä‘Ă¡nh giĂ¡ tá»« 1 Ä‘áº¿n 5 sao.'], 422);
        }
        if (mb_strlen($content, 'UTF-8') < 5) {
            $this->jsonResponse(['status' => 'error', 'data' => null, 'message' => 'Vui lĂ²ng nháº­p cáº£m nháº­n tá»‘i thiá»ƒu 5 kĂ½ tá»± Ä‘á»ƒ chia sáº» cĂ¹ng cĂ¡c phá»¥ huynh khĂ¡c.'], 422);
        }

        if ($this->reviewModel->hasConnection()) {
            // Náº¿u client khĂ´ng truyá»n order_id (VD tá»« trang PDP), tá»± tĂ¬m Ä‘Æ¡n 'hoan_tat' há»£p lá»‡ cá»§a user cho sáº£n pháº©m nĂ y
            if ($orderId <= 0) {
                $elig = $this->reviewModel->kiemTraQuyenDanhGia($userId, $productId);
                if (!empty($elig['eligible_order_id'])) {
                    $orderId = (int)$elig['eligible_order_id'];
                } elseif (!empty($elig['already_reviewed'])) {
                    $this->jsonResponse([
                        'status'  => 'error',
                        'code'    => 400,
                        'data'    => null,
                        'message' => 'Báº¡n Ä‘Ă£ gá»­i Ä‘Ă¡nh giĂ¡ cho sáº£n pháº©m nĂ y trong Ä‘Æ¡n hĂ ng Ä‘Ă£ mua rá»“i!'
                    ], 400);
                } else {
                    $this->jsonResponse([
                        'status'  => 'error',
                        'code'    => 400,
                        'data'    => null,
                        'message' => 'Chá»‰ khĂ¡ch hĂ ng cĂ³ Ä‘Æ¡n hĂ ng Ä‘Ă£ HoĂ n táº¥t chá»©a sáº£n pháº©m nĂ y má»›i Ä‘Æ°á»£c phĂ©p gá»­i Ä‘Ă¡nh giĂ¡!'
                    ], 400);
                }
            }

            try {
                $this->reviewModel->guiDanhGiaSanPham($productId, $userId, $orderId, $rating, $content);
            } catch (RuntimeException $e) {
                $this->jsonResponse([
                    'status'  => 'error',
                    'code'    => 400,
                    'data'    => null,
                    'message' => $e->getMessage()
                ], 400);
            } catch (Throwable $e) {
                error_log('Loi ajaxSubmitReview: ' . $e->getMessage());
                $this->jsonResponse([
                    'status'  => 'error',
                    'code'    => 500,
                    'data'    => null,
                    'message' => 'Không thể lưu đánh giá lúc này. Vui lòng thử lại sau.'
                ], 500);
            }
        }

        $avgRating   = $this->reviewModel->tinhSaoTrungBinh($productId);
        $reviewCount = count($this->reviewModel->layDanhGiaTheoSanPham($productId));
        $buyerCount  = $this->reviewModel->demSoNguoiMua($productId);
        $newReview = [
            'id'          => time(),
            'product_id'  => $productId,
            'order_id'    => $orderId,
            'author_name' => $userName,
            'rating'      => $rating,
            'content'     => $content,
            'date'        => date('d/m/Y H:i'),
            'verified'    => true,
        ];

        $this->jsonResponse([
            'status'       => 'success',
            'code'         => 200,
            'message'      => 'Cáº£m Æ¡n ba máº¹ Ä‘Ă£ gá»­i Ä‘Ă¡nh giĂ¡ sáº£n pháº©m thĂ nh cĂ´ng!',
            'review'       => $newReview,
            'avg_rating'   => $avgRating,
            'review_count' => $reviewCount,
            'buyer_count'  => $buyerCount,
            'data'         => [
                'review'       => $newReview,
                'avg_rating'   => $avgRating,
                'review_count' => $reviewCount,
                'buyer_count'  => $buyerCount,
            ],
        ], 200);
    }

    /**
     * API AJAX Tiếp nhận đơn & Cập nhật tiến trình giao hàng (MH 10 - sp_lnkt_cap_nhat_trang_thai_don_hang)
     * URL: index.php?c=order&a=ajaxUpdateOrderStatus
     * RBAC: Chỉ Nhân viên vận hành (nhan_vien) và Quản trị viên (quan_tri)
     */
    public function ajaxUpdateOrderStatus(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ.'], 405);
        }

        $sessionUser = $_SESSION['user'] ?? [];
        $staffId = (int)($sessionUser['ma_nguoi_dung'] ?? ($_SESSION['user_id'] ?? 0));
        $role    = (string)($sessionUser['vai_tro'] ?? ($_SESSION['role'] ?? ''));

        if ($staffId <= 0 || !in_array($role, ['nhan_vien', 'quan_tri'], true)) {
            $this->jsonResponse(['status' => 'error', 'message' => 'Bạn không có quyền cập nhật trạng thái đơn hàng.'], 403);
        }

        if (!Csrf::validate()) {
            $this->jsonResponse(['status' => 'error', 'message' => 'CSRF token không hợp lệ hoặc đã hết hạn.'], 403);
        }

        $data      = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $orderId   = (int)($data['order_id'] ?? 0);
        $newStatus = trim((string)($data['new_status'] ?? $data['status'] ?? ''));
        $allowed   = ['cho_duyet', 'da_xac_nhan', 'dang_giao', 'hoan_tat', 'da_huy'];

        if ($orderId <= 0 || !in_array($newStatus, $allowed, true)) {
            $this->jsonResponse(['status' => 'error', 'message' => 'Mã đơn hàng hoặc trạng thái mới không hợp lệ.'], 422);
        }

        try {
            $this->orderModel->capNhatTrangThai($orderId, $staffId, $newStatus);
            $this->jsonResponse([
                'status'     => 'success',
                'order_id'   => $orderId,
                'new_status' => $newStatus,
                'message'    => 'Cập nhật trạng thái đơn hàng thành công.'
            ], 200);
        } catch (Throwable $e) {
            error_log('Loi ajaxUpdateOrderStatus: ' . $e->getMessage());
            $this->jsonResponse([
                'status'  => 'error',
                'message' => 'Không thể cập nhật trạng thái đơn hàng. Vui lòng kiểm tra trạng thái hiện tại.'
            ], 400);
        }
    }

}
