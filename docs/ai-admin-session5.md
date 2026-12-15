# Admin AI session 5 — data-driven pages, persona ethics, env providers

This is the hand-off note for the step after the subtitle/partial polish. It
records what changed, the exact proof command for each claim, and the next step
so a new session continues from the same philosophy instead of swimming blind.

Philosophy (unchanged): every AI surface speaks standard OpenAI
(`/v1/models`, `/v1/chat/completions`, SSE, tool calls). The shop is GS
Corporation on the Z Evo-Commerce platform. A persona is makeup on top of the
immutable store ethics; it can never weaken them.

## 1. What changed

| Area | Change | Proof |
| --- | --- | --- |
| Duplicate flash | Removed the AI-only flash partial and its 10 includes; the admin layout's `data-flash-*` slot + Toastr is the single source. | `bash work/ai/check-ai-session5.sh flash` -> `FLASH_OK` |
| Env providers | `php artisan ai:sync-providers` + `Sync from .env` button detect `{PREFIX}_BASE_URL` with `{PREFIX}_API_KEY` / `{PREFIX}_*_TOKEN` (so `AI_BASE_URL` + `AI_GATEWAY_TOKEN` counts) and add missing rows. Keys are never printed. | `bash work/ai/check-ai-session5.sh env` -> `ENV_OK` |
| Models page | Each provider's DB model list renders as a table with an Enabled/Disabled status badge and a `Set default` button; `Refresh models` calls the provider `/v1/models`. | `bash work/ai/check-ai-session5.sh models` -> `MODELS_OK` |
| Provider edit | The default-model field is a dropdown built from that provider ID's DB model list; `Refresh models` fills it. The `Latest connection test` card is gone (the audit log keeps the history). | `bash work/ai/check-ai-session5.sh provider` -> `PROVIDER_OK` |
| Branded test | Pressing Test on a provider uses the selected model and sends the fixed GS Corporation / Z Evo-Commerce persona; the greeting answer is shown in a result card. | `AiProviderEditTest` |
| Usage | USD is displayed as taka (`৳`, `AI_BDT_PER_USD`, default 120) for the global cap, spend today, daily rows and caps; a per-provider table shows requests, errors, tokens and cost per provider. | `bash work/ai/check-ai-session5.sh usage` -> `USAGE_OK` |
| Persona ethics | Input is sanitised (tags, control chars, spacing) and wrapped in a fixed JSON envelope with a locked ethics block. Nudity, customer abuse, jailbreak and illegal-intent text are blocked and nothing is saved. | `bash work/ai/check-ai-session5.sh persona` -> `PERSONA_OK` |

## 2. HTML pages and their markers

Rendered in the admin (all return 200 in the feature tests):

- `/admin/ai/provider` — `data-ai-admin-page="provider"`, `data-provider-sync-env`, `data-provider-test-model`, `data-provider-test-result`.
- `/admin/ai/provider/{id}/edit` — `data-provider-model-select`, `data-provider-fetch`.
- `/admin/ai/provider/models` — `data-model-status`, `data-model-set-default`, `data-model-toggle`, `data-model-fetch`.
- `/admin/ai/usage` — `data-usage-currency="BDT"`, `data-usage-provider`, `data-spent-today`.
- `/admin/ai/personas` and `/admin/ai/personas/{id}/edit` — `data-persona-ethics`.

Live HTML evidence: `work/ai/session5-pages/` holds the authenticated HTML for
`provider.html`, `provider-edit.html`, `models.html`, `usage.html` and
`personas.html`. Every page returned HTTP 200 and contains its `data-*` marker
(and the usage page contains the `৳` symbol).

## 3. Test report

The gate is `bash work/ai/check-ai-session5.sh`; all gates print `SESSION5_OK`.

- `work/ai/session5-flash.log` — validation errors reach the global flash.
- `work/ai/session5-env.log` — `ENV_SYNC_OK detected=... created=... existing=...`.
- `work/ai/session5-env-test.log` — `EnvProviderDiscoveryTest`.
- `work/ai/session5-models.log` — `AiModelListTest`.
- `work/ai/session5-provider.log` — `AiProviderEditTest`.
- `work/ai/session5-usage.log` — `AiUsageBdtTest`.
- `work/ai/session5-persona.log` — `AiPersonaGuardTest`.

Regression: the wider AI suite (`AiProviderSettingsTest`, `AiUiRevisionTest`,
`AiPrivacyTest`, `AiControlPanelTest`, `AiApprovalTest`, `AiInjectionTest`,
`AiKillSwitchTest`, `AiCostCapTest`) passes with the new tests.

## 4. New schema

`2026_12_14_000002_add_model_state_columns_to_ai_provider_settings.php` adds
`disabled_models` (long text, JSON cast) to `ai_provider_settings`. An empty list
means every fetched model is enabled, so old rows need no backfill. The default
model reuses the existing `model` column.

## 5. Routing plan (next step)

`docs/ai-feature-categories.md` holds the category and feature-route plan. The
routing table and router are **planned, not built** in this step. The next step
is:

1. `ai_feature_routes` migration: `feature_key`, `capability`, `provider_id`,
   `model`, `fallback_order`, `persona_key`, `enabled`.
2. `AiRouter::for($featureKey)` with the capability check and if/else fallback
   to the next provider, then the default row, then a clear error.
3. Smart Routing blade at `/admin/ai/routing` using the same `bg-label-*` badge
   and spinner components, plus the sidebar entry.
4. Seed the six categories (audio in/out, image in/out, streaming, reasoning,
   persona overlay) with the default provider.
5. Tests for resolve, skip-disabled, fallback and missing mapping, and
   `work/ai/check-routing.sh`.

## 6. Honest limits

- Audio and image providers were not probed live; their model ids stay
  admin-entered until a real call exists.
- The local 5050 gateway reports `supports_tools=false` because it does not
  emit `tool_calls`; recorded as a gap, not faked.
- The taka rate is a display conversion (`AI_BDT_PER_USD`), not a billing
  source. Real provider cost still lives in `ai_requests.cost_usd`.
- `ai:sync-providers` does not overwrite a key on an existing row; it only
  fills keys for rows it creates, so a hand-edited live row is untouched.
