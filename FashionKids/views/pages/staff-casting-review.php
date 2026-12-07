<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$staffRole = $_SESSION['user']['vai_tro'] ?? ($_SESSION['role'] ?? '');
$staffId   = (int)($_SESSION['user']['ma_nguoi_dung'] ?? ($_SESSION['user_id'] ?? 0));
if (!isset($applications) || !in_array($staffRole, ['nhan_vien', 'quan_tri'], true) || $staffId <= 0) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập trang này.');
}
$page_title = 'Duyệt hồ sơ KOL Nhí / Casting';
require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../layouts/navbar.php';

$kolApplications = is_array($applications ?? null) ? $applications : [];
$kolToken = (string)($csrfToken ?? '');
$publicBase = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/\\') . '/public/';
$statusLabels = [
    'cho_duyet' => 'Chờ duyệt',
    'moi_phong_van' => 'Mời phỏng vấn',
    'trung_tuyen' => 'Trúng tuyển',
    'tu_choi' => 'Từ chối'
];
?>

<section class="casting-review-section py-4 bg-light">
  <div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
      <div>
        <h3 class="font-weight-bold text-dark mb-1">Duyệt hồ sơ KOL Nhí / Casting</h3>
        <p class="text-muted small mb-0">Danh sách hồ sơ được gửi từ biểu mẫu Casting KOL Nhí</p>
      </div>
      <span class="badge badge-primary p-2">
        Tổng hồ sơ: <?= count($kolApplications) ?>
      </span>
    </div>

    <input type="hidden" id="kolReviewCsrf" value="<?= htmlspecialchars($kolToken, ENT_QUOTES, 'UTF-8') ?>">

    <?php if (!$kolApplications): ?>
      <div class="alert alert-info">Hiện chưa có hồ sơ Casting nào.</div>
    <?php else: ?>
      <div class="row">
        <?php foreach ($kolApplications as $app): ?>
          <?php
            $photos = json_decode((string)($app['danh_sach_anh'] ?? '[]'), true);
            if (!is_array($photos)) $photos = [];
            $birth = new DateTime((string)$app['ngay_sinh_be']);
            $today = new DateTime();
            $age = $birth->diff($today);
            $ageText = $age->y . ' tuổi ' . $age->m . ' tháng';
            $status = (string)($app['trang_thai_duyet'] ?? 'cho_duyet');
            $statusText = $statusLabels[$status] ?? $status;
            $genderText = ($app['gioi_tinh_be'] ?? '') === 'be_gai' ? 'Bé gái' : 'Bé trai';
          ?>
          <div class="col-12 col-md-6 col-xl-4 mb-4" id="kol-card-<?= (int)$app['ma_ho_so'] ?>">
            <div class="card border-0 shadow-sm h-100">
              <?php if ($photos): ?>
                <div class="d-flex flex-wrap">
                  <?php foreach (array_slice($photos, 0, 3) as $photo): ?>
                    <?php
                      $photo = ltrim(str_replace(['..', '\\'], '', (string)$photo), '/');
                      $photoUrl = $publicBase . $photo;
                    ?>
                    <img src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>"
                         alt="Ảnh hồ sơ bé"
                         style="width:33.333%;height:170px;object-fit:cover"
                         onerror="this.style.display='none'">
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="bg-light text-muted text-center py-5">Không có ảnh</div>
              <?php endif; ?>

              <div class="card-body d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start mb-2">
                  <h5 class="font-weight-bold mb-0">
                    <?= htmlspecialchars($app['ho_ten_be'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                  </h5>
                  <span class="badge badge-secondary"><?= htmlspecialchars($ageText) ?></span>
                </div>

                <p class="small text-muted mb-2">
                  <?= htmlspecialchars($genderText) ?> ·
                  <?= htmlspecialchars($birth->format('d/m/Y')) ?>
                </p>

                <div class="small mb-2">
                  <div><strong>Chiều cao:</strong> <?= htmlspecialchars((string)$app['chieu_cao_be']) ?> cm</div>
                  <div><strong>Cân nặng:</strong> <?= htmlspecialchars((string)$app['can_nang_be']) ?> kg</div>
                  <div><strong>Phụ huynh:</strong> <?= htmlspecialchars($app['ho_ten_phu_huynh'] ?? '') ?></div>
                  <div><strong>Điện thoại:</strong> <?= htmlspecialchars($app['so_dien_thoai'] ?? '') ?></div>
                  <div><strong>Email:</strong> <?= htmlspecialchars($app['thu_dien_tu'] ?? '') ?></div>
                  <div><strong>Ngày nộp:</strong> <?= htmlspecialchars($app['ngay_nop_ho_so'] ?? '') ?></div>
                </div>

                <?php if (!empty($app['nang_khieu_kinh_nghiem'])): ?>
                  <p class="small text-secondary">
                    <strong>Năng khiếu / Kinh nghiệm:</strong><br>
                    <?= nl2br(htmlspecialchars($app['nang_khieu_kinh_nghiem'], ENT_QUOTES, 'UTF-8')) ?>
                  </p>
                <?php endif; ?>

                <div class="mt-auto pt-3 border-top">
                  <div class="mb-2 small">
                    Trạng thái:
                    <strong class="kol-status-text"><?= htmlspecialchars($statusText) ?></strong>
                  </div>
                  <div class="row no-gutters">
                    <div class="col-4 pr-1">
                      <button type="button" class="btn btn-success btn-sm btn-block kol-status-btn"
                        data-id="<?= (int)$app['ma_ho_so'] ?>" data-status="moi_phong_van"
                        <?= $status === 'tu_choi' || $status === 'trung_tuyen' ? 'disabled' : '' ?>>
                        Duyệt
                      </button>
                    </div>
                    <div class="col-4 px-1">
                      <button type="button" class="btn btn-info btn-sm btn-block kol-status-btn"
                        data-id="<?= (int)$app['ma_ho_so'] ?>" data-status="trung_tuyen"
                        <?= $status === 'tu_choi' ? 'disabled' : '' ?>>
                        Studio
                      </button>
                    </div>
                    <div class="col-4 pl-1">
                      <button type="button" class="btn btn-outline-danger btn-sm btn-block kol-status-btn"
                        data-id="<?= (int)$app['ma_ho_so'] ?>" data-status="tu_choi"
                        <?= $status === 'tu_choi' || $status === 'trung_tuyen' ? 'disabled' : '' ?>>
                        Loại
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<script>
document.addEventListener('click', async function (event) {
    const button = event.target.closest('.kol-status-btn');
    if (!button || button.disabled) return;

    const labels = {
        moi_phong_van: 'Mời phỏng vấn',
        trung_tuyen: 'Trúng tuyển',
        tu_choi: 'Từ chối'
    };

    if (!confirm('Xác nhận cập nhật hồ sơ này thành "' + labels[button.dataset.status] + '"?')) return;

    const card = button.closest('[id^="kol-card-"]');
    const formData = new FormData();
    formData.append('application_id', button.dataset.id);
    formData.append('status', button.dataset.status);
    formData.append('csrf_token', document.getElementById('kolReviewCsrf').value);

    const buttons = card.querySelectorAll('.kol-status-btn');
    buttons.forEach(item => item.disabled = true);

    try {
        const response = await fetch('index.php?c=kol&a=updateStatus', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Không thể cập nhật hồ sơ.');
        }

        card.querySelector('.kol-status-text').textContent = labels[button.dataset.status];

        if (button.dataset.status === 'tu_choi' || button.dataset.status === 'trung_tuyen') {
            buttons.forEach(item => item.disabled = true);
        } else {
            buttons.forEach(item => {
                item.disabled = item.dataset.status === 'moi_phong_van';
            });
        }
        alert(result.message);
    } catch (error) {
        alert(error.message || 'Có lỗi xảy ra khi cập nhật.');
        buttons.forEach(item => item.disabled = false);
    }
});
</script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
