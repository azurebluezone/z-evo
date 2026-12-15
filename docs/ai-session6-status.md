# Session 6 — current state, stock query path, guest identity

Hand-off note for the work after session 5. Every claim here is tied to a file
and line, a test log, a gate marker or a live database count. Anything that was
not run is marked **NOT_TESTED** on purpose.

Audio for this step: `work/mp3/ai-session6-status.mp3` (12m 43s, 4.58 MB),
generated from `work/mp3/ai-session6-status.txt` with
`work/ai/generate_task_audio.py` (edge-tts, voice `bn-BD-NabanitaNeural`) — the
same pipeline as every earlier audio in `work/mp3`.

Release gate: `bash work/ai/check-session6.sh` (modes `audio|status|stock|guest|visitor|design`)
checks the MP3 size/duration, the script text and every section below, then
prints `SESSION6_OK`.

## 1. Implemented in session 5 (verified)

| Area | Evidence |
| --- | --- |
| Duplicate flash removed; the admin layout is the only flash source | no `backEnd.ai.partials.flash`; `resources/views/backEnd/layouts/app.blade.php:50-54`; gate `FLASH_OK` |
| Models page lists each DB model with Enabled/Disabled, Set default and toggle | `resources/views/backEnd/ai/models.blade.php:47,49,59,67`; `AiProviderController.php:286` (`toggleModel`), `:307` (`makeDefaultModel`) |
| `disabled_models` column, empty = all enabled | `database/migrations/2026_12_14_000002_add_model_state_columns_to_ai_provider_settings.php:15-16`; `app/Models/AiProviderSetting.php` |
| Provider edit model field is a DB dropdown, plus Refresh models | `resources/views/backEnd/ai/provider-form.blade.php:15,45` |
| Latest connection test card removed | gate `PROVIDER_OK` fails if the string returns |
| Provider test uses the selected model and the branded persona | `AiProviderController.php:214`; `AiProviderEditTest` (2 tests) |
| Usage in taka + per-provider metrics | `resources/views/backEnd/ai/usage.blade.php:17,72,79`; `AiUsageService` groups `ai_requests.provider` |
| Persona sanitize + JSON envelope + ethics guard | `app/Services/Ai/PersonaGuard.php:17,33,57`; `app/Models/AiPersona.php:34,45` |
| Env provider discovery and sync | `app/Services/Ai/EnvProviderDiscovery.php:57,93,139`; live `ENV_SYNC_OK detected=1 created=0 existing=1` |
| Real bug fix: per-request model was overwritten by the row default | `app/Services/Ai/OpenAiCompatibleAdapter.php:249-251` |
| Release gate | `bash work/ai/check-ai-session5.sh` -> `SESSION5_OK` |

AI regression run for this work: **49 passed, 1120 assertions, 0 failed**
(`AiModelListTest`, `AiProviderEditTest`, `AiUsageBdtTest`, `AiPersonaGuardTest`,
`EnvProviderDiscoveryTest` plus the older AI suites).

Live admin pages: `/admin/ai/provider`, `/admin/ai/provider/46/edit`,
`/admin/ai/provider/models`, `/admin/ai/usage`, `/admin/ai/personas` all returned
HTTP 200 with their markers; HTML is in `work/ai/session5-pages/`.

## 2. Pending (not built or not tested)

1. **Feature routing is still a plan.** There is no `AiRouter` and no
   `ai_feature_routes` table. `docs/ai-admin-session5.md` section 5 lists the
   design; `docs/ai-feature-categories.md` holds the categories.
2. **Audio/image providers were never probed live.** Their model ids are typed
   by an admin.
3. **Front AI routes exist but storefront wiring is NOT_TESTED.**
   `routes/ai.php:7-12` exposes `ai.query`, `ai.text`, `ai.voice`,
   `ai.vision.upload`, `ai.stream`, `ai.result`; the UI integration was not
   verified this session.
4. **`ai_requests` is not linked to visitors.** Live: 166 rows,
   166 with `visitor_id IS NULL`, 166 with `customer_id IS NULL`, 164 distinct
   `session_id`. So "which visitor asked what" cannot be answered today.

