# WP Internals by UIBMS

**Diagnostics · Optimization · Repair**

WP Internals helps website owners understand and improve WordPress without requiring advanced technical knowledge or unnecessary overhead. It is not a caching plugin.

## Project knowledge

- [Start here: project knowledge and session continuity](project/README.md)
- [Approved principles and decisions](project/PRINCIPLES.md)
- [Development roadmap and batch gates](project/ROADMAP.md)
- [Current project status](project/STATUS.md)
- [Session handovers](project/handovers/README.md)
- [CI policy](project/CI-POLICY.md)
- [Performance validation methodology](docs/PERFORMANCE.md)
- [Contribution and security rules](CONTRIBUTING.md)

## Status

Product identity and all ten foundational decisions are approved. DIA-00 is completed and [PR #1](https://github.com/UIBMS/WPInternals/pull/1) merged following [8/8 successful application CI jobs](https://github.com/UIBMS/WPInternals/actions/runs/46962755652). The reusable Docker-based CI infrastructure is operational. DIA-01 is completed and [PR #6](https://github.com/UIBMS/WPInternals/pull/6) merged following [8/8 successful CI jobs](https://github.com/UIBMS/WPInternals/actions/runs/46966129177). DIA-02 is completed and [PR #11](https://github.com/UIBMS/WPInternals/pull/11) merged following [8/8 successful CI jobs](https://github.com/UIBMS/WPInternals/actions/runs/46970461855). DIA-03 is completed and [PR #13](https://github.com/UIBMS/WPInternals/pull/13) merged following [8/8 successful CI jobs](https://github.com/UIBMS/WPInternals/actions/runs/46972255274). DIA-04 is completed following correction in [PR #16](https://github.com/UIBMS/WPInternals/pull/16) and [8/8 successful CI jobs](https://github.com/UIBMS/WPInternals/actions/runs/47057278379). DIA-05 is complete on main in [PR #58](https://github.com/UIBMS/WPInternals/pull/58) after [9/9 successful CI jobs](https://github.com/UIBMS/WPInternals/actions/runs/47347967423); current internal build v0.0.33 matches the verified demo product. See [consolidation acceptance](docs/DIA-05-consolidation.md). Next: DIA-06 — Theme and plugin diagnostics, scope approval required. The intended first public alpha is 0.1.0, after DIA-11 acceptance. No public release or paid service is implied by these project documents.

Repository: UIBMS/WPInternals. Plugin slug and text domain: wp-internals. Intended PHP namespace: UIBMS\\WPInternals. Public distribution, license terms, naming clearance and directory acceptance have not been finalized.
