# WP Internals by UIBMS

**Diagnostics · Optimization · Repair**

WP Internals helps website owners understand and improve WordPress without requiring advanced technical knowledge or adding unnecessary performance overhead. It is not a caching plugin.

## Status

- Product name and all ten foundational decisions: approved.
- DIA-00: foundation in progress; remote CI and review pending.
- Current installable foundation build: **0.0.1**. It is intentionally inert; it does not yet run diagnostics or repairs or add an admin menu.
- First intended public alpha: **0.1.0**, after DIA-11 acceptance.

## Canonical documentation

- [Start here: project knowledge and session continuity](project/README.md)
- [Approved principles and decisions](project/PRINCIPLES.md)
- [Development roadmap and batch gates](project/ROADMAP.md)
- [Current project status](project/STATUS.md)
- [Session handovers](project/handovers/README.md)
- [Performance validation methodology](docs/PERFORMANCE.md)
- [Contribution and security rules](CONTRIBUTING.md)

## Development

~~~sh
php tests/bootstrap.php
bash scripts/test-local.sh
bash scripts/package.sh
~~~

The local script performs syntax checks, isolated bootstrap checks and ZIP layout validation. GitHub Actions additionally runs the PHP compatibility matrix and real WordPress smoke tests against MySQL/MariaDB. Integration testing requires a running database and a WordPress installation; see the workflow.

The ZIP produced by scripts/package.sh has a single wp-internals/ root directory. Install it through WordPress Plugins > Add New > Upload Plugin. This build is for staging/development use only.

## Distribution

Repository: UIBMS/WPInternals. Plugin slug and text domain: wp-internals. Intended PHP namespace: UIBMS\WPInternals. Public distribution, license terms, naming clearance and directory acceptance have not been finalized. No public release or paid service is implied by this foundation build.
