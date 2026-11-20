<?php
defined('ABSPATH') || exit;

/**
 * CF7 configuration validation. Free code only asks a hook whether captcha is
 * configured, so disabling/uninstalling the premium module restores the warning.
 * No key material or license checks belong in this file.
 */
add_filter('wpcf7_config_validator_available_error_codes', 'cf7defer_cf7_error_codes', 10, 2);
function cf7defer_cf7_error_codes($codes, $form)
{
    if (apply_filters('cf7defer_captcha_is_active', false, $form)) {
        $codes = array_values(array_diff($codes, array('unsafe_email_without_protection')));
    }
    return $codes;
}

add_action('admin_init', 'cf7defer_cf7_validation_admin', 30);
function cf7defer_cf7_validation_admin()
{
    if (current_user_can('manage_options')) {
        cf7defer_cf7_revalidate();
    }
}

add_action('cf7defer_revalidate_forms', 'cf7defer_cf7_revalidate');
function cf7defer_cf7_revalidate()
{
    if (!class_exists('WPCF7_ConfigValidator') || !class_exists('WPCF7_ContactForm')) {
        return;
    }

    // This is automatic maintenance, not a submitted admin action. A version or
    // protection change starts a new pass. Only booleans are persisted, never keys.
    $fingerprint = CF7DEFER_VERSION . ':' . (int) apply_filters('cf7defer_captcha_is_active', false, null);
    $state = get_option('cf7defer_cf7_validation', array());
    if (!is_array($state) || !isset($state['fingerprint']) || $state['fingerprint'] !== $fingerprint) {
        $state = array('fingerprint' => $fingerprint, 'offset' => 0, 'pending' => true);
    }
    if (empty($state['pending'])) {
        return;
    }

    // Bound the work per request on sites with many forms. Revalidate all errors
    // via CF7's public API, not by deleting its stored validation metadata.
    $forms = WPCF7_ContactForm::find(array(
        'posts_per_page' => 20,
        'offset' => (int) $state['offset'],
        'orderby' => 'ID',
        'order' => 'ASC',
    ));
    foreach ($forms as $form) {
        $validator = new WPCF7_ConfigValidator($form);
        $validator->validate();
        $validator->save();
    }
    $state['offset'] += count($forms);
    $state['pending'] = 20 === count($forms);
    update_option('cf7defer_cf7_validation', $state, false);
    if ($state['pending']) {
        if (!wp_next_scheduled('cf7defer_revalidate_forms')) {
            wp_schedule_single_event(time() + 10, 'cf7defer_revalidate_forms');
        }
    } else {
        wp_clear_scheduled_hook('cf7defer_revalidate_forms');
    }
}
