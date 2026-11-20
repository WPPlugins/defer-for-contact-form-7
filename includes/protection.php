<?php
defined('ABSPATH') || exit;

/** Local protection diagnostics. No remote requests and no submission/key data. */
define('CF7DEFER_HEALTH_OPTION', 'cf7defer_protection_health');

function cf7defer_protection_providers()
{
    return array(
        'google' => __('Google reCAPTCHA v3', 'defer-for-contact-form-7'),
        'yandex' => __('Yandex SmartCaptcha', 'defer-for-contact-form-7'),
        'turnstile' => __('Cloudflare Turnstile', 'defer-for-contact-form-7'),
    );
}

/** Read only the small, allowlisted schema, including when the option is corrupt. */
function cf7defer_protection_history()
{
    $stored = get_option(CF7DEFER_HEALTH_OPTION, array());
    $history = array();
    foreach (cf7defer_protection_providers() as $provider => $label) {
        $row = is_array($stored) && isset($stored[$provider]) && is_array($stored[$provider]) ? $stored[$provider] : array();
        if (!isset($row['code'], $row['failed_at']) ||
            !in_array($row['code'], array('network_error', 'invalid_response'), true) ||
            !is_int($row['failed_at']) || $row['failed_at'] <= 0 || $row['failed_at'] > time()) {
            continue;
        }
        $history[$provider] = array('code' => $row['code'], 'failed_at' => $row['failed_at'], 'recovered_at' => 0);
        if (isset($row['recovered_at']) && is_int($row['recovered_at']) && $row['recovered_at'] >= $row['failed_at'] && $row['recovered_at'] <= time()) {
            $history[$provider]['recovered_at'] = $row['recovered_at'];
        }
    }
    return $history;
}

/** Called only from actual server verification, not from the settings page. */
function cf7defer_protection_failure($provider, $code)
{
    if (!is_string($provider) || !isset(cf7defer_protection_providers()[$provider]) || !in_array($code, array('network_error', 'invalid_response'), true)) {
        return;
    }
    $history = cf7defer_protection_history();
    $history[$provider] = array('code' => $code, 'failed_at' => time(), 'recovered_at' => 0);
    update_option(CF7DEFER_HEALTH_OPTION, $history, false);
}

/** A recognized 2xx response means the provider answered, not that a token passed. */
function cf7defer_protection_response($provider, $response, $data)
{
    if (!is_string($provider) || !isset(cf7defer_protection_providers()[$provider])) {
        return;
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    if ($status < 200 || $status >= 300 || !is_array($data)) {
        return;
    }
    $recognized = 'yandex' === $provider
        ? isset($data['status']) && in_array($data['status'], array('ok', 'failed'), true)
        : isset($data['success']) && is_bool($data['success']);
    if (!$recognized) {
        return;
    }
    $history = cf7defer_protection_history();
    if (isset($history[$provider]) && 0 === $history[$provider]['recovered_at']) {
        $history[$provider]['recovered_at'] = time();
        update_option(CF7DEFER_HEALTH_OPTION, $history, false);
    }
}

/** Free asks a hook for booleans; the premium module never returns key values. */
function cf7defer_protection_status($options, $sources)
{
    $config = apply_filters('cf7defer_protection_captcha', array());
    $providers = cf7defer_protection_providers();
    $provider = is_array($config) && isset($config['provider']) && is_string($config['provider']) && isset($providers[$config['provider']]) ? $config['provider'] : '';
    $captcha = array(
        'available' => '' !== $provider,
        'provider' => $provider,
        'enabled' => '' !== $provider && !empty($config['enabled']),
        'site_configured' => '' !== $provider && !empty($config['site_configured']),
        'secret_configured' => '' !== $provider && !empty($config['secret_configured']),
    );
    $captcha['configured'] = $captcha['site_configured'] && $captcha['secret_configured'];
    $history = cf7defer_protection_history();
    $latest = null;
    foreach ($history as $key => $row) {
        if (null === $latest || $row['failed_at'] > $latest['failed_at']) {
            $latest = array_merge($row, array('provider' => $key));
        }
    }
    // Prefer the selected provider's own latest issue over an unrelated history row.
    if (isset($history[$provider])) {
        $latest = array_merge($history[$provider], array('provider' => $provider));
    }
    $conflicts = array();
    foreach ($sources as $source) {
        if (!empty($source['sitewide'])) {
            $conflicts[] = $source['label'];
        }
    }
    return array(
        'honeypot' => !empty($options['honeypot_enabled']),
        'timetrap' => !empty($options['timetrap_enabled']),
        'captcha' => $captcha,
        'latest_issue' => $latest,
        'conflicts' => $conflicts,
        'current_issue' => $captcha['enabled'] && $captcha['configured'] && isset($history[$provider]) && 0 === $history[$provider]['recovered_at'],
    );
}

function cf7defer_render_protection_status($options, $sources)
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $state = cf7defer_protection_status($options, $sources);
    $captcha = $state['captcha'];
    $providers = cf7defer_protection_providers();
    $tone = 'mute';
    $summary = __('Plugin checks off', 'defer-for-contact-form-7');
    if ($state['honeypot'] || $state['timetrap']) {
        $tone = 'good';
        $summary = __('Local checks enabled', 'defer-for-contact-form-7');
    }
    if ($captcha['enabled']) {
        $tone = $captcha['configured'] ? 'good' : 'warn';
        $summary = $captcha['configured'] ? __('Captcha configured', 'defer-for-contact-form-7') : __('Captcha setup incomplete', 'defer-for-contact-form-7');
    }
    if ($state['current_issue'] || $state['conflicts']) {
        $tone = 'warn';
        $summary = __('Needs attention', 'defer-for-contact-form-7');
    }
    ?>
    <section class="cf7defer-card cf7defer-health" aria-labelledby="cf7defer-health-title">
        <div class="cf7defer-health__head">
            <h2 id="cf7defer-health-title"><?php esc_html_e('Protection status', 'defer-for-contact-form-7'); ?></h2>
            <span class="cf7defer-pill cf7defer-pill--<?php echo esc_attr($tone); ?>"><?php echo esc_html($summary); ?></span>
        </div>
        <p class="description"><?php esc_html_e('Based on saved settings and recorded server responses.', 'defer-for-contact-form-7'); ?></p>
        <dl class="cf7defer-health__facts">
            <dt><?php esc_html_e('Honeypot field', 'defer-for-contact-form-7'); ?></dt>
            <dd><?php echo esc_html($state['honeypot'] ? __('On', 'defer-for-contact-form-7') : __('Off', 'defer-for-contact-form-7')); ?></dd>
            <dt><?php esc_html_e('Time trap', 'defer-for-contact-form-7'); ?></dt>
            <dd><?php echo esc_html($state['timetrap'] ? __('On', 'defer-for-contact-form-7') : __('Off', 'defer-for-contact-form-7')); ?></dd>
            <dt><?php esc_html_e('Lazy Anti-Spam Captcha', 'defer-for-contact-form-7'); ?></dt>
            <dd>
                <?php if (!$captcha['available']) : ?>
                    <?php esc_html_e('Not active in this installation.', 'defer-for-contact-form-7'); ?>
                <?php else : ?>
                    <?php echo esc_html($providers[$captcha['provider']]); ?> —
                    <?php echo esc_html($captcha['enabled'] ? __('On', 'defer-for-contact-form-7') : __('Off', 'defer-for-contact-form-7')); ?>.
                    <?php if ($captcha['configured']) : ?>
                        <?php esc_html_e('Both keys are present; their validity has not been tested here.', 'defer-for-contact-form-7'); ?>
                    <?php elseif (!$captcha['site_configured'] && !$captcha['secret_configured']) : ?>
                        <?php esc_html_e('Public and secret keys are missing.', 'defer-for-contact-form-7'); ?>
                    <?php elseif (!$captcha['site_configured']) : ?>
                        <?php esc_html_e('Public key is missing.', 'defer-for-contact-form-7'); ?>
                    <?php else : ?>
                        <?php esc_html_e('Secret key is missing.', 'defer-for-contact-form-7'); ?>
                    <?php endif; ?>
                <?php endif; ?>
            </dd>
        </dl>
        <?php if ($state['conflicts']) : ?>
            <div class="cf7defer-health__issue">
                <strong><?php esc_html_e('Other captcha integrations are active', 'defer-for-contact-form-7'); ?></strong>
                <p><?php echo esc_html(implode(', ', $state['conflicts'])); ?></p>
                <p class="description"><?php esc_html_e('These integrations load a captcha script site-wide. Review the migration notice to avoid duplicate loading or checks.', 'defer-for-contact-form-7'); ?></p>
            </div>
        <?php endif; ?>
        <div class="cf7defer-health__history">
            <h3><?php echo esc_html(null !== $state['latest_issue'] && $state['latest_issue']['provider'] === $captcha['provider'] ? __('Last recorded issue for selected provider', 'defer-for-contact-form-7') : __('Last recorded verification issue', 'defer-for-contact-form-7')); ?></h3>
            <?php if (null === $state['latest_issue']) : ?>
                <p class="description"><?php esc_html_e('No server verification issues recorded yet. This does not confirm that captcha has been tested.', 'defer-for-contact-form-7'); ?></p>
            <?php else : ?>
                <?php $issue = $state['latest_issue']; ?>
                <p>
                    <?php echo esc_html($providers[$issue['provider']]); ?> ·
                    <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $issue['failed_at'])); ?> ·
                    <?php echo esc_html('network_error' === $issue['code'] ? __('Network request failed', 'defer-for-contact-form-7') : __('Unreadable provider response', 'defer-for-contact-form-7')); ?>.
                </p>
                <p class="description"><?php esc_html_e('The captcha check was skipped for that submission; other spam checks still applied.', 'defer-for-contact-form-7'); ?></p>
                <?php if ($issue['recovered_at']) : ?>
                    <p><?php
                        /* translators: %s: date and time of a later recognized provider response */
                        echo esc_html(sprintf(__('The provider responded again on %s. This does not confirm that the token passed.', 'defer-for-contact-form-7'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $issue['recovered_at'])));
                    ?></p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('No later recognized response recorded for this provider. This is historical information, not a live availability test.', 'defer-for-contact-form-7'); ?></p>
                <?php endif; ?>
                <?php if ($issue['provider'] !== $captcha['provider'] || !$captcha['enabled']) : ?>
                    <p class="description"><?php esc_html_e('This record does not describe the currently active captcha configuration.', 'defer-for-contact-form-7'); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <p class="description"><?php esc_html_e('When lazy captcha is enabled and configured, missing tokens are blocked. Network errors or unreadable server responses skip the captcha check; other spam checks still apply. This page makes no verification requests and does not report browser script errors.', 'defer-for-contact-form-7'); ?></p>
    </section>
    <?php
}
