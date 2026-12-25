# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.12.0] - 2026-12-25

### Added
- An offer can show other lists to tick (`extras`), never ticked beforehand. On eco: Daily Shot and Navegando in the calls form.

### Changed
- `lc_secondary` accepts several values. The sitewide notice hides after a signup that includes its list, from any form.

## [2.11.1] - 2026-12-25

### Changed
- Offers print only on their action (`hook`), so the page decides the place.

## [2.11.0] - 2026-12-25

### Added
- **Offers with their own list** (`optin_offers`): an opt-in form with its own Listmonk list, copy and closing message, appended to the configured post types or printed on an action. Off until `config/<site>/optin.php` sets its list UUID. First use: the weekly calls alert on eco (change `alerta-de-convocatorias`, repo `ctala/ecosistema-agents`).

### Fixed
- Signing up to another list no longer hides the sitewide notice for a year.

## [2.10.0] - 2026-12-17

Deployed without a commit; recovered from production on 2026-12-25.

### Added
- Per-article CTA copy and A/B test (`includes/experiments.php`, `assets/article.js`, REST `lean-ctas/v1/articles/{id}`).

### Changed
- A signup only counts as accepted with an explicit acknowledgment from the webhook or from Listmonk (19 Dec).

## [2.9.0] - 2026-12-10

### Added
- **Sitewide opt-in notice (popup) in the plugin** (`includes/popup.php`), replacing eco's `popup-daily-shot.php` mu-plugin. No overlay: bottom sheet capped at 35% of the viewport on mobile, corner card on desktop; 44×44 px close button and Esc; `role="region"` with an accessible name; focus is never moved. Opens when the reader passes an invisible marker placed at `optin_popup.threshold`% of the post's paragraphs (IntersectionObserver, no scroll listener), or on exit intent on desktop (fine pointer, ≥ 1024 px). Never on a timer, never on mobile outside posts, never on pages that already render a `pagina_suscripcion` form. Showing it writes nothing: closing sets `lc_ds_cerrado` (7 days) and any successful signup sets `lc_ds_suscrito` (365 days). Inline script ~1.2 KB, no third-party requests.
- **End-of-post block** printed on a configurable theme hook (`optin_end.hook`, `post_types`) with `form="fin_nota"`, replacing GP Element 55568.
- **Offer copy per variant** (`optin_texts`): title and text of the page's variant on the popup and the end block, falling back to `general`; shared button label, social-proof line under the button, Navegando checkbox label and email placeholder (`optin_common`).
- All of it is off by default and set by `config/eco/optin.php`. Keys the settings screen does not post are preserved when the screen is saved.

## [2.8.1] - 2026-12-10

### Added
- Form id `pagina_suscripcion` for the dedicated subscription pages (`/suscribete/`, `/newsletter/` on eco), which move from Forminator to `[lean_cta optin="1" form="pagina_suscripcion"]`.

## [2.8.0] - 2026-12-10

### Added
- **Signup attribution: form id + offer variant.** Every opt-in now reports which surface it came from and which offer the reader saw, so signups can be measured per form (change `captura-daily-shot`, repo `ctala/ecosistema-startup-team`). No visible change.
  - `[lean_cta optin="1" form="popup|fin_nota"]`: new `form` attribute (anything else, or none, is `otro`) and optional `variant` override.
  - The form carries `data-form` / `data-variant` and hidden `lc_form` / `lc_variant`; both the REST route and the no-JS `admin_post` route accept them, clamp them to the allowed values and forward them to the capture webhook as `form` and `variant`. The direct-to-Listmonk fallback still delivers the signup, without attribution.
  - **Offer variants** (`optin_variants`): ordered list of `key | post_types | term_ids`; the first match is the variant of the current post, `general` otherwise and outside single posts. Resolved from the queried post only, so it is safe under full-page cache. Editable in Settings → Lean CTAs; source of truth is a versioned per-site script.
  - `config/eco/optin.php`: idempotent `wp eval-file` script with Ecosistema Startup's variants (glosario, capital, ia). Touches only `optin_variants`.

## [2.7.2] - 2026-09-14

### Fixed
- **Empty 65 px band in every opt-in form (regression from 2.7.1)**: the `min-height:65px` reservation assumed a visible widget, but eco's Turnstile widget runs in Cloudflare's **invisible** mode and renders 0 px tall, so production showed a blank band above the email field (in-content CTA and popup). Staging didn't show it because Cloudflare's always-passes test sitekey `1x00000000000000000000AA` is a *visible* widget. Reservation removed; test invisible-mode sites with `1x00000000000000000000BB` (always passes, invisible).

## [2.7.1] - 2026-09-14

