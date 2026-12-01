<?php
defined('ABSPATH') || exit;

/**
 * Settings page: a submenu under the Contact Form 7 menu ("wpcf7-dashboard" since CF7 6.2, "wpcf7" before).
 * Uses the standard Settings API; everything lives in one option array CF7DEFER_OPTION.
 *
 * Free/Pro: этот файл попадает во free-сборку, поэтому здесь НЕТ проверок лицензии
 * (правило ревью wp.org про trialware). Pro-секции выводятся только через хуки
 * cf7defer_render_pro_captcha / cf7defer_render_pro_stats — на них подписывается
 * premium-модуль, который грузится лишь под can_use_premium_code__premium_only().
 * Нет подписчика → вместо секции простой текст-апселл, без серых/заблокированных полей.
 */

add_action('admin_menu', 'cf7defer_admin_menu', 20);
function cf7defer_admin_menu()
{
    $hook = add_submenu_page(
        cf7defer_cf7_menu_parent(),       // parent — the CF7 menu (see the main plugin file)
        __('Defer', 'defer-for-contact-form-7'),         // page title
        __('Performance', 'defer-for-contact-form-7'),   // menu label
        'manage_options',
        'cf7defer',
        'cf7defer_render_page'
    );

    if ($hook) {
        add_action('admin_print_styles-' . $hook, 'cf7defer_admin_assets');
        CF7Defer_Update_Notice::add_screen($hook);
    }
}

/** CSS (и Pro-скрипты через хук) — только на своей странице настроек. */
function cf7defer_admin_assets()
{
    wp_enqueue_style('cf7defer-admin', CF7DEFER_URL . 'assets/css/admin.css', array(), CF7DEFER_VERSION);
    wp_enqueue_script('cf7defer-admin', CF7DEFER_URL . 'assets/js/admin.js', array(), CF7DEFER_VERSION, true);
    wp_localize_script('cf7defer-admin', 'cf7deferAdmin', array(
        'cancel' => __('Cancel', 'defer-for-contact-form-7'),
        'confirm' => __('Continue', 'defer-for-contact-form-7'),
    ));
    do_action('cf7defer_admin_assets');
}

add_action('admin_init', 'cf7defer_register_settings');
function cf7defer_register_settings()
{
    register_setting('cf7defer_group', CF7DEFER_OPTION, array(
        'type'              => 'array',
        'sanitize_callback' => 'cf7defer_sanitize',
        'default'           => cf7defer_defaults(),
    ));
}

/**
 * Sanitize every field. Checkboxes → 0/1. Premium-модуль добавляет свои поля
 * через фильтр cf7defer_sanitize.
 */
function cf7defer_sanitize($input)
{
    $input = is_array($input) ? array_filter($input, 'is_scalar') : array();

    $min_seconds = isset($input['timetrap_min_seconds']) ? absint($input['timetrap_min_seconds']) : 3;

    $out = array(
        'defer_core'           => empty($input['defer_core']) ? 0 : 1,
        'defer_cf7_js'         => empty($input['defer_cf7_js']) ? 0 : 1,
        'async_css'            => empty($input['async_css']) ? 0 : 1,
        'honeypot_enabled'     => empty($input['honeypot_enabled']) ? 0 : 1,
        'timetrap_enabled'     => empty($input['timetrap_enabled']) ? 0 : 1,
        'timetrap_min_seconds' => min(60, max(1, $min_seconds)),
    );
    return apply_filters('cf7defer_sanitize', $out, $input);
}

/** Ссылка на апгрейд (отдаёт Freemius через фильтр в главном файле) или пусто. */
function cf7defer_upgrade_link()
{
    $upgrade_url = apply_filters('cf7defer_upgrade_url', '');
    $cta         = __('Available in the Pro version', 'defer-for-contact-form-7');

    if ($upgrade_url) {
        echo '<a class="button" href="' . esc_url($upgrade_url) . '">' . esc_html($cta) . '</a>';
    } else {
        echo '<strong>' . esc_html($cta) . '.</strong>';
    }
}

