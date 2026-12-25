=== Defer for Contact Form 7 ===
Contributors: ryabininvitaliy
Tags: contact form 7, performance, pagespeed, anti-spam, turnstile
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Takes Contact Form 7 off the critical rendering path: moves its head scripts to the footer and loads the form CSS asynchronously. No PageSpeed hit.

== Description ==

[Plugin page / documentation](https://rowan-web.ru/en/plugins/defer-for-contact-form-7/)

On every page Contact Form 7 loads its dependencies (wp-hooks, wp-i18n) and its CSS into the `<head>`, blocking first paint. This plugin fixes that:

* **Defer CF7 core** — moves wp-hooks/wp-i18n to the footer (you cannot `defer` them: an inline `wp.i18n.setLocaleData` block runs synchronously and would throw "wp is not defined"). CF7's scripts leave the critical path.
* **Async CSS** — the form stylesheet loads via `media=print` + onload-swap.

Both optimizations are idempotent and safe on every page. Strict dependency: with Contact Form 7 inactive, the plugin does nothing.

= Lightweight anti-spam =

Two spam checks that need no external service and add no extra requests. Both are **off by default** — enable them under Contact → Performance if you don't already run another anti-spam plugin for your forms.

* **Honeypot field** — a field hidden from visitors is added to every form; bots fill it in and the submission is marked as spam.
* **Time trap** — submissions sent faster than a human could fill in the form (configurable, 3 seconds by default) or sent without JavaScript are marked as spam. The time is measured in the visitor's browser, so it works with page caching.

The settings page shows how many spam submissions have been blocked.

= A note on jQuery =

This plugin does NOT defer jQuery — on purpose. Deferring jQuery is only safe when EVERY jQuery-dependent script on the site is also deferred or in the footer; on an arbitrary site that is not guaranteed and breaks inline scripts in the head.

== Pro version ==

Defer for Contact Form 7 Pro adds lazy-loaded anti-spam captcha — spam protection without a PageSpeed hit. Pick one provider (they are not run at the same time):

* **Google reCAPTCHA v3** — score-based. api.js loads only on the first interaction with a form, so it never appears in Lighthouse/PSI. The score check is server-side; a fresh single-use token is fetched for every submission. The badge is hidden with the required Google disclaimer (GDPR-friendly); configurable score threshold and action label.
* **Yandex SmartCaptcha** — invisible mode, no widget shown unless the visitor looks suspicious. Same lazy-loading approach, binary server-side check. A practical alternative for sites served from Russia, where Google's services aren't always reliable.
* **Cloudflare Turnstile** — privacy-friendly and free; a "Verify you are human" checkbox appears under the form only if Cloudflare needs it. Same lazy-loading approach, binary server-side check. The site does not have to be on Cloudflare.

**Switch from another captcha in one click.** If the site already uses Contact Form 7's built-in reCAPTCHA or Turnstile, or the "Captcha by Yandex for Contact Form 7" plugin, the settings page offers to move their keys over. All of them load their script on every page of the site; after the switch the captcha loads only when a visitor starts filling in a form. The keys on CF7's "Integration" tab are cleared at the same time, leftover `[yandex_captcha]` tags in forms are hidden (and can be removed with one more click).

Pro also adds detailed spam statistics: a breakdown by reason (honeypot, time trap, captcha), a 30-day chart and a log of what bots typed into your forms. The log stores no IP addresses, cuts every value to 100 characters and keeps entries for 30 days.

The free version stays fully functional on its own.

== Installation ==

1. Upload the `defer-for-contact-form-7` folder to `/wp-content/plugins/`, or install the ZIP via Plugins → Add New → Upload.
2. Activate the plugin. Contact Form 7 must be active.
3. Both optimizations are on by default — there is nothing else to configure.
4. To toggle them, go to **Contact → Performance**.

== Frequently Asked Questions ==

= Does this work with caching/optimization plugins? =

Yes. Version 1.2.0 was tested with WP Rocket, Autoptimize, W3 Total Cache, WP-Optimize and LiteSpeed Cache, including page caching, JS/CSS combining, "defer all JS" and "delay JS execution". Note that when an optimizer combines CSS into one file, the form stylesheet is loaded the way that optimizer decides, so the async CSS option has no effect there.

The plugin's own tiny scripts (time trap, Pro captcha loader) are marked so that optimizers don't delay them — otherwise a visitor who autofills the form and submits right away could be flagged as spam.

= Does the plugin send any data anywhere? =

The deferring, async CSS, honeypot and time trap features make no external requests. The only external service in the free version is the optional Freemius opt-in — see "External services" below. Blocked-spam counters are stored in your own database and contain no submission content.

= Does Protection status test my keys or contact the captcha provider? =

No. It shows saved settings, missing keys, active parallel integrations and recorded server verification issues. Both keys being present does not prove they are valid. Opening settings makes no verification requests. A later recognized provider response marks communication as recovered, even if the token was rejected. The history stores only a provider, fixed error category and timestamps; no keys, tokens, IPs or form data. Browser script failures are not collected.

= Will the honeypot conflict with my other anti-spam plugin? =

It can run alongside other checks, but there is no need to double up — that's why both checks are off by default. Turn them on only if your forms are not protected yet.

= Does this support Yandex SmartCaptcha and Cloudflare Turnstile? =

Yes, in the Pro version — as alternatives to Google reCAPTCHA v3. Choose the provider under Contact → Performance; only one is active at a time.

= I already use Contact Form 7's built-in reCAPTCHA or Turnstile. Do I have to set everything up again? =

No. The free version tells you on its settings page when one of them (or the "Captcha by Yandex for Contact Form 7" plugin) is active and loads its script on every page. The Pro version moves the keys over in one click.

= CF7 warns about unsafe email configuration with a custom captcha =

With configured and enabled Pro captcha, the plugin suppresses only CF7's
"unsafe email without protection" warning. Other mail errors remain visible.
When protection is disabled, keys are missing or Pro is unavailable, the warning
returns. Saved checks refresh on the next administrator request, in batches of
20 forms with WP-Cron continuation. Honeypot and time trap alone do not hide it.

= Can my theme show a loader while captcha gets a token? =

Pro adds the `cf7defer-captcha-pending` class to the submitted form and emits the
bubbling events `cf7defercaptchastart` and `cf7defercaptchaend`. The end event also
reports `event.detail.status` (`success`, `error` or `timeout`) and `event.detail.provider`,
without exposing the token. The class is removed before CF7 resumes sending; CF7's own
spinner is still controlled by CF7.

== Screenshots ==

1. Plugin settings page under Contact → Performance: defer/async toggles, the lightweight anti-spam options and the blocked-spam counter.

== External services ==

This plugin can connect to the following third-party services:

* **Freemius** (free and Pro) — licensing, updates and the optional usage-data opt-in. Nothing is sent unless the site administrator opts in (or activates a Pro license). When enabled, it sends the site URL, WordPress/PHP/plugin versions and the administrator's name and email. [Terms](https://freemius.com/terms/), [Privacy Policy](https://freemius.com/privacy/).
* **Google reCAPTCHA v3** (Pro only, when selected and configured) — the visitor's browser loads `https://www.google.com/recaptcha/api.js` on the first interaction with a form; on submit the site sends the captcha token and the visitor's IP address to `https://www.google.com/recaptcha/api/siteverify`. [Terms](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy).
* **Yandex SmartCaptcha** (Pro only, when selected and configured) — the visitor's browser loads `https://smartcaptcha.cloud.yandex.ru/captcha.js` on the first interaction with a form; on submit the site sends the captcha token and the visitor's IP address to `https://smartcaptcha.cloud.yandex.ru/validate`. [Terms](https://yandex.ru/legal/cloud_termsofuse/), [Data processing notice](https://yandex.ru/legal/smartcaptcha_notice/).
* **Cloudflare Turnstile** (Pro only, when selected and configured) — the visitor's browser loads `https://challenges.cloudflare.com/turnstile/v0/api.js` on the first interaction with a form; on submit the site sends the captcha token and the visitor's IP address to `https://challenges.cloudflare.com/turnstile/v0/siteverify`. [Terms](https://www.cloudflare.com/website-terms/), [Privacy Policy](https://www.cloudflare.com/privacypolicy/), [Turnstile privacy addendum](https://www.cloudflare.com/turnstile-privacy-policy/).

== Support ==

Questions, bug reports or feature requests: the plugin's support forum on WordPress.org, or https://rowan-web.ru/en/plugins/defer-for-contact-form-7/

Background article: https://rowan-web.ru/en/blog/defer-for-contact-form-7/

== Changelog ==

= 1.4.4 =
* Fix: the hidden anti-spam honeypot label now uses the site/page locale instead of the Contact Form 7 form's `_locale`, preventing foreign-language text from leaking into HTML when a form was created under a different admin profile language.

= 1.4.3 =
* New: optional deferred loading of Contact Form 7 form scripts (`swv` and `index.js`) until the first form interaction (`focusin`, `pointerdown`, `mouseover`, or `submit`), eliminating startup forced reflow and `/feedback/schema` requests.
* Fix: properly triggers CF7's `DOMContentLoaded` initialization after lazy script loading and waits for form initialization (including themes that defer `wpcf7.init` to `requestAnimationFrame`) before submitting.

= 1.4.0 =
* Protection status shows configuration, parallel captcha integrations and recorded server failures/recovery without making verification requests when settings open.
* Product and documentation links now point to the new plugin page, with localized RU/EN admin links.
* Refreshed RowanWeb settings, captcha and spam statistics cards, with accessible 36px controls and mobile layouts.
* Confirmation dialogs for captcha migration, old tag cleanup, deactivation and statistics reset; clear result messages.
* Pro: configured captcha protection is recognized by CF7's mail configuration validator. Saved checks refresh automatically after protection changes; unrelated errors remain visible.
* Pro: themes can use the cf7defer-captcha-pending class and cf7defercaptchastart/cf7defercaptchaend events while waiting for a token.
* Hardened malformed input handling and provider HTTP redirect validation.

= 1.3.0 =
* Pro: Cloudflare Turnstile as a third captcha provider, loaded lazily like the others.
* Pro: one-click switch from Contact Form 7's built-in reCAPTCHA or Turnstile and from the "Captcha by Yandex for Contact Form 7" plugin: keys are moved over and CF7's own integration is turned off.
* Pro: the form no longer gives up after 10 seconds while the visitor is solving a visible captcha challenge (Yandex SmartCaptcha, Turnstile).
* New: the settings page tells you when another captcha loads its script on every page of the site.
* Leftover `[yandex_captcha]` tags are hidden in forms after "Captcha by Yandex" is deactivated.
* After an update with notable changes, a short dismissible "Thanks for updating" notice with a link to the release notes appears once — only on the Plugins screen and the plugin's settings page. It replaces the 1.1.0 announcement that was shown on every admin screen.

= 1.2.2 =
* Fix: the plugin's settings page (Contact → Performance) is shown in the admin menu again with Contact Form 7 6.2 and later, which moved its top-level menu.
* Updated Russian translation.

= 1.2.1 =
* Hardening: every database query now goes fully through `$wpdb->prepare()`, with table names passed as identifiers (`%i`). Requires WordPress 6.2 or later.
* A one-time request for a review on WordPress.org, shown only on the plugin's settings page, not earlier than 14 days after installation. Any click on it hides it for good.

= 1.2.0 =
* New: honeypot field and time trap — lightweight anti-spam with no external services. Off by default.
* New: blocked-spam counter on the settings page.
* Pro: spam statistics — breakdown by reason, 30-day chart and a log of blocked submissions.
* Fixed: possible fatal error "Cannot redeclare class ComposerAutoloaderInit…" when another plugin bundles an identical Composer autoloader.
* The Pro section of the settings page is now a plain description instead of disabled fields.
* Inline scripts and styles moved to enqueued files.
* Async CSS now rewrites the stylesheet tag with the WordPress HTML API (no duplicate media attribute).
* Pro: the form no longer hangs if the captcha provider never responds (wrong key, blocked script) — after 10 seconds it is submitted and checked on the server.
* Tested with WordPress 7.1 and with WP Rocket, Autoptimize, W3 Total Cache, WP-Optimize and LiteSpeed Cache.

= 1.1.0 =
* Pro: added Yandex SmartCaptcha (invisible mode) as an alternative anti-spam provider alongside Google reCAPTCHA v3 — switch between them under Contact → Performance.
* Updated the bundled Freemius SDK to 2.13.4.

= 1.0.0 =
* Initial release: CF7 core defer + async CSS.
