<?php
/**
 * Cấu hình ứng dụng chung (config/app.php)
 * Tự động nhận diện đường dẫn gốc (APP_BASE_URL) cho cả:
 *  - XAMPP Local/LAN (/FashionKids)
 *  - InfinityFree Hosting khi giải nén trực tiếp vào /htdocs/ ('')
 */

if (!defined('APP_BASE_URL')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $httpHost   = $_SERVER['HTTP_HOST'] ?? '';
    $isRootHost = (
        !empty($httpHost) && (
            strpos($httpHost, 'infinityfree.com') !== false ||
            strpos($httpHost, 'infinityfreeapp.com') !== false ||
            strpos($httpHost, 'free.nf') !== false ||
            strpos($httpHost, 'great-site.net') !== false ||
            strpos($httpHost, 'epizy.com') !== false ||
            strpos($httpHost, 'rf.gd') !== false ||
            strpos($httpHost, 'kesug.com') !== false
        ) && strpos($scriptName, '/FashionKids/') === false
    );
    if ($isRootHost || ($scriptName !== '' && dirname($scriptName) === '/')) {
        define('APP_BASE_URL', '');
    } else {
        define('APP_BASE_URL', '/FashionKids');
    }
}
if (!defined('APP_ENDPOINT'))   define('APP_ENDPOINT', (APP_BASE_URL !== '' ? APP_BASE_URL : '') . '/index.php');

require_once __DIR__ . '/../core/Env.php';
Env::load(__DIR__ . '/../.env');

/**
 * Chế độ DEMO cho OTP:
 *  - false (mặc định bảo mật): KHÔNG bao giờ lộ mã OTP ra trình duyệt.
 *  - true  (chỉ bật trong .env khi demo local offline nếu được phép).
 */
if (!defined('OTP_DEMO_MODE')) {
    define('OTP_DEMO_MODE', strtolower(Env::get('OTP_DEMO_MODE', 'false')) === 'true');
}
if (!defined('OTP_TTL'))            define('OTP_TTL', 300);          // Mã OTP có hiệu lực 5 phút
if (!defined('OTP_RESEND_COOLDOWN'))define('OTP_RESEND_COOLDOWN', 60); // Cho phép gửi lại sau 60 giây
if (!defined('OTP_MAX_ATTEMPTS'))   define('OTP_MAX_ATTEMPTS', 5);   // Nhập sai tối đa 5 lần
if (!defined('OTP_VERIFIED_TTL'))   define('OTP_VERIFIED_TTL', 1800);// Email đã xác thực có hiệu lực 30 phút để hoàn tất đăng ký

// Cấu hình máy chủ gửi thư Gmail SMTP đọc từ biến môi trường .env (không hardcode mật khẩu)
if (!defined('SMTP_HOST'))          define('SMTP_HOST', Env::get('SMTP_HOST', 'smtp.gmail.com'));
if (!defined('SMTP_PORT'))          define('SMTP_PORT', (int)Env::get('SMTP_PORT', '587'));
if (!defined('SMTP_USER'))          define('SMTP_USER', Env::get('SMTP_USER', ''));
if (!defined('SMTP_PASS'))          define('SMTP_PASS', Env::get('SMTP_PASS', ''));
if (!defined('SMTP_FROM_NAME'))     define('SMTP_FROM_NAME', Env::get('SMTP_FROM_NAME', 'FashionKids Support'));

// Chống dò mật khẩu: khóa tạm sau 5 lần sai liên tiếp trong 900 giây (15 phút)
if (!defined('LOGIN_MAX_FAILS'))    define('LOGIN_MAX_FAILS', 5);
if (!defined('LOGIN_LOCK_SECONDS')) define('LOGIN_LOCK_SECONDS', 900);

// Đồng bộ múi giờ Việt Nam cho toàn bộ View/Controller/Casso Timestamp
if (function_exists('date_default_timezone_set')) {
    @date_default_timezone_set('Asia/Ho_Chi_Minh');
}

require_once __DIR__ . '/integrations.php';
require_once __DIR__ . '/payment.php';
