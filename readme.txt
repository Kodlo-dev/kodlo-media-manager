=== Kodlo Media Manager ===
Contributors: kodlo, imaginary222
Donate link: https://github.com/Kodlo-dev/kodlo-media-manager#donations
Tags: media library, file upload, svg, filename, image sizes
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.8.8
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Enable safer SVG and WebP uploads and set rules for file types, sizes, dimensions, filenames, and duplicates in the WordPress Media Library.

== Description ==

**Turn your Media Library requirements into clear, consistent upload rules.**

Kodlo Media Manager adds a focused rules builder to **Settings -> Media**. Define which formats WordPress may accept, where each format is allowed, how large an upload may be, which image dimensions are acceptable, and how filenames should be formatted.

The plugin validates uploads on the server and provides early feedback in the standard WordPress media uploader. It uses native WordPress, PHP, and browser APIs and includes no third-party libraries or external services.

### Why Use Kodlo Media Manager?

* **Keep upload standards consistent:** Replace written instructions with rules WordPress can enforce for supported upload flows.
* **Start using SVG and WebP without code:** Fresh installations include ready-to-use Media Library rules for both formats.
* **Avoid an extra SVG upload plugin:** SVG permission, MIME handling, size limits, and sanitization are managed in one place.
* **Control each format separately:** Give SVG, WebP, AVIF, video, document, font, and archive formats their own policy and limits.
* **Reduce duplicate filename clutter:** Optionally block an exact normalized filename when it already exists in the Media Library.
* **Normalize filenames:** Mirror WordPress locale-aware accent conversion, transliterate supported Cyrillic characters, apply a predictable separator, and validate the final name.
* **Handle SVG locally:** Sanitize canonical `.svg` uploads with an internal allowlist before WordPress stores them.
* **Keep sensitive media processing local:** Files are validated on your server without cloud processing, telemetry, or external services.
* **Protect editorial workflows:** Browser feedback and authoritative server validation apply the same upload policy consistently.
* **Stay inside familiar WordPress screens:** Configure everything on the native Media Settings page and use the standard media uploader.

### SVG and WebP Ready After Activation

On a fresh installation, Kodlo Media Manager automatically configures SVG and WebP uploads for the standard WordPress Media Library. No code snippet, manual MIME filter, or separate SVG upload plugin is required.

SVG files are sanitized locally on the server before WordPress stores them. The plugin removes unsupported or potentially active content, rejects external references and malformed SVG documents, and accepts only the canonical `.svg` extension and `image/svg+xml` MIME type.

WebP files can be uploaded and used through the normal WordPress media workflow while the plugin enforces the configured MIME type, file size, image dimensions, filename, and duplicate rules.

### Upload Rules

Each rule combines a file extension and MIME type with one of three policies:

* **Allowed (Media Library Only):** Accept the format in verified WordPress Media Library upload contexts.
* **Allowed (Globally):** Allow the format in other WordPress upload contexts as well.
* **Blocked (Globally):** Reject the format throughout WordPress upload handling.

WordPress uses several upload flows beyond the Media Library. Importers, plugin and theme installers, custom frontend forms, and third-party tools may upload files through different WordPress endpoints. The separate policies let you allow a format only where it is needed instead of enabling it for every upload flow on the site.

**Allowed (Media Library Only)** is the recommended choice for content files such as SVG, WebP, AVIF, PDF, and regular images. It includes uploads made through the standard Media Library modal used by WordPress editors and normal Elementor image controls. Selecting or reusing a file that is already in the Media Library is not restricted by these upload policies.

Use **Allowed (Globally)** only when the format must also work outside the standard Media Library, such as through an importer, a custom upload form, or a third-party tool with its own upload endpoint. Some specialized Elementor features or add-ons may use such custom endpoints even though normal Elementor image selection uses the WordPress Media Library.

An administrator can also set a per-format maximum file size and, for raster images, maximum width and height. Dangerous executable and active-content formats remain unavailable even if they are submitted through malformed settings data.

### Filename and Duplicate Controls

The filename validator accepts a bounded regular-expression subset shared by PHP and JavaScript. Unsupported, malformed, or excessive patterns fall back to the plugin's safe default. Optional auto-sanitization can reshape filenames for compatible positive character-class patterns before validation; safe validation-only patterns remain available without automatic rewriting.

Duplicate Guard compares exact normalized basenames rather than image contents. Every distinct filename is checked directly against Media Library attachment metadata. Short-lived hashed upload locks prevent two plugin-managed requests from claiming the same available filename at the same time, without building a filename index or custom database table.

