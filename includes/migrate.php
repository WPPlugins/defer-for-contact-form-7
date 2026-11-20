<?php
defined('ABSPATH') || exit;

/**
 * Другие капчи для CF7 на сайте: обнаружение и совместимость.
 *
 * Источники, которые мы умеем заменить:
 *  - встроенная reCAPTCHA CF7 (Contact → Integration) — опция wpcf7['recaptcha'] или
 *    константы WPCF7_RECAPTCHA_SITEKEY / WPCF7_RECAPTCHA_SECRET;
 *  - встроенный Turnstile CF7 — опция wpcf7['turnstile'];
 *  - плагин «Captcha by Yandex for Contact Form 7» (captcha-by-yandex-for-contact-form-7) —
 *    опция wpcf7['cfyc'] или константы CFYC_SITEKEY / CFYC_SECRET, тег формы [yandex_captcha].
 * Все три грузят свой скрипт на каждой странице сайта — то, от чего избавляет ленивая капча.
 *
 * Free/Pro: файл попадает во free-сборку, поэтому здесь только обнаружение (без чтения
 * секретов и без адресов сервисов) и простой текст-апселл. Перенос ключей и чистка тегов —
 * в includes/migrate__premium_only.php через хук cf7defer_render_pro_migration.
 */

define('CF7DEFER_YANDEX_TAG_REGEX', '/\[yandex_captcha\*?(?:\s[^\]]*)?\]/');

/**
 * Найденные источники. Ключ — id источника, значение:
 *  label     — название для админа;
 *  target    — наш провайдер, на который переносим (google | yandex | turnstile);
 *  sitewide  — сейчас грузит свой скрипт на всех страницах;
 *  forms     — id форм CF7 с его тегом (только для Captcha by Yandex).
 */
function cf7defer_captcha_sources()
{
    $sources = array();

    if (class_exists('WPCF7_RECAPTCHA')) {
        $service = WPCF7_RECAPTCHA::get_instance();
        if ($service && method_exists($service, 'is_active') && $service->is_active()) {
            $sources['cf7_recaptcha'] = array(
                'label'    => __('Contact Form 7’s built-in reCAPTCHA', 'defer-for-contact-form-7'),
                'target'   => 'google',
                'sitewide' => true,
                'forms'    => array(),
            );
        }
    }

    if (class_exists('WPCF7_Turnstile')) {
        $service = WPCF7_Turnstile::get_instance();
        if ($service && method_exists($service, 'is_active') && $service->is_active()) {
            $sources['cf7_turnstile'] = array(
                'label'    => __('Contact Form 7’s built-in Turnstile', 'defer-for-contact-form-7'),
                'target'   => 'turnstile',
                'sitewide' => true,
                'forms'    => array(),
            );
        }
    }

    $yandex_active = cf7defer_yandex_plugin_active();
    $yandex_forms  = cf7defer_forms_with_yandex_tag();
    if ($yandex_active || $yandex_forms) {
        $sources['cfyc'] = array(
            'label'    => __('The “Captcha by Yandex for Contact Form 7” plugin', 'defer-for-contact-form-7'),
            'target'   => 'yandex',
            'sitewide' => $yandex_active,
            'forms'    => $yandex_forms,
        );
    }

    return $sources;
}

/** Плагин «Captcha by Yandex for Contact Form 7» загружен. */
function cf7defer_yandex_plugin_active()
{
    return class_exists('CFYC_Service');
}

/** id форм CF7, в шаблоне которых есть тег [yandex_captcha]. */
function cf7defer_forms_with_yandex_tag()
{
    if (!class_exists('WPCF7_ContactForm')) {
        return array();
    }
    $ids = array();
    foreach (WPCF7_ContactForm::find(array('posts_per_page' => -1)) as $form) {
        if (preg_match(CF7DEFER_YANDEX_TAG_REGEX, (string) $form->prop('form'))) {
            $ids[] = $form->id();
        }
    }
    return $ids;
}

/*
 * Когда «Captcha by Yandex» отключён, CF7 вывел бы оставшийся в форме тег
 * [yandex_captcha …] обычным текстом. Регистрируем для него пустой обработчик — так же
 * CF7 поступает со своими [recaptcha] и [turnstile], когда интеграция выключена.
 */
add_action('wpcf7_init', 'cf7defer_yandex_tag_fallback', 20);
function cf7defer_yandex_tag_fallback()
{
    if (!function_exists('wpcf7_add_form_tag') || cf7defer_yandex_plugin_active()) {
        return;
    }
    wpcf7_add_form_tag(
        array('yandex_captcha', 'yandex_captcha*'),
        '__return_empty_string',
        array(
            'name-attr'               => true,
            'display-block'           => true,
            'zero-controls-container' => true,
            'not-for-mail'            => true,
            'do-not-store'            => true,
        )
    );
}

/**
 * Блок над формой настроек. Pro подписывается на cf7defer_render_pro_migration и
 * выводит кнопки переноса; во free — только текст о найденных скриптах и ссылка.
 */
function cf7defer_render_migration($sources = null)
{
    if (null === $sources) {
        $sources = cf7defer_captcha_sources();
    }

    if (has_action('cf7defer_render_pro_migration')) {
        do_action('cf7defer_render_pro_migration', $sources); // и сообщение о результате, когда источников уже нет
        return;
    }

    $sitewide = array_filter($sources, function ($s) {
        return $s['sitewide'];
    });
    if (!$sitewide) {
        return;
    }
    ?>
    <div class="notice notice-warning inline cf7defer-migration cf7defer-narrow">
        <?php foreach ($sitewide as $source) : ?>
            <p>
                <?php
                echo wp_kses_post(sprintf(
                    /* translators: %s: name of the captcha integration or plugin */
                    esc_html__('%s is active. It loads its captcha script on every page of the site, including pages without forms.', 'defer-for-contact-form-7'),
                    '<strong>' . esc_html($source['label']) . '</strong>'
                ));
                ?>
            </p>
        <?php endforeach; ?>
        <p>
            <?php esc_html_e('The Pro version moves its keys over in one click and loads the captcha only when a visitor starts filling in a form.', 'defer-for-contact-form-7'); ?>
            <?php cf7defer_upgrade_link(); ?>
        </p>
    </div>
    <?php
}