### Fixed
- **Turnstile no longer runs on every page view (INP regression from 2.7.0)**: 2.7.0 printed Cloudflare's `api.js` in `<head>` and rendered one widget per opt-in form on page load (2 on eco's articles and home: the in-content CTA and the sitewide popup), so the managed challenge ran for every visitor — including the vast majority who never touch a form. On Android, Chrome keeps cross-origin iframes in the page's renderer process, so the challenge work runs on the page's main thread and taps anywhere on the page wait behind it. Search Console flagged ecosistemastartup.com for "INP issue: longer than 200 ms (mobile)" in Sep 2026.
  - Lab evidence (production article, Pixel 5 emulation, CPU 8x, cross-origin iframes in-process, taps every ~1 s for 25 s, 2 runs per variant): with Turnstile 5–6 taps ≥200 ms per run (worst 848 / 1,344 ms); blocking only `challenges.cloudflare.com` → 0 taps ≥200 ms (worst 80 / 168 ms); blocking only the Meta Pixel → still 6 per run. **Caveat:** under automation Turnstile never issued a token and kept retrying (43 requests in 40 s), so the lab overstates the per-visit cost; what a real visitor pays is the challenge running during the first seconds of the page.
  - `api.js` is now injected with `?render=explicit` on the first `pointerdown`/`focusin` inside an opt-in form, and the widget is rendered into that form only (`turnstile.render`).
  - Submit waits for that form's token (max 20 s, then the usual error message), so autofill + instant submit still sends a valid token.
  - The widget container reserves its height (`min-height:65px`) so rendering it later doesn't shift the form (CLS).
  - Backend unchanged: `verify()` still fails closed on both submission paths.
- `Captcha\script_tag()` replaced by `Captcha\script_src()` (URL only — the frontend JS decides when to load it).

## [2.7.0] - 2026-08-14

### Added
- **Cloudflare Turnstile challenge for opt-in submissions** (`includes/captcha.php`, new file): closes a gap the honeypot + IP rate limit didn't cover — a **distributed** bot (many source IPs, few requests each, honeypot field never touched) sails under both. Between 12-ago and 14-ago a bot injected ~331 third-party addresses (mostly aol.com/cox.net/comcast.net/netzero.net/bellsouth.net) into a public list this way, and each fake signup also fired a `generate_lead` GA4 event via the capture webhook (+3.359% in the dashboard). Turnstile chosen over reCAPTCHA: the site already runs behind Cloudflare, it's free with no request cap, sends no visitor data to Google, and is invisible by default. Full rationale in `includes/captcha.php`.
  - **Opt-in only, both entry paths**: enforced in `rest_subscribe()` (REST — the route the bot actually used) and `handle_post()` (no-JS `admin_post`) identically. Neither path is a weaker back door into the other.
  - **Fail-closed / fail-open contract**: if both Turnstile keys (site + secret) are set in Settings → Lean CTAs, a missing or invalid token rejects the submission. If either key is blank, the plugin behaves exactly as before — zero risk of bricking an install that hasn't configured Turnstile.
  - **Additive, not a replacement**: honeypot + UUID allowlist + IP rate limit are unchanged and still run.
  - **No-JS path caveat**: Turnstile itself requires JavaScript to solve the challenge — there is no vendor-agnostic non-JS captcha. When Turnstile is configured, a visitor with JS fully disabled cannot pass it on either path (this was already true of every captcha vendor, including reCAPTCHA). Accepted trade-off: no-JS traffic on this form is negligible, and leaving both keys blank keeps the original no-JS-friendly behavior (honeypot + rate limit only).
- **`get_client_ip()` hardened against IP spoofing**: previously any request carrying a `CF-Connecting-IP` header was trusted unconditionally — on a site that sits behind Cloudflare that header should always be legitimate, but a request that reaches the origin *directly* (bypassing Cloudflare, e.g. if the origin IP is known) could set an arbitrary `CF-Connecting-IP` and evade the per-IP rate limit entirely. Now only trusted when `REMOTE_ADDR` (the real TCP peer, not spoofable) is itself inside Cloudflare's published edge IP ranges (new `is_cloudflare_ip()` / `ip_in_cidr()` helpers, hardcoded from cloudflare.com/ips — verify periodically). Falls back to `REMOTE_ADDR` otherwise. This is also what makes the Turnstile `remoteip` check and the pre-existing rate limit meaningful again on this stack.
- Settings → Lean CTAs: **Turnstile Site Key** / **Turnstile Secret Key** fields. Both required to activate; setting only one leaves the challenge off.

## [2.6.0] - 2026-06-12

### Added
- **Cross-sell checkbox (secondary list)**: an opt-in CTA can offer a second list via checkbox (`optin_secondary_uuid` + `optin_secondary_label`). **Always unchecked by default** — pre-ticked consent is invalid under GDPR (Planet49) and silently-added daily senders hurt deliverability. Works on both paths (no-JS merges `lc_secondary`; JS appends to `list_uuid`). Secondary UUIDs join the allowlist. Take-rate is measurable for free via the `list_uuids` param already sent in the GA4 event.

## [2.5.0] - 2026-06-11

### Added
- **Capture webhook routing (n8n)**: optional global setting `capture_webhook_url`. When set, opt-in submissions POST there (JSON: `email`, `list_uuids`, `page_url`, `client_id`, `session_id`) and the n8n workflow handles Listmonk + GA4 Measurement Protocol + future plumbing (CRM/tagging). **Automatic fallback to direct Listmonk** on webhook failure (non-2xx / 4s timeout) — a capture is never lost. The webhook URL lives server-side only (browser never sees it).
- **GA cookie passthrough** (`get_ga_ids()`): parses the visitor's `_ga` (client_id) and `_ga_*` (session_id) cookies server-side, so the server-side GA4 `generate_lead` event attributes to the visitor's real session/channel. Works on both the no-JS (admin-post) and REST paths (same-origin requests carry cookies).
- REST arg + JS: `page_url` now sent with submissions (enables per-article/category tagging downstream).

## [2.4.1] - 2026-06-09

### Added
- **Multi-list opt-in**: a CTA's `optin_list_uuid` now accepts several comma-separated Listmonk list UUIDs (`uuid1,uuid2`). The subscription is sent to all of them via `list_uuids` (matches the old Forminator addon behaviour of one form → many lists, e.g. Daily Shot + Eco). `get_configured_optin_uuids()` and the submit handlers split + allowlist each UUID individually. New `parse_uuid_list()` helper.

### Fixed
- **Duplicate element IDs**: the opt-in form's email/honeypot inputs used static IDs, so rendering the same opt-in CTA twice on a page (e.g. sitewide popup + after-post-content element) produced duplicate `id` attributes and ambiguous `<label for>`. Now uses `wp_unique_id()` per render.

## [2.4.0] - 2026-06-09

### Added
- **Opt-in form mode** (`button_type: optin_form`): a CTA can now render an email capture form instead of a button link. Server-rendered `<form method="post">`, zero external dependencies, zero JS required.
- **Listmonk integration**: opt-in forms POST to Listmonk's public `/api/public/subscription` endpoint. No API credentials needed — uses the unauthenticated public endpoint, which respects the list's double opt-in setting. Add your Listmonk base URL in Settings → Lean CTAs.
- **No-JS fallback path** via `admin_post_nopriv_lc_subscribe`: works with full page reload, redirects back with `?lc_done=ok|err` query arg.
- **Progressive enhancement JS** (~1.2 KB inline, vanilla, no jQuery): intercepted fetch submit that swaps the form for the success message without page reload. Only injected on pages with an active opt-in CTA. Falls back to POST if fetch fails or JS is disabled.
- **Honeypot anti-spam**: off-screen hidden input (`lc_hp`) — bots fill it, humans don't see it. Rejection is silent (returns 200) to avoid leaking the mechanism.
- **UUID allowlist** (`get_configured_optin_uuids()`): submitted `list_uuid` is validated against the UUIDs configured in plugin settings. Prevents using the handler as a proxy to subscribe addresses to arbitrary Listmonk lists.
- **IP rate limit**: max 10 submits per IP per 10 minutes via WP transients. Respects Cloudflare's `CF-Connecting-IP` header. Silent 200 on limit hit — not detectable by attackers.
- **Cache-safe design**: no WP nonce in the form or JS. WP nonces expire in ~24h; sites with server-level page cache (e.g. WPMU DEV) would serve stale nonces for days, silently breaking every subscription. For a public double opt-in endpoint, protection comes from the allowlist + honeypot + rate limit instead (see IMPLEMENTATION_NOTES.md).
- **CLS prevention**: `min-height: 52px` reserved on the state container so switching form→success message does not cause layout shift.
- Per-CTA fields: `optin_list_uuid` (Listmonk list UUID) and `optin_success_msg` (confirmation message shown after submit).
- Admin: Listmonk URL global setting. Button type select shows/hides URL vs optin fields via inline JS.
- **`position: manual`** — a CTA that is never auto-injected into content; rendered only via the shortcode `[lean_cta optin="1"]`. Enables placing the opt-in form in arbitrary locations such as a sitewide popup (`wp_footer`) without injecting it into every post body.
- **`[lean_cta optin="1"]`** shortcode attribute: renders the first configured `optin_form` CTA directly, bypassing post/taxonomy matching. Styles + JS now load wherever an opt-in CTA may appear (not just singular pages), so the form works in a sitewide popup.
- **`leanctas:subscribed` DOM event**: dispatched on `document` after a successful JS subscription, so external scripts (e.g. a popup) can auto-close and set a cookie. Replaces the Forminator-specific `forminator:form:submit:success` listener.
- **Editable Listmonk API credentials** (`listmonk_api_user`, `listmonk_api_token`): stored server-side, never exposed to the browser. The subscription flow still uses the public endpoint (no auth); these are stored for cross-site reuse, surviving a Listmonk migration, and future admin features.