/** A setting card: explanation above, controls aligned at the bottom. */
function cf7defer_toggle_card($key, $title, $description, $o)
{
    ?>
    <article class="cf7defer-card cf7defer-setting">
        <h3><?php echo esc_html($title); ?></h3>
        <p class="description"><?php echo esc_html($description); ?></p>
        <label class="cf7defer-toggle">
            <input type="checkbox" name="<?php echo esc_attr(CF7DEFER_OPTION); ?>[<?php echo esc_attr($key); ?>]" value="1" <?php checked($o[$key], 1); ?> />
            <span><?php esc_html_e('Enabled', 'defer-for-contact-form-7'); ?><span class="screen-reader-text"> — <?php echo esc_html($title); ?></span></span>
        </label>
        <?php if ('timetrap_enabled' === $key) : ?>
            <div class="cf7defer-field">
                <label for="cf7defer_timetrap_min"><?php esc_html_e('Minimum time on page before sending, seconds:', 'defer-for-contact-form-7'); ?></label>
                <input type="number" id="cf7defer_timetrap_min" class="small-text" min="1" max="60" step="1" name="<?php echo esc_attr(CF7DEFER_OPTION); ?>[timetrap_min_seconds]" value="<?php echo esc_attr($o['timetrap_min_seconds']); ?>" />
                <p class="description"><?php esc_html_e('Default 3. Works with page caching: the time is measured in the visitor’s browser.', 'defer-for-contact-form-7'); ?></p>
            </div>
        <?php endif; ?>
    </article>
    <?php
}

function cf7defer_render_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $o = wp_parse_args(get_option(CF7DEFER_OPTION, array()), cf7defer_defaults());
    $sources = cf7defer_captcha_sources();
    ?>
    <div class="wrap cf7defer-wrap">
        <h1 class="cf7defer-heading">
            <img src="<?php echo esc_url(CF7DEFER_URL . 'assets/images/icon.svg'); ?>" width="36" height="36" alt="" />
            <?php esc_html_e('CF7 Performance — Defer', 'defer-for-contact-form-7'); ?>
            <span class="cf7defer-chip"><?php echo has_action('cf7defer_render_pro_captcha') ? 'PRO' : 'FREE'; ?> · <?php echo esc_html(CF7DEFER_VERSION); ?></span>
        </h1>
        <p class="cf7defer-intro">
            <?php esc_html_e('Faster forms. Less spam. Captcha only when it is needed.', 'defer-for-contact-form-7'); ?>
            <a href="<?php echo esc_url(cf7defer_product_url()); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Plugin page / documentation', 'defer-for-contact-form-7'); ?></a>
        </p>
        <div class="cf7defer-results"><?php settings_errors(); ?></div>
        <?php cf7defer_review_render(); ?>
        <?php cf7defer_render_protection_status($o, $sources); ?>
        <?php cf7defer_render_migration($sources); ?>
        <form method="post" action="options.php">
            <?php settings_fields('cf7defer_group'); ?>
            <section class="cf7defer-section" aria-labelledby="cf7defer-performance-title">
                <h2 id="cf7defer-performance-title"><?php esc_html_e('Performance', 'defer-for-contact-form-7'); ?></h2>
                <div class="cf7defer-grid2">
                    <?php
                    cf7defer_toggle_card('defer_core', __('Move wp-hooks/wp-i18n to the footer', 'defer-for-contact-form-7'), __('Removes the first-paint block caused by CF7’s dependency scripts. Safe on every page.', 'defer-for-contact-form-7'), $o);
                    cf7defer_toggle_card('defer_cf7_js', __('Defer CF7 form scripts until interaction', 'defer-for-contact-form-7'), __('Loads swv and contact-form-7 index.js only on first form interaction (focus, pointer, hover, or submit), eliminating startup forced reflow and schema requests.', 'defer-for-contact-form-7'), $o);
                    cf7defer_toggle_card('async_css', __('Async-load CF7 CSS', 'defer-for-contact-form-7'), __('Form styles load via media=print + onload. The form may flash unstyled for ~50 ms — no effect on logic.', 'defer-for-contact-form-7'), $o);
                    ?>
                </div>
            </section>
            <section class="cf7defer-section" aria-labelledby="cf7defer-antispam-title">
                <h2 id="cf7defer-antispam-title"><?php esc_html_e('Lightweight anti-spam', 'defer-for-contact-form-7'); ?></h2>
                <p class="description"><?php esc_html_e('No external services and no extra requests. Both checks are off by default — turn them on if you don’t already use another anti-spam plugin for your forms.', 'defer-for-contact-form-7'); ?></p>
                <div class="cf7defer-grid2">
                    <?php
                    cf7defer_toggle_card('honeypot_enabled', __('Honeypot field', 'defer-for-contact-form-7'), __('Adds a field hidden from visitors to every form. Bots fill it in — such submissions are marked as spam.', 'defer-for-contact-form-7'), $o);
                    cf7defer_toggle_card('timetrap_enabled', __('Time trap', 'defer-for-contact-form-7'), __('Marks as spam submissions sent faster than a human could fill in the form, and submissions from clients without JavaScript.', 'defer-for-contact-form-7'), $o);
                    ?>
                </div>
            </section>
            <?php
            if (has_action('cf7defer_render_pro_captcha')) {
                do_action('cf7defer_render_pro_captcha', $o);
            } else {
                cf7defer_render_captcha_upsell();
            }
            ?>
            <div class="cf7defer-save"><?php submit_button(__('Save changes', 'defer-for-contact-form-7'), 'primary', 'submit', false); ?></div>
        </form>
        <?php cf7defer_render_stats(); ?>
    </div>
    <?php
}

