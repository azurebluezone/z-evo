# AdminFormCanonicalTest — measured failure sources

Recorded 2026-12-15. Static measurement of `tests/Feature/AdminFormCanonicalTest.php` against the
live blade files, followed by one fresh `run tests` execution recorded below.

## Status

- Class status: `FAIL` — observed on a real run (2 failed, 5 passed, 1066 assertions)
- Do not report the class as green. The class cannot be green while the mismatches below exist.
- Run the class with `php artisan test --filter=AdminFormCanonicalTest` when a fresh `run tests`
  result is needed.

## Mismatches

`test_order_header_parity_survives_form_changes` (`AdminFormCanonicalTest.php:240-270`):

| File | Measured | Test expects | Test line |
| --- | ---: | ---: | --- |
| `resources/views/backEnd/order/create.blade.php` (`card-title mb-0 fw-semibold`) | order/create: 4 (test expects 3) | 3 | 261 |
| `resources/views/backEnd/order/edit.blade.php` (`card-title mb-0 fw-semibold`) | order/edit: 6 (test expects 4) | 4 | 267 |

Canonical button assertion and the global baseline:

- `resources/views/backEnd/product/create.blade.php` — product/create: 2 raw `class="btn "` hits,
  which trips the raw-button assertions at `AdminFormCanonicalTest.php:91` and `:118`, and counts
  against the global baseline at `:279-299`.
- Order of the reporting: the user listed the raw `btn` hit and the `order/create` 4-vs-3 count.
  The `order/edit` 6-vs-4 count is an additional pre-existing mismatch in the same test method and
  must be included, otherwise the diagnosis stays incomplete.

The 4-vs-3 and 6-vs-4 counts are unrelated to the button sweep; they are old section-count drift in
the two order forms.

## Fresh run (run tests)

phpunit run: 2026-12-15T04:34:44Z — `php artisan test --filter=AdminFormCanonicalTest`
PHP 8.4.28 (cli), vendor/bin/phpunit present, full output captured in
`storage/logs/admin-form-canonical-run.log` (2,591 bytes), process exit 1.

```
Tests:    2 failed, 5 passed (1066 assertions)
Duration: 0.98s
```

Observed failures:

1. `named pages have no raw buttons` — `AdminFormCanonicalTest.php:117` (assertStringNotContainsString
   at :118), hit by `resources/views/backEnd/product/create.blade.php:174,177`.
2. `order header parity survives form changes` — `AdminFormCanonicalTest.php:259`, "Failed asserting
   that 4 is identical to 3" (`order/create` substr_count at :261).

Correction to the static table above: the `order/edit` 6-vs-4 assertion at `:267` was never reached,
because `:259` aborts the method first. `grep -c 'Order edit must keep its 4 cards'` on the run log
returns 0. So the live run shows **two** failures plus **one latent** mismatch that will surface once
the order/create count is fixed. Static counts stay valid; the failure list must not claim three
observed failures.

## NUL after the run

post-run NUL: `.zombiecoder/syllabus.md` is 56,451 bytes, 753 lines, 0 NUL bytes. The NUL check ran
in the same pass as the test run, after the latest `append_syllabus` writes.

## gc-mxo6mmtp

`grep -n gc-mxo6mmtp .zombiecoder/syllabus.md` finds the id only inside lesson prose
(`PLACEHOLDER_LOGO_PROOF`, `SYLLABUS_NUL_REPAIR`). There is no `### Goal Contract gc-mxo6mmtp`
heading, so no Goal Contract block exists in the file. A retroactive close has nothing to close and
must not be attempted.

Evidence of that earlier work survives in the `PLACEHOLDER_LOGO_PROOF` lesson in the syllabus.

## Syllabus state

- `gc-mxo7decs` (syllabus repair) result block is present with `status: PASS`.
- Earlier post-append measurement: 27,573 bytes, 408 lines, 0 NUL bytes.
- Current state after the run: see "NUL after the run" above (56,451 bytes, 753 lines, 0 NUL bytes).
  The sparse NUL hole from the seed write has not returned after `append_syllabus`.
