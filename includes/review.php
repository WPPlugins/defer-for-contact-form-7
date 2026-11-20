<?php
defined('ABSPATH') || exit;

/**
 * Однократная просьба об отзыве на WordPress.org.
 *
 * Карточка только на своей странице настроек, только для manage_options, не раньше чем через
 * 14 дней после установки. Метрики «плагин поработал» у Defer нет — порог только по дням.
 * После любого действия («Оставить отзыв», звёзды, «Уже оставил», крестик) больше не показывается
 * никогда, в том числе после обновлений. Кнопки «Позже» нет намеренно.
 *
 * Состояние — опция cf7defer_review: {installed_at, done}. installed_at пишется при активации,
 * а у установок, обновившихся с версии без этой опции, — при первом открытии настроек.
 * Код во free-части: это не Pro-функция, проверок лицензии нет.
 */

define('CF7DEFER_REVIEW_OPTION', 'cf7defer_review');
define('CF7DEFER_REVIEW_DELAY_DAYS', 14);
define('CF7DEFER_REVIEW_URL', 'https://wordpress.org/support/plugin/defer-for-contact-form-7/reviews/#new-post');

/** Создать состояние, если его ещё нет (add_option ничего не перезаписывает). */
function cf7defer_review_install()
{
    add_option(CF7DEFER_REVIEW_OPTION, array('installed_at' => time(), 'done' => false), '', false);
}

function cf7defer_review_state()
{
    cf7defer_review_install();
    $state = get_option(CF7DEFER_REVIEW_OPTION);
    return wp_parse_args(is_array($state) ? $state : array(), array('installed_at' => time(), 'done' => false));
}

function cf7defer_review_mark_done()
{
    $state         = cf7defer_review_state();
    $state['done'] = true;
    update_option(CF7DEFER_REVIEW_OPTION, $state, false);
}

/** AJAX: любое действие закрывает просьбу навсегда. */
add_action('wp_ajax_cf7defer_review', 'cf7defer_review_ajax');
function cf7defer_review_ajax()
{
    check_ajax_referer('cf7defer_review');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    $action = isset($_POST['review_action']) && is_string($_POST['review_action']) ? sanitize_key(wp_unslash($_POST['review_action'])) : '';
    if (!in_array($action, array('done', 'rate'), true)) {
        wp_send_json_error(null, 400);
    }
    cf7defer_review_mark_done();
    wp_send_json_success();
}

/** Без JS: «Уже оставил» и крестик — обычные ссылки с nonce. */
add_action('admin_init', 'cf7defer_review_nojs');
function cf7defer_review_nojs()
{
    $action = isset($_GET['cf7defer_review']) && is_string($_GET['cf7defer_review']) ? sanitize_key(wp_unslash($_GET['cf7defer_review'])) : '';
    if ('done' !== $action || !current_user_can('manage_options')) {
        return;
    }
    check_admin_referer('cf7defer_review');
    cf7defer_review_mark_done();
    wp_safe_redirect(remove_query_arg(array('cf7defer_review', '_wpnonce')));
    exit;
}

add_action('cf7defer_admin_assets', 'cf7defer_review_assets');
function cf7defer_review_assets()
{
    wp_enqueue_script('cf7defer-admin-review', CF7DEFER_URL . 'assets/js/admin-review.js', array(), CF7DEFER_VERSION, true);
}

/** Карточка — над формой настроек. */
function cf7defer_review_render()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $state = cf7defer_review_state();
    $days  = (int) floor((time() - (int) $state['installed_at']) / DAY_IN_SECONDS);
    if (!empty($state['done']) || $days < CF7DEFER_REVIEW_DELAY_DAYS) {
        return;
    }

    $done_url = wp_nonce_url(add_query_arg('cf7defer_review', 'done'), 'cf7defer_review');
    ?>
    <div class="cf7defer-review" data-nonce="<?php echo esc_attr(wp_create_nonce('cf7defer_review')); ?>">
        <img class="cf7defer-review__icon" src="<?php echo esc_url(CF7DEFER_URL . 'assets/images/icon.svg'); ?>" alt="" width="56" height="56" />
        <div class="cf7defer-review__content">
            <p class="cf7defer-review__title">
                <strong><?php esc_html_e('Defer for Contact Form 7', 'defer-for-contact-form-7'); ?></strong>
                <?php
                echo esc_html(sprintf(
                    /* translators: %d: number of days the plugin has been active. */
                    _n('has kept Contact Form 7 off the critical path for %d day.', 'has kept Contact Form 7 off the critical path for %d days.', $days, 'defer-for-contact-form-7'),
                    $days
                ));
                ?>
            </p>
            <p class="description"><?php esc_html_e('If it’s useful, a short review on WordPress.org helps other site owners find it. It takes a minute.', 'defer-for-contact-form-7'); ?></p>
            <div class="cf7defer-review__actions">
                <a class="cf7defer-review__stars" data-review-action="rate" href="<?php echo esc_url(CF7DEFER_REVIEW_URL); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e('Leave a review', 'defer-for-contact-form-7'); ?>">★★★★★</a>
                <a class="button button-primary" data-review-action="rate" href="<?php echo esc_url(CF7DEFER_REVIEW_URL); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Leave a review', 'defer-for-contact-form-7'); ?></a>
                <a class="button cf7defer-review__done" data-review-action="done" href="<?php echo esc_url($done_url); ?>"><?php esc_html_e('I already did', 'defer-for-contact-form-7'); ?></a>
            </div>
        </div>
        <a class="button cf7defer-review__close" data-review-action="done" href="<?php echo esc_url($done_url); ?>" aria-label="<?php esc_attr_e('Dismiss', 'defer-for-contact-form-7'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></a>
    </div>
    <?php
}
