---
paths:
  - '**/*.php'
---

# PHP Version Support

This Snipe-IT fork supports PHP 8.3 through 8.5. `composer.json` declares `"php": "^8.3"`, and `config.platform.php` is pinned to the PHP 8.3 floor for dependency resolution.

## Rules

- Use syntax and APIs available in PHP 8.3. Property hooks and asymmetric visibility require PHP 8.4.
- Keep locked dependencies compatible with the declared PHP 8.3 floor.
- Composer defines the supported PHP floor. The container may run a newer supported PHP version.

## Verification

```bash
composer check-platform-reqs
composer why-not php 8.3.0
```