### SVG Handling

The internal SVG sanitizer accepts a limited set of SVG elements and attributes, removes unsupported content, rejects document types and entities, and permits only safe internal fragment references. It also applies a fixed payload ceiling before DOM parsing. SVG content must use the canonical `.svg` extension and `image/svg+xml` MIME pair.

SVG sanitization is a focused upload safeguard. It does not replace appropriate WordPress capabilities, server hardening, backups, or review of untrusted content.

### Media Uploader Experience

The browser-side guard mirrors format, filename, size, dimension, and duplicate checks to provide feedback before an upload begins. Asynchronous dimension probes and duplicate lookups share one validation barrier, use bounded batches, concurrency, and timeouts, and finish before a paused queue resumes. Invalid or unavailable duplicate responses stop affected files and explain the failure. Server-side validation remains authoritative for native uploads and sideload-based REST uploads.

Warning dialogs use native button semantics, labelled dialog markup, Escape handling, managed keyboard focus, and focus restoration. Settings controls include accessible names and predictable focus movement when rules are added or removed.

### Default Configuration

The initial rules allow ZIP globally so WordPress can upload plugin and theme packages. SVG, WebP, AVIF, MP4, WebM, PDF, DOCX, and WOFF2 start in Media Library contexts with format-specific limits, while JPG, JPEG, and PNG start blocked. These defaults are a starting point, not a universal recommendation; review them for your site's editorial workflow and hosting limits.

By default, verified uploads initiated by an administrator from WordPress General Settings bypass format, filename, duplicate, size, and dimension policies so core settings such as the site icon are not unexpectedly blocked. SVG files are still sanitized. Enable **General Settings Page Uploads** to apply the configured policies there as well.

### Deactivation and Uninstall

Deactivating Kodlo Media Manager turns off its upload rules and interface but preserves all saved settings, so the same configuration is available if the plugin is activated again.

Deleting the plugin through the WordPress Plugins screen runs its uninstall cleanup. The plugin removes all of its saved settings and any remaining temporary upload locks, including across a WordPress Multisite network, leaving no plugin-specific options or custom database tables behind.

### Try It Before Installing

Use **Live Preview** on WordPress.org to explore the upload rules directly in **Settings -> Media** before installing the plugin.

= Donations =

Use the address for the asset and network listed below.

* **USDT (TRC20)** `TZ6pz6UJBqjzQtVLTw4SL2WYQ9owfhAt1H`
* **USDC (Solana)** `H8tHSrYPjQM4K8S3WaXidM3mekqszUWF4LKXPsFecxvV`
* **BTC (Bitcoin)** `14hqnFoLyzNnYqf6849HK2mZqhEnLxKWRm`
* **ZEC (Zcash)** `t1JywZkZjFYwTA6roXhE2EzTAmcUruYHh1L`
* **ETH (Ethereum)** `0xaa7d6941200262354ea3eb286f8252f646f8e3af`

== Installation ==

1. Upload the `kodlo-media-manager` directory to `/wp-content/plugins/`, or install the plugin through the WordPress Plugins screen.
2. Activate **Kodlo Media Manager**.
3. Go to **Settings -> Media**.
4. Review every default rule and adjust the policies, limits, filename pattern, and Duplicate Guard setting for your site.
5. Test the intended administrator and contributor upload workflows before applying the rules to a production editorial team.

== Frequently Asked Questions ==

= Does the plugin optimize or convert uploaded files? =

No. It validates configured formats, sizes, dimensions, filenames, duplicate names, and SVG content. It does not compress images, convert JPG or PNG files to WebP or AVIF, or remove unused media.

= Do I need another plugin or a code snippet to upload SVG and WebP files? =

No. On a fresh installation, SVG and WebP are already allowed in verified WordPress Media Library upload flows. SVG sanitization requires the PHP DOM/XML extension. Existing installations retain their saved rules after an update.

= Why are JPG, JPEG, and PNG blocked by default? =

The initial profile encourages a WebP or AVIF workflow. It is only a starting point. Change the applicable rule to **Allowed (Media Library Only)** or **Allowed (Globally)** if your project uses JPG, JPEG, or PNG.

= Why is ZIP allowed globally by default? =

WordPress handles administrator-uploaded plugin and theme ZIP packages outside the Media Library. Allowing ZIP globally keeps those native installation workflows available, while WordPress's own capability and package validation still apply. Change the rule only if your site has a different package-upload policy and you have tested the affected administration screens.

