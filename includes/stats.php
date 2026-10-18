<?php
defined('ABSPATH') || exit;

/**
 * Счётчик заблокированного спама. Общий для free-ловушек и Pro-капчи: любая проверка
 * плагина, пометившая отправку как спам, вызывает cf7defer_spam_record().
 *
 * Здесь хранятся только агрегаты (без содержимого отправок): итог, разбивка по
 * причинам и счётчики по дням за последние 30 дней — одна неавтозагружаемая опция.
 * Free-страница показывает итог; Pro-модуль подписывается на cf7defer_spam_blocked
 * (журнал попаданий) и на cf7defer_render_pro_stats (разбивка и график).
 */

define('CF7DEFER_STATS_OPTION', 'cf7defer_spam_stats');
define('CF7DEFER_STATS_DAYS', 30);

/** Текущая статистика с дефолтами. */
function cf7defer_spam_stats()
{
    $stats = get_option(CF7DEFER_STATS_OPTION, array());
    $stats = is_array($stats) ? $stats : array();

    return wp_parse_args($stats, array(
        'total'     => 0,
        'since'     => time(),
        'by_reason' => array(),
        'daily'     => array(), // 'Y-m-d' (время сайта) => количество
    ));
}

/** Человекочитаемые названия причин. */
function cf7defer_spam_reason_labels()
{
    return array(
        'honeypot'          => __('Honeypot field filled in', 'defer-for-contact-form-7'),
        'timetrap_fast'     => __('Sent too fast', 'defer-for-contact-form-7'),
        'timetrap_nojs'     => __('No JavaScript (time trap)', 'defer-for-contact-form-7'),
        'captcha_no_token'  => __('Captcha: no token', 'defer-for-contact-form-7'),
        'captcha_low_score' => __('Captcha: low score', 'defer-for-contact-form-7'),
        'captcha_failed'    => __('Captcha: check failed', 'defer-for-contact-form-7'),
    );
}

/**
 * Зафиксировать заблокированную отправку.
 *
 * @param string                  $reason     Код причины (ключ cf7defer_spam_reason_labels()).
 * @param WPCF7_Submission|null   $submission Текущая отправка CF7.
 * @param string                  $detail     Технические подробности (уходят в спам-лог CF7 и в Pro-журнал).
 */
function cf7defer_spam_record($reason, $submission, $detail = '')
{
    $stats = cf7defer_spam_stats();
    $today = current_time('Y-m-d');

    $stats['total']++;
    $stats['by_reason'][$reason] = isset($stats['by_reason'][$reason]) ? $stats['by_reason'][$reason] + 1 : 1;
    $stats['daily'][$today]      = isset($stats['daily'][$today]) ? $stats['daily'][$today] + 1 : 1;

    // Храним только последние CF7DEFER_STATS_DAYS дней.
    $cutoff = gmdate('Y-m-d', strtotime($today . ' -' . (CF7DEFER_STATS_DAYS - 1) . ' days'));
    foreach (array_keys($stats['daily']) as $day) {
        if ($day < $cutoff) {
            unset($stats['daily'][$day]);
        }
    }

    update_option(CF7DEFER_STATS_OPTION, $stats, false);

    // Причина видна и в собственном спам-логе CF7 (используют Flamingo и др.).
    if ($submission && method_exists($submission, 'add_spam_log')) {
        $labels = cf7defer_spam_reason_labels();
        $submission->add_spam_log(array(
            'agent'  => 'cf7defer',
            'reason' => trim((isset($labels[$reason]) ? $labels[$reason] : $reason) . ' ' . $detail),
        ));
    }

    do_action('cf7defer_spam_blocked', $reason, $detail, $submission);
}
