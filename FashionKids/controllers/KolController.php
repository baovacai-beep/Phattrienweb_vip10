<?php
require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Csrf.php';

class KolController extends Controller
{
    private function respond(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function db(): PDO
    {
        return Database::getInstance();
    }

    private function currentUser(): array
    {
        return $_SESSION['user'] ?? [];
    }

    private function requireStaff(bool $json = true): int
    {
        $user = $this->currentUser();
        $role = $user['vai_tro'] ?? ($_SESSION['role'] ?? '');
        $id = (int)($user['ma_nguoi_dung'] ?? ($_SESSION['user_id'] ?? 0));

        if (!in_array($role, ['nhan_vien', 'quan_tri'], true) || $id <= 0) {
            if ($json) $this->respond(['success' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
            http_response_code(403);
            exit('Bạn không có quyền truy cập.');
        }
        return $id;
    }

    public function submit(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['success' => false, 'message' => 'Phương thức không hợp lệ.'], 405);
        }
        if (!Csrf::validate()) {
            $this->respond(['success' => false, 'message' => 'Phiên gửi biểu mẫu không hợp lệ. Vui lòng tải lại trang.'], 419);
        }

        $baby = trim($_POST['baby_name'] ?? '');
        $birth = trim($_POST['birth_date'] ?? '');
        $height = filter_var($_POST['height_cm'] ?? null, FILTER_VALIDATE_FLOAT);
        $weight = filter_var($_POST['weight_kg'] ?? null, FILTER_VALIDATE_FLOAT);
        $gender = $_POST['gender'] ?? '';
        $talents = trim($_POST['talents'] ?? '');
        $guardian = trim($_POST['guardian_name'] ?? '');
        $phone = trim($_POST['guardian_phone'] ?? '');
        $email = trim($_POST['guardian_email'] ?? ($_POST['parent_email'] ?? ''));

        $date = DateTime::createFromFormat('Y-m-d', $birth);
        $today = new DateTimeImmutable('today');
        $minBirth = $today->modify('-18 years');
        if ($baby === '' || mb_strlen($baby) > 100 ||
            !$date || $date->format('Y-m-d') !== $birth ||
            $date > $today || $date < $minBirth ||
            !$height || $height < 40 || $height > 160 ||
            !$weight || $weight < 2 || $weight > 60 ||
            !in_array($gender, ['girl', 'boy', 'be_gai', 'be_trai'], true) ||
            $guardian === '' || mb_strlen($guardian) > 100 ||
            !preg_match('/^[0-9+\s().-]{8,20}$/', $phone) ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            mb_strlen($email) > 100) {
            $this->respond(['success' => false, 'message' => 'Vui lòng kiểm tra lại thông tin bé và thông tin phụ huynh. Email phụ huynh là bắt buộc.'], 422);
        }

        if (!isset($_POST['guardian_consent']) || $_POST['guardian_consent'] !== '1') {
            $this->respond(['success' => false, 'message' => 'Vui lòng xác nhận đồng ý của người giám hộ.'], 422);
        }

        $files = $_FILES['kol_photos'] ?? null;
        if (!$files || !isset($files['name']) || !is_array($files['name'])) {
            $this->respond(['success' => false, 'message' => 'Vui lòng tải lên từ 2 đến 5 ảnh thật của bé.'], 422);
        }

        $validIndexes = [];
        foreach ($files['name'] as $i => $name) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $validIndexes[] = $i;
            }
        }
        if (count($validIndexes) < 2 || count($validIndexes) > 5) {
            $this->respond(['success' => false, 'message' => 'Hồ sơ cần từ 2 đến 5 ảnh.'], 422);
        }