= What does a maximum size of zero mean? =

Zero or a blank value disables the plugin's per-format size limit for that rule. WordPress, PHP, the web server, and the hosting provider may still impose their own limits.

= What is the difference between the three upload policies? =

**Allowed (Media Library Only)** requires a verified Media Library context. **Allowed (Globally)** also permits the configured format in other WordPress upload contexts. **Blocked (Globally)** rejects the format throughout WordPress upload handling.

= How does Duplicate Guard work? =

It blocks exact normalized filename matches, not visually similar images or identical file contents with different names. Each distinct name is queried directly against Media Library attachment metadata. A short-lived hashed lock closes the race between lookup and storage for plugin-managed uploads. If WordPress cannot verify a name, the upload is stopped conservatively and can be retried.

= Does Duplicate Guard create a filename index or change attachment data? =

No. Each filename is checked directly against existing `_wp_attached_file` metadata. The plugin does not rewrite attachment content, add attachment metadata, or maintain a custom filename table. Concurrent plugin-managed uploads use short-lived hashed option locks that do not contain the original filename.

= How does the SVG sanitizer work? =

Canonical `.svg` uploads are parsed locally with PHP's DOM extension. The sanitizer uses element and attribute allowlists, accepts only safe internal fragment references, and rejects document types, entities, external URLs, foreign namespaces, event handlers, and other unsupported active content. Files above the fixed parser ceiling are rejected before DOM parsing.

= Can I use a custom filename pattern? =

Yes. Patterns must be anchored and remain within the bounded subset that the plugin can evaluate consistently in PHP and JavaScript. Groups, alternation, backreferences, engine-specific escapes, excessive lengths, invalid quantifiers, and malformed expressions are rejected in favor of the default pattern.

