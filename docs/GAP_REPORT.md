# GAP REPORT (Phase 0, 2026-12-20)

Method: read the repo on branch `dev` (HEAD e6154b3). Evidence is file:line from grep/read; nothing was run, so every "exists" is read-only evidence, not a passing test.

## Headline
The prompts (FIX_PROMPT, MASTER_PROMPT) and the lead-hub patch were written against an older, single-tenant copy of the code. `dev` is newer and multi-tenant (one codebase, one DB per client, master DB `sateri_master`; see CLAUDE.md and docs/MULTI_CLIENT_TENANCY.md). Several "bugs" are already fixed, and the lead-hub patch does not apply.

## Lead Hub patch (`sateri_connect-lead-hub.patch`, zip, `_1` copies)
- The `_1` files are byte-identical copies (same md5).
- `git apply --check` FAILS on: Filters.php, Routes.php, Services.php, PermissionSeeder.php, SettingsService.php, automations/form.php, layouts/main.php (hunks drifted). `phpunit.dist.xml` is expected as an existing file but is absent. The other 8 touched files exist, 16 files are new.
- The repo already has `FacebookLeadService`, `FacebookLeadConnectService`, `ElintOmLeadPushService`, `VoiceAgentLeadService`, `SmartFormService` (form_response), `LeadScoring`, and a `facebook_lead` trigger call (FacebookLeadService.php:274). So the patch overlaps existing code. Needs a manual port, not `git am`.

## Bugs 1-10 (code state)
| # | Item | State | Evidence |
|---|---|---|---|
| 1 | Queue/KeywordBot WhatsApp only | FIXED 2026-12-20 (ChannelSender; Instagram/Messenger text + https media; keyword bot now runs on the Page inbound path; tests/unit/ChannelSenderTest.php) | was: QueueService.php:353-355 reads `mobile`, throws "no valid mobile"; no `channel`/`pageMessaging` in QueueService; KeywordBot has 0 `channel` refs |
| 2 | delay / collect_images pause | PARTIAL | delay: `_stop_automation` + `scheduleDelayedResume` (AutomationEngine.php:236-248, 957) via `automation_delayed_jobs`. `_paused_for_images` set at :633 but only referenced in context copy (:992); no resume on image completion verified. No `automation_runs` table (not needed if delayed_jobs works; needs a test) |
| 3 | Triggers never fired | PARTIAL | `campaign_sent` fired CampaignService.php:732; `shopify_event` CartRecoveryService:791; `form_response` SmartFormService:315; `facebook_lead` FacebookLeadService:274; `contact_created`/`tag_added` from API v1 ContactsController:182, Contacts, CustomerGroups, Webhooks. MISSING: `campaign_replied`, `incoming_webhook` route (no firing code, only labels), pabbly/kylas/commerce. Loop guard not verified |
| 4 | IG/Messenger attachment URL | MISSING | only `media/serve/(:segment)` inside auth group (Routes.php:632); no signed public route |
| 5 | Unsigned webhooks | PARTLY FIXED (never accepted unless webhook.allowUnsigned=true in .env and not production; .env.example now production; verify-token encryption NOT done, many read paths) | was: now `webhook.allowUnsigned` env, default only when ENVIRONMENT=development (Webhooks.php:159-165); `.env.example:15` still `CI_ENVIRONMENT = development`; no DB setting `webhook_allow_unsigned`; verify tokens not in `$encryptedKeys` (SettingsService.php:34, not fully checked) |
| 6 | Keyword contains in words | UNVERIFIED | matching moved to `KeywordMatcher::matches` (KeywordBot.php:660); need to read KeywordMatcher; no 60 s loop guard seen |
| 7 | HTTP step SSRF | EXISTS (mostly) | `isPublicHttpUrl()` check, redirects off, timeout capped 30 s (AutomationEngine.php:1997-2015). Gaps vs prompt: cap is 30 not 15 s, no 1 MB body cap seen, no host-placeholder rule, https-only setting not seen |
| 8 | Non-retryable errors/backoff | PARTIAL | backoff via `WhatsAppConsentService::retryDelaySeconds` (QueueService.php:165); retry flag exists; no `NonRetryableException`/`failure_type` column |
| 9 | Outbound lose thread | PARTLY FIXED (queue stores channel + conversation_id + last_message via ChannelSender::recordOutbound); no `messages:backfill-conversations` command |
| 10 | API contacts skip automations | EXISTS | Api/V1/ContactsController.php:182 |

