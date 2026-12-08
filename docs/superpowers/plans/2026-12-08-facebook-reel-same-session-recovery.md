# Facebook Reel same-session transfer recovery

- Write failing tests for a transport interruption in the binary upload: partial bytes resume at Meta's offset; complete bytes go straight to finish; conflicting sizes do not write; finish uncertainty remains status-only.
- Implement one guarded recovery using the existing approved video ID, original media hash, and original label/caption. Keep endpoint allowlist, publish gates, and stale worker protections unchanged.
- Run Marketing Studio Reels/video/queue/content/image suites. Do not submit a new public Reel just to test the code. Follow project synchronization approval rules.