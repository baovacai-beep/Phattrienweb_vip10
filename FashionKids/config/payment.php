<?php
/**
 * Cấu hình Thanh toán VietQR MB Bank & Đối soát giao dịch Casso API v2 (config/payment.php)
 */

require_once __DIR__ . '/../core/Env.php';
Env::load(__DIR__ . '/../.env');

if (!defined('VIETQR_BANK_ID'))                define('VIETQR_BANK_ID', Env::get('VIETQR_BANK_ID', 'MB'));
if (!defined('VIETQR_BANK_NAME'))              define('VIETQR_BANK_NAME', Env::get('VIETQR_BANK_NAME', 'MB Bank'));
if (!defined('VIETQR_BANK_BIN'))               define('VIETQR_BANK_BIN', Env::get('VIETQR_BANK_BIN', '970422'));
if (!defined('VIETQR_ACCOUNT_NO'))             define('VIETQR_ACCOUNT_NO', Env::get('VIETQR_ACCOUNT_NO', '0913672861'));
if (!defined('VIETQR_ACCOUNT_NAME'))           define('VIETQR_ACCOUNT_NAME', Env::get('VIETQR_ACCOUNT_NAME', 'HO GIA BAO'));
if (!defined('VIETQR_TEMPLATE'))               define('VIETQR_TEMPLATE', 'compact2');
if (!defined('VIETQR_TRANSFER_PREFIX'))        define('VIETQR_TRANSFER_PREFIX', 'FK');
if (!defined('VIETQR_PAYMENT_TTL_HOURS'))      define('VIETQR_PAYMENT_TTL_HOURS', 24);
if (!defined('VIETQR_PAYMENT_TTL_SECONDS'))    define('VIETQR_PAYMENT_TTL_SECONDS', VIETQR_PAYMENT_TTL_HOURS * 3600);

// API Key Casso v2 & Webhook Secret đọc từ .env (không hardcode secret trong mã nguồn)
if (!defined('CASSO_API_KEY')) {
    define('CASSO_API_KEY', Env::get('CASSO_API_KEY', ''));
}
if (!defined('CASSO_API_BASE'))                define('CASSO_API_BASE', 'https://oauth.casso.vn/v2');
if (!defined('CASSO_SYNC_COOLDOWN_SEC'))       define('CASSO_SYNC_COOLDOWN_SEC', 15);
if (!defined('CASSO_MANUAL_SYNC_COOLDOWN_SEC'))define('CASSO_MANUAL_SYNC_COOLDOWN_SEC', 8);
if (!defined('CASSO_POLL_CACHE_TTL_SEC'))      define('CASSO_POLL_CACHE_TTL_SEC', 4);
if (!defined('CASSO_WEBHOOK_SECRET'))          define('CASSO_WEBHOOK_SECRET', Env::get('CASSO_WEBHOOK_SECRET', ''));
