<?php

/**
 * Plugin Name:       Defer for Contact Form 7
 * Description:       Снимает Contact Form 7 с критического пути рендера: переносит wp-hooks/wp-i18n в footer и грузит CSS формы асинхронно. Без ударов по PageSpeed.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  contact-form-7
 * Author:            Vitalii Ryabinin
 * Author URI:        https://www.linkedin.com/in/vitalii-ryabinin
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
    /* ── Freemius SDK ────────────────────────────────────────────────────────
     * Лицензирование / обновления / опт-ин и гейтинг платных фич.
     * SDK подключается через Composer-autoload (vendor/). vendor ОБЯЗАН быть в zip.
     * ──────────────────────────────────────────────────────────────────────── */
    if ( !function_exists( 'cf7defer_fs' ) ) {
        // Create a helper function for easy SDK access.
        function cf7defer_fs() {
            global $cf7defer_fs;
            if ( !isset( $cf7defer_fs ) ) {
                require_once __DIR__ . '/vendor/autoload.php';
                $cf7defer_fs = fs_dynamic_init( array(
                    'id'               => '32466',
                    'slug'             => 'cf7-defer-recaptcha',
                    'premium_slug'     => 'f7-defer-recaptcha-premium',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_345d7ca3687e64c48e4ed8be2f152',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'cf7defer',
                        'parent'  => array(
                            'slug' => 'wpcf7',
                        ),
                        'support' => false,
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
    define( 'CF7DEFER_VERSION', '1.0.0' );
    define( 'CF7DEFER_FILE', __FILE__ );
    define( 'CF7DEFER_DIR', plugin_dir_path( __FILE__ ) );
    define( 'CF7DEFER_URL', plugin_dir_url( __FILE__ ) );
    define( 'CF7DEFER_OPTION', 'cf7defer_options' );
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
        delete_option( CF7DEFER_OPTION );
    }

    /**
     * Дефолты опций. Ядро (defer + async CSS) — всегда. Premium-модуль добавляет
     * свои дефолты через фильтр cf7defer_defaults.
     */
    function cf7defer_defaults() {
        return apply_filters( 'cf7defer_defaults', array(
            'defer_core' => 1,
            'async_css'  => 1,
        ) );
    }

    /**
     * Опции с подмешанными дефолтами. Кэшируем на запрос.
     */
    function cf7defer_get_options() {
        static $cache = null;
        if ( null !== $cache ) {
            return $cache;
        }
        $cache = wp_parse_args( get_option( CF7DEFER_OPTION, array() ), cf7defer_defaults() );
        return $cache;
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
    add_action( 'plugins_loaded', 'cf7defer_bootstrap' );
    function cf7defer_bootstrap() {
        if ( !cf7defer_cf7_active() ) {
            add_action( 'admin_notices', 'cf7defer_notice_missing_cf7' );
            return;
        }
        require_once CF7DEFER_DIR . 'includes/defer.php';
        if ( is_admin() ) {
            require_once CF7DEFER_DIR . 'includes/settings.php';
        }
    }

    function cf7defer_notice_missing_cf7() {
        if ( !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__( '”Defer for Contact Form 7” requires the Contact Form 7 plugin to be active. It is currently inactive, so this plugin does nothing.', 'defer-for-contact-form-7' ) . '</p></div>';
    }

}