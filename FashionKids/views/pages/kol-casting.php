<?php
require_once __DIR__ . '/../../core/Csrf.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$kolCsrfToken = Csrf::token();
?>
<?php
$page_title = "Cá»•ng Tuyá»ƒn Chá»n SiĂªu Sao NhĂ­ KOL (MH 16)";
require_once __DIR__ . "/../layouts/header.php";
require_once __DIR__ . "/../layouts/navbar.php";

// Danh sĂ¡ch cĂ¡c há»“ sÆ¡ gÆ°Æ¡ng máº·t KOL nhĂ­ ná»•i báº­t
$lnkt_kol_stars = [
    [
        'name'   => 'BĂ© Nguyá»…n Báº£o An (Sá»¯a)',
        'age'    => '3 tuá»•i 4 thĂ¡ng',
        'spec'   => 'Cao 96 cm â€¢ Náº·ng 14.5 kg',
        'talent' => 'Táº¡o dĂ¡ng Lookbook, Biá»ƒu cáº£m tá»± nhiĂªn trÆ°á»›c á»‘ng kĂ­nh',
        'badge'  => 'QuĂ¡n QuĂ¢n MĂ¹a XuĂ¢n',
        'icon'   => 'fa-crown text-warning'
    ],
    [
        'name'   => 'BĂ© Tráº§n Minh KhĂ´i (BÆ¡)',
        'age'    => '4 tuá»•i 2 thĂ¡ng',
        'spec'   => 'Cao 104 cm â€¢ Náº·ng 16.8 kg',
        'talent' => 'Catwalk nÄƒng Ä‘á»™ng, Nháº£y hiá»‡n Ä‘áº¡i thiáº¿u nhi',
        'badge'  => 'GÆ°Æ¡ng Máº·t áº¤n TÆ°á»£ng',
        'icon'   => 'fa-star text-peach'
    ],
    [
        'name'   => 'BĂ© LĂª HĂ  My (BĂ´ng)',
        'age'    => '2 tuá»•i 6 thĂ¡ng',
        'spec'   => 'Cao 89 cm â€¢ Náº·ng 12.8 kg',
        'talent' => 'CÆ°á»i tá»a náº¯ng, Phá»‘i Ä‘á»“ VĂ¡y cĂ´ng chĂºa sá»£i tre',
        'badge'  => 'ThiĂªn Tháº§n Sá»£i Tre',
        'icon'   => 'fa-heart text-danger'
    ]
];
?>