## 3. How the model response is used (stock path)

The model never writes SQL. It returns a JSON **query plan**; PHP executes it.

- Request: `AiQueryService::create()` stores the sanitized payload, then
  `providerPayload()` (`app/Services/Ai/AiQueryService.php:511`) sends the
  module, consent, a pin envelope and the schema card
  (`app/Services/Ai/SchemaCard.php`).
- Allowed plan keys: `category_id, min_price, max_price, color, size,
  stock_min, sort, limit` (`config/ai.php:37`). Anything else is rejected by
  `ResponseValidator`.
- Execution: `executePlan()` (`AiQueryService.php:460`) builds a parameterized
  `Product` query and returns product ids.
- Stock: `availableByProduct()` (`AiQueryService.php:352`) sums
  `variant_stocks.available - reserved` per variant and subtracts live
  `inventory_reservations`, so the card never shows stale stock.
- Cards: `cards()` / `products()` return `id, name, url, image, price,
  in_stock, stock, unit`.

Example model output (the payload format):

```json
{
  "module": "M13_NL_PRODUCT_SEARCH",
  "request_id": "01J...",
  "pin": "1234",
  "answer": "Show me black shirts under 2000 taka",
  "query_plan": {
    "category_id": 12, "min_price": 500, "max_price": 2000,
    "color": "black", "size": "M", "stock_min": 1,
    "sort": "price_asc", "limit": 12
  },
  "product_ids": [],
  "confidence": 0.82,
  "warnings": []
}
```

**Is one controller query enough?** No. A controller endpoint plus one SQL
query skips the provider call, schema card, JSON validation, repair pass,
budget gate, consent sanitizer, request log and the stock reservation maths.
A stock screen needs a service call (`AiQueryService::create()` +
`process()` + `result()`), and then a view that renders the returned cards. If
the goal is "always show stock for X", the smaller honest step is a plain
`Product` query with `availableByProduct()`, no model at all.

## 4. Sessions and guest identity (verified)

`app/Http/Middleware/VisitorIdentify.php`:

- `visitor_id` cookie: UUID, one year (`:46-50`).
- `session_id` cookie: UUID, 30 idle minutes, re-queued every request so the
  window rolls forward (`:59-65`). No server-side session store is required.
- `visitors_master` row: IP, user agent, device type/browser/OS from
  `UserAgentParser`, geo (country/city/division/district/ISP/lat/lon/timezone),
  first-touch channel, UTM, landing page, last seen, pageview/event counters
  (`:99-212`; columns in
  `database/migrations/2026_10_13_000001_add_analytics_columns_to_visitors_master_table.php`).
- Browser events arrive through a signed `track_token` and are checked against
  the cookie visitor id (`app/Http/Controllers/Frontend/EventCollectController.php:36-64`).

Guest checkout: `app/Services/GuestCheckoutAccountService.php:112` normalizes
the phone (`+8801…`, `01…`, `1…` -> one row), then either signs the existing
customer in (`TRUST_PHONE_MATCHING`, `:102`) or creates a new customer with a
random password whose plaintext lives only in the session for 30 minutes.
Orders always get a `customer_id`, never a real `user_id`. Live: 33 orders,
33 with `user_id IS NULL`, only 12 distinct `customer_id` — phone matching is
working at order time.

**Known risk, documented in the code** (`:64-78`): anyone who knows a phone
number can place an order and be signed into that customer's account without a
password. This is the chosen behaviour, but it is an account-takeover path.

## 5. Cookie UUID + device fingerprint: can we build a custom UUID?

Partly. A composite custom id is possible, but it must not be treated as a
person.

| Signal | Stable? | Verdict |
| --- | --- | --- |
| `visitor_id` cookie | until cookies are cleared / new browser / private window | good primary key |
| `session_id` | 30 idle minutes | session only |
| IP | changes on mobile networks | weak signal |
| UA + browser + OS | changes on browser update | weak signal |
| Canvas/WebGL fingerprint | changes on update, blocked by privacy tools | risk signal only |
| Phone number | stable in Bangladesh, but shared inside families | strong after OTP |

