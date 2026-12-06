# Kodlo Media Manager

Set a different upload policy for each file format from WordPress Media Settings. Give editors immediate feedback on invalid files and enforce the same rules on the server for supported upload flows.

[WordPress.org listing and Live Preview](https://wordpress.org/plugins/kodlo-media-manager/) · [Kodlo](https://kodlo.dev/)

## Upload rules that fit your editorial workflow

- **Allow formats where they belong.** Choose Media Library only, global allow, or global block for each supported extension and MIME type. SVG and WebP come with Media Library rules on fresh installations.
- **Set format limits.** Give each format its own file size limit and set maximum width and height for raster images.
- **Keep filenames predictable.** Normalize supported characters and separators, validate filenames with a bounded pattern, and optionally block duplicate normalized basenames.
- **Sanitize SVG locally.** The SVG sanitizer uses an allowlist, blocks unsafe external references, and checks the canonical `.svg` and `image/svg+xml` pair.
- **Help editors fix rejected uploads.** The standard uploader reports filename, size, format, dimension, and duplicate problems before submitting files. Server validation makes the final decision.

## Requirements

WordPress 6.6 or later and PHP 7.4 or later. SVG handling requires PHP DOM support.

## Installation

1. In WordPress, go to **Plugins → Add New Plugin** and search for **Kodlo Media Manager**.
2. Select **Install Now**, then **Activate**.
3. Open **Settings → Media** and review the initial format rules. Check that the defaults suit your site before editors start uploading.
4. Set the desired policy and limits for each format. Test with a permitted file and a deliberately out-of-policy file in the standard Media Library.

For a file-transfer installation, place the `kodlo-media-manager` directory in `wp-content/plugins/`, then activate the plugin.

## Frequently asked questions

### Can I use SVG in the standard Elementor image picker?

The Media Library policy covers supported uploads through the standard WordPress Media Library modal, including Elementor image controls that use it. Add-ons with their own upload endpoints may need a separate policy.

### Does Duplicate Guard compare image contents?

It compares normalized filenames against attachment metadata. Images with different filenames may still contain identical content.

### Can I evaluate the plugin before enabling it on my site?

Use **Live Preview** on the WordPress.org listing to open the plugin in a temporary WordPress Playground.

## Privacy and external services

Upload validation and SVG sanitization run on your WordPress site. The plugin sends no telemetry and calls no external services.

## Support and security

Use the [WordPress.org support forum](https://wordpress.org/support/plugin/kodlo-media-manager/) for setup and troubleshooting.

Report suspected vulnerabilities privately through the contact option on [Kodlo.dev](https://kodlo.dev/). Include the affected version and reproduction steps with sensitive data removed.

## Donations

- **USDT (TRON (TRC20))** `TZ6pz6UJBqjzQtVLTw4SL2WYQ9owfhAt1H`
- **USDC (Solana)** `H8tHSrYPjQM4K8S3WaXidM3mekqszUWF4LKXPsFecxvV`
- **BTC (Bitcoin)** `14hqnFoLyzNnYqf6849HK2mZqhEnLxKWRm`
- **ZEC (Zcash)** `t1JywZkZjFYwTA6roXhE2EzTAmcUruYHh1L`
- **ETH (Ethereum)** `0xaa7d6941200262354ea3eb286f8252f646f8e3af`

Use the network listed for each asset.

## License

GPL-2.0-or-later.
