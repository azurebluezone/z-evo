# AI feature categories and per-feature routing

Scope: the admin AI layer of `z-evo-commerce`. The provider layer is done: every
row is a standard OpenAI-compatible client (`{base}/models`,
`{base}/chat/completions`, SSE streaming, tool-call tolerant). This document
fixes the vocabulary for the next layer, so the routing work has one shape
instead of a new special case per provider.

## 1. Categories

A category is a capability the shop needs, not a vendor. One feature key maps to
one category; the admin maps that feature to a provider and a model.

| Category | Feature key example | Input | Output | Provider example | Model example |
| --- | --- | --- | --- | --- | --- |
| Audio in (STT) | `support.voice_query` | audio file / voice note | text | Groq | `whisper-large-v3` |
| Audio out (TTS) | `support.voice_reply` | text | audio | Groq | `playai-tts` |
| Image in (vision) | `catalog.image_search` | image + text | text / JSON | Gemini | `gemini-2.0-flash` |
| Image out | `marketing.banner` | text | image | any image model | vendor id |
| Streaming response | any `*.stream` feature | text | SSE delta stream | any chat model | any chat model |
| Reasoning | `admin.coupon_reasoning` | text | text + reasoning field | a reasoning model | vendor id |
| Persona | not a route | text + persona row | text | any chat model | any chat model |

Two of these are not routes:

- Streaming is a transport flag on a chat call, so it belongs to whatever
  category the call already has. It is stored as `supports_streaming` on the
  provider row and used when the feature asks for deltas.
- Persona is an overlay, not a provider. The selected persona's `system_prompt`
  is prepended to the feature's messages before the call. Persona management
  already exists (`ai_personas`, `AiPersona`), so routing only has to pick the
  persona key per feature.

## 2. Why a per-feature feature route beats one completion call

A single "completion" endpoint forces every feature through one model. An audio
feature then lands on a model with no audio processor, and the model answers
with prose because it cannot do anything else. A per-feature feature route sends
each feature to a provider and model that actually has that capability:

- `support.voice_query` -> Groq STT, `catalog.image_search` -> Gemini vision,
  `admin.coupon_reasoning` -> a reasoning model.
- The admin keeps the choice; swapping a model is a row edit, not a deploy.
- The response shape stays fixed: the prompt asks for a JSON marker, the adapter
  returns text, the executor parses the marker and runs the query. No response
  normalizer is needed per provider, because the marker is the contract.
- A failed call can fall back to the next provider for the same category, so
  four or five provider rows are a retry chain instead of a single point of
  failure.

## 3. Data model for the next step

One table, one row per feature:

```
ai_feature_routes
  id
  feature_key      string, unique        e.g. support.voice_query
  capability       enum(chat, audio_in, audio_out, image_in, image_out, reasoning)
  provider_id      FK ai_provider_settings
  model            string                provider model id for this feature
  fallback_order   json                  [provider_id, ...] tried on failure
  persona_key      string nullable       persona overlay for this feature
  enabled          boolean
  timestamps
```

No changes to `ai_provider_settings` beyond the columns already shipped
(`supports_streaming`, `supports_tools`, `models`, `models_fetched_at`).

## 4. Router behaviour

```
AiRouter::for(string $featureKey): ProviderAdapter
  1. load the enabled feature route row
  2. resolve provider_id -> AiProviderSetting (skip disabled rows)
  3. capability check:
       audio_in / audio_out  needs provider audio capability
       image_in              needs a vision model
       streaming             needs supports_streaming
       unsupported           -> next provider in fallback_order
  4. return new OpenAiCompatibleAdapter($setting)
  5. no row, or every fallback failed -> the default provider row
  6. still nothing -> throw a clear error, never a silent fake answer
```

This is the same if/else fallback the zombiecoder agents use for their auto
model: try the mapped model, on failure move to the next entry, and only end
with an explicit error. There is no hidden model swap and no invented answer.

The executor stays small: it receives the marker JSON, checks the marker name,
runs the mapped query, and renders the result. Provider differences stay inside
the adapter layer.

## 5. Admin surface (next step)

- `GET /admin/ai/routing` -> `backEnd/ai/routing.blade.php`, a Smart routing
  blade: one row per feature key with provider select, model input, persona
  select, enabled switch, and a fallback list.
- Save/update routes follow the provider pattern already in use
  (`provider={id}/toggle`, `provider={id}/default`), so permissions stay
  `ai-provider-list` / `ai-provider-manage`.
- No new design system: the same `badge bg-label-*`, `spinner-border`, and
  `x-admin.switch` components as the rest of AI Control.
- Sidebar: one new item under AI Control, `Smart Routing`.

## 6. Next step

1. Migration `create_ai_feature_routes_table` plus the `AiFeatureRoute` model.
2. `AiRouter` service with the fallback loop above, and a provider capability
   probe that records `supports_streaming` / `supports_tools` from a real call.
3. Smart routing blade, controller, routes, and sidebar entry.
4. Seed rows for the six categories with the default provider, so the admin
   sees a working mapping instead of an empty page.
5. Tests: feature key resolves to its provider, disabled row is skipped, failed
   call falls to the next provider, missing mapping falls to the default.
6. Gate script `work/ai/check-routing.sh` with the same marker style.

## 7. What this step already delivered

- Removed every subtitle under the AI Control section titles, including the two
  provider/model sentences the admin called out.
- Shared `flash` partial (success and failure only) and shared `loading` partial
  (template `spinner-border-sm` on submit) included by all ten AI blades.
- Status badges use the template `bg-label-*` classes; an untested provider
  shows an em dash instead of a sentence.
- Column audit script proves every AI model fillable and the six multi-provider
  columns exist after `php artisan migrate`.
- Validation test proves a bad provider post redirects with field errors and
  saves nothing; the shared flash partial renders the error bag.

## 8. Honest limits

- The Smart routing table and router are planned, not built in this step.
- Capability flags are recorded from a real probe where available; the local
  5050 gateway reports `supports_tools=false` because it does not emit
  `tool_calls`. That is recorded as a gap, not faked.
- Audio and image providers have not been probed yet; their model ids stay
  admin-entered until a live check exists.
