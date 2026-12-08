# Facebook Reels Implementation Plan

Goal: Let JW Marketing Studio prepare MP4 Reel drafts for the connected Facebook Page, and deliver explicitly approved Reels through the existing single-attempt worker when enabled.

- [ ] Red: prove the Facebook Reel format and mock Page upload are unavailable today.
- [ ] Add a Facebook Reel capability gate separate from the shared video gate; reuse Page permissions and existing MP4 drafts.
- [ ] Implement Meta start, binary upload, finish, and status checks with the original video ID. Never resend an uncertain upload. No public Meta traffic during this phase.
- [ ] Verify local draft reopening, unrelated format regressions, and simulated provider outcomes. Leave GitHub, production and external publishing untouched.

Baseline: ea7ce7a04, codex/social-crm-identity. Preserve existing uncommitted work. Initial red is intentional; unexpected failures are separate.