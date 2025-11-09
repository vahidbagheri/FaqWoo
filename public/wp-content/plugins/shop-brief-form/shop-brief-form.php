<?php
/**
 * Plugin Name: Shop Brief Form (Wizard + Pricing)
 * Description: فرم کامل بریف فروشگاه اینترنتی (۱۲ بخش) + ویزارد مرحله‌ای + ذخیره‌سازی در دیتابیس + قیمت‌گذاری بر اساس آپشن‌ها + داشبورد Chart.js + راهنمای فرم + برآورد زنده
 * Version: 1.5
 * Author: vahid bagheri
 */

if (!defined('ABSPATH')) {
    exit;
}

/*------------------------------------
 * 1) ساخت جدول دیتابیس
 *-----------------------------------*/
register_activation_hook(__FILE__, 'sbf_install');

function sbf_install() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'shop_briefs';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at DATETIME NOT NULL,
        business_name VARCHAR(255) NULL,
        main_goal VARCHAR(255) NULL,
        product_type VARCHAR(255) NULL,
        design_style VARCHAR(255) NULL,
        budget VARCHAR(255) NULL,
        raw_data LONGTEXT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

/*------------------------------------
 * 2) ابزارهای کمکی: sanitize + قیمت‌گذاری
 *-----------------------------------*/

function sbf_recursive_sanitize($value) {
    if (is_array($value)) {
        return array_map('sbf_recursive_sanitize', $value);
    }
    return sanitize_text_field($value);
}

/**
 * تنظیمات پیش‌فرض قیمت‌گذاری (همش از ادمین قابل تغییره)
 * اعداد به تومان هستن
 */
function sbf_get_pricing_config() {
    $defaults = [
        // پایه پروژه: طراحی قالب، ستاپ وردپرس، ووکامرس، ACF، ریسپانسیو و...
        'base_price'                => 15000000,

        // تعداد محصول
        'product_under_50'          => 0,         // فروشگاه خیلی ساده
        'product_50_500'            => 5000000,   // نیازمند ساختار بیشتر
        'product_over_500'          => 10000000,  // سنگین و زمان‌بر

        // مارکتینگ / سئو / اینستاگرام / ادز
        'marketing_seo'             => 6000000,   // سئو تکنیکال، ساختار URL، اسکیما، سایدبار بلاگ و...
        'marketing_instagram'       => 4000000,   // اتصال اینستا، لینک محصول، فید و...
        'marketing_ads'             => 5000000,   // آماده‌سازی برای تبلیغات/لندینگ‌ها

        // سرویس‌های اضافه
        'extra_ga_gsc'              => 2500000,   // تنظیم GA / GSC / goalها
        'extra_sms'                 => 2000000,   // اتصال سامانه پیامکی به سفارش‌ها
        'extra_crm_acc'             => 5000000,   // اتصال CRM / حسابداری
    ];

    $saved = get_option('sbf_pricing_config', []);
    if (!is_array($saved)) {
        $saved = [];
    }

    return array_merge($defaults, $saved);
}

/**
 * محاسبه قیمت تخمینی بر اساس داده‌های فرم و تنظیمات قیمت
 */
function sbf_calculate_price($data, $config = null) {
    if ($config === null) {
        $config = sbf_get_pricing_config();
    }

    $total = (int) ($config['base_price'] ?? 0);

    // تعداد محصولات
    if (!empty($data['product_count_range'])) {
        switch ($data['product_count_range']) {
            case 'under_50':
                $total += (int) $config['product_under_50'];
                break;
            case '50_500':
                $total += (int) $config['product_50_500'];
                break;
            case 'over_500':
                $total += (int) $config['product_over_500'];
                break;
        }
    }

    // مارکتینگ / سئو / اینستاگرام / تبلیغات
    if (!empty($data['marketing_priority'])) {
        $mp = $data['marketing_priority'];
        if (!is_array($mp)) $mp = [$mp];
        foreach ($mp as $item) {
            if ($item === 'seo') {
                $total += (int) $config['marketing_seo'];
            } elseif ($item === 'instagram_connect') {
                $total += (int) $config['marketing_instagram'];
            } elseif ($item === 'ads') {
                $total += (int) $config['marketing_ads'];
            }
        }
    }

    // سرویس‌های اضافه: GA/GSC، SMS، CRM/حسابداری
    if (!empty($data['extra_services'])) {
        $es = $data['extra_services'];
        if (!is_array($es)) $es = [$es];
        foreach ($es as $item) {
            if ($item === 'ga_gsc') {
                $total += (int) $config['extra_ga_gsc'];
            } elseif ($item === 'sms') {
                $total += (int) $config['extra_sms'];
            } elseif ($item === 'crm_acc') {
                $total += (int) $config['extra_crm_acc'];
            }
        }
    }

    return max($total, 0);
}

/*------------------------------------
 * 3) شورت‌کد: فرم ویزاردی + طراحی کامل صفحه
 *-----------------------------------*/
add_shortcode('shop_brief_form', 'sbf_render_form');

function sbf_render_form() {
    $submitted = false;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sbf_form_submitted'])) {
        $submitted = sbf_handle_form_submit();
    }

    static $sbf_assets_printed = false;

    ob_start();

    // CSS + فونت + استایل ویزارد
    if (!$sbf_assets_printed) {
        $sbf_assets_printed = true;
        ?>
        <style>
@import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap');

.sbf-page-wrapper {
    min-height: 100vh;
    background: radial-gradient(circle at top, #dbeafe 0, #eff6ff 35%, #f9fafb 100%);
    display: flex;
    flex-direction: column;
    align-items: stretch;
    font-family: "Vazirmatn", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    direction: rtl;
    text-align: right;
    font-size: 14px;
    color: #111827;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

.sbf-header {
    padding: 18px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #e2e8f0;
    background: rgba(255,255,255,0.9);
    backdrop-filter: blur(10px);
    position: sticky;
    top: 0;
    z-index: 10;
}
.sbf-logo {
    display: flex;
    align-items: center;
    gap: 10px;
}
.sbf-logo-circle {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    background: conic-gradient(from 180deg, #22c55e, #3b82f6, #a855f7, #22c55e);
    box-shadow: 0 0 0 3px rgba(59,130,246,0.15);
}
.sbf-logo-text-title {
    font-weight: 700;
    font-size: 18px;
}
.sbf-logo-text-sub {
    font-size: 11px;
    color: #6b7280;
}
.sbf-header-cta {
    font-size: 12px;
    color: #4b5563;
}
.sbf-main {
    flex: 1;
    padding: 26px 12px 30px;
    display: flex;
    justify-content: center;
}
.sbf-card {
    width: 100%;
    max-width: 1100px;
    background: #ffffff;
    border-radius: 24px;
    box-shadow:
        0 18px 45px rgba(15,23,42,0.09),
        0 0 0 1px rgba(148,163,184,0.2);
    padding: 20px 18px 24px;
}
.sbf-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 16px;
}
.sbf-card-title {
    font-size: 22px;
    font-weight: 700;
}
.sbf-card-sub {
    font-size: 13px;
    color: #6b7280;
    margin-top: 4px;
}
.sbf-badge {
    font-size: 11px;
    padding: 5px 12px;
    border-radius: 999px;
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    white-space: nowrap;
}
.sbf-progress-wrapper {
    margin-bottom: 14px;
}
.sbf-progress-labels {
    display: flex;
    justify-content: space_between;
    align-items: center;
    gap: 10px;
    margin-bottom: 6px;
    font-size: 13px;
    color: #6b7280;
}
.sbf-progress-labels span strong {
    color: #111827;
}
.sbf-progress {
    height: 5px;
    border-radius: 999px;
    background: #e5e7eb;
    overflow: hidden;
}
.sbf-progress-bar {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg,#2563eb,#22c55e);
    transition: width 0.25s ease_out;
}
.sbf-step-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 14px;
}
.sbf-chip {
   font-size: 13px;
   padding: 5px 10px;
    border-radius: 999px;
    background: #f3f4f6;
    color: #6b7280;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    border: 1px solid transparent;
}
.sbf-chip span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 16px;
    height: 16px;
    border-radius: 999px;
    background: #e5e7eb;
    font-size: 10px;
    font-weight: 600;
}
.sbf-chip.sbf-chip-active {
    background: #eef2ff;
    color: #312e81;
    border-color: #c7d2fe;
}
.sbf-chip.sbf-chip-active span {
    background: #4f46e5;
    color: #fff;
}
.sbf-chip.sbf-chip-done {
    background: #ecfdf3;
    color: #166534;
    border-color: #bbf7d0;
}
.sbf-chip.sbf-chip-done span {
    background: #22c55e;
    color: #fff;
}

.sbf-form {
    display: flex;
    flex-direction: column;
    gap: 0;
    margin-top: 10px;
}
.sbf-step {
    display: none;
    animation: sbfFadeIn 0.25s ease-out;
}
.sbf-step-active {
    display: block;
}
@keyframes sbfFadeIn {
    from { opacity: 0; transform: translateY(4px); }
    to { opacity: 1; transform: translateY(0); }
}
.sbf-fieldset {
    border-radius: 16px;
    border: 1px solid #e5e7eb;
    padding: 16px 14px 14px;
    background: #fafafa;
    margin-bottom: 10px;
}
.sbf-legend {
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 10px;
}
.sbf-rows {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 12px 16px;
}
.sbf-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 13px;
}
.sbf-label {
    font-weight: 600;
    font-size: 14px;
    color: #111827;
}
.sbf-input,
.sbf-select,
.sbf-textarea {
    border-radius: 9px;
    border: 1px solid #cbd5e1;
    padding: 8px 11px;
    font-size: 14px;
    width: 100%;
    background: #ffffff;
}
.sbf-input:focus,
.sbf-select:focus,
.sbf-textarea:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 1px rgba(37,99,235,0.3);
}
.sbf-textarea {
    min-height: 70px;
    resize: vertical;
}
.sbf-checkbox-group,
.sbf-radio-group {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 14px;
    font-size: 12px;
}
.sbf-checkbox-item,
.sbf-radio-item {
    display: flex;
    align-items: center;
    gap: 4px;
    cursor: pointer;
}
.sbf-hint {
    font-size: 11px;
    color: #9ca3af;
}
.sbf-success {
    padding: 10px 12px;
    border-radius: 10px;
    background: #ecfdf3;
    border: 1px solid #bbf7d0;
    color: #166534;
    font-size: 13px;
    margin-bottom: 12px;
}