<div class="container my-4 my-md-5" id="lnkt_kol_casting_section">
    <!-- Banner Giá»›i Thiá»‡u Cá»•ng Casting KOL NhĂ­ (MH 16) -->
    <div class="lnkt-hero-slide lnkt-slide-kol p-4 p-md-5 mb-5 shadow-sm rounded-lg">
        <div class="row align-items-center">
            <div class="col-12 col-lg-8 mb-3 mb-lg-0">
                <span class="badge badge-gold px-3 py-2 rounded-pill mb-2 shadow-sm">
                    <i class="fa-solid fa-crown mr-1"></i>Chiáº¿n Dá»‹ch Tuyá»ƒn Chá»n Äáº¡i Sá»© ThÆ°Æ¡ng Hiá»‡u NhĂ­ 2026 (MH 16)
                </span>
                <h2 class="font-weight-bold text-slate mb-2">
                    Cá»•ng Casting <span class="text-peach">SiĂªu Sao NhĂ­ KOL</span> FashionKids
                </h2>
                <p class="text-muted-custom mb-0">
                    TĂ¬m kiáº¿m nhá»¯ng gÆ°Æ¡ng máº·t thiĂªn tháº§n nhĂ­ tá»« 0 - 6 tuá»•i Ä‘á»“ng hĂ nh cĂ¹ng Bá»™ SÆ°u Táº­p Váº£i Sá»£i Tre MĂ¹a HĂ¨ 2026. Nháº­n ngay tháº» VIP Kim CÆ°Æ¡ng vĂ  há»c bá»•ng tĂ i nÄƒng nhĂ­.
                </p>
            </div>
            <div class="col-12 col-lg-4 text-lg-right">
                <a href="/FashionKids/views/pages/home.php" class="btn btn-light border rounded-pill px-4 py-2 font-weight-bold text-slate shadow-sm">
                    <i class="fa-solid fa-arrow-left mr-1 text-peach"></i> Vá» Trang Chá»§ (MH 01)
                </a>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- ================================================================
             Cá»˜T TRĂI (7 Cá»˜T): BIá»‚U MáºªU Ná»˜P Há»’ SÆ  CASTING DĂ€NH CHO BĂ‰
             ================================================================ -->
        <div class="col-12 col-lg-7 mb-4">
            <div class="card card-pastel shadow-sm">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="font-weight-bold text-slate mb-0">
                            <i class="fa-solid fa-id-card-clip text-peach mr-2"></i>Biá»ƒu Máº«u ÄÄƒng KĂ½ Há»“ SÆ¡ KOL NhĂ­
                        </h5>
                        <small class="text-muted-custom">Vui lĂ²ng Ä‘iá»n Ä‘áº§y Ä‘á»§ thĂ´ng sá»‘ cá»§a bĂ© vĂ  Ä‘Ă­nh kĂ¨m tá»« 2 Ä‘áº¿n 5 áº£nh</small>
                    </div>
                    <span class="badge badge-pill badge-mint px-3 py-1">Äang má»Ÿ nháº­n há»“ sÆ¡</span>
                </div>

                <div class="card-body p-4 pt-2">
                    <form id="lnkt_formKolCasting" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($kolCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <!-- 1. Há» tĂªn bĂ© & NgĂ y sinh (Tá»± Ä‘á»™ng tĂ­nh tuá»•i) -->
                        <div class="form-row">
                            <div class="form-group col-12 col-md-6">
                                <label class="small font-weight-bold text-slate" for="lnkt_kolBabyName">
                                    Há» vĂ  tĂªn cá»§a bĂ© (kĂ¨m biá»‡t danh) (<span class="text-danger">*</span>):
                                </label>
                                <input type="text" id="lnkt_kolBabyName" name="baby_name" class="form-control"
                                       placeholder="VD: Nguyá»…n Ngá»c Báº£o Sam (BĂ© Sam)" required>
                            </div>

                            <div class="form-group col-12 col-md-6">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="small font-weight-bold text-slate mb-0" for="lnkt_kolBirthDate">
                                        NgĂ y sinh cá»§a bĂ© (<span class="text-danger">*</span>):
                                    </label>
                                    <span id="lnkt_kolAutoAgeBadge" class="badge badge-pill badge-sky px-2 py-1">
                                        Tuá»•i tá»± Ä‘á»™ng: 2 tuá»•i 8 thĂ¡ng
                                    </span>
                                </div>
                                <input type="date" id="lnkt_kolBirthDate" name="birth_date" class="form-control"
                                       onchange="lnktCalculateBabyAge(this.value)" required>
                                <input type="hidden" id="lnkt_kolCalculatedAgeText" name="calculated_age" value="2 tuá»•i 8 thĂ¡ng">
                            </div>
                        </div>

                        <!-- 2. Chiá»u cao, CĂ¢n náº·ng & Giá»›i tĂ­nh -->
                        <div class="form-row">
                            <div class="form-group col-6 col-md-4">
                                <label class="small font-weight-bold text-slate" for="lnkt_kolHeight">
                                    Chiá»u cao (<strong>cm</strong>) (<span class="text-danger">*</span>):
                                </label>
                                <div class="input-group">
                                    <input type="number" id="lnkt_kolHeight" name="height_cm" class="form-control font-weight-bold"
                                           min="45" max="135" step="0.5" required>
                                    <div class="input-group-append">
                                        <span class="input-group-text bg-white small font-weight-bold text-peach">cm</span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group col-6 col-md-4">
                                <label class="small font-weight-bold text-slate" for="lnkt_kolWeight">
                                    CĂ¢n náº·ng (<strong>kg</strong>) (<span class="text-danger">*</span>):
                                </label>
                                <div class="input-group">
                                    <input type="number" id="lnkt_kolWeight" name="weight_kg" class="form-control font-weight-bold"
                                           min="3" max="35" step="0.1" required>
                                    <div class="input-group-append">
                                        <span class="input-group-text bg-white small font-weight-bold text-peach">kg</span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group col-12 col-md-4">
                                <label class="small font-weight-bold text-slate" for="lnkt_kolGender">
                                    Giá»›i tĂ­nh cá»§a bĂ©:
                                </label>
                                <select id="lnkt_kolGender" name="gender" class="custom-select form-control">
                                    <option value="girl" selected>BĂ© GĂ¡i</option>
                                    <option value="boy">BĂ© Trai</option>
                                </select>
                            </div>
                        </div>

                        <!-- 3. NÄƒng khiáº¿u ná»•i báº­t -->
                        <div class="form-group">
                            <label class="small font-weight-bold text-slate mb-1" for="lnkt_kolTalents">
                                NÄƒng khiáº¿u ná»•i báº­t &amp; Sá»Ÿ thĂ­ch cá»§a bĂ© (<span class="text-danger">*</span>):
                            </label>
                            <textarea id="lnkt_kolTalents" name="talents" rows="2" class="form-control mb-2"
                                      placeholder="MĂ´ táº£ nÄƒng khiáº¿u: táº¡o dĂ¡ng trÆ°á»›c á»‘ng kĂ­nh, biá»ƒu diá»…n catwalk, nháº£y mĂºa, cÆ°á»i tÆ°Æ¡i..." required>Tá»± tin táº¡o dĂ¡ng trÆ°á»›c á»‘ng kĂ­nh, thĂ­ch máº·c Ä‘áº§m cĂ´ng chĂºa sá»£i tre vĂ  nháº£y theo nháº¡c thiáº¿u nhi.</textarea>
                            <div class="d-flex flex-wrap">
                                <button type="button" onclick="lnktAppendKolTalent('Tá»± tin táº¡o dĂ¡ng chá»¥p Lookbook')"
                                        class="btn btn-light btn-sm border rounded-pill mr-1 mb-1 py-0 px-2 small text-slate">
                                    + Táº¡o dĂ¡ng Lookbook
                                </button>
                                <button type="button" onclick="lnktAppendKolTalent('Biá»ƒu diá»…n Catwalk nhĂ­')"
                                        class="btn btn-light btn-sm border rounded-pill mr-1 mb-1 py-0 px-2 small text-slate">
                                    + Catwalk nhĂ­
                                </button>
                                <button type="button" onclick="lnktAppendKolTalent('Quay video TikTok/Reels tá»± nhiĂªn')"
                                        class="btn btn-light btn-sm border rounded-pill mb-1 py-0 px-2 small text-slate">
                                    + Quay TikTok/Reels
                                </button>
                            </div>
                        </div>

                        <!-- 4. ThĂ´ng tin phá»¥ huynh / NgÆ°á»i giĂ¡m há»™ -->
                        <div class="form-row">
                            <div class="form-group col-12 col-md-6">
                                <label class="small font-weight-bold text-slate" for="lnkt_kolParentName">
                                    Há» tĂªn Phá»¥ huynh / NgÆ°á»i giĂ¡m há»™ (<span class="text-danger">*</span>):
                                </label>
                                <input type="text" id="lnkt_kolParentName" name="guardian_name" class="form-control"
                                       required>
                            </div>
                            <div class="form-group col-12 col-md-6">
                                <label class="small font-weight-bold text-slate" for="lnkt_kolParentPhone">
                                    Sá»‘ Ä‘iá»‡n thoáº¡i liĂªn há»‡ (<span class="text-danger">*</span>):
                                </label>
                                <input type="tel" id="lnkt_kolParentPhone" name="guardian_phone" class="form-control"
                                       required>
                            </div>
                            <div class="form-group col-12">
                                <label class="small font-weight-bold text-slate" for="lnkt_guardianEmail">
                                    Email phụ huynh / Người giám hộ (<span class="text-danger">*</span>):
                                </label>
                                <input type="email" id="lnkt_guardianEmail" name="guardian_email" class="form-control"
                                       placeholder="VD: phuhuynh@example.com" required>
                            </div>
                        </div>

                        <!-- 5. Bá»˜ Táº¢I LĂN Tá»†P TIN MEDIA (Há»– TRá»¢ ÄĂNH KĂˆM Tá»ª 2 Äáº¾N 5 áº¢NH CHĂ‚N DUNG & TOĂ€N THĂ‚N) -->
                        <div class="form-group">
                            <div class="d-flex flex-wrap justify-content-between align-items-center mb-1">
                                <label class="small font-weight-bold text-slate mb-0">
                                    Bá»™ áº£nh Media á»©ng tuyá»ƒn (Tá»« <strong>2 Ä‘áº¿n 5 áº£nh</strong> chĂ¢n dung &amp; toĂ n thĂ¢n) (<span class="text-danger">*</span>):
                                </label>
                                
                            </div>

                            <label for="lnkt_kolMediaInput" class="lbn-upload-dropzone w-100 mb-2">
                                <i class="fa-solid fa-camera-retro text-peach h2 mb-2 d-block"></i>
                                <span id="lnkt_kolMediaStatusTitle" class="small font-weight-bold text-slate d-block">
                                    Nháº¥n Ä‘á»ƒ chá»n tá»« 2 Ä‘áº¿n 5 áº£nh chĂ¢n dung &amp; toĂ n thĂ¢n cá»§a bĂ© (JPG, PNG, WEBP)
                                </span>
                                <small class="text-muted-custom">Há»— trá»£ chá»n nhiá»u tá»‡p cĂ¹ng lĂºc (Giá»¯ phĂ­m Ctrl hoáº·c Shift khi chá»n áº£nh)</small>
                            </label>
                            <input type="file" id="lnkt_kolMediaInput" name="kol_photos[]" class="d-none"
                                   accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" multiple onchange="lnktHandleKolMediaUpload(this.files)">

                            <!-- Khung hiá»ƒn thá»‹ danh sĂ¡ch tá»« 2 Ä‘áº¿n 5 áº£nh Ä‘Ă£ chá»n -->
                            <div id="lnkt_kolMediaPreviewList" class="row mx-n1 mt-2"></div>
                            <input type="hidden" id="lnkt_kolPhotoCount" value="0">
                        </div>

                        <!-- 6. CHECKBOX XĂC NHáº¬N CAM Káº¾T Tá»ª NGÆ¯á»œI GIĂM Há»˜ Há»¢P PHĂP -->
                        <div class="form-group p-3 rounded bg-milk-cream border mb-4">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="lnkt_guardianConsentCheck" name="guardian_consent" value="1" required>
                                <label class="custom-control-label small font-weight-bold text-slate" for="lnkt_guardianConsentCheck">
                                    TĂ´i xĂ¡c nháº­n lĂ  <strong>ngÆ°á»i giĂ¡m há»™ há»£p phĂ¡p</strong> cá»§a bĂ© vĂ  Ä‘á»“ng Ă½ cho phĂ©p FashionKids sá»­ dá»¥ng hĂ¬nh áº£nh Ä‘Ă­nh kĂ¨m Ä‘á»ƒ xĂ©t duyá»‡t Casting &amp; truyá»n thĂ´ng chiáº¿n dá»‹ch MĂ¹a HĂ¨ 2026. (<span class="text-danger">*</span>)
                                </label>
                            </div>
                        </div>

                        <button type="submit" id="lnkt_btnSubmitKolCasting" class="btn btn-pastel-primary btn-block font-weight-bold py-3 shadow">
                            <i class="fa-solid fa-paper-plane mr-2"></i>Ná»™p Há»“ SÆ¡ á»¨ng Tuyá»ƒn KOL NhĂ­ Ngay
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ================================================================
             Cá»˜T PHáº¢I (5 Cá»˜T): Äáº¶C QUYá»€N Äáº I Sá»¨ NHĂ & GÆ¯Æ NG Máº¶T TIĂU BIá»‚U
             ================================================================ -->
        <div class="col-12 col-lg-5">
            <!-- Äáº·c quyá»n KOL NhĂ­ -->
            <div class="card card-pastel p-4 shadow-sm mb-4">
                <h5 class="font-weight-bold text-slate mb-3">
                    <i class="fa-solid fa-gift text-peach mr-2"></i>Äáº·c Quyá»n Khi Trá»Ÿ ThĂ nh KOL NhĂ­
                </h5>
                <ul class="list-unstyled small mb-0">
                    <li class="mb-3 d-flex align-items-start">
                        <span class="badge badge-mint p-2 rounded-circle mr-3"><i class="fa-solid fa-check"></i></span>
                        <div>
                            <strong class="text-slate d-block">TĂ i trá»£ trang phá»¥c sá»£i tre 1 nÄƒm</strong>
                            <span class="text-muted-custom">Nháº­n toĂ n bá»™ thiáº¿t káº¿ má»›i nháº¥t trá»‹ giĂ¡ 15.000.000 VNÄ.</span>
                        </div>
                    </li>
                    <li class="mb-3 d-flex align-items-start">
                        <span class="badge badge-gold p-2 rounded-circle mr-3"><i class="fa-solid fa-crown"></i></span>
                        <div>
                            <strong class="text-slate d-block">Äáº·c cĂ¡ch nĂ¢ng háº¡ng VIP Kim CÆ°Æ¡ng (-15%)</strong>
                            <span class="text-muted-custom">Táº·ng ngay 3.500 Ä‘iá»ƒm thÆ°á»Ÿng tĂ­ch lÅ©y vÄ©nh viá»…n cho tĂ i khoáº£n máº¹.</span>
                        </div>
                    </li>
                    <li class="d-flex align-items-start">
                        <span class="badge badge-sky p-2 rounded-circle mr-3"><i class="fa-solid fa-camera"></i></span>
                        <div>
                            <strong class="text-slate d-block">Xuáº¥t hiá»‡n trĂªn Banner Trang Chá»§ (MH 01)</strong>
                            <span class="text-muted-custom">Tham gia buá»•i chá»¥p Lookbook chuyĂªn nghiá»‡p cĂ¹ng ekip FashionKids.</span>
                        </div>
                    </li>
                </ul>
            </div>

            <!-- GÆ°Æ¡ng máº·t KOL NhĂ­ tiĂªu biá»ƒu -->
            <div class="card card-pastel p-4 shadow-sm">
                <h6 class="font-weight-bold text-slate mb-3">
                    <i class="fa-solid fa-sparkles text-warning mr-2"></i>GÆ°Æ¡ng Máº·t SiĂªu Sao NhĂ­ Ná»•i Báº­t
                </h6>
                <?php foreach ($lnkt_kol_stars as $star): ?>
                    <div class="p-3 rounded bg-milk-cream border mb-3 d-flex align-items-center">
                        <span class="lbn-inv-thumb mr-3 flex-shrink-0">
                            <i class="fa-solid <?= $star['icon'] ?> h4 mb-0"></i>
                        </span>
                        <div>
                            <div class="d-flex flex-wrap align-items-center mb-1">
                                <strong class="text-slate mr-2"><?= htmlspecialchars($star['name']) ?></strong>
                                <span class="badge badge-pill badge-gold small"><?= htmlspecialchars($star['badge']) ?></span>
                            </div>
                            <div class="small font-weight-bold text-peach"><?= htmlspecialchars($star['age']) ?> â€¢ <?= htmlspecialchars($star['spec']) ?></div>
                            <small class="text-muted-custom d-block"><?= htmlspecialchars($star['talent']) ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../layouts/footer.php"; ?>
