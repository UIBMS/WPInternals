# Performance validation

The baseline requirement is that WP Internals should not become a performance problem. Default mode means no opt-in optimizer, monitoring or repair operations enabled.

## Targets and method

- Zero additional frontend CSS/JS, diagnostic SQL reads/writes, and blocking external HTTP calls in ordinary default-mode frontend requests. Compare active vs inactive plugin on identical controlled WordPress sites, after warming up. Count actual requests/queries and inspect asset handles/URLs and outgoing requests. Tests for opt-in settings, cron and sampled diagnostics are separate.
- Median incremental PHP time < 1 ms and memory < 1 MB in default mode. Use repeated paired measurements on the same host, collect median and P95/P99, record PHP/WP/DB versions, OPcache, traffic, cache state and configuration. Separate plugin bootstrap from total request latency. Investigate noisy measurements; do not advertise a guarantee.
- Bound manual/scheduled job wall time, concurrency, memory, query work and retained storage. Add workload and cancellation tests with DIA-02 and each diagnostic module.
- Test real shared hosting and a VPS separately, including restricted permissions and cache-bypassed paths. No test site credentials in the repository.

## DIA-00 gates

tests/bootstrap.php checks the deliberately inert PHP file for output, direct-request exit, and isolated median include time and retained PHP memory. This microbenchmark is not WordPress frontend performance. It cannot certify full-site overhead. The workflow adds actual WordPress activation/deactivation and HTTP smoke tests with a temporary MU-plugin probe comparing default-mode boot query counts and frontend assets. It is an initial gate, not a substitute for end-to-end performance testing, external-call attribution, load tests or later safety coverage.

CI PHP lint/smoke covers a legacy/modern matrix. The real WordPress test matrix samples representative legacy and modern pairs; extend it when supported combinations expand. Legacy database versions and production hosting require separate validation. All claims must identify test scope, version and measured outcome.

## DIA-01 additional gates

The public bootstrap stub provides only is_admin(); any unexpected WordPress function call or extra plugin file inclusion fails. Real WordPress HTTP probes additionally assert no administration classes and no attributable WordPress HTTP API calls through send_headers. This attribution is limited to WordPress HTTP API requests and the measured early request interval, not all PHP networking or end-to-end rendering. Administrator/subscriber HTTP tests verify permission checks and two local styles only on the plugin page. No browser-rendered visual or full end-to-end time/memory certification is claimed.

## DIA-02 gates

The diagnostic engine, storage and version option are never loaded/read on ordinary frontend requests. The existing HTTP probe additionally checks diagnostic classes and attributable early SQL before and after the first real persisted run. Tests compare boot-query parity, not full-page end-to-end performance. Runner budgets (8 checks, 500 ms, 20 queries, 1 MiB retained memory) are cooperative boundaries between trusted bounded checks; they do not hard-interrupt a single slow PHP callback or database call. Advisory lock is nonblocking; DB metadata/row waits and connection failures are host-dependent. Storage cleanup is bounded to 50 expired rows plus at most 8 capacity evictions per explicit run; reads inspect at most 10 recent rows. No scheduled jobs or default frontend cleanup.

## DIA-03 gate

Local core group retains the eight-check, 500 ms, 20-query, 1 MiB cooperative limits; it performs no explicit outbound HTTP. Existing WordPress core update cache is used, not refreshed. Optional integrity group only: one fixed HTTPS request, 3 s requested timeout, no redirects, 1 MiB response, six fixed regular files each at most 256 KiB. Runner uses a separate 4 s/8 MiB cooperative budget for that one check; no other group can opt into it. Limits are not a hard interruption guarantee for DNS, filesystem/DB waits or third-party hooks. Native Site Health handles active REST/loopback checks outside our run. All previous frontend isolation and storage tests remain.

## DIA-04 gate

On-demand database group: six explicit read queries maximum, ten exact site core-table metadata entries, separate indexed 256-row option/transient/revision samples. Existing cooperative runner budgets remain unchanged. The limit bounds selected rows, not server-side bytes or physical work. Metadata estimates and sample sizes are not complete database or heap measurements. All four disposable integrations verified bounded measurement, privacy, authorization, retention and initialized frontend isolation on [the corrected run](https://github.com/UIBMS/WPInternals/actions/runs/47057278379). No production performance or hard SQL timeout guarantee.
