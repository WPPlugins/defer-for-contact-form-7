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
    $input = is_array($input) ? $input : array();

    $min_seconds = isset($input['timetrap_min_seconds']) ? absint($input['timetrap_min_seconds']) : 3;

    $out = array(
        'defer_core'           => empty($input['defer_core']) ? 0 : 1,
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
        echo '<a href="' . esc_url($upgrade_url) . '"><strong>' . esc_html($cta) . '</strong></a>.';
    } else {
        echo '<strong>' . esc_html($cta) . '.</strong>';
    }
}

function cf7defer_render_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    // get_option directly — the cf7defer_get_options cache may have warmed before saving.
    $o   = wp_parse_args(get_option(CF7DEFER_OPTION, array()), cf7defer_defaults());
    $opt = CF7DEFER_OPTION;
    ?>
    <div class="wrap cf7defer-wrap">
        <h1><?php esc_html_e('CF7 Performance — Defer', 'defer-for-contact-form-7'); ?></h1>

        <?php cf7defer_review_render(); ?>

        <?php cf7defer_render_migration(); ?>

        <form method="post" action="options.php">
            <?php settings_fields('cf7defer_group'); ?>

            <h2 class="title"><?php esc_html_e('Take CF7 off the critical rendering path', 'defer-for-contact-form-7'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Move wp-hooks/wp-i18n to the footer', 'defer-for-contact-form-7'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr($opt); ?>[defer_core]" value="1" <?php checked($o['defer_core'], 1); ?> />
                            <?php esc_html_e('Removes the first-paint block caused by CF7’s dependency scripts. Safe on every page.', 'defer-for-contact-form-7'); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Async-load CF7 CSS', 'defer-for-contact-form-7'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr($opt); ?>[async_css]" value="1" <?php checked($o['async_css'], 1); ?> />
                            <?php esc_html_e('Form styles load via media=print + onload. The form may flash unstyled for ~50 ms — no effect on logic.', 'defer-for-contact-form-7'); ?>
                        </label>
                    </td>
                </tr>
            </table>

            <h2 class="title"><?php esc_html_e('Lightweight anti-spam', 'defer-for-contact-form-7'); ?></h2>
            <p class="description cf7defer-narrow">
                <?php esc_html_e('No external services and no extra requests. Both checks are off by default — turn them on if you don’t already use another anti-spam plugin for your forms.', 'defer-for-contact-form-7'); ?>
            </p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Honeypot field', 'defer-for-contact-form-7'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr($opt); ?>[honeypot_enabled]" value="1" <?php checked($o['honeypot_enabled'], 1); ?> />
                            <?php esc_html_e('Adds a field hidden from visitors to every form. Bots fill it in — such submissions are marked as spam.', 'defer-for-contact-form-7'); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Time trap', 'defer-for-contact-form-7'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr($opt); ?>[timetrap_enabled]" value="1" <?php checked($o['timetrap_enabled'], 1); ?> />
                            <?php esc_html_e('Marks as spam submissions sent faster than a human could fill in the form, and submissions from clients without JavaScript.', 'defer-for-contact-form-7'); ?>
                        </label>
                        <p>
                            <label for="cf7defer_timetrap_min">
                                <?php esc_html_e('Minimum time on page before sending, seconds:', 'defer-for-contact-form-7'); ?>
                            </label>
                            <input type="number" id="cf7defer_timetrap_min" class="small-text" min="1" max="60" step="1" name="<?php echo esc_attr($opt); ?>[timetrap_min_seconds]" value="<?php echo esc_attr($o['timetrap_min_seconds']); ?>" />
                        </p>
                        <p class="description"><?php esc_html_e('Default 3. Works with page caching: the time is measured in the visitor’s browser.', 'defer-for-contact-form-7'); ?></p>
                    </td>
                </tr>
            </table>

            <?php
            if (has_action('cf7defer_render_pro_captcha')) {
                do_action('cf7defer_render_pro_captcha', $o);
            } else {
                cf7defer_render_captcha_upsell();
            }
            ?>

            <?php submit_button(); ?>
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
    <div class="cf7defer-pro-upsell">
        <h2 class="title">
            <?php esc_html_e('Lazy Anti-Spam Captcha', 'defer-for-contact-form-7'); ?>
            <span class="cf7defer-pro-badge">PRO</span>
        </h2>
        <div class="notice notice-info inline cf7defer-narrow">
            <p>
                <?php esc_html_e('Spam protection without a PageSpeed hit: choose Google reCAPTCHA v3, Yandex SmartCaptcha (invisible, works reliably from Russia) or Cloudflare Turnstile — the provider’s script loads only on the first interaction with a form, and the check is server-side.', 'defer-for-contact-form-7'); ?>
                <?php cf7defer_upgrade_link(); ?>
            </p>
        </div>
    </div>
    <?php
}

/** Блок статистики под формой настроек: общий счётчик (free) + Pro-детализация через хук. */
function cf7defer_render_stats()
{
    $stats = cf7defer_spam_stats();
    ?>
    <hr />
    <h2 class="title"><?php esc_html_e('Blocked spam', 'defer-for-contact-form-7'); ?></h2>
    <p class="cf7defer-stats-total">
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
    </p>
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
}
