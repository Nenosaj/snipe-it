# Customized Snipe-IT dependencies

The fork requires PHP 8.3 or newer. The production container builds with PHP 8.5 by default.

## SAML

Composer pins OneLogin php-saml to commit `93c646c74eda726236382207c5f19c463237769f` from [OneLogin PR #687](https://github.com/SAML-Toolkits/php-saml/pull/687), paired with XMLSecLibs 5.0.3. The package definition uses OneLogin 4.6.0 as the version for advisory matching. The dist URL and lockfile identify the exact proposed commit. No advisory exceptions are required.

The proposal adapts OneLogin's signing and decryption configuration to the XMLSecLibs 5 API. RSA 1.5 key transport remains off by default. The proposal retains the prior support for legacy SHA-1 signatures and CBC encryption, and keeps trying configured certificates during key rollover. The application keeps its existing SAML configuration. Replace the temporary Composer package definition with a supported OneLogin release once it includes XMLSecLibs 5 compatibility and passes the same SAML tests.

## PDF and label output

TCPDF 7 uses the maintained Tecnick PDF engine and converted font assets. The image build generates those assets from the locked font mirror and ships the resulting fonts. Asset labels use the new page-format table and retain the A4 fallback. The container smoke test exercises PDF and HTML rendering, page sizes, linear and QR barcodes, and SAML metadata signing. The isolated application suite covers authenticated asset details, bulk workflows, printing and upload access.
