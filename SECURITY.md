# Security Policy

## Supported versions

Security fixes are provided for the latest stable release of Kodlo Media Manager.

| Version | Supported |
| --- | --- |
| 1.8.8 | Yes |
| Earlier releases | No; update to the latest stable release first |

## Reporting a vulnerability

**Security Contact:** [https://kodlo.dev/](https://kodlo.dev/)

Report suspected vulnerabilities privately through the **Contact** button at that address. Start the message with `Security report: Kodlo Media Manager` so it can be triaged correctly.

Include:

- the affected plugin, WordPress, PHP, and browser versions;
- the required user role or capabilities;
- reproducible steps and a minimal proof of concept;
- the observed and potential impact;
- relevant logs or screenshots with sensitive values removed.

Do not include passwords, API keys, access tokens, customer data, or other personal data. Do not publish exploit details in a support topic or public issue before coordinated disclosure.

## What to expect

- An initial response is normally sent within five business days.
- The report will be reproduced, assessed, and prioritized according to its impact and exploitability.
- Material status changes will be shared with the reporter when possible.
- Disclosure timing will be coordinated after affected users have had a reasonable opportunity to install a fix.

Kodlo does not currently operate a vulnerability bounty program.

## Scope and supported runtime

This policy covers code shipped with Kodlo Media Manager. Endpoints registered by WordPress, WooCommerce, or another plugin remain under that project's security policy and should be reported to its maintainer.

PHP 8.2 or newer is recommended for production because it remains supported by the PHP project. PHP 7.4 is retained as the minimum runtime compatibility requirement for Kodlo Media Manager 1.8.8; this minimum does not imply that unsupported PHP branches are recommended for production use.