.sbf-nav-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 8px;
    flex-wrap: wrap;
}
.sbf-nav-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.sbf-btn {
    border-radius: 999px;
    border: none;
    padding: 8px 16px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.sbf-btn-secondary {
    background: #f3f4f6;
    color: #111827;
}
.sbf-btn-primary {
    background: linear-gradient(135deg, #2563eb, #22c55e);
    color: #ffffff;
    box-shadow: 0 10px 25px rgba(37, 99, 235, 0.35);
}
.sbf-btn-primary:hover {
    opacity: 0.96;
    transform: translateY(-1px);
}
.sbf-btn-disabled {
    opacity: 0.4;
    cursor: default;
    box-shadow: none;
}
.sbf-nav-hint {
    font-size: 11px;
    color: #9ca3af;
}

.sbf-page-footer {
    text-align: center;
    padding: 12px 10px 18px;
    font-size: 11px;
    color: #9ca3af;
}

/* باکس برآورد قیمت و مزیت‌ها */
.sbf-estimate-box {
    margin-top: 12px;
    margin-bottom: 10px;
    padding: 12px 14px;
    border-radius: 16px;
    background: #f9fafb;
    border: 1px dashed #cbd5e1;
}
.sbf-estimate-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.sbf-estimate-title {
    font-weight: 600;
    font-size: 14px;
}
.sbf-estimate-range {
    font-weight: 700;
    font-size: 14px;
    color: #16a34a;
}
.sbf-estimate-note {
    margin-top: 4px;
    font-size: 11px;
    color: #6b7280;
}
.sbf-advantages-head {
    margin-top: 8px;
    font-size: 13px;
    font-weight: 600;
}
.sbf-advantages-list {
    margin: 6px 0 0;
    padding-right: 18px;
    list-style: disc;
    font-size: 12px;
    color: #4b5563;
    line-height: 1.8;
}

/* --- راهنمای فرم (مثل چت‌بات ساده) --- */
.sbf-help-launcher {
    position: fixed;
    bottom: 20px;
    left: 20px;
    z-index: 50;
    border-radius: 999px;
    border: none;
    padding: 9px 18px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    background: #2563eb;
    color: #fff;
    box-shadow: 0 10px 25px rgba(37,99,235,0.35);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.sbf-help-launcher span {
    width: 22px;
    height: 22px;
    border-radius: 999px;
    background: rgba(255,255,255,0.2);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 14px;
}
.sbf-help-panel {
    position: fixed;
    bottom: 80px;
    left: 20px;
    width: 340px;
    max-height: 75vh;
    background: #ffffff;
    border-radius: 18px;
    box-shadow: 0 18px 45px rgba(15,23,42,0.35);
    border: 1px solid #e5e7eb;
    z-index: 60;
    display: none;
    overflow: hidden;
    font-size: 14px;
}
.sbf-help-panel.sbf-help-open {
    display: flex;
    flex-direction: column;
}
.sbf-help-header {
    padding: 12px 14px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #f9fafb;
}
.sbf-help-header-title {
    font-weight: 700;
    font-size: 15px;
    color: #111827;
}
.sbf-help-header-tag {
    font-size: 12px;
    color: #6b7280;
    margin-top: 2px;
}
.sbf-help-close {
    border: none;
    background: transparent;
    font-size: 18px;
    cursor: pointer;
    color: #9ca3af;
}
.sbf-help-body {
    padding: 10px 12px 12px;
    overflow-y: auto;
}
.sbf-help-current-step {
    font-size: 12px;
    color: #6b7280;
    margin-bottom: 8px;
}
.sbf-help-step-label {
    font-weight: 600;
    color: #111827;
}
.sbf-help-question {
    width: 100%;
    text-align: right;
    border: 1px solid #e5e7eb;
    background: #ffffff;
    border-radius: 12px;
    padding: 8px 10px;
    margin-bottom: 6px;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
    color: #111827;
    transition: background 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}
.sbf-help-question strong {
    font-weight: 500;
}
.sbf-help-question span {
    font-size: 11px;
    color: #9ca3af;
    margin-right: 8px;
}
.sbf-help-question:hover {
    background: #f3f4f6;
    border-color: #d1d5db;
    box-shadow: 0 4px 10px rgba(15,23,42,0.08);
}
.sbf-help-answer {
    display: none;
    padding: 8px 10px 9px;
    margin: 0 2px 8px;
    background: #f9fafb;
    border-radius: 10px;
    font-size: 13px;
    color: #4b5563;
    line-height: 1.8;
    border-right: 3px solid #2563eb;
}
.sbf-help-answer.sbf-help-answer-open {
    display: block;
}

@media (max-width: 640px) {
    .sbf-header {
        padding: 12px 14px;
    }
    .sbf-card {
        padding: 18px 12px 20px;
        border-radius: 18px;
    }
    .sbf-card-title {
        font-size: 18px;
    }
    .sbf-header-cta {
        display: none;
    }
    .sbf-help-panel {
        left: 10px;
        right: 10px;
        width: auto;
        max-height: 70vh;
    }
    .sbf-help-launcher {
        left: 10px;
    }
}
        </style>
        <?php
    }

    $pricing_for_js = sbf_get_pricing_config();
    ?>
    <div class="sbf-page-wrapper">
        <header class="sbf-header">
            <div class="sbf-logo">
                <div class="sbf-logo-circle"></div>
                <div>
                    <div class="sbf-logo-text-title">Vahid Bagheri</div>
                    <div class="sbf-logo-text-sub">Senior Wordpress Developer</div>
                </div>
            </div>
            <div class="sbf-header-cta">
                فرم رو پر کن تا بتونیم دقیق سناریو و قیمت فروشگاهت رو دربیاریم ✨
            </div>
        </header>

        <main class="sbf-main">
            <div class="sbf-card">

                <div class="sbf-card-header">
                    <div>
                        <div class="sbf-card-title">بریف کامل فروشگاه اینترنتی (مرحله به مرحله)</div>
                        <div class="sbf-card-sub">
                            در چند مرحله کوتاه، هم نیازهای فنی و محتوایی مشخص می‌شه، هم می‌تونیم برآورد قیمت انجام بدیم.
                        </div>
                    </div>
                    <div class="sbf-badge">۱۲ عنوان | حدود ۱۰–۱۵ دقیقه</div>
                </div>

                <div class="sbf-progress-wrapper">
                    <div class="sbf-progress-labels">
                        <span>مرحله <strong class="sbf-step-label-current">۱</strong> از <strong class="sbf-step-label-total">۱۲</strong></span>
                        <span>هر وقت خواستی می‌تونی برگردی مرحله قبل 😉</span>
                    </div>
                    <div class="sbf-progress">
                        <div class="sbf-progress-bar"></div>
                    </div>
                </div>

                <div class="sbf-step-chips">
                    <div class="sbf-chip" data-step-chip="1"><span>۱</span>اطلاعات پایه</div>
                    <div class="sbf-chip" data-step-chip="2"><span>۲</span>محصولات</div>
                    <div class="sbf-chip" data-step-chip="3"><span>۳</span>قیمت و تخفیف</div>
                    <div class="sbf-chip" data-step-chip="4"><span>۴</span>ارسال</div>
                    <div class="sbf-chip" data-step-chip="5"><span>۵</span>پرداخت</div>
                    <div class="sbf-chip" data-step-chip="6"><span>۶</span>مسیر خرید</div>
                    <div class="sbf-chip" data-step-chip="7"><span>۷</span>طراحی</div>
                    <div class="sbf-chip" data-step-chip="8"><span>۸</span>محتوا</div>
                    <div class="sbf-chip" data-step-chip="9"><span>۹</span>مدیریت</div>
                    <div class="sbf-chip" data-step-chip="10"><span>۱۰</span>مارکتینگ</div>
                    <div class="sbf-chip" data-step-chip="11"><span>۱۱</span>پشتیبانی</div>
                    <div class="sbf-chip" data-step-chip="12"><span>۱۲</span>زمان و بودجه</div>
                </div>

                <?php if ($submitted): ?>
                    <div class="sbf-success">
                        فرم با موفقیت ثبت شد ✅  
                        برآورد قیمت در پنل ادمین (بخش Shop Brief) قابل مشاهده است.
                    </div>
                <?php endif; ?>

                <form method="post" class="sbf-form">
                    <?php wp_nonce_field('sbf_form_nonce', 'sbf_form_nonce_field'); ?>
                    <input type="hidden" name="sbf_form_submitted" value="1">

                    <!-- STEP 1 -->
                    <div class="sbf-step sbf-step-active" data-step="1">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۱. اطلاعات پایه کسب‌وکار</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">نام برند / فروشگاه</label>
                                    <input class="sbf-input" type="text" name="business_name">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">حوزه فعالیت</label>
                                    <input class="sbf-input" type="text" name="business_field" placeholder="مثلاً پوشاک زنانه، لوازم آرایشی...">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">سابقه فعالیت</label>
                                    <input class="sbf-input" type="text" name="business_history" placeholder="مثلاً ۳ سال فروش حضوری + ۱ سال آنلاین">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">شماره تماس / واتساپ پشتیبانی</label>
                                    <input class="sbf-input" type="tel" name="support_phone">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">ایمیل رسمی</label>
                                    <input class="sbf-input" type="email" name="support_email">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">هدف اصلی از سایت</label>
                                    <select class="sbf-select" name="main_goal">
                                        <option value="">انتخاب کنید...</option>
                                        <option value="catalog">کاتالوگ و معرفی محصول</option>
                                        <option value="main_sales">فروش آنلاین جدی</option>
                                        <option value="brand_trust">بالا بردن اعتبار برند</option>
                                        <option value="lead_gen">جمع‌آوری لید (شماره/اطلاعات)</option>
                                    </select>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 2 -->
                    <div class="sbf-step" data-step="2">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۲. محصولات و دسته‌بندی‌ها</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">نوع کلی محصولات</label>
                                    <input class="sbf-input" type="text" name="product_type" placeholder="مثلاً لباس زنانه، کفش، اکسسوری...">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">نوع محصولات</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_kind[]" value="physical"> فیزیکی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_kind[]" value="digital"> دیجیتال</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_kind[]" value="service"> خدمات</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">تعداد حدودی محصولات</label>
                                    <select class="sbf-select" name="product_count_range">
                                        <option value="">انتخاب کنید...</option>
                                        <option value="under_50">زیر ۵۰ محصول</option>
                                        <option value="50_500">۵۰ تا ۵۰۰ محصول</option>
                                        <option value="over_500">بیشتر از ۵۰۰ محصول</option>
                                    </select>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">دسته‌بندی‌های اصلی</label>
                                    <textarea class="sbf-textarea" name="main_categories" placeholder="مثلاً لباس زنانه / لباس مردانه / کیف و کفش"></textarea>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">ویژگی‌های مهم محصولات</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_attributes[]" value="color"> رنگ</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_attributes[]" value="size"> سایز</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_attributes[]" value="model"> مدل</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_attributes[]" value="weight"> وزن</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_attributes[]" value="warranty"> گارانتی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="product_attributes[]" value="stock"> موجودی انبار</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 3 -->
                    <div class="sbf-step" data-step="3">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۳. قیمت‌گذاری، تخفیف و مالیات</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">مدل قیمت‌گذاری</label>
                                    <div class="sbf-radio-group">
                                        <label class="sbf-radio-item"><input type="radio" name="pricing_model" value="fixed"> قیمت ثابت</label>
                                        <label class="sbf-radio-item"><input type="radio" name="pricing_model" value="quantity_based"> بر اساس تعداد</label>
                                        <label class="sbf-radio-item"><input type="radio" name="pricing_model" value="attribute_based"> بر اساس ویژگی (مثلاً سایز)</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">نوع تخفیف‌ها</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="discount_types[]" value="coupon_percent"> کدتخفیف درصدی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="discount_types[]" value="coupon_flat"> کدتخفیف مبلغ ثابت</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="discount_types[]" value="cart_discount"> تخفیف روی سبد خرید</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="discount_types[]" value="wholesale"> قیمت عمده / همکاری</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">وضعیت مالیات</label>
                                    <div class="sbf-radio-group">
                                        <label class="sbf-radio-item"><input type="radio" name="tax_status" value="included"> مالیات داخل قیمت است</label>
                                        <label class="sbf-radio-item"><input type="radio" name="tax_status" value="separate"> مالیات جدا محاسبه شود</label>
                                        <label class="sbf-radio-item"><input type="radio" name="tax_status" value="none"> فعلاً نداریم</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 4 -->
                    <div class="sbf-step" data-step="4">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۴. ارسال، پست و تحویل</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">روش‌های ارسال</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="shipping_methods[]" value="post_fast"> پست پیشتاز</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="shipping_methods[]" value="post_normal"> پست سفارشی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="shipping_methods[]" value="tipax"> تیپاکس / باربری</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="shipping_methods[]" value="courier"> پیک داخل شهر</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="shipping_methods[]" value="pickup"> تحویل حضوری</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">قوانین هزینه ارسال</label>
                                    <textarea class="sbf-textarea" name="shipping_rules" placeholder="مثلاً هزینه ثابت / بر اساس وزن / بر اساس شهر و..."></textarea>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">شرایط ارسال رایگان</label>
                                    <input class="sbf-input" type="text" name="free_shipping_condition" placeholder="مثلاً سفارش بالای ۱,۰۰۰,۰۰۰ تومان">
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 5 -->
                    <div class="sbf-step" data-step="5">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۵. پرداخت و روش‌های مالی</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">درگاه‌های پرداخت</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="gateway[]" value="zarinpal"> زرین‌پال</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="gateway[]" value="idpay"> آیدی‌پی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="gateway[]" value="nextpay"> نکست‌پی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="gateway[]" value="bank_direct"> درگاه مستقیم بانکی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="gateway[]" value="card2card"> کارت‌به‌کارت</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">نوع پرداخت</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="payment_type[]" value="online"> فقط آنلاین</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="payment_type[]" value="online_card"> آنلاین + کارت‌به‌کارت</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="payment_type[]" value="cod"> پرداخت در محل</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 6 -->
                    <div class="sbf-step" data-step="6">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۶. سناریوی خرید (مسیر کاربر)</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">کاربر از کجا وارد سایت می‌شود؟</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="entry_channels[]" value="google"> گوگل</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="entry_channels[]" value="instagram"> اینستاگرام</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="entry_channels[]" value="ads"> تبلیغات</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="entry_channels[]" value="direct"> آدرس مستقیم سایت</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">ثبت‌نام</label>
                                    <div class="sbf-radio-group">
                                        <label class="sbf-radio-item"><input type="radio" name="register_flow" value="required"> ثبت‌نام برای خرید اجباری باشد</label>
                                        <label class="sbf-radio-item"><input type="radio" name="register_flow" value="optional"> امکان خرید مهمان وجود داشته باشد</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">اطلاعات موردنیاز از مشتری</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="customer_fields[]" value="fullname"> نام و نام‌خانوادگی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="customer_fields[]" value="phone"> شماره موبایل</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="customer_fields[]" value="email"> ایمیل</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="customer_fields[]" value="address"> آدرس کامل</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="customer_fields[]" value="national_id"> کد ملی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="customer_fields[]" value="note"> یادداشت سفارش</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 7 -->
                    <div class="sbf-step" data-step="7">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۷. ظاهر و طراحی سایت</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">سایت‌ها / برندهای مورد علاقه</label>
                                    <textarea class="sbf-textarea" name="design_references" placeholder="لینک یا اسم سایت‌هایی که از نظر ظاهری دوست دارید"></textarea>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">سبک طراحی</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="design_style[]" value="minimal"> مینیمال و تمیز</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="design_style[]" value="colorful"> رنگارنگ و شاد</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="design_style[]" value="corporate"> رسمی و شرکتی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="design_style[]" value="luxury"> لوکس و لاکچری</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">رنگ‌های اصلی برند / لوگو</label>
                                    <input class="sbf-input" type="text" name="brand_colors" placeholder="مثلاً سرمه‌ای، طلایی">
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 8 -->
                    <div class="sbf-step" data-step="8">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۸. محتوا و رسانه‌ها</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">وضعیت لوگو</label>
                                    <div class="sbf-radio-group">
                                        <label class="sbf-radio-item"><input type="radio" name="logo_status" value="have"> لوگو داریم</label>
                                        <label class="sbf-radio-item"><input type="radio" name="logo_status" value="need"> نیاز به طراحی لوگو داریم</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">وضعیت عکس محصولات</label>
                                    <div class="sbf-radio-group">
                                        <label class="sbf-radio-item"><input type="radio" name="product_photos" value="ready"> عکس‌های آماده و باکیفیت داریم</label>
                                        <label class="sbf-radio-item"><input type="radio" name="product_photos" value="partial"> بعضی هست، بعضی نه</label>
                                        <label class="sbf-radio-item"><input type="radio" name="product_photos" value="need_shoot"> نیاز به عکاسی محصول داریم</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">متن و توضیحات</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="content_needs[]" value="product_descriptions_you"> توضیحات محصولات را خودمان می‌نویسیم</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="content_needs[]" value="product_descriptions_dev"> توضیحات محصولات را شما بنویسید</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="content_needs[]" value="about_rules"> «درباره ما»، قوانین و FAQ را شما آماده کنید</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 9 -->
                    <div class="sbf-step" data-step="9">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۹. دسترسی‌ها و مدیریت سایت</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">مدیریت سایت با چه کسی است؟</label>
                                    <select class="sbf-select" name="manager_role">
                                        <option value="">انتخاب کنید...</option>
                                        <option value="owner">خود کارفرما</option>
                                        <option value="employee">یکی از کارمندان</option>
                                        <option value="team">تیم دیجیتال مارکتینگ / IT</option>
                                    </select>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">سطح آشنایی با کامپیوتر / وردپرس</label>
                                    <select class="sbf-select" name="tech_level">
                                        <option value="">انتخاب کنید...</option>
                                        <option value="beginner">مبتدی</option>
                                        <option value="medium">متوسط</option>
                                        <option value="pro">حرفه‌ای</option>
                                    </select>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">نیاز به آموزش پنل مدیریت</label>
                                    <div class="sbf-radio-group">
                                        <label class="sbf-radio-item"><input type="radio" name="need_training" value="yes"> بله</label>
                                        <label class="sbf-radio-item"><input type="radio" name="need_training" value="no"> خیر</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 10 -->
                    <div class="sbf-step" data-step="10">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۱۰. مارکتینگ، سئو و شبکه‌های اجتماعی</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">شبکه‌های اجتماعی فعال</label>
                                    <textarea class="sbf-textarea" name="social_accounts" placeholder="مثلاً @brandname اینستاگرام، کانال تلگرام و..."></textarea>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">اولویت‌های شما</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="marketing_priority[]" value="seo"> سئو و دیده شدن در گوگل</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="marketing_priority[]" value="instagram_connect"> اتصال سایت به اینستاگرام</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="marketing_priority[]" value="ads"> تبلیغات کلیکی / بنری</label>
                                    </div>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">سرویس‌های موردنیاز</label>
                                    <div class="sbf-checkbox-group">
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="extra_services[]" value="ga_gsc"> اتصال به گوگل آنالیتیکس / سرچ کنسول</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="extra_services[]" value="sms"> اتصال به سیستم پیامکی</label>
                                        <label class="sbf-checkbox-item"><input type="checkbox" name="extra_services[]" value="crm_acc"> اتصال به CRM / نرم‌افزار حسابداری</label>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 11 -->
                    <div class="sbf-step" data-step="11">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۱۱. پشتیبانی، گارانتی و سیاست‌ها</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">سیاست مرجوعی / بازگشت کالا</label>
                                    <textarea class="sbf-textarea" name="return_policy" placeholder="مدت زمان و شرایط مرجوعی"></textarea>
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">ساعت پاسخگویی پشتیبانی</label>
                                    <input class="sbf-input" type="text" name="support_hours" placeholder="مثلاً هر روز ۱۰ تا ۱۸ به جز جمعه‌ها">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">توضیحات گارانتی محصولات</label>
                                    <textarea class="sbf-textarea" name="warranty_details"></textarea>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 12 -->
                    <div class="sbf-step" data-step="12">
                        <section class="sbf-fieldset">
                            <div class="sbf-legend">۱۲. زمان‌بندی و بودجه</div>
                            <div class="sbf-rows">
                                <div class="sbf-field">
                                    <label class="sbf-label">زمان تقریبی مدنظر برای آماده شدن سایت</label>
                                    <input class="sbf-input" type="text" name="timeline" placeholder="مثلاً تا ۱ ماه آینده">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">بودجه حدودی برای طراحی و راه‌اندازی سایت</label>
                                    <input class="sbf-input" type="text" name="budget" placeholder="مثلاً حدود ۲۰ تا ۳۰ میلیون">
                                </div>
                                <div class="sbf-field">
                                    <label class="sbf-label">توضیحات تکمیلی</label>
                                    <textarea class="sbf-textarea" name="extra_notes" placeholder="هر چیزی که فکر می‌کنید مهمه اینجا بنویسید"></textarea>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- باکس برآورد زنده + مزیت‌ها -->
                    <div class="sbf-estimate-box">
                        <div class="sbf-estimate-header">
                            <div class="sbf-estimate-title">برآورد حدودی پروژه شما</div>
                            <div class="sbf-estimate-range">
                                بعد از انتخاب چند گزینه نمایش داده می‌شود
                            </div>
                        </div>
                        <div class="sbf-estimate-note">
                            این عدد حدودی است و بعد از صحبت نهایی و بررسی دقیق، قیمت قطعی اعلام می‌شود. بازه را طوری در نظر گرفتیم که روی پروژه‌های استاندارد بین حدود ۴۰ تا ۵۰ میلیون تومان باشد.
                        </div>
                        <div class="sbf-advantages-head">مزیت‌های این ساختار و همکاری</div>
                        <ul class="sbf-advantages-list">
                            <li>کدنویسی کاملاً اختصاصی و قابل توسعه، بدون قفل شدن روی قالب‌های آماده محدود.</li>
                            <li>استفاده از افزونه فقط در صورت ضرورت؛ تمرکز روی ساختار استاندارد وردپرس و ووکامرس.</li>
                            <li>استفاده از ACF Pro اورجینال (ارزش حدود ۲۵۰ دلار) برای ساخت فیلدهای داینامیک و تمیز.</li>
                            <li>آماده‌سازی اصولی برای سئو و سرعت از ابتدا (ساختار URL، دسته‌بندی‌ها، کش، اسکیما و...).</li>
                            <li>طراحی UI اختصاصی بر اساس همین بریف و هویت برند شما، نه پوسته تکراری آماده.</li>
                        </ul>
                    </div>

                    <div class="sbf-nav-bar">
                        <div class="sbf-nav-buttons">
                            <button type="button" class="sbf-btn sbf-btn-secondary sbf-nav-prev">مرحله قبل</button>
                            <button type="button" class="sbf-btn sbf-btn-primary sbf-nav-next">مرحله بعد</button>
                            <button type="submit" class="sbf-btn sbf-btn-primary sbf-nav-submit" style="display:none;">ثبت نهایی فرم</button>
                        </div>
                        <div class="sbf-nav-hint">
                            اطلاعات به صورت لوکال در مرورگر ذخیره می‌شود تا با رفرش صفحه از بین نرود 💾
                        </div>
                    </div>
                </form>
            </div>
        </main>

        <!-- دکمه و پنل راهنمای فرم -->
        <button type="button" class="sbf-help-launcher">
            <span>؟</span>
            راهنمای فرم
        </button>

        <div class="sbf-help-panel">
            <div class="sbf-help-header">
                <div>
                    <div class="sbf-help-header-title">راهنمای سریع</div>
                    <div class="sbf-help-header-tag">با کلیک روی سؤال، توضیحش باز می‌شود</div>
                </div>
                <button type="button" class="sbf-help-close">×</button>
            </div>
            <div class="sbf-help-body">
                <div class="sbf-help-current-step">
                    مرحله فعلی: <span class="sbf-help-step-label">۱. اطلاعات پایه</span>
                </div>

                <!-- مرحله ۱ -->
                <button type="button" class="sbf-help-question" data-step="1">
                    <strong>اطلاعات پایه کسب‌وکار یعنی چی؟</strong>
                    <span>مرحله ۱</span>
                </button>
                <div class="sbf-help-answer" data-step="1">
                    اطلاعاتی مثل نام برند، حوزه فعالیت و سابقه کار شماست تا بدانیم با چه نوع کسب‌وکاری طرف هستیم و برای چه مخاطبی سایت طراحی می‌شود.
                </div>

                <!-- مرحله ۲ -->
                <button type="button" class="sbf-help-question" data-step="2">
                    <strong>تعداد حدودی محصولات را چطور بزنم؟</strong>
                    <span>مرحله ۲</span>
                </button>
                <div class="sbf-help-answer" data-step="2">
                    اگر تازه‌کار هستید و زیر ۵۰ محصول دارید، گزینه اول مناسب است. اگر چند صد محصول دارید یا قصد دارید به‌مرور اضافه کنید، گزینه ۵۰ تا ۵۰۰ را بزنید. اگر انبار بزرگ و دسته‌بندی زیاد دارید، گزینه بالای ۵۰۰ را انتخاب کنید.
                </div>

                <!-- مرحله ۳ -->
                <button type="button" class="sbf-help-question" data-step="3">
                    <strong>مدل قیمت‌گذاری را بر چه اساسی انتخاب کنم؟</strong>
                    <span>مرحله ۳</span>
                </button>
                <div class="sbf-help-answer" data-step="3">
                    اگر هر محصول یک قیمت ثابت دارد، «قیمت ثابت» را انتخاب کنید. اگر قیمت با تعداد سفارش عوض می‌شود، گزینه بر اساس تعداد و اگر با سایز/رنگ/ویژگی تغییر می‌کند، گزینه بر اساس ویژگی را فعال کنید.
                </div>

                <!-- مرحله ۴ -->
                <button type="button" class="sbf-help-question" data-step="4">
                    <strong>قوانین ارسال را چی بنویسم؟</strong>
                    <span>مرحله ۴</span>
                </button>
                <div class="sbf-help-answer" data-step="4">
                    مشخص کنید هزینه ارسال ثابت است یا بر اساس شهر، استان یا وزن تغییر می‌کند. اگر برای سفارش‌های بالای یک مبلغ خاص ارسال رایگان دارید، حتماً همان‌جا بنویسید.
                </div>

                <!-- مرحله ۵ -->
                <button type="button" class="sbf-help-question" data-step="5">
                    <strong>درگاه‌ها و روش‌های پرداخت را چطور انتخاب کنم؟</strong>
                    <span>مرحله ۵</span>
                </button>
                <div class="sbf-help-answer" data-step="5">
                    اگر درگاه آنلاین مثل زرین‌پال یا درگاه مستقیم دارید آن را انتخاب کنید. اگر مشتری‌هایتان عادت به کارت‌به‌کارت یا پرداخت در محل دارند، آن گزینه‌ها را هم تیک بزنید تا در طراحی لحاظ شود.
                </div>

                <!-- مرحله ۷ -->
                <button type="button" class="sbf-help-question" data-step="7">
                    <strong>سبک طراحی را چطور انتخاب کنم؟</strong>
                    <span>مرحله ۷</span>
                </button>
                <div class="sbf-help-answer" data-step="7">
                    مینیمال یعنی ساده و خلوت، رنگارنگ برای برندهای شاد و جوان، رسمی برای برندهای شرکتی و لوکس برای کسب‌وکارهای لاکچری. اگر بین چند گزینه هستید، می‌توانید چند مورد را همزمان انتخاب کنید.
                </div>

                <!-- مرحله ۱۰ -->
                <button type="button" class="sbf-help-question" data-step="10">
                    <strong>اگر روی سئو تأکید دارم چه گزینه‌ای را بزنم؟</strong>
                    <span>مرحله ۱۰</span>
                </button>
                <div class="sbf-help-answer" data-step="10">
                    اگر می‌خواهید از گوگل ورودی جدی بگیرید، حتماً گزینه «سئو و دیده شدن در گوگل» را فعال کنید تا ساختار سایت، دسته‌بندی‌ها و محتوا بر اساس سئو طراحی شود.
                </div>

                <!-- مرحله ۱۲ -->
                <button type="button" class="sbf-help-question" data-step="12">
                    <strong>اگر بودجه‌ام قطعی نیست چی بنویسم؟</strong>
                    <span>مرحله ۱۲</span>
                </button>
                <div class="sbf-help-answer" data-step="12">
                    می‌توانید بودجه را به صورت بازه بنویسید، مثلاً «۲۰ تا ۳۰ میلیون». این عدد برای برآورد و پیشنهاد مناسب استفاده می‌شود و الزام قطعی نیست.
                </div>
            </div>
        </div>

        <footer class="sbf-page-footer">
            این صفحه فقط برای جمع‌آوری بریف و برآورد قیمت است؛ اجرای نهایی طبق توافق انجام می‌شود.
        </footer>
    </div>

    <script>
        (function() {
            const SBF_PRICING_CONFIG = <?php echo wp_json_encode($pricing_for_js); ?>;

            const form = document.querySelector('.sbf-form');
            if (!form) return;

            const steps = Array.from(document.querySelectorAll('.sbf-step'));
            const chips = Array.from(document.querySelectorAll('[data-step-chip]'));
            const prevBtn = document.querySelector('.sbf-nav-prev');
            const nextBtn = document.querySelector('.sbf-nav-next');
            const submitBtn = document.querySelector('.sbf-nav-submit');
            const progressBar = document.querySelector('.sbf-progress-bar');
            const stepLabelCurrent = document.querySelector('.sbf-step-label-current');
            const stepLabelTotal = document.querySelector('.sbf-step-label-total');
            const estimateRangeEl = document.querySelector('.sbf-estimate-range');

            const helpLauncher   = document.querySelector('.sbf-help-launcher');
            const helpPanel      = document.querySelector('.sbf-help-panel');
            const helpClose      = helpPanel ? helpPanel.querySelector('.sbf-help-close') : null;
            const helpStepLabel  = helpPanel ? helpPanel.querySelector('.sbf-help-step-label') : null;
            const helpQuestions  = helpPanel ? helpPanel.querySelectorAll('.sbf-help-question') : [];

            const totalSteps = steps.length;
            let currentStep = 1;

            const STORAGE_KEY = 'sbf_form_data_v1';

            if (stepLabelTotal) stepLabelTotal.textContent = totalSteps.toString();

            function updateHelpCurrentStepLabel() {
                if (!helpStepLabel) return;
                const activeChip = document.querySelector('.sbf-chip.sbf-chip-active');
                if (activeChip) {
                    helpStepLabel.textContent = activeChip.textContent.trim();
                } else {
                    helpStepLabel.textContent = 'مرحله ' + currentStep;
                }
            }

            function toggleHelpPanel(show) {
                if (!helpPanel) return;
                if (show) {
                    helpPanel.classList.add('sbf-help-open');
                    updateHelpCurrentStepLabel();
                } else {
                    helpPanel.classList.remove('sbf-help-open');
                }
            }

            function calculateFrontPrice(data) {
                const cfg = SBF_PRICING_CONFIG || {};
                let total = parseInt(cfg.base_price || 0, 10);

                const pRange = data.product_count_range || '';
                if (pRange === 'under_50') total += parseInt(cfg.product_under_50 || 0, 10);
                else if (pRange === '50_500') total += parseInt(cfg.product_50_500 || 0, 10);
                else if (pRange === 'over_500') total += parseInt(cfg.product_over_500 || 0, 10);

                const mpArr = Array.isArray(data.marketing_priority) ? data.marketing_priority : (data.marketing_priority ? [data.marketing_priority] : []);
                mpArr.forEach(function(item) {
                    if (item === 'seo') total += parseInt(cfg.marketing_seo || 0, 10);
                    else if (item === 'instagram_connect') total += parseInt(cfg.marketing_instagram || 0, 10);
                    else if (item === 'ads') total += parseInt(cfg.marketing_ads || 0, 10);
                });

                const esArr = Array.isArray(data.extra_services) ? data.extra_services : (data.extra_services ? [data.extra_services] : []);
                esArr.forEach(function(item) {
                    if (item === 'ga_gsc') total += parseInt(cfg.extra_ga_gsc || 0, 10);
                    else if (item === 'sms') total += parseInt(cfg.extra_sms || 0, 10);
                    else if (item === 'crm_acc') total += parseInt(cfg.extra_crm_acc || 0, 10);
                });

                return Math.max(total, 0);
            }

            function updateEstimateBox() {
                if (!estimateRangeEl) return;

                const productRangeField = form.querySelector('select[name="product_count_range"]');
                const productRange = productRangeField ? productRangeField.value : '';

                const marketing = Array.from(form.querySelectorAll('input[name="marketing_priority[]"]:checked')).map(el => el.value);
                const extras = Array.from(form.querySelectorAll('input[name="extra_services[]"]:checked')).map(el => el.value);

                if (!productRange && marketing.length === 0 && extras.length === 0) {
                    estimateRangeEl.textContent = 'بعد از انتخاب چند گزینه نمایش داده می‌شود';
                    return;
                }

                const dataForPrice = {
                    product_count_range: productRange,
                    marketing_priority: marketing,
                    extra_services: extras
                };

                const total = calculateFrontPrice(dataForPrice);
                if (!total || total <= 0) {
                    estimateRangeEl.textContent = 'بعد از انتخاب چند گزینه نمایش داده می‌شود';
                    return;
                }

                const totalM = total / 1000000; // تبدیل به میلیون تومان
                let minM = Math.round(totalM - 3);
                let maxM = Math.round(totalM + 3);

                if (minM < 40) minM = 40;
                if (maxM > 50) maxM = 50;

                if (minM > maxM) {
                    const mid = Math.min(Math.max(totalM, 40), 50);
                    minM = Math.max(40, Math.round(mid - 2));
                    maxM = Math.min(50, Math.round(mid + 2));
                }

                const minText = minM.toLocaleString('fa-IR');
                const maxText = maxM.toLocaleString('fa-IR');
                estimateRangeEl.textContent = minText + ' تا ' + maxText + ' میلیون تومان';
            }

            function updateProgress() {
                if (stepLabelCurrent) stepLabelCurrent.textContent = currentStep.toString();
                if (progressBar) {
                    const percent = (currentStep - 1) / (totalSteps - 1 || 1) * 100;
                    progressBar.style.width = percent + '%';
                }
                chips.forEach(chip => {
                    const step = parseInt(chip.getAttribute('data-step-chip')) || 0;
                    chip.classList.remove('sbf-chip-active', 'sbf-chip-done');
                    if (step < currentStep) {
                        chip.classList.add('sbf-chip-done');
                    } else if (step === currentStep) {
                        chip.classList.add('sbf-chip-active');
                    }
                });
                if (prevBtn) {
                    if (currentStep === 1) {
                        prevBtn.classList.add('sbf-btn-disabled');
                        prevBtn.disabled = true;
                    } else {
                        prevBtn.classList.remove('sbf-btn-disabled');
                        prevBtn.disabled = false;
                    }
                }
                if (nextBtn && submitBtn) {
                    if (currentStep === totalSteps) {
                        nextBtn.style.display = 'none';
                        submitBtn.style.display = 'inline-flex';
                    } else {
                        nextBtn.style.display = 'inline-flex';
                        submitBtn.style.display = 'none';
                    }
                }
            }

            function showStep(step) {
                if (step < 1 || step > totalSteps) return;
                currentStep = step;
                steps.forEach((el, index) => {
                    el.classList.toggle('sbf-step-active', index === step - 1);
                });
                updateProgress();
                updateHelpCurrentStepLabel();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            if (prevBtn) {
                prevBtn.addEventListener('click', function() {
                    if (currentStep > 1) showStep(currentStep - 1);
                });
            }

            if (nextBtn) {
                nextBtn.addEventListener('click', function() {
                    if (currentStep < totalSteps) showStep(currentStep + 1);
                });
            }

            chips.forEach(chip => {
                chip.addEventListener('click', function() {
                    const step = parseInt(chip.getAttribute('data-step-chip')) || 0;
                    if (step >= 1 && step <= totalSteps) {
                        showStep(step);
                    }
                });
            });

            // راهنمای فرم
            if (helpLauncher && helpPanel) {
                helpLauncher.addEventListener('click', function () {
                    const isOpen = helpPanel.classList.contains('sbf-help-open');
                    toggleHelpPanel(!isOpen);
                });
            }
            if (helpClose) {
                helpClose.addEventListener('click', function () {
                    toggleHelpPanel(false);
                });
            }
            if (helpQuestions && helpQuestions.length) {
                helpQuestions.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const step = parseInt(btn.getAttribute('data-step')) || 0;
                        const answer = helpPanel.querySelector('.sbf-help-answer[data-step="' + step + '"]');
                        if (answer) {
                            const open = answer.classList.contains('sbf-help-answer-open');
                            helpPanel.querySelectorAll('.sbf-help-answer').forEach(function (a) {
                                a.classList.remove('sbf-help-answer-open');
                            });
                            if (!open) {
                                answer.classList.add('sbf-help-answer-open');
                            }
                        }
                    });
                });
            }

            function saveFormData() {
                const data = {};
                const fd = new FormData(form);
                fd.forEach((value, key) => {
                    if (data[key] !== undefined) {
                        if (!Array.isArray(data[key])) {
                            data[key] = [data[key]];
                        }
                        data[key].push(value);
                    } else {
                        data[key] = value;
                    }
                });
                try {
                    localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
                } catch (e) {}
            }

            function restoreFormData() {
                try {
                    const raw = localStorage.getItem(STORAGE_KEY);
                    if (!raw) return;
                    const data = JSON.parse(raw);
                    Object.keys(data).forEach(key => {
                        const value = data[key];
                        const fields = form.querySelectorAll('[name="' + key + '"]');
                        fields.forEach(field => {
                            if (field.type === 'checkbox' || field.type === 'radio') {
                                if (Array.isArray(value)) {
                                    field.checked = value.includes(field.value);
                                } else {
                                    field.checked = (value === field.value);
                                }
                            } else {
                                if (!Array.isArray(value)) {
                                    field.value = value;
                                }
                            }
                        });
                    });
                } catch (e) {}
            }

            const inputs = form.querySelectorAll('input, textarea, select');
            inputs.forEach(el => {
                el.addEventListener('change', function() {
                    saveFormData();
                    updateEstimateBox();
                });
                el.addEventListener('keyup', function() {
                    saveFormData();
                    updateEstimateBox();
                });
            });

            form.addEventListener('submit', function() {
                try {
                    localStorage.removeItem(STORAGE_KEY);
                } catch (e) {}
            });

            restoreFormData();
            showStep(1);
            updateEstimateBox();
        })();
    </script>
    <?php

    return ob_get_clean();
}