Design recommendation: keep `visitor_id` as the anonymous key, add an
`identity_aliases` table (`visitor_id`, `customer_id`, `phone_hash`,
`linked_at`, `source`), and write the link when an order is placed or a phone is
verified by OTP. A cleared cookie then re-links on the next phone-verified
order instead of creating a stranger. Never auto-merge two visitors by
fingerprint; use it only to raise a risk score. For Bangladesh specifically:
phone is the real identity (delivery, bKash, SMS), email is optional, and
shared family devices are common — so fingerprint-based guessing will merge two
brothers into one person, which is worse than not knowing.

Live signals: 1,341 visitors on only 11 IPs (dev data), 11 with no device type,
10 with no channel. `ai_requests` has 166 rows and none carries a visitor id, so
the AI layer currently cannot be joined to this identity graph at all.

## 6. Independent design opinion

What is right:

- Model returns a plan, server executes a parameterized query. No SQL from the
  model, no table names, no injection surface.
- Provider adapter, feature gate, budget cap, pin envelope, admin approval and
  audit log are separate layers, so a provider swap does not change business
  rules.
- Persona as make-up over an immutable ethics block is the correct hierarchy.

What is weak:

- Identity is analytics-only. It records visitors but never uses them in a
  decision, and the AI request log drops the visitor id.
- Guest recognition starts at checkout, not at browsing; the "Solimullah today,
  Nababullah tomorrow" gap is real unless something links the two journeys.
- Phone-matching auto-login is a convenience win with a security cost; OTP is
  the honest middle ground.

Priority for the next step: (1) `ai_feature_routes` + `AiRouter` with fallback;
(2) write `visitor_id` + `session_id` into `ai_requests`; (3) identity alias
table + OTP-backed guest claiming; then the stock screen is a thin controller
that calls the existing service.

Verdict on the design philosophy: the core (plan-not-SQL, provider-neutral,
human-approved writes, locked ethics) is sound. The identity layer is the weak
part, and it is fixable without a fingerprint gimmick.

## 7. Provider page rework (this step)

The provider screen is now one column shorter, one column richer, and the Test
button shows the model instead of a spinner.

| Change | Evidence |
| --- | --- |
| `Key` column removed; the key still never renders in plaintext | `resources/views/backEnd/ai/provider.blade.php` has no `<th>Key</th>`; `AiPrivacyTest` asserts the key is absent and the edit form says `Key stored` |
| `Model` column is an in-row dropdown that saves like the order status dropdown | `select.row-status-select` + `form.provider-model-form`; `POST provider/{provider}/model/default` returns JSON when the caller expects it; `AiProviderPageTest::test_model_dropdown_saves_the_default_model_as_json` |
| Action buttons are one horizontal icon row (the old flex-wrap stacked them) | `data-provider-actions` with `d-inline-flex flex-nowrap`; DOM check: Test/Disable/Edit/Delete all share one `y` |
| Kind and provider list keep only `OpenAI-compatible` and `Environment sync (.env)` | `provider-form.blade.php` options; validation `in:openai_compatible,env`; legacy `gateway`/`custom` branches deleted; `test_store_rejects_the_removed_legacy_gateway_kind` |
| Provider delete | `POST provider/{provider}/destroy` (`admin.ai.provider.row.destroy`), audit `provider.deleted`, default falls back; `test_provider_can_be_deleted_and_the_default_falls_back` |
| Test returns the real answer, reasoning and stream | `AiProviderController::test()` returns JSON with `answer`, `reasoning`, `stream`, `raw`, `usage`; the page fills `data-provider-test-panel`; `AiProviderPageTest` (7 tests) |
| Live call through the admin page | `infiniteearningzone / code-guru`, HTTP 200, `Answered` badge, `5094 ms`, stream text present, no reasoning field in the response (`work/ai/session6-provider-test.png`) |