        $uploadDir = dirname(__DIR__) . '/public/uploads/casting';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            $this->respond(['success' => false, 'message' => 'Không thể tạo thư mục lưu ảnh.'], 500);
        }

        $saved = [];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

        try {
            foreach ($validIndexes as $i) {
                $error = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                $tmp = $files['tmp_name'][$i] ?? '';
                $size = (int)($files['size'][$i] ?? 0);

                if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                    throw new RuntimeException('Ảnh tải lên vượt quá dung lượng tối đa cho phép (5MB/ảnh).');
                }
                if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || $size <= 0 || $size > 5 * 1024 * 1024) {
                    throw new RuntimeException('Ảnh tải lên bị lỗi hoặc vượt quá giới hạn 5MB/ảnh.');
                }

                $mime = $finfo->file($tmp);
                if (!isset($allowed[$mime]) || @getimagesize($tmp) === false) {
                    throw new RuntimeException('Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP hợp lệ.');
                }

                $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                if (!move_uploaded_file($tmp, $uploadDir . '/' . $filename)) {
                    throw new RuntimeException('Không thể lưu ảnh lên máy chủ.');
                }
                $saved[] = 'uploads/casting/' . $filename;
            }

            $user = $this->currentUser();
            $userId = (int)($user['ma_nguoi_dung'] ?? 0);
            $genderDb = in_array($gender, ['girl', 'be_gai'], true) ? 'be_gai' : 'be_trai';

            $sql = "INSERT INTO lnkt_dang_ky_kol_nhi
                (ma_nguoi_dung, ho_ten_phu_huynh, so_dien_thoai, thu_dien_tu,
                 ho_ten_be, ngay_sinh_be, gioi_tinh_be, chieu_cao_be,
                 can_nang_be, danh_sach_anh, nang_khieu_kinh_nghiem)
                VALUES (:uid, :guardian, :phone, :email, :baby, :birth,
                        :gender, :height, :weight, :photos, :talents)";
            $stmt = $this->db()->prepare($sql);
            $stmt->execute([
                ':uid' => $userId > 0 ? $userId : null,
                ':guardian' => $guardian,
                ':phone' => $phone,
                ':email' => $email,
                ':baby' => $baby,
                ':birth' => $birth,
                ':gender' => $genderDb,
                ':height' => $height,
                ':weight' => $weight,
                ':photos' => json_encode($saved, JSON_UNESCAPED_UNICODE),
                ':talents' => $talents !== '' ? $talents : null
            ]);

            $this->respond([
                'success' => true,
                'message' => 'Hồ sơ Casting KOL Nhí đã được gửi thành công.',
                'application_id' => (int)$this->db()->lastInsertId()
            ]);
        } catch (Throwable $e) {
            foreach ($saved as $path) {
                $full = dirname(__DIR__) . '/public/' . $path;
                if (is_file($full)) @unlink($full);
            }
            error_log('[KOL submit] ' . $e->getMessage());
            $this->respond(['success' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Không thể lưu hồ sơ lúc này. Vui lòng thử lại.'], 500);
        }
    }

    public function staffReview(): void
    {
        $this->requireStaff(false);
        $stmt = $this->db()->query(
            "SELECT ma_ho_so, ho_ten_phu_huynh, so_dien_thoai, thu_dien_tu,
                    ho_ten_be, ngay_sinh_be, gioi_tinh_be, chieu_cao_be,
                    can_nang_be, danh_sach_anh, nang_khieu_kinh_nghiem,
                    trang_thai_duyet, ngay_nop_ho_so
             FROM lnkt_dang_ky_kol_nhi ORDER BY ngay_nop_ho_so DESC"
        );
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $csrfToken = Csrf::token();
        $this->view('pages/staff-casting-review', compact('applications', 'csrfToken'));
    }

    public function updateStatus(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['success' => false, 'message' => 'Phương thức không hợp lệ.'], 405);
        }
        $staffId = $this->requireStaff(true);
        if (!Csrf::validate()) {
            $this->respond(['success' => false, 'message' => 'CSRF không hợp lệ. Vui lòng tải lại trang.'], 419);
        }

        $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);
        $status = $_POST['status'] ?? '';
        $allowed = ['moi_phong_van', 'trung_tuyen', 'tu_choi'];

        if (!$applicationId || $applicationId <= 0 || !in_array($status, $allowed, true)) {
            $this->respond(['success' => false, 'message' => 'Thông tin xét duyệt không hợp lệ.'], 422);
        }

        try {
            $checkStmt = $this->db()->prepare('SELECT trang_thai_duyet FROM lnkt_dang_ky_kol_nhi WHERE ma_ho_so = ? LIMIT 1');
            $checkStmt->execute([$applicationId]);
            $currentStatus = $checkStmt->fetchColumn();
            $checkStmt->closeCursor();

            if ($currentStatus === false) {
                $this->respond(['success' => false, 'message' => 'Không tìm thấy hồ sơ ứng tuyển KOL Nhí.'], 404);
            }
            if (in_array((string)$currentStatus, ['trung_tuyen', 'tu_choi'], true)) {
                $this->respond(['success' => false, 'message' => 'Hồ sơ đã có kết quả xét duyệt cuối cùng, không thể thay đổi.'], 400);
            }

            $stmt = $this->db()->prepare('CALL sp_lnkt_xet_duyet_kol_nhi(?, ?, ?)');
            $stmt->execute([$applicationId, $staffId, $status]);
            $stmt->closeCursor();
            $this->respond(['success' => true, 'message' => 'Đã cập nhật trạng thái hồ sơ.']);
        } catch (Throwable $e) {
            error_log('[KOL updateStatus] ' . $e->getMessage());
            $this->respond(['success' => false, 'message' => 'Không thể cập nhật hồ sơ. Kiểm tra quyền nhân viên và trạng thái hồ sơ.'], 400);
        }
    }

    public function form(): void
    {
        $this->view('pages/kol-casting');
    }
}

