<?php
defined('ABSPATH') || exit;

/**
 * Ядро «откладывания CF7»: снимаем его скрипты/стили с критического пути рендера.
 *
 * Обе техники идемпотентны — если такой же код уже есть в активной теме, повторное
 * применение ничего не ломает (смена group на тот же group, str_replace без совпадений).
 */

/* ─────────────────────────────────────────────────────────────────────────────
 * 1. wp-hooks / wp-i18n → footer.
 *
 * CF7 регистрирует свои зависимости wp-hooks и wp-i18n в <head> — они блокируют
 * first paint на КАЖДОЙ странице сайта. Применить к ним defer нельзя: WP вешает на
 * wp-i18n инлайн-блок (wp.i18n.setLocaleData) через wp_add_inline_script, который
 * печатается обычным <script>…</script> и выполняется синхронно — раньше, чем
 * догрузится deferred-зависимость, → «wp is not defined».
 *
 * Решение: переносим сами handles (вместе с их инлайн-блоками) в footer, сменив
 * группу на 1. Скрипты CF7 (contact-form-7, swv) плагином уже зарегистрированы
 * in_footer, так что им ничего дополнительно не нужно.
 * ────────────────────────────────────────────────────────────────────────── */
add_action('wp_enqueue_scripts', 'cf7defer_move_deps_to_footer', 100);
function cf7defer_move_deps_to_footer()
{
    $o = cf7defer_get_options();
    if (empty($o['defer_core'])) {
        return;
    }

    foreach (array('wp-hooks', 'wp-i18n') as $handle) {
        if (wp_script_is($handle, 'registered')) {
            wp_scripts()->add_data($handle, 'group', 1);
        }
    }
}

/* ─────────────────────────────────────────────────────────────────────────────
 * 2. Async CSS для стилей CF7.
 *
 * styles.css у CF7 небольшой, но грузится в <head> на каждой странице и блокирует
 * render. Грузим его через media=print + onload-swap: без блокировки рендера, на
 * ~50 мс форма мелькнёт неоформленной, но JS-логика (валидация, AJAX) не страдает.
 * ────────────────────────────────────────────────────────────────────────── */
add_filter('style_loader_tag', 'cf7defer_async_css', 10, 2);
function cf7defer_async_css($html, $handle)
{
    $o = cf7defer_get_options();
    if (empty($o['async_css'])) {
        return $html;
    }

    if ('contact-form-7' !== $handle && 'contact-form-7-rtl' !== $handle) {
        return $html;
    }

    // WP 6.2+: правим атрибуты через HTML API — не зависит от кавычек в разметке и
    // заменяет media, а не дописывает второй (раньше выходило media='print' … media='all').
    if (class_exists('WP_HTML_Tag_Processor')) {
        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('link')) {
            if ('stylesheet' !== $tags->get_attribute('rel') || null !== $tags->get_attribute('onload')) {
                continue; // не стиль или уже обработан (например, темой)
            }
            $media = $tags->get_attribute('media');
            $media = (is_string($media) && '' !== $media) ? $media : 'all';
            $tags->set_attribute('media', 'print');
            $tags->set_attribute('onload', "this.media='" . esc_js($media) . "'");
        }
        return $tags->get_updated_html();
    }

    // WP 6.0–6.1: прежняя замена строки. Если совпадения нет — строка возвращается как есть.
    return str_replace(
        "rel='stylesheet'",
        "rel='stylesheet' media='print' onload=\"this.media='all'\"",
        $html
    );
}

/* ─────────────────────────────────────────────────────────────────────────────
 * 3. Отложенная загрузка swv и contact-form-7 (index.js) до взаимодействия.
 *
 * Убирает forced reflow и запросы /feedback/schema из критического пути загрузки.
 * Инлайн-конфиг (var wpcf7 = {...}) сохраняется на месте; сами внешние теги
 * <script src="..."> для swv и contact-form-7 вырезаются и подгружаются
 * лениво при первом focusin / pointerdown / mouseover / submit на .wpcf7-form.
 * ────────────────────────────────────────────────────────────────────────── */
add_action('wp_enqueue_scripts', 'cf7defer_lazy_cf7_enqueue', 100);
function cf7defer_lazy_cf7_enqueue()
{
    if (is_admin()) {
        return;
    }

    $o = cf7defer_get_options();
    if (empty($o['defer_cf7_js']) || !wp_script_is('contact-form-7', 'enqueued')) {
        return;
    }

    $scripts = wp_scripts();
    $cf7_url = cf7defer_script_url($scripts, 'contact-form-7');
    if ('' === $cf7_url) {
        return;
    }

    wp_enqueue_script(
        'cf7defer-lazy-cf7',
        CF7DEFER_URL . 'assets/js/defer-cf7.js',
        array(),
        CF7DEFER_VERSION,
        true
    );
    wp_localize_script('cf7defer-lazy-cf7', 'cf7deferLazyCf7', array(
        'swv' => cf7defer_script_url($scripts, 'swv'),
        'cf7' => $cf7_url,
    ));
}

/**
 * Собирает полный URL зарегистрированного скрипта с учётом ?ver=.
 */
function cf7defer_script_url($scripts, $handle)
{
    if (!isset($scripts->registered[$handle])) {
        return '';
    }
    $obj = $scripts->registered[$handle];
    if (empty($obj->src)) {
        return '';
    }
    $src = $obj->src;
    if (0 === strpos($src, '/')) {
        $src = site_url($src);
    }
    if (!empty($obj->ver)) {
        $src = add_query_arg('ver', $obj->ver, $src);
    }
    return $src;
}

add_filter('script_loader_tag', 'cf7defer_strip_lazy_cf7_tags', 10, 3);
function cf7defer_strip_lazy_cf7_tags($tag, $handle, $src)
{
    if (is_admin() || ('swv' !== $handle && 'contact-form-7' !== $handle)) {
        return $tag;
    }

    $o = cf7defer_get_options();
    if (empty($o['defer_cf7_js']) || !wp_script_is('cf7defer-lazy-cf7', 'enqueued')) {
        return $tag;
    }

    // Удаляем только тег <script ... src=...></script>, сохраняя inline-блоки
    // (например, var wpcf7 = {...}; от wp_localize_script).
    return (string) preg_replace('#<script\b[^>]*\bsrc=[^>]*></script>\s*#i', '', $tag);
}