Live probe log: `work/ai/session6-live-test.log` (buffered branded greeting plus
92 SSE chunks; the key is redacted). The page shows an honest "This model did
not return a reasoning field." line when `reasoning_content` is absent, which is
the observed `code-guru` behaviour, instead of inventing a chain of thought.

Gate: `bash work/ai/check-provider-session6.sh` -> `PROVIDER_SESSION6_OK`.

## 8. UI polish pass (this step)

Three screens were tightened after the session 6 review: search on the model
list, an info icon instead of the long base URL, and one action group plus the
kill switch on the features page.

| Change | Evidence |
| --- | --- |
| Model list gets a search box that filters rows without a request | `data-model-search` in `resources/views/backEnd/ai/models.blade.php`; live DOM: 14 rows -> `bug` = 1 (`bug-hunter`), `code` = 1 (`code-guru`), `zzz-nothing` = 0 with the empty card visible |
| Each model row keeps its actions in one right-aligned group | `data-model-actions` (`d-inline-flex flex-nowrap`); live DOM: `Set auto as default` and `Disable auto` share `y=574`; odd model rows no longer carry a lone left-handed button |
| The provider base URL lives inside an info icon, not a wide cell | `details[data-provider-base-url]` + `ri-information-line`; live DOM: closed code height `0 px` (row `71 px`), opened `179 px` with the real `https://api.infiniteearningzone.com/v1`; `word-break: break-all` gone |
| The separate OpenAI/Env label in front of the provider name is removed | no `data-provider-kind` in `provider.blade.php`; the default badge stays |
| Features page buttons line up | switch + Save + Test in one `data-feature-actions` group; live DOM: Save and Test share `y=485` on every row |
| Global kill switch moved from the provider page to the features page | `route('admin.ai.kill-switch')` only in `features.blade.php`; `AiFeatureController::index()` passes `killSwitch`; live DOM: form present with `Save kill switch` and state `AI routes reachable`, provider page has 0 such forms |
| Regression | `AiProviderUiPolishTest` (3 tests) plus `AiModelListTest`, `AiUiRevisionTest`, `AiKillSwitchTest`, `AiControlPanelTest`: 21 passed (1008 assertions) |

Live UI log: `work/ai/session6-ui-polish.log`; screenshots
`work/ai/session6-ui-models-search.png`, `work/ai/session6-ui-provider.png`,
`work/ai/session6-ui-provider-url.png`, `work/ai/session6-ui-features.png`.

Gate: `bash work/ai/check-provider-ui-polish.sh` -> `PROVIDER_UI_POLISH_OK`.

## 9. Persona table was empty (this step)

`/admin/ai/personas` showed no rows while the assistant still called itself the
Z Evo-Commerce assistant. The identity came from `BrandPersona` constants
(`COMPANY`, `PLATFORM`, the immutable ethics block) and a hardcoded
`identity` field in `AiPersona::personaJson()`, not from the table, so an empty
table changed nothing.

| Change | Evidence |
| --- | --- |
| A registered, idempotent seeder writes the persona | `database/seeders/AiPersonaSeeder.php` (`KEY = 'z_evo_brand'`, insert only when the key is missing); registered in `database/seeders/DatabaseSeeder.php` |
| Seeded row carries the required fields | live DB: `key=z_evo_brand`, `name=Z Evo Assistant`, `tone=warm, concise, helpful`, `locale=bn`, `status=published`, `version=1`, `brand_rules=369`, `banned_claims=246`, `system_prompt=323` chars |
| The assistant loads the row when no persona is passed | `BrandPersona::systemPrompt()` now uses `$persona ??= $this->publishedPersona()`; `publishedPersona()` picks the newest published row. `systemPrompt()` = 2103 chars, contains `z_evo_brand`, `Z Evo Assistant` and the unchanged `Immutable ethics` line |
| The page shows which row is active | `data-persona-current` badge in `personas.blade.php`; live DOM: `Current: z_evo_brand v1`, class `bg-label-success`, 1 row |
| Repeat seed is safe | second `db:seed --class=AiPersonaSeeder` left the count at 1 |
| Regression | `AiPersonaSeedTest` (4 tests / 22 assertions) plus `AiPersonaGuardTest`, `AiProviderEditTest`, `AiUiRevisionTest` |

Live log: `work/ai/session6-persona-seed.log`; screenshot
`work/ai/session6-persona-seed.png`.

Gate: `bash work/ai/check-persona-seed.sh` -> `PERSONA_SEED_OK`.

## 10. Deterministic persona + identity headers (this step)

The persona text now lives in one place, `BrandPersona::defaultPersonaData()`, and
is built from the identity_core (creator `Developer Zone`, system `ZombieCoder`,
platform `Z Evo`, not human, disclosure/never-claim rules) plus shop_layer
placeholders. The same array seeds the canonical row, so the stored text and the
fallback cannot drift.

| Change | Evidence |
| --- | --- |
| One compact deterministic persona, no broker/flattery lines | `defaultPersonaData()`: `system_prompt` 948 chars (limit 1400); greeting `আসসালামু আলাইকুম, {shop_name}-এ স্বাগতম। আমি আপনার কেনাকাটায় সাহায্য করতে পারি।` |
| It works with an empty persona table | `systemPrompt()` = `publishedPersona() ?? defaultPersona()`; live proof inside a rolled-back transaction: prompt contains `z_evo_default`, `Zombie Coder`, `Immutable ethics`, 3011 chars, no literal `{shop_name}` |
| `{shop_name}` / `{assistant_display_name}` are resolved at prompt time | `resolvePlaceholders()` uses `general_settings.name` (live `Z EVO`) and the persona name |
| The seeded row carries the same text | live row `z_evo_brand` v2, name `Zombie Coder`, `system_prompt` 948 chars; the seeder refreshes only the untouched legacy seed text, never an admin edit |
| Identity metadata headers on outbound calls | `config/ai.php` identity block; `OpenAiCompatibleAdapter::requestHeaders()` + raw cURL stream; a real local HTTP server received `X-System-Identity: ZombieCoder`, `X-System-Owner: Sahon Srabon`, `X-System-Organization: Developer Zone`, `X-System-Platform: Z Evo`, and answered `ok` |
| Regression | `AiPersonaDefaultTest` (6 tests) plus `AiPersonaSeedTest`, `AiPersonaGuardTest`, `AiProviderEditTest`, `AiUiRevisionTest`: 26 passed (992 assertions) |

The old hardcoded `GS Corporation` string and the editable `identity` JSON line
were replaced: the prompt now names the shop, and the creator is stated once in
the identity line, not volunteered in replies.

Live log: `work/ai/session6-persona-identity.log`; screenshot
`work/ai/session6-persona-identity.png`.

Gate: `bash work/ai/check-persona-identity.sh` -> `PERSONA_IDENTITY_OK`.

## 11. Streaming path proof (after restart)

The curl stream branch merges the same `identityHeaderLines()` into its headers.
A real local SSE server (`php -S 127.0.0.1:8098`) received
`X-System-Identity: ZombieCoder`, `X-System-Owner: Sahon Srabon`,
`X-System-Organization: Developer Zone`, `X-System-Platform: Z Evo`, plus the
bearer key, and the `onDelta` callback received `ok` (finish_reason `stop`).

`.env.example` now documents `AI_SYSTEM_IDENTITY`, `AI_SYSTEM_OWNER`,
`AI_SYSTEM_ORGANIZATION` and `AI_SYSTEM_PLATFORM`.

Live log: `work/ai/session6-identity-stream.log`.
Gate: `bash work/ai/check-stream-identity.sh` -> `STREAM_IDENTITY_OK`.

## 12. Honest limits

- The 12m audio was generated from the script; pronunciation of English
  product terms was not listened to end to end.
- Live counts come from the local dev database (`z_evo`), not production.
- Audio/image provider capability, storefront AI wiring and the routing table
  remain NOT_TESTED / not built.
