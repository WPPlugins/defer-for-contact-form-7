<?php
defined('ABSPATH') || exit;

/**
 * Settings page: a submenu under the Contact Form 7 menu (slug "wpcf7").
 * Uses the standard Settings API; everything lives in one option array CF7DEFER_OPTION.
 */

add_action('admin_menu', 'cf7defer_admin_menu', 20);
function cf7defer_admin_menu()
{
    add_submenu_page(
        'wpcf7',                          // parent — the CF7 menu
        __('Defer', 'defer-for-contact-form-7'),         // page title
        __('Performance', 'defer-for-contact-form-7'),   // menu label
        'manage_options',
        'cf7defer',
        'cf7defer_render_page'
    );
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
    $out = array(
        'defer_core' => empty($input['defer_core']) ? 0 : 1,
        'async_css'  => empty($input['async_css']) ? 0 : 1,
    );
    return apply_filters('cf7defer_sanitize', $out, $input);
}

function cf7defer_render_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    // get_option directly — the cf7defer_get_options cache may have warmed before saving.
    $o = wp_parse_args(get_option(CF7DEFER_OPTION, array()), cf7defer_defaults());
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('CF7 Performance — Defer', 'defer-for-contact-form-7'); ?></h1>

        <form method="post" action="options.php">
            <?php settings_fields('cf7defer_group'); ?>

            <h2 class="title"><?php esc_html_e('Take CF7 off the critical rendering path', 'defer-for-contact-form-7'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Move wp-hooks/wp-i18n to the footer', 'defer-for-contact-form-7'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(CF7DEFER_OPTION); ?>[defer_core]" value="1" <?php checked($o['defer_core'], 1); ?> />
                            <?php esc_html_e('Removes the first-paint block caused by CF7’s dependency scripts. Safe on every page.', 'defer-for-contact-form-7'); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Async-load CF7 CSS', 'defer-for-contact-form-7'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(CF7DEFER_OPTION); ?>[async_css]" value="1" <?php checked($o['async_css'], 1); ?> />
                            <?php esc_html_e('Form styles load via media=print + onload. The form may flash unstyled for ~50 ms — no effect on logic.', 'defer-for-contact-form-7'); ?>
                        </label>
                    </td>
                </tr>
            </table>

            <?php
            // Premium: реальные поля reCAPTCHA для покупателей; иначе — тизер с апселлом.
            // can_use_premium_code() (без суффикса __premium_only) остаётся в free-сборке
            // и там всегда false → показывается тизер.
            if (function_exists('cf7defer_fs') && cf7defer_fs()->can_use_premium_code() && function_exists('cf7defer_render_recaptcha_settings')) {
                cf7defer_render_recaptcha_settings();
            } else {
                cf7defer_render_recaptcha_teaser();
            }
            ?>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

/**
 * Тизер платной фичи: секция reCAPTCHA показана визуально, но все поля disabled и
 * вне формы настроек — никакого функционала и ничего не сохраняется. Апселл к Pro.
 */
function cf7defer_render_recaptcha_teaser()
{
    // Upgrade-ссылку отдаёт Freemius (fs()->get_upgrade_url()) через этот фильтр.
    // Пока пусто — показываем текст без ссылки, чтобы не было битого/чужого URL.
    $upgrade_url = apply_filters('cf7defer_upgrade_url', '');

    $intro = __('Spam protection without a PageSpeed hit: Google’s api.js loads only on the first interaction with a form, and the score check is server-side.', 'defer-for-contact-form-7');
    $cta   = __('Available in the Pro version', 'defer-for-contact-form-7');
    ?>
    <div style="opacity:.7;pointer-events:none;margin-top:28px;border-top:1px solid #dcdcde;padding-top:8px">
        <h2 class="title">
            <?php esc_html_e('Lazy reCAPTCHA v3', 'defer-for-contact-form-7'); ?>
            <span style="display:inline-block;margin-left:8px;padding:1px 8px;border-radius:10px;background:#2271b1;color:#fff;font-size:11px;font-weight:600;vertical-align:middle;letter-spacing:.3px">PRO</span>
        </h2>
    </div>
    <div class="notice notice-info inline" style="margin:0 0 4px;max-width:46em">
        <p>
            <?php echo esc_html($intro); ?>
            <?php if ($upgrade_url) : ?>
                <a href="<?php echo esc_url($upgrade_url); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html($cta); ?></strong></a>.
            <?php else : ?>
                <strong><?php echo esc_html($cta); ?>.</strong>
            <?php endif; ?>
        </p>
    </div>
    <div style="opacity:.55;pointer-events:none;user-select:none" aria-hidden="true">
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Enable reCAPTCHA v3', 'defer-for-contact-form-7'); ?></th>
                <td><label><input type="checkbox" disabled /> <?php esc_html_e('Activates protection (both keys below are required).', 'defer-for-contact-form-7'); ?></label></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Site Key (public)', 'defer-for-contact-form-7'); ?></th>
                <td><input type="text" class="regular-text" placeholder="6Lxxxxx…" disabled /></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Secret Key', 'defer-for-contact-form-7'); ?></th>
                <td><input type="password" class="regular-text" placeholder="6Lxxxxx…" disabled /></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Score threshold', 'defer-for-contact-form-7'); ?></th>
                <td><input type="number" step="0.1" min="0" max="1" value="0.5" disabled /></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Action name', 'defer-for-contact-form-7'); ?></th>
                <td><input type="text" class="regular-text" value="cf7" disabled /></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Hide the reCAPTCHA badge', 'defer-for-contact-form-7'); ?></th>
                <td><label><input type="checkbox" checked disabled /> <?php esc_html_e('Hides the floating badge and adds a text disclaimer below the form (required by Google ToS when the badge is hidden).', 'defer-for-contact-form-7'); ?></label></td>
            </tr>
        </table>
    </div>
    <?php
}
