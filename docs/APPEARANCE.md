# WP Internals administration appearance

The approved user configuration is stored in `wp-internals/assets/css/uibms-custom.css`. It is the supplied UIBMS CSS appearance profile with the original global :root selectors replaced by #wpi-dashboard, including all three preference media queries. Every supplied declaration and value is retained. The pinned scoped framework is not modified.

Load order on the capability-gated WP Internals screen only: scoped framework, custom configuration, WordPress administration bridge. No additional frontend assets, external requests or JavaScript. The dashboard root explicitly selects light, custom palette, compact, sharp, subtle border, default shadow/typography/material, minimal effects. WordPress chrome and the public site's active theme remain unchanged.

The bridge distinguishes the warm neutral page from white panels and fields, applies the default shadow to panels, uses the black link token, and derives radius, padding, border and target sizes from shared tokens. The light-only fallback remains available for older browsers; colors in that fallback are approximations, not the modern OKLCH profile. Global page scrolling is not modified; the scroll preference is scoped to the dashboard. High contrast, forced colors and reduced motion declarations remain intact. Contrast checks cover tested text/button pairs, not a blanket WCAG certification (subtle borders deliberately use the supplied values).

Run `bash scripts/test-php.sh` and `python3 tests/browser-check.py` in the local fixture environment; mandatory CI also verifies installation and actual admin stylesheet order/bytes plus absence on other screens. Candidate version 0.0.7. No live demo deployment until separately authorized and validated.
