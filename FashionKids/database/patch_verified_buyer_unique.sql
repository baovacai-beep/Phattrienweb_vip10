ALTER TABLE tgb_danh_gia_san_pham
ADD UNIQUE KEY uq_review_order_product_user
(ma_don_hang, ma_san_pham, ma_nguoi_dung);