## Not found in this repo
- BigDaddy, social-ads, wallet MCP tools: wallet (docs/WALLET_AND_PAYMENTS.md), social scheduler (`social:publish`), ads (`ads:sync`) exist in the app. "BigDaddy" (GA4, GSC, Google Ads, GTM, Merchant) was not searched deeply; ask where that server code lives.
- A newer server copy vs GitHub: cannot be checked from here (no server access).

## Client facts
Only what the owner's MCP notes say (not verified here; the `sateri` MCP timed out, `sateri-platform` returned 401 on its token). gulfpharmacy returning elintom data and the three "User not found" clients are server/master-DB mapping issues (check `tenants`, `tenant_login_index`, `tenant_phone_routes` in `sateri_master`), outside this repo.

## Phase plan, dependency order
1. Port lead-hub manually onto `dev` (skip what FacebookLead*/SmartForm already cover).
2. Phase 1 fixes still open: #1/#9 (ChannelSender), #3 (campaign_replied, incoming_webhook), #4, #5 rest, #6 verify, #7 gaps, #8, #2 verify image-resume.
3. Phase 2 hardening/`health:report`; then 3-6 as in MASTER_PROMPT, after checking against the existing Meta/Facebook lead code.
Crossed out as already done: bug 10, delay core of #2, SSRF core of #7, `campaign_sent`.

## Questions for the owner
1. Port lead-hub onto `dev` by hand (recommended), or drop it because FacebookLead*/SmartForm already cover part of it?
2. Prompts assume single-tenant; the repo is multi-tenant. Confirm all work should follow CLAUDE.md tenancy rules.
3. `dev` has uncommitted state (deleted `apiwa_database.sql`, `_deploy/`). Start Phase 1 from a new branch off `dev`?


## Status after the fixes (2026-12-20, uncommitted on feature/lead-hub)
| Item | Result |
|---|---|
| 1 Queue/KeywordBot channels | Done: ChannelSender, queue, keyword bot, outbound channel + conversation |
| 2 Delay / collect images | Delay already worked (automation_delayed_jobs, atomic claim). Collect images now pauses, counts images, resumes or times out |
| 3 Triggers | campaign_sent existed; campaign_replied added; incoming_webhook route added (POST webhooks/automation/{token}?t=<client> or hooks/in/{token}); tag_added from every add path with depth cap 3; contact_created from API create/upsert and import (max 500). pabbly/kylas/commerce/shopify are fired through the automation API, so they stay in the UI |
| 4 IG/Messenger media | Signed public URL media/public/{file}?exp&sig (1 h), one MediaPolicy for all channels, WhatsApp 24 h check before upload |
| 5 Webhook security | Unsigned refused by default, per-client switch (platform admin only), Go Live checks, health:report, verify tokens encrypted (+migration) |
| 6 Keywords | Whole-word already existed (KeywordMatcher). Added contains_any and a 60 s reply guard; message_contains uses whole words |
| 7 HTTP step SSRF | https only (setting automation_http_allow_insecure), no placeholder in host, 15 s, 1 MB, IP pinned, redirects off |
| 8 Queue errors | failure_type column, permanent failures final at once; backoff already existed (30 s x 2^n) |
| 9 Thread | Outbound rows store channel + conversation; command messages:backfill-conversations |
| 10 API contacts | Done with item 3 |
| Phase 3 | Several Pages per client (meta_pages), per-Page lead token and Messenger/Instagram reply Page |
| Phase 4 | ad_insights_daily + ads:insights-sync + /ads/lead-cost report (offline conversions and Google Ads: not built) |
