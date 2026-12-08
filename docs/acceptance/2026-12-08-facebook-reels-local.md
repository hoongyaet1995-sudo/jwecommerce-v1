# Facebook Reels local verification — 2026-12-08

Scope: Facebook Page Reels only. Reuses the existing Page connection and the Marketing Studio draft/editor. Public visibility and explicit AI disclosure are required at publish time. The release switch is separate from local draft availability.

- Local preview configuration: MARKETING_FACEBOOK_REELS_ENABLED=true, MARKETING_FACEBOOK_REELS_PUBLISHING_ENABLED=false.
- Expected initial red: two failures (Facebook Reel absent from the editor format data; Facebook missing from video authorization).
- Final: 55 tests, 276 assertions passed across Facebook Reels, video publishing, publishing queue, post content and image publishing. JavaScript syntax and PHP adapter syntax checked. Fake provider only; no outbound Meta requests.
- Browser: localhost returned HTTP 500 after starting its web server. XAMPP MariaDB exited on Aria log/plugin initialization (missing aria_log.00000001). No database files were manually repaired, replaced or deleted. Browser acceptance with the existing JW Page and real campaign media remains outstanding.
- No commit, push, deploy, Meta access changes, or upload to Facebook. Before release: verify the same localhost editor with the actual authorized Page and existing MP4; separately approve deployment. Use an authorized non-public or test Page workflow before declaring real provider delivery verified.