<?php
defined('ABSPATH') || exit;

/**
 * Лёгкий анти-спам без внешних сервисов: honeypot-поле и «ловушка времени».
 * Обе проверки по умолчанию ВЫКЛЮЧЕНЫ — у сайта может уже стоять свой анти-спам.
 *
 * Honeypot: в каждую форму добавляется обычное текстовое поле, спрятанное от людей
 * стилем (не type=hidden — такие боты пропускают). Заполнено → спам.
 *
 * Ловушка времени: скрипт в браузере на сабмите пишет в скрытое поле, сколько секунд
 * прошло с начала загрузки страницы (performance.now()). Меряем на клиенте, а не
 * меткой времени из PHP — иначе кэш страниц отдавал бы всем одну и ту же старую метку.
 * Меньше порога → спам; поле пустое (бот без JS) → спам.
 *
 * Свои поля убираем из posted data, чтобы они не попадали в Flamingo и письма.
 */

define('CF7DEFER_HP_FIELD', 'cf7defer-website');
define('CF7DEFER_TT_FIELD', 'cf7defer_elapsed');

/* ─────────────────────────────────────────────────────────────────────────────
 * 1. Поля в форме.
 * ────────────────────────────────────────────────────────────────────────── */
add_filter('wpcf7_form_elements', 'cf7defer_honeypot_field');
function cf7defer_honeypot_field($elements)
{
    $o = cf7defer_get_options();
    if (empty($o['honeypot_enabled'])) {
        return $elements;
    }

    // CF7 переключает локаль на _locale формы во время wpcf7_form_elements.
    // Если форму создавал админ с другим языком профиля, в HTML утекает чужой язык —
    // временно возвращаем локаль сайта/страницы, затем восстанавливаем локаль формы.
    $switched = function_exists('is_locale_switched') && is_locale_switched();
    $form_locale = $switched ? get_locale() : null;
    if ($switched) {
        restore_previous_locale();
    }

    $label = esc_html__('Leave this field empty', 'defer-for-contact-form-7');

    if ($switched && $form_locale) {
        switch_to_locale($form_locale);
    }

    $html = '<span class="cf7defer-hp" aria-hidden="true">'
        . '<label>' . $label
        . ' <input type="text" name="' . esc_attr(CF7DEFER_HP_FIELD) . '" value="" size="40" tabindex="-1" autocomplete="off" />'
        . '</label></span>';

    return $elements . $html;
}

add_filter('wpcf7_form_hidden_fields', 'cf7defer_timetrap_hidden_field');
function cf7defer_timetrap_hidden_field($fields)
{
    $o = cf7defer_get_options();
    if (!empty($o['timetrap_enabled'])) {
        $fields[CF7DEFER_TT_FIELD] = '';
    }
    return $fields;
}

/* ─────────────────────────────────────────────────────────────────────────────
 * 2. Фронт: CSS, прячущий honeypot (инлайн к пустому хэндлу — без лишнего запроса
 *    и без блокировки рендера), и крошечный скрипт ловушки времени в footer.
 * ────────────────────────────────────────────────────────────────────────── */
add_action('wp_enqueue_scripts', 'cf7defer_antispam_enqueue', 20);
function cf7defer_antispam_enqueue()
{
    $o = cf7defer_get_options();

    if (!empty($o['honeypot_enabled'])) {
        wp_register_style('cf7defer-antispam', false, array(), CF7DEFER_VERSION);
        wp_enqueue_style('cf7defer-antispam');
        wp_add_inline_style(
            'cf7defer-antispam',
            '.cf7defer-hp{position:absolute!important;left:-9999px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;}'
        );
    }

    if (!empty($o['timetrap_enabled'])) {
        wp_enqueue_script(
            'cf7defer-timetrap',
            CF7DEFER_URL . 'assets/js/timetrap.js',
            array(),
            CF7DEFER_VERSION,
            array('in_footer' => true, 'strategy' => 'defer')
        );
    }
}

/**
 * Атрибуты «не оптимизировать» для наших крошечных скриптов (ловушка времени, Pro-капча).
 *
 * «Задержка JS» оптимизаторов (WP Rocket, LiteSpeed, Jetpack Boost, Cloudflare Rocket
 * Loader…) запускает скрипты лишь после первого действия посетителя. Если он подставил
 * данные автозаполнением и сразу нажал «Отправить», форма уходит обычным POST раньше,
 * чем наш скрипт успел подписаться на submit, — человек без замера времени/токена
 * оказался бы спамом. Скрипты < 1–7 КБ и с defer, на PageSpeed исключение не влияет.
 */
function cf7defer_optimizer_skip_attributes()
{
    return apply_filters('cf7defer_optimizer_skip_attributes', array(
        'nowprocket'          => true,    // WP Rocket
        'data-no-optimize'    => '1',     // LiteSpeed Cache
        'data-no-defer'       => '1',     // LiteSpeed Cache (delay/defer)
        'data-noptimize'      => '1',     // Autoptimize
        'data-cfasync'        => 'false', // Cloudflare Rocket Loader
        'data-jetpack-boost'  => 'ignore',// Jetpack Boost
    ));
}

/** id тегов <script>, которые нельзя откладывать (Pro-капча добавляет свои через фильтр). */
function cf7defer_optimizer_skip_ids()
{
    return apply_filters('cf7defer_optimizer_skip_ids', array('cf7defer-timetrap-js'));
}

add_filter('wp_script_attributes', 'cf7defer_mark_scripts_no_optimize');
add_filter('wp_inline_script_attributes', 'cf7defer_mark_scripts_no_optimize');
function cf7defer_mark_scripts_no_optimize($attributes)
{
    if (isset($attributes['id']) && in_array($attributes['id'], cf7defer_optimizer_skip_ids(), true)) {
        $attributes = array_merge($attributes, cf7defer_optimizer_skip_attributes());
    }
    return $attributes;
}

/* ─────────────────────────────────────────────────────────────────────────────
 * 3. Серверная проверка на wpcf7_spam (приоритет 7 — раньше капчи: дешёвые
 *    проверки первыми, внешний запрос к провайдеру капчи боту уже не достанется).
 * ────────────────────────────────────────────────────────────────────────── */
add_filter('wpcf7_spam', 'cf7defer_antispam_verify', 7, 2);
function cf7defer_antispam_verify($is_spam, $submission)
{
    if ($is_spam) {
        return true;
    }

    $o = cf7defer_get_options();

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- CF7 проверяет свой nonce/REST сам; здесь только чтение спам-признаков.
    $honeypot = isset($_POST[CF7DEFER_HP_FIELD]) && is_string($_POST[CF7DEFER_HP_FIELD]) ? sanitize_text_field(wp_unslash($_POST[CF7DEFER_HP_FIELD])) : '';
    if (!empty($o['honeypot_enabled']) && '' !== $honeypot) {
        cf7defer_spam_record('honeypot', $submission, '(' . mb_substr($honeypot, 0, 100) . ')');
        return true;
    }

    if (!empty($o['timetrap_enabled'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- см. выше.
        $elapsed = isset($_POST[CF7DEFER_TT_FIELD]) && is_string($_POST[CF7DEFER_TT_FIELD]) ? sanitize_text_field(wp_unslash($_POST[CF7DEFER_TT_FIELD])) : '';

        if ('' === $elapsed || !is_numeric($elapsed) || !is_finite((float) $elapsed)) {
            cf7defer_spam_record('timetrap_nojs', $submission);
            return true;
        }

        $min = (int) apply_filters('cf7defer_timetrap_min_seconds', (int) $o['timetrap_min_seconds']);
        if ((float) $elapsed < $min) {
            cf7defer_spam_record('timetrap_fast', $submission, sprintf('(%.1f s, min %d s)', (float) $elapsed, $min));
            return true;
        }
    }

    return $is_spam;
}

/** Свои служебные поля не сохраняем как данные формы (Flamingo, письма, журналы). */
add_filter('wpcf7_posted_data', 'cf7defer_antispam_strip_posted_data');
function cf7defer_antispam_strip_posted_data($posted_data)
{
    unset($posted_data[CF7DEFER_HP_FIELD], $posted_data[CF7DEFER_TT_FIELD], $posted_data['cf7defer_captcha_token']);
    return $posted_data;
}
