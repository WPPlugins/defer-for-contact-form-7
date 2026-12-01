<?php

/**
 * Plugin Name:       Defer for Contact Form 7
 * Plugin URI:        https://rowan-web.ru/en/plugins/defer-for-contact-form-7/
 * Description:       Takes Contact Form 7 off the critical rendering path: moves its head scripts to the footer and loads the form CSS asynchronously. No PageSpeed hit.
 * Version:           1.4.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  contact-form-7
 * Author:            Vitalii Ryabinin
 * Author URI:        https://rowan-web.ru/en/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       defer-for-contact-form-7
 *
 * Зависимость от Contact Form 7 — строгая: без активного CF7 плагин не делает ничего.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'cf7defer_fs' ) ) {
    // Free-версия уже загрузила SDK (момент свопа free→premium) — просто обновляем
    // basename, не запуская плагин повторно (иначе redeclare-фаталы).
    cf7defer_fs()->set_basename( false, __FILE__ );
} else {
    /**
     * Родительский пункт меню Contact Form 7 для нашей страницы настроек.
     *
     * CF7 6.2 перенесла верхнее меню «Contact» с 'wpcf7' на 'wpcf7-dashboard' ('wpcf7'
     * остался подпунктом «Contact Forms»). Подпункт со старым родителем WordPress не
     * показывает — «Performance» пропадал из меню, хотя по прямой ссылке открывался.
     *
     * Значение нужно уже конфигу Freemius, а он выполняется при загрузке этого файла:
     * папка cf7-defer-recaptcha грузится раньше contact-form-7, так что ни функций, ни
     * констант CF7 ещё нет — версию берём из заголовка её главного файла. Результат
     * кешируется, чтобы Freemius и add_submenu_page() гарантированно совпали.
     */
    function cf7defer_cf7_menu_parent() {
        static $parent = null;
        if ( null !== $parent ) {
            return $parent;
        }
        $version = ( defined( 'WPCF7_VERSION' ) ? WPCF7_VERSION : '' );
        if ( '' === $version ) {
            $plugins = (array) get_option( 'active_plugins', array() );
            if ( is_multisite() ) {
                $plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
            }
            foreach ( $plugins as $plugin ) {
                if ( 'wp-contact-form-7.php' === basename( $plugin ) && is_readable( WP_PLUGIN_DIR . '/' . $plugin ) ) {
                    $data = get_file_data( WP_PLUGIN_DIR . '/' . $plugin, array(
                        'Version' => 'Version',
                    ) );
                    $version = $data['Version'];
                    break;
                }
            }
        }
        $parent = ( '' !== $version && version_compare( $version, '6.2', '>=' ) ? 'wpcf7-dashboard' : 'wpcf7' );
        return $parent;
    }

    /* ── Freemius SDK ────────────────────────────────────────────────────────
     * Лицензирование / обновления / опт-ин и гейтинг платных фич.
     * SDK подключается через Composer-autoload (vendor/). vendor ОБЯЗАН быть в zip.
     * ──────────────────────────────────────────────────────────────────────── */
    if ( !function_exists( 'cf7defer_fs' ) ) {
        // Create a helper function for easy SDK access.
        function cf7defer_fs() {
            global $cf7defer_fs;
            if ( !isset( $cf7defer_fs ) ) {
                // Include Freemius SDK (Composer autoload — WP сам vendor/autoload.php не подключает).
                require_once __DIR__ . '/vendor/autoload.php';
                $cf7defer_fs = fs_dynamic_init( array(
                    'id'               => '32466',
                    'slug'             => 'cf7-defer-recaptcha',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_345d7ca3687e64c48e4ed8be2f152',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'cf7defer',
                        'contact' => false,
                        'support' => false,
                        'parent'  => array(
                            'slug' => cf7defer_cf7_menu_parent(),
                        ),
                    ),
                    'is_live'          => true,
                ) );
            }
            return $cf7defer_fs;
        }

        // Init Freemius.
        cf7defer_fs();
        // Signal that SDK was initiated.
        do_action( 'cf7defer_fs_loaded' );
    }
    /* ── Плагин ──────────────────────────────────────────────────────────── */
    define( 'CF7DEFER_VERSION', '1.4.2' );
    define( 'CF7DEFER_FILE', __FILE__ );
    define( 'CF7DEFER_DIR', plugin_dir_path( __FILE__ ) );
    define( 'CF7DEFER_URL', plugin_dir_url( __FILE__ ) );
    define( 'CF7DEFER_OPTION', 'cf7defer_options' );
    /** Product information follows the administrator's locale; checkout stays separate. */
    function cf7defer_product_url(  $pro = false  ) {
        $url = ( 0 === strpos( get_user_locale(), 'ru' ) ? 'https://rowan-web.ru/plugins/defer-for-contact-form-7/' : 'https://rowan-web.ru/en/plugins/defer-for-contact-form-7/' );
        return ( $pro ? $url . '#pro' : $url );
    }

    // Upgrade-ссылка для тизера reCAPTCHA (free-версия / непокупатели).
    add_filter( 'cf7defer_upgrade_url', function ( $url ) {
        if ( function_exists( 'cf7defer_fs' ) && cf7defer_fs()->has_paid_plan() ) {
            return cf7defer_fs()->get_upgrade_url();
        }
        return $url;
    } );
    // Очистка опций при удалении плагина — через Freemius (вместо uninstall.php,
    // наличие которого запрещает ревью Freemius).
    cf7defer_fs()->add_action( 'after_uninstall', 'cf7defer_uninstall_cleanup' );
    function cf7defer_uninstall_cleanup() {
        global $wpdb;
        delete_option( CF7DEFER_OPTION );
        delete_option( 'cf7defer_installed_version' );
        delete_option( 'cf7defer_yandex_notice_pending' );
        delete_option( 'cf7defer_spam_stats' );
        delete_option( 'cf7defer_spam_log_db_version' );
        delete_option( 'cf7defer_review' );
        delete_option( 'cf7defer_update_notice' );
        delete_option( 'cf7defer_cf7_validation' );
        delete_option( 'cf7defer_protection_health' );
        wp_clear_scheduled_hook( 'cf7defer_revalidate_forms' );
        delete_metadata(
            'user',
            0,
            'cf7defer_notice_dismissed',
            '',
            true
        );
        // Резервные копии шаблонов форм до чистки тегов [yandex_captcha] (Pro).
        delete_post_meta_by_key( '_cf7defer_form_backup' );
        // Журнал попаданий Pro-версии (во free таблица не создаётся — DROP IF EXISTS безвреден).
        wp_clear_scheduled_hook( 'cf7defer_spam_log_purge' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cf7defer_spam_log' ) );
    }

    /**
     * Дефолты опций. Ядро (defer + async CSS) — всегда. Premium-модуль добавляет
     * свои дефолты через фильтр cf7defer_defaults.
     */
    function cf7defer_defaults() {
        return apply_filters( 'cf7defer_defaults', array(
            'defer_core'           => 1,
            'defer_cf7_js'         => 0,
            'async_css'            => 1,
            'honeypot_enabled'     => 0,
            'timetrap_enabled'     => 0,
            'timetrap_min_seconds' => 3,
        ) );
    }

    /**
     * Опции с подмешанными дефолтами. WordPress caches get_option(); a second
     * static cache would keep old keys after settings/migration in this request.
     */
    function cf7defer_get_options() {
        return wp_parse_args( get_option( CF7DEFER_OPTION, array() ), cf7defer_defaults() );
    }

    /**
     * Активен ли Contact Form 7. Проверяем по классу — надёжнее, чем парсить список
     * плагинов, и не зависит от того, как CF7 установлен.
     */
    function cf7defer_cf7_active() {
        return class_exists( 'WPCF7' );
    }

    /**
     * Бутстрап: грузим модули только при активном CF7. Иначе — admin notice и тишина.
     */
    // Отсчёт 14 дней до просьбы об отзыве (includes/review.php) — с момента активации.
    register_activation_hook( __FILE__, 'cf7defer_activate' );
    function cf7defer_activate() {
        add_option(
            'cf7defer_review',
            array(
                'installed_at' => time(),
                'done'         => false,
            ),
            '',
            false
        );
    }

    add_action( 'plugins_loaded', 'cf7defer_bootstrap' );
    function cf7defer_bootstrap() {
        if ( !cf7defer_cf7_active() ) {
            add_action( 'admin_notices', 'cf7defer_notice_missing_cf7' );
            return;
        }
        require_once CF7DEFER_DIR . 'includes/defer.php';
        require_once CF7DEFER_DIR . 'includes/stats.php';
        require_once CF7DEFER_DIR . 'includes/antispam.php';
        require_once CF7DEFER_DIR . 'includes/migrate.php';
        require_once CF7DEFER_DIR . 'includes/protection.php';
        require_once CF7DEFER_DIR . 'includes/cf7-compat.php';
        if ( is_admin() ) {
            require_once CF7DEFER_DIR . 'includes/settings.php';
            require_once CF7DEFER_DIR . 'includes/review.php';
            require_once CF7DEFER_DIR . 'includes/class-cf7defer-update-notice.php';
            CF7Defer_Update_Notice::init();
            cf7defer_track_upgrade();
        }
    }

    function cf7defer_notice_missing_cf7() {
        if ( !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__( '”Defer for Contact Form 7” requires the Contact Form 7 plugin to be active. It is currently inactive, so this plugin does nothing.', 'defer-for-contact-form-7' ) . '</p></div>';
    }

    /**
     * Фиксируем версию, с которой обновились, и отдаём её окну «Спасибо за обновление»
     * (includes/class-cf7defer-update-notice.php). На свежих установках версии ещё нет —
     * просто фиксируем текущую, без окна (обновляться не с чего).
     */
    function cf7defer_track_upgrade() {
        $installed = get_option( 'cf7defer_installed_version' );
        if ( $installed !== CF7DEFER_VERSION ) {
            CF7Defer_Update_Notice::on_upgrade( $installed, CF7DEFER_VERSION );
            update_option( 'cf7defer_installed_version', CF7DEFER_VERSION );
            // Анонс Яндекс SmartCaptcha из 1.1.0 показывался на всех экранах — заменён окном обновления.
            delete_option( 'cf7defer_yandex_notice_pending' );
        }
    }

}