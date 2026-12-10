# Phase plan (social, ads, calling, marketing)

Built one phase at a time. Each phase ships on its own. Rules: see `docs/ROADMAP.md`.

| Phase | Item | Needs approval first? | State |
|-------|------|-----------------------|-------|
| 1 | Social post approval flow (setting, `social.approve`, calendar Approve / Reject) | No | Code done, migration not yet run |
| 2 | Social metrics sync (`social_post_metrics`, `social:insights` cron) | Meta insights scope, YouTube Analytics | Not started |
| 3 | CAPI (Meta Conversions API feedback) | Dataset id + token per client | Not started |
| 4 | Lead scoring and link click tracking (UTM) | No | Not started |
| 5 | Shopify / WooCommerce webhook receivers | No | Not started |
| 6 | AI calling: campaign, lead and call log tables, webhook from the voice agent (`VoiceAgentLeadService` exists) | Carrier / SIP choice | Not started |
| 7 | Sales pipeline, tasks, WhatsApp Flows, 2FA | No | Not started |

Phase 1 notes:
- Setting "Require approval before posting" is in Social Setup, default OFF so existing flows do not change.
- Posts wait as `pending_approval` (post and targets); cron only picks `scheduled`, so nothing publishes early.
- Run `php spark migrate` on each tenant (adds `approved_at`, `rejected_reason`, permission `social.approve`), then give the permission to the roles that approve.
- Rejected post goes back to draft with the reason; create it again to resubmit.
