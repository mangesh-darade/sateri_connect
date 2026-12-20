---
name: social-video
description: /social-video [topic] - runs the 5-agent social pipeline (researcher, competitor, video generator, video editor, publisher) and uploads to Instagram/Facebook only after user approval.
---

Run in order, passing only the run folder path between agents (they read each other's files):

1. Check `social-pipeline/brand-brief.md` exists (niche, audience, language, tone, competitors, accounts). If missing, ask the user once and create it.
2. Create `social-pipeline/runs/<yyyy-mm-dd>-<slug>/` (slug from topic or "auto").
3. `social-researcher` then `social-competitor` (independent: run both in one message). Show the user the top idea in one line.
4. `social-video-generator`, then `social-video-editor`.
5. `social-publisher` Phase A: show the user the video path, caption, accounts and time. Ask: approve / edit / reject.
6. Only on "approve": call `social-publisher` Phase B with the approved text. On "edit": apply edits, show again. On "reject": stop.

Rules: never skip step 5-6 approval; never post automatically; free tools only; reply short in the user's language; final line = run folder + published post ids (or "not published").
