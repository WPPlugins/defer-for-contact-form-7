<?php
defined('ABSPATH') || exit;

/**
 * Окно «Спасибо за обновление» (PLAYBOOK плагинов, раздел 10).
 *
 * Одно закрываемое окно после обновления на версию, у которой есть заметки
 * (cf7defer_release_notes()). Только экран «Плагины» и страница настроек плагина,
 * только manage_options. Закрытие — user meta = версия; без закрытия окно пропадает
 * само через DAYS дней. При первой установке окна нет (не с чего обновляться).
 * Ссылка «See what's new» ведёт на запись релиза на rowan-web.ru (якорь <slug>-<x-y-z>).
 *
 * Эталон для других плагинов: скопировать файл, update-notice.js/.css, заменить префикс
 * cf7defer/CF7DEFER, SLUG, NAME и функцию заметок.
 */
final class CF7Defer_Update_Notice
{
    const SLUG      = 'defer-for-contact-form-7'; // wp.org slug — он же префикс якоря на странице релизов
    const NAME      = 'Defer for Contact Form 7';
    const OPTION    = 'cf7defer_update_notice';   // ['version' => обновились до, 'time' => когда]
    const DISMISSED = 'cf7defer_notice_dismissed'; // user meta: версия, для которой окно закрыто
    const AJAX      = 'cf7defer_dismiss_update_notice';
    const DAYS      = 14;

    /** @var string[] screen id страниц плагина, где показываем окно (кроме «Плагины»). */
    private static $screens = array();

    public static function init()
    {
        add_action('admin_notices', array(__CLASS__, 'render'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'));
        add_action('wp_ajax_' . self::AJAX, array(__CLASS__, 'dismiss'));
    }

    /** Страница плагина (hook suffix из add_submenu_page()). */
    public static function add_screen($hook_suffix)
    {
        if ($hook_suffix) {
            self::$screens[] = $hook_suffix;
        }
    }

    /**
     * Вызывать, когда сохранённая версия отличается от текущей. Пишет только факт
     * обновления; есть ли у версии заметки — решает render() (здесь ещё рано для __()).
     */
    public static function on_upgrade($from, $to)
    {
        if (!$from || version_compare($from, $to, '>=')) {
            return; // первая установка или откат — окна нет
        }
        update_option(self::OPTION, array('version' => $to, 'time' => time()), false);
    }

    /** Версия, для которой сейчас нужно окно, или ''. */
    private static function pending_version()
    {
        if (!current_user_can('manage_options')) {
            return '';
        }
        $state = get_option(self::OPTION);
        if (!is_array($state) || empty($state['version']) || CF7DEFER_VERSION !== $state['version']) {
            return '';
        }
        if (time() - (int) $state['time'] > self::DAYS * DAY_IN_SECONDS) {
            return '';
        }
        if (get_user_meta(get_current_user_id(), self::DISMISSED, true) === $state['version']) {
            return '';
        }
        $notes = cf7defer_release_notes();
        return empty($notes[$state['version']]) ? '' : $state['version'];
    }

    private static function on_allowed_screen()
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen && ('plugins' === $screen->id || in_array($screen->id, self::$screens, true));
    }

    public static function enqueue()
    {
        if (!self::on_allowed_screen() || '' === self::pending_version()) {
            return;
        }
        wp_enqueue_style('cf7defer-update-notice', CF7DEFER_URL . 'assets/css/update-notice.css', array(), CF7DEFER_VERSION);
        wp_enqueue_script('cf7defer-update-notice', CF7DEFER_URL . 'assets/js/update-notice.js', array(), CF7DEFER_VERSION, true);
        wp_localize_script('cf7defer-update-notice', 'cf7deferUpdateNotice', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'action'  => self::AJAX,
            'nonce'   => wp_create_nonce(self::AJAX),
        ));
    }

    /** Ссылка на запись релиза: RU-локаль пользователя → /releases/, иначе /en/releases/. */
    private static function release_url($version)
    {
        $base = 0 === strpos(get_user_locale(), 'ru') ? 'https://rowan-web.ru/releases/' : 'https://rowan-web.ru/en/releases/';
        $url  = add_query_arg(
            array(
                'utm_source'   => 'wp-admin',
                'utm_medium'   => 'update-notice',
                'utm_campaign' => self::SLUG,
            ),
            $base
        );
        return $url . '#' . self::SLUG . '-' . str_replace('.', '-', $version);
    }

    public static function render()
    {
        if (!self::on_allowed_screen()) {
            return;
        }
        $version = self::pending_version();
        if ('' === $version) {
            return;
        }
        $notes = cf7defer_release_notes();
        // Во free — одна неброская ссылка на Pro; в Pro её нет (тот же признак, что и на странице настроек).
        $pro_url = has_action('cf7defer_render_pro_captcha') ? '' : cf7defer_product_url(true);
        ?>
        <div class="notice notice-info is-dismissible cf7defer-update-notice">
            <p class="cf7defer-update-notice__title">
                <strong>
                    <?php
                    /* translators: 1: plugin name, 2: version number */
                    echo esc_html(sprintf(__('Thanks for updating to %1$s %2$s!', 'defer-for-contact-form-7'), self::NAME, $version));
                    ?>
                </strong>
            </p>
            <ul class="cf7defer-update-notice__list">
                <?php foreach ($notes[$version] as $item) : ?>
                    <li><?php echo esc_html($item); ?></li>
                <?php endforeach; ?>
            </ul>
            <p>
                <a href="<?php echo esc_url(self::release_url($version)); ?>" target="_blank" rel="noopener"><?php esc_html_e('See what’s new', 'defer-for-contact-form-7'); ?></a>
                <?php if ($pro_url) : ?>
                    <span class="cf7defer-update-notice__sep" aria-hidden="true">·</span>
                    <a class="cf7defer-update-notice__pro" href="<?php echo esc_url($pro_url); ?>"><?php esc_html_e('About the Pro version', 'defer-for-contact-form-7'); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    public static function dismiss()
    {
        check_ajax_referer(self::AJAX, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        $state = get_option(self::OPTION);
        if (is_array($state) && !empty($state['version'])) {
            update_user_meta(get_current_user_id(), self::DISMISSED, $state['version']);
        }
        wp_send_json_success();
    }
}

/**
 * Заметки к версиям для окна «Спасибо за обновление»: версия → 2–3 пункта о главном.
 * Версии без заметок (патчи) окна не получают. Pro заменяет пункты через фильтр
 * cf7defer_release_notes — во free только то, что есть во free.
 */
function cf7defer_release_notes()
{
    return apply_filters('cf7defer_release_notes', array(
        '1.4.0' => array(
            __('A refreshed settings page with clearer cards, status messages and accessible controls.', 'defer-for-contact-form-7'),
            __('Confirmation dialogs protect captcha migration and statistics reset.', 'defer-for-contact-form-7'),
            __('Protection status shows saved settings and recorded verification issues without running checks on page load.', 'defer-for-contact-form-7'),
        ),
        '1.3.0' => array(
            __('The settings page now tells you when another captcha — Contact Form 7’s built-in reCAPTCHA or Turnstile, or the “Captcha by Yandex” plugin — loads its script on every page of the site.', 'defer-for-contact-form-7'),
            __('Leftover [yandex_captcha] tags no longer show up as text in forms after “Captcha by Yandex” is deactivated.', 'defer-for-contact-form-7'),
        ),
    ));
}