/*------------------------------------
 * 4) ذخیره فرم در دیتابیس
 *-----------------------------------*/
function sbf_handle_form_submit() {
    if (!isset($_POST['sbf_form_nonce_field']) || !wp_verify_nonce($_POST['sbf_form_nonce_field'], 'sbf_form_nonce')) {
        return false;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'shop_briefs';

    $business_name = isset($_POST['business_name']) ? sanitize_text_field($_POST['business_name']) : '';
    $main_goal     = isset($_POST['main_goal']) ? sanitize_text_field($_POST['main_goal']) : '';
    $product_type  = isset($_POST['product_type']) ? sanitize_text_field($_POST['product_type']) : '';
    $budget        = isset($_POST['budget']) ? sanitize_text_field($_POST['budget']) : '';

    $design_style  = isset($_POST['design_style']) ? array_map('sanitize_text_field', (array) $_POST['design_style']) : [];
    $design_style_str = implode(',', $design_style);

    $raw_data = wp_json_encode(sbf_recursive_sanitize($_POST));

    $inserted = $wpdb->insert(
        $table_name,
        [
            'created_at'   => current_time('mysql'),
            'business_name'=> $business_name,
            'main_goal'    => $main_goal,
            'product_type' => $product_type,
            'design_style' => $design_style_str,
            'budget'       => $budget,
            'raw_data'     => $raw_data,
        ],
        ['%s','%s','%s','%s','%s','%s','%s']
    );

    return (bool) $inserted;
}

/*------------------------------------
 * 5) پنل ادمین + Chart.js + تنظیمات قیمت
 *-----------------------------------*/
add_action('admin_menu', 'sbf_register_admin_page');

function sbf_register_admin_page() {
    add_menu_page(
        'بریف فروشگاه‌ها',
        'Shop Brief',
        'manage_options',
        'sbf-admin',
        'sbf_render_admin_page',
        'dashicons-chart-bar',
        26
    );

    add_submenu_page(
        'sbf-admin',
        'تنظیمات قیمت‌گذاری بریف',
        'تنظیمات قیمت',
        'manage_options',
        'sbf-pricing',
        'sbf_render_pricing_page'
    );
}

add_action('admin_enqueue_scripts', 'sbf_admin_scripts');

function sbf_admin_scripts($hook) {
    if ($hook !== 'toplevel_page_sbf-admin') {
        return;
    }

    wp_enqueue_script(
        'chartjs',
        'https://cdn.jsdelivr.net/npm/chart.js',
        [],
        null,
        true
    );
}

/**
 * صفحه اصلی گزارش بریف‌ها + نمودارها + قیمت تخمینی + صفحه جزئیات
 */
function sbf_render_admin_page() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'shop_briefs';

    // اگر روی "جزئیات" کلیک شده
    if (isset($_GET['view']) && $_GET['view'] === 'detail' && !empty($_GET['id'])) {
        $id  = intval($_GET['id']);
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $id));

        if (!$row) {
            echo '<div class="wrap"><h1>بریف پیدا نشد</h1></div>';
            return;
        }

        $raw = [];
        if (!empty($row->raw_data)) {
            $decoded = json_decode($row->raw_data, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            }
        }

        $labels = [
            'business_name'         => 'نام برند / فروشگاه',
            'business_field'        => 'حوزه فعالیت',
            'business_history'      => 'سابقه فعالیت',
            'support_phone'         => 'شماره تماس / واتساپ پشتیبانی',
            'support_email'         => 'ایمیل رسمی',
            'main_goal'             => 'هدف اصلی از سایت',
            'product_type'          => 'نوع کلی محصولات',
            'product_kind'          => 'نوع محصولات',
            'product_count_range'   => 'تعداد حدودی محصولات',
            'main_categories'       => 'دسته‌بندی‌های اصلی',
            'product_attributes'    => 'ویژگی‌های مهم محصولات',
            'pricing_model'         => 'مدل قیمت‌گذاری',
            'discount_types'        => 'نوع تخفیف‌ها',
            'tax_status'            => 'وضعیت مالیات',
            'shipping_methods'      => 'روش‌های ارسال',
            'shipping_rules'        => 'قوانین هزینه ارسال',
            'free_shipping_condition' => 'شرایط ارسال رایگان',
            'gateway'              => 'درگاه‌های پرداخت',
            'payment_type'         => 'نوع پرداخت',
            'entry_channels'       => 'مسیر ورود کاربر به سایت',
            'register_flow'        => 'ثبت‌نام / مهمان',
            'customer_fields'      => 'اطلاعات موردنیاز مشتری',
            'design_references'    => 'سایت‌ها / برندهای مورد علاقه',
            'design_style'         => 'سبک طراحی',
            'brand_colors'         => 'رنگ‌های اصلی برند',
            'logo_status'          => 'وضعیت لوگو',
            'product_photos'       => 'وضعیت عکس محصولات',
            'content_needs'        => 'نیازهای محتوایی',
            'manager_role'         => 'مدیریت سایت با چه کسی است؟',
            'tech_level'           => 'سطح آشنایی با وردپرس/کامپیوتر',
            'need_training'        => 'نیاز به آموزش پنل',
            'social_accounts'      => 'شبکه‌های اجتماعی فعال',
            'marketing_priority'   => 'اولویت‌های مارکتینگ',
            'extra_services'       => 'سرویس‌های اضافه',
            'return_policy'        => 'سیاست مرجوعی / بازگشت کالا',
            'support_hours'        => 'ساعت پاسخگویی پشتیبانی',
            'warranty_details'     => 'توضیحات گارانتی محصولات',
            'timeline'             => 'زمان‌بندی مدنظر',
            'budget'               => 'بودجه حدودی',
            'extra_notes'          => 'توضیحات تکمیلی',
        ];

        $pricing_config = sbf_get_pricing_config();
        $estimated      = sbf_calculate_price($raw, $pricing_config);

        ?>
        <div class="wrap">
            <h1>جزئیات بریف #<?php echo esc_html($row->id); ?>
                <?php if ($row->business_name) : ?>
                    - <?php echo esc_html($row->business_name); ?>
                <?php endif; ?>
            </h1>

            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sbf-admin')); ?>" class="button">
                    بازگشت به لیست بریف‌ها
                </a>
            </p>

            <h2>خلاصه بریف</h2>
            <table class="widefat fixed striped" style="max-width:800px;">
                <tbody>
                <tr>
                    <th scope="row">تاریخ ثبت</th>
                    <td><?php echo esc_html($row->created_at); ?></td>
                </tr>
                <tr>
                    <th scope="row">نام برند / فروشگاه</th>
                    <td><?php echo esc_html($row->business_name); ?></td>
                </tr>
                <tr>
                    <th scope="row">هدف اصلی از سایت</th>
                    <td><?php echo esc_html($row->main_goal); ?></td>
                </tr>
                <tr>
                    <th scope="row">حوزه فعالیت</th>
                    <td><?php echo esc_html($row->product_type); ?></td>
                </tr>
                <tr>
                    <th scope="row">بودجه (متن فرم)</th>
                    <td><?php echo esc_html($row->budget); ?></td>
                </tr>
                <tr>
                    <th scope="row">برآورد قیمت (بر اساس آپشن‌ها)</th>
                    <td>
                        <?php
                        if ($estimated > 0) {
                            echo esc_html(number_format_i18n($estimated)) . ' تومان';
                        } else {
                            echo '-';
                        }
                        ?>
                    </td>
                </tr>
                </tbody>
            </table>

            <h2 style="margin-top:30px;">تمام جواب‌های فرم</h2>
            <table class="widefat fixed striped">
                <thead>
                <tr>
                    <th style="width:30%;">فیلد</th>
                    <th>مقدار ثبت‌شده</th>
                </tr>
                </thead>
                <tbody>
                <?php
                if (!empty($raw)) {
                    foreach ($raw as $key => $value) {
                        if (in_array($key, ['sbf_form_submitted', 'sbf_form_nonce_field'])) {
                            continue;
                        }

                        $label = isset($labels[$key]) ? $labels[$key] : $key;

                        if (is_array($value)) {
                            $value = implode(' ، ', array_map('sanitize_text_field', $value));
                        } else {
                            $value = sanitize_text_field($value);
                        }
                        ?>
                        <tr>
                            <td>
                                <?php echo esc_html($label); ?>
                                <br><code><?php echo esc_html($key); ?></code>
                            </td>
                            <td><?php echo nl2br(esc_html($value)); ?></td>
                        </tr>
                        <?php
                    }
                } else {
                    ?>
                    <tr><td colspan="2">هیچ داده‌ای برای این بریف ذخیره نشده.</td></tr>
                    <?php
                }
                ?>
                </tbody>
            </table>
        </div>
        <?php
        return;
    }

    // حالت عادی: لیست + نمودارها
    $rows = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC");

    $style_counts = [
        'minimal'  => 0,
        'colorful' => 0,
        'corporate'=> 0,
        'luxury'   => 0,
    ];

    $price_map    = [];
    $price_labels = [];
    $price_data   = [];

    $pricing_config = sbf_get_pricing_config();

    foreach ($rows as $row) {
        if (!empty($row->design_style)) {
            $styles = explode(',', $row->design_style);
            foreach ($styles as $st) {
                $st = trim($st);
                if (isset($style_counts[$st])) {
                    $style_counts[$st]++;
                }
            }
        }

        $raw = [];
        if (!empty($row->raw_data)) {
            $decoded = json_decode($row->raw_data, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            }
        }

        $estimated = sbf_calculate_price($raw, $pricing_config);
        $price_map[$row->id] = $estimated;
        $price_labels[] = '#' . $row->id;
        $price_data[]   = $estimated;
    }

    $labels_design = ['مینیمال', 'رنگارنگ', 'رسمی', 'لوکس'];
    $data_design   = [
        $style_counts['minimal'],
        $style_counts['colorful'],
        $style_counts['corporate'],
        $style_counts['luxury'],
    ];
    ?>
    <div class="wrap">
        <h1>گزارش بریف فروشگاه‌ها</h1>

        <h2>نمودار سبک طراحی انتخاب‌شده</h2>
        <canvas id="sbfDesignChart" width="400" height="200"></canvas>

        <h2 style="margin-top:40px;">نمودار قیمت تخمینی پروژه‌ها (بر اساس بریف)</h2>
        <canvas id="sbfPriceChart" width="400" height="220"></canvas>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const ctx1 = document.getElementById('sbfDesignChart').getContext('2d');
                new Chart(ctx1, {
                    type: 'bar',
                    data: {
                        labels: <?php echo wp_json_encode($labels_design); ?>,
                        datasets: [{
                            label: 'تعداد انتخاب',
                            data: <?php echo wp_json_encode($data_design); ?>,
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { display: true }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { stepSize: 1 }
                            }
                        }
                    }
                });

                const ctx2 = document.getElementById('sbfPriceChart').getContext('2d');
                new Chart(ctx2, {
                    type: 'line',
                    data: {
                        labels: <?php echo wp_json_encode($price_labels); ?>,
                        datasets: [{
                            label: 'برآورد قیمت (تومان)',
                            data: <?php echo wp_json_encode($price_data); ?>,
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { display: true }
                        },
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            });
        </script>

        <h2 style="margin-top:40px;">لیست آخرین بریف‌ها</h2>
        <table class="widefat fixed striped">
            <thead>
            <tr>
                <th>ID</th>
                <th>تاریخ</th>
                <th>نام برند</th>
                <th>هدف اصلی</th>
                <th>حوزه فعالیت</th>
                <th>بودجه (متن فرم)</th>
                <th>برآورد قیمت (تومان)</th>
                <th>جزئیات</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($rows): ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo esc_html($row->id); ?></td>
                        <td><?php echo esc_html($row->created_at); ?></td>
                        <td><?php echo esc_html($row->business_name); ?></td>
                        <td><?php echo esc_html($row->main_goal); ?></td>
                        <td><?php echo esc_html($row->product_type); ?></td>
                        <td><?php echo esc_html($row->budget); ?></td>
                        <td>
                            <?php
                            $price = isset($price_map[$row->id]) ? (int)$price_map[$row->id] : 0;
                            echo $price ? esc_html(number_format_i18n($price)) : '-';
                            ?>
                        </td>
                        <td>
                            <a href="<?php echo esc_url(
                                admin_url('admin.php?page=sbf-admin&view=detail&id=' . intval($row->id))
                            ); ?>">
                                مشاهده جزئیات
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8">هنوز فرمی ثبت نشده.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

/**
 * صفحه تنظیمات قیمت‌گذاری
 */
function sbf_render_pricing_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (isset($_POST['sbf_pricing_save']) &&
        isset($_POST['sbf_pricing_nonce_field']) &&
        wp_verify_nonce($_POST['sbf_pricing_nonce_field'], 'sbf_pricing_nonce')) {

        $config = [
            'base_price'          => intval($_POST['base_price'] ?? 0),
            'product_under_50'    => intval($_POST['product_under_50'] ?? 0),
            'product_50_500'      => intval($_POST['product_50_500'] ?? 0),
            'product_over_500'    => intval($_POST['product_over_500'] ?? 0),
            'marketing_seo'       => intval($_POST['marketing_seo'] ?? 0),
            'marketing_instagram' => intval($_POST['marketing_instagram'] ?? 0),
            'marketing_ads'       => intval($_POST['marketing_ads'] ?? 0),
            'extra_ga_gsc'        => intval($_POST['extra_ga_gsc'] ?? 0),
            'extra_sms'           => intval($_POST['extra_sms'] ?? 0),
            'extra_crm_acc'       => intval($_POST['extra_crm_acc'] ?? 0),
        ];

        update_option('sbf_pricing_config', $config);

        echo '<div class="updated"><p>تنظیمات قیمت‌گذاری ذخیره شد ✅</p></div>';
    }

    $config = sbf_get_pricing_config();
    ?>
    <div class="wrap">
        <h1>تنظیمات قیمت‌گذاری بریف فروشگاه</h1>
        <p>اینجا تعیین می‌کنی هر آپشن تقریباً چقدر روی قیمت پروژه اضافه کنه (اعداد به تومان).</p>

        <form method="post">
            <?php wp_nonce_field('sbf_pricing_nonce', 'sbf_pricing_nonce_field'); ?>

            <table class="form-table">
                <tr>
                    <th scope="row">قیمت پایه پروژه</th>
                    <td>
                        <input type="number" name="base_price" value="<?php echo esc_attr($config['base_price']); ?>" class="regular-text">
                        <p class="description">حداقل مبلغ برای هر پروژه (ستاپ وردپرس، ووکامرس، قالب، ACF، ریسپانسیو پایه).</p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">بر اساس تعداد محصول</th>
                    <td>
                        <p>
                            زیر ۵۰ محصول:
                            <input type="number" name="product_under_50" value="<?php echo esc_attr($config['product_under_50']); ?>" style="width:150px;">
                        </p>
                        <p>
                            ۵۰ تا ۵۰۰ محصول:
                            <input type="number" name="product_50_500" value="<?php echo esc_attr($config['product_50_500']); ?>" style="width:150px;">
                        </p>
                        <p>
                            بیشتر از ۵۰۰ محصول:
                            <input type="number" name="product_over_500" value="<?php echo esc_attr($config['product_over_500']); ?>" style="width:150px;">
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">اولویت‌های مارکتینگ</th>
                    <td>
                        <p>
                            سئو (SEO، ساختار URL، اسکیما، بلاگ و...):
                            <input type="number" name="marketing_seo" value="<?php echo esc_attr($config['marketing_seo']); ?>" style="width:150px;">
                        </p>
                        <p>
                            اتصال به اینستاگرام (فید، لینک محصول و...):
                            <input type="number" name="marketing_instagram" value="<?php echo esc_attr($config['marketing_instagram']); ?>" style="width:150px;">
                        </p>
                        <p>
                            آماده‌سازی برای تبلیغات (لندینگ‌ها، تگ‌های لازم و...):
                            <input type="number" name="marketing_ads" value="<?php echo esc_attr($config['marketing_ads']); ?>" style="width:150px;">
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">سرویس‌های اضافه</th>
                    <td>
                        <p>
                            گوگل آنالیتیکس / سرچ کنسول:
                            <input type="number" name="extra_ga_gsc" value="<?php echo esc_attr($config['extra_ga_gsc']); ?>" style="width:150px;">
                        </p>
                        <p>
                            سیستم پیامکی متصل به سفارش‌ها:
                            <input type="number" name="extra_sms" value="<?php echo esc_attr($config['extra_sms']); ?>" style="width:150px;">
                        </p>
                        <p>
                            اتصال به CRM / نرم‌افزار حسابداری:
                            <input type="number" name="extra_crm_acc" value="<?php echo esc_attr($config['extra_crm_acc']); ?>" style="width:150px;">
                        </p>
                    </td>
                </tr>
            </table>

            <p>
                <button type="submit" name="sbf_pricing_save" class="button button-primary">ذخیره تنظیمات</button>
            </p>
        </form>
    </div>
    <?php
}
