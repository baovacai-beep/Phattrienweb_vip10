-- Patch Task 4.2.1 / 4.7.1: Wrap sp_lnkt_cap_nhat_trang_thai_don_hang in an ACID transaction
-- with row-level FOR UPDATE locking before checking/updating status, restoring stock, or awarding points.
-- Apply inside sp_lnkt_cap_nhat_trang_thai_don_hang (after DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END; and START TRANSACTION;):

SELECT `trang_thai_don_hang`, `ma_nguoi_dung`, `tong_tien_thanh_toan`
INTO v_trang_thai_cu, v_ma_nguoi_dung, v_tong_tien
FROM `lnkt_don_hang`
WHERE `ma_don_hang` = p_ma_don_hang
FOR UPDATE;