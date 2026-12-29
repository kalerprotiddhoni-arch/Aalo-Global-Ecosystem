# ALO GLOBAL ECOSYSTEM — MODULE DEPENDENCY MAP

```
[Laravel 13 Entry: public/index.php -> routes/web.php]
   ├── Step 05 Native: Step05BusinessController -> BusinessPageService -> (SocialAuthorization, AuditLogger, RateLimiter, Security)
   └── Phase 01-04 Compat: public/legacy_app.php
          ├── Phase 01: AuthService, SessionManager, ProfileService, PrivacyService, SecurityCenterService, AdminService
          ├── Phase 02: PostService, FeedService, EngagementService, DiscoveryService, MediaService
          ├── Phase 03: MessagingService, CallService, StorageAdapter, ResumableUploadService, CopyrightService
          └── Step 04: CommunityService, DiscussionService -> (AuditLogger, ErrorHandler)
```

All modules share a single `users` identity table, `SessionManager` (`gp_session`), `RateLimiter`, `notifications`, `platform_audit_logs`, and `Connection::fromEnv()` / Laravel `DB::connection()->getPdo()`.