## [2.3.2] - 2026-03-26

### Fixed
- CTA blocks disappeared when LeanAutoLinks plugin was active. Root cause: CTAs injected at priority 20, but AutoLinks at priority 999 replaced content with its pre-cached version (which never contained the CTA). Moved CTA injection to priority 1001 to run after AutoLinks.

## [2.3.1] - 2026-03-11

### Fixed
- Removed `prefers-color-scheme` media query that overrode theme detection on light themes with OS-level dark mode

## [2.3.0] - 2026-03-11

### Added
- Dark mode support: `prefers-color-scheme`, `.dark`, `[data-theme=dark]`, and auto-detection via background luminosity
- CSS variables `--lean-bg`, `--lean-title`, `--lean-text` for theme-aware styling

### Fixed
- CTA block was a white rectangle on dark themes (hardcoded `#f9f9f9` background)

## [2.2.0] - 2026-03-11

### Changed
- Restored PHP 8.1 minimum requirement (proper `match`, union types, `strict_types`)
- v2.1.1 PHP 7.4 compat was unnecessary — Rocket.net CLI uses 7.4 but web runs 8.3

## [2.1.0] - 2026-03-11

### Added
- Global default accent color setting in admin panel
- Per-CTA color is now optional (falls back to global default)

### Changed
- CSS fallback color is now dynamic from settings instead of hardcoded
- CTA color picker shows "(override)" label with description

## [2.0.1] - 2026-03-11

### Fixed
- Added `ABSPATH` direct access protection to all include files
- Renamed `get_settings()` to `get_plugin_settings()` to avoid collision with deprecated WordPress core function
- Plugin Check (PCP) now passes with zero errors

## [2.0.0] - 2026-03-11

### Changed
- **BREAKING:** Renamed plugin from "Eco CTA Plugin" to "Lean CTAs"
- **BREAKING:** Option key changed from `eco_cta_settings` to `lean_ctas_settings`
- Namespace changed from `EcoCTA` to `LeanCTAs`
- Entry file renamed from `eco-cta-plugin.php` to `lean-ctas.php`
- CSS classes renamed from `eco-cta-*` to `lean-cta-*`
- CSS variable renamed from `--eco-accent` to `--lean-accent`
- Admin page slug changed from `eco-cta` to `lean-ctas`
- Settings group changed from `eco_cta_group` to `lean_ctas_group`

### Added
- Migration hook: auto-imports `eco_cta_settings` on activation
- `[lean_cta]` shortcode (primary)
- `[eco_cta]` shortcode (legacy compat, still works)

## [1.3.0] - 2026-03-11

### Added
- Namespaced architecture (`EcoCTA\Helpers`, `EcoCTA\Admin`, `EcoCTA\Frontend`)
- Activation hook with PHP version check
- "Settings" shortcut link in the plugins list
- Internationalization support (text domain: `eco-cta`)
- `is_admin()` guard in content filter
- PHPDoc blocks on all public functions

### Changed
- Refactored from single file to modular structure (`includes/`)
- All files use `declare(strict_types=1)`
- Strict type comparisons throughout
- WordPress readme.txt for plugin directory compatibility

## [1.2.0] - 2026-03-11

### Added
- Multi post type support with admin checkboxes
- Generic taxonomy/term filtering for any registered public taxonomy
- Priority-based matching engine (type+term → term → type → global)
- Shortcode attributes: `post_type`, `taxonomy`, `term`

## [1.1.0] - 2026-03-11

### Added
- Per-CTA position selector: `inline`, `end`, `both`

## [1.0.0] - 2026-03-11

### Added
- Initial release
- Category-based CTA matching with admin panel
- Inline injection after configurable paragraph N
- `[eco_cta]` shortcode
- Mobile-first CSS with CSS custom properties

[2.4.0]: https://github.com/ctala/lean-ctas/compare/v2.3.2...v2.4.0
[2.3.2]: https://github.com/ctala/lean-ctas/compare/v2.3.1...v2.3.2
[2.3.1]: https://github.com/ctala/lean-ctas/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/ctala/lean-ctas/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/ctala/lean-ctas/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/ctala/lean-ctas/compare/v2.0.1...v2.1.0
[2.0.1]: https://github.com/ctala/lean-ctas/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/ctala/lean-ctas/compare/v1.3.0...v2.0.0
[1.3.0]: https://github.com/ctala/lean-ctas/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/ctala/lean-ctas/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/ctala/lean-ctas/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/ctala/lean-ctas/releases/tag/v1.0.0