A regular expression, often shortened to "regex," is a compact pattern that describes which characters and structure a filename may contain. The [MDN Regular Expressions Guide](https://developer.mozilla.org/en-US/docs/Web/JavaScript/Guide/Regular_expressions) provides an accessible introduction to patterns, character classes, anchors, and quantifiers.

The default pattern is `^[a-zA-Z0-9_\.-]+\.[a-zA-Z0-9]+$`. The `^` and `$` anchors require the complete filename to match. The character classes allow Latin letters, numbers, underscores, hyphens, and dots, while the escaped `\.` requires a dot before the file extension.

You can experiment with patterns using the free [regex101 builder and tester](https://regex101.com/?lang=en). Treat it as a learning and testing aid: regex101 supports syntax that Kodlo Media Manager intentionally rejects. A pattern must still pass the plugin's validation in **Settings -> Media**, and you should test representative valid and invalid filenames before applying it to a production editorial workflow.

= How does filename auto-sanitization work? =

When enabled for a compatible positive character-class pattern, the plugin mirrors the active WordPress locale's accent conversions in the media uploader, transliterates supported Cyrillic characters, chooses a separator that fits the pattern, normalizes letter case when practical, and removes unsupported characters. The server applies WordPress filename sanitization once and validates WordPress's final unique filename again before storage. Patterns with required literals, negated classes, or other constructs that cannot be generated deterministically remain validation-only and automatically disable rewriting.

= How are image dimensions and WordPress big-image scaling handled? =

When a rule defines width or height limits, the plugin verifies the uploaded raster image dimensions. For active rules, it also adjusts WordPress's big-image threshold to reflect the configured bounds while preserving a threshold that another component has explicitly disabled.

= Can site code treat another trusted upload flow as a Media Library upload? =

Yes. The `kodlo_media_manager_is_media_library_request` filter receives the native decision and the current REST route. Return true only for an authenticated upload flow you have verified. Media-Library-only formats then become available to it, while all configured format, filename, size, dimension, and Duplicate Guard rules still run and globally blocked formats stay blocked.

= Does the plugin affect frontend performance? =

The plugin does not enqueue assets on public frontend pages. Upload validation runs only in relevant administrator or upload contexts. Duplicate Guard uses direct per-filename Media Library queries and deliberately rechecks an available name after locking and before movement, so its upload-time cost depends on upload volume, Media Library size, and database performance.

== Security ==

**Security Contact:** [https://kodlo.dev/](https://kodlo.dev/)

Report a suspected vulnerability privately through the **Contact** button at that address. Please include the affected plugin version, WordPress and PHP environment details, observed impact, reproducible steps, required privileges, and a minimal proof of concept.

Do not include passwords, API keys, customer data, or other credentials. Do not publish exploit details in a support topic before the report can be assessed. Use the public support forum only for non-sensitive support questions.

The packaged `SECURITY.md` documents supported versions, coordinated disclosure, and an expected initial response within five business days.

PHP 8.2 or newer is recommended for production because it remains supported by the PHP project. PHP 7.4 is the plugin's minimum compatibility requirement, not a recommendation to operate an unsupported PHP branch.

== Privacy ==

Kodlo Media Manager operates locally and does not send upload data, filenames, settings, telemetry, or analytics to Kodlo or any other external service.

The plugin stores its configuration in WordPress options. Duplicate Guard does not create a filename index or custom table. During an upload it may store a short-lived site option containing a filename hash, ownership token, and timestamp; the original filename is not stored in that lock.

Deactivation preserves the plugin settings. Successful upload locks are removed immediately; an abandoned expired lock is reclaimed when the same filename is checked again.

== Screenshots ==

1. Upload policies, size limits, image dimensions, and filename controls on the WordPress Media Settings screen.
2. Add New Rule suggestions for extending the upload policy with additional WordPress-supported file types.
3. A blocked PNG upload rejected immediately in the standard WordPress media uploader.
4. An allowed SVG rejected because it exceeds the configured 50 KB upload limit.
5. Duplicate filename protection stopping a second upload of a file already stored in the Media Library.

== Changelog ==

= 1.8.8 =
* Developer: Added the `kodlo_media_manager_is_media_library_request` filter so site code can treat a verified, authenticated upload flow as a Media Library upload or narrow native detection. All format, filename, size, and duplicate rules still apply, and native detection is unchanged when nothing is hooked.

= 1.8.7 =
* Compliance: Documented the scoped PCRE compile warning handler and read-only WordPress upload-context request inspection for static analysis without changing runtime behavior.
* Lifecycle: Added complete single-site and bounded Multisite uninstall cleanup for plugin settings and abandoned upload locks.
* Security: Added a packaged security policy with a private reporting route, supported-version policy, response expectation, and coordinated disclosure process.
* Compatibility: Tested with WordPress 7.1, verified PHP 7.4-compatible syntax with WordPress compatibility functions, and preserved the Media Settings deep link with the current Settings API section markup.
* Live Preview: Added a WordPress Playground Blueprint that opens Kodlo Media Manager directly in the Media Settings screen.
* Documentation: Expanded the plugin description with SVG and WebP setup, upload safeguards, local processing, Live Preview, and deactivation and uninstall behavior.

= 1.8.6 =
* Security: Replaced permissive SVG filtering with a self-contained element and attribute allowlist, safe internal references, canonical SVG extension and MIME validation, and a hard payload ceiling before DOM parsing.
* Security: Expanded the non-configurable dangerous-format denylist and hardened settings input, extension/MIME pairs, upload and sideload contexts, malformed request values, and General Settings authorization.
* Correctness: Added one-pass WordPress filename normalization, locale-aware browser parity, bounded PHP/JavaScript-safe patterns, deterministic auto-sanitization limits, effective MIME correction, and final unique-name validation before storage.
* Duplicate Guard: Added direct per-filename Media Library lookups, short-lived hashed upload locks, final-name rechecks, and fail-closed native, sideload, REST, and database-error handling without a filename index or custom table.
* Upload experience: Coordinated asynchronous duplicate and image-dimension checks behind one uploader barrier with bounded batches, strict response validation, request timeouts, bounded dimension concurrency, and object URL cleanup.
* Accessibility: Added labelled warning dialogs with keyboard and focus management, accessible rule controls, and predictable focus after adding or deleting a rule.
* Performance: Scoped admin assets and upload filters to relevant contexts and removed document-wide file-input rescanning.
* Maintenance: Split upload context, filename identity, direct duplicate lookup, temporary reservations, and upload orchestration into focused internal components, aligned native callback signatures, and removed unreachable branches without third-party libraries.
* Defaults: Allowed ZIP globally so native WordPress plugin and theme package uploads are not restricted by the initial rules.

= 1.8.5 =
* Maintenance: Synchronized the current plugin interface across English source strings and the bundled Ukrainian and German translation catalogs.
* Maintenance: Updated WordPress compatibility metadata to 7.0.

= 1.8.4 =
* Fix: Matched client-side filename normalization to the server so names containing spaces are reshaped consistently before validation.
* Fix: Added a re-entrancy guard around the filename sanitization filter to prevent recursive processing during WordPress filename cleanup.