/**
 * Апселл ленивой капчи: только описание и ссылка. Никаких полей — ни активных,
 * ни заблокированных (иначе это trialware по правилам wp.org).
 */
function cf7defer_render_captcha_upsell()
{
    ?>
    <section class="cf7defer-card cf7defer-pro-upsell">
        <h2 class="title">
            <?php esc_html_e('Lazy Anti-Spam Captcha', 'defer-for-contact-form-7'); ?>
            <span class="cf7defer-pro-badge">PRO</span>
        </h2>
        <div class="cf7defer-upsell-description">
            <p>
                <?php esc_html_e('Spam protection without a PageSpeed hit: choose Google reCAPTCHA v3, Yandex SmartCaptcha (invisible, works reliably from Russia) or Cloudflare Turnstile — the provider’s script loads only on the first interaction with a form, and the check is server-side.', 'defer-for-contact-form-7'); ?>
                <?php cf7defer_upgrade_link(); ?>
            </p>
        </div>
    </section>
    <?php
}

/** Блок статистики под формой настроек: общий счётчик (free) + Pro-детализация через хук. */
function cf7defer_render_stats()
{
    $stats = cf7defer_spam_stats();
    ?>
    <section class="cf7defer-section cf7defer-statistics" aria-labelledby="cf7defer-stats-title">
    <h2 id="cf7defer-stats-title"><?php esc_html_e('Blocked spam', 'defer-for-contact-form-7'); ?></h2>
    <div class="cf7defer-card cf7defer-stats-summary"><span class="cf7defer-big"><?php echo esc_html(number_format_i18n($stats['total'])); ?></span><p class="cf7defer-stats-total">
        <?php
        if ($stats['total'] > 0) {
            printf(
                /* translators: 1: number of blocked submissions, 2: date counting started */
                esc_html(_n('%1$s spam submission blocked since %2$s.', '%1$s spam submissions blocked since %2$s.', $stats['total'], 'defer-for-contact-form-7')),
                '<strong>' . esc_html(number_format_i18n($stats['total'])) . '</strong>',
                esc_html(date_i18n(get_option('date_format'), $stats['since']))
            );
        } else {
            esc_html_e('Nothing blocked yet. Submissions stopped by the honeypot, the time trap or the captcha are counted here.', 'defer-for-contact-form-7');
        }
        ?>
    </p></div>
    <?php
    if (has_action('cf7defer_render_pro_stats')) {
        do_action('cf7defer_render_pro_stats', $stats);
    } else {
        ?>
        <p class="description cf7defer-narrow">
            <?php esc_html_e('Breakdown by reason, a 30-day chart and a log of what bots typed into your forms.', 'defer-for-contact-form-7'); ?>
            <?php cf7defer_upgrade_link(); ?>
        </p>
        <?php
    }
    echo '</section>';
}
