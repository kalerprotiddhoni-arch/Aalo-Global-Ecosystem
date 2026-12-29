-- Phase 01: Foundation & Personal Profile System (SQLite Local/Dev Schema)
-- All tables use permanent internal user_id (INTEGER PK) and explicit foreign keys.

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    public_id TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'pending_verification', -- pending_verification | active | deactivated | suspended | deletion_pending | deleted
    account_type TEXT NOT NULL DEFAULT 'personal', -- personal
    password_hash TEXT NOT NULL,
    email_verified_at TEXT NULL,
    phone_verified_at TEXT NULL,
    terms_accepted_at TEXT NOT NULL,
    privacy_accepted_at TEXT NOT NULL,
    preferred_language TEXT NOT NULL DEFAULT 'en',
    last_login_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_users_status ON users(status);
CREATE INDEX IF NOT EXISTS idx_users_public_id ON users(public_id);

CREATE TABLE IF NOT EXISTS media_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    visibility TEXT NOT NULL DEFAULT 'public', -- public | private
    purpose TEXT NOT NULL, -- profile_photo | cover_photo | identity_doc | export
    storage_key TEXT NOT NULL UNIQUE,
    mime_type TEXT NOT NULL,
    file_size INTEGER NOT NULL,
    width INTEGER NULL,
    height INTEGER NULL,
    sha256_hash TEXT NOT NULL,
    is_encrypted INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_media_files_user ON media_files(user_id, purpose);

CREATE TABLE IF NOT EXISTS user_profiles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    username TEXT NULL UNIQUE,
    bio TEXT NULL,
    profile_photo_id INTEGER NULL,
    cover_photo_id INTEGER NULL,
    country_code TEXT NULL,
    city TEXT NULL,
    website TEXT NULL,
    date_of_birth TEXT NULL,
    gender TEXT NULL,
    languages_json TEXT NOT NULL DEFAULT '["en"]',
    interests_json TEXT NOT NULL DEFAULT '[]',
    social_links_json TEXT NOT NULL DEFAULT '{}',
    profile_visibility TEXT NOT NULL DEFAULT 'public', -- public | private
    identity_verified_badge INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (profile_photo_id) REFERENCES media_files(id) ON DELETE SET NULL,
    FOREIGN KEY (cover_photo_id) REFERENCES media_files(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_user_profiles_username ON user_profiles(username);

CREATE TABLE IF NOT EXISTS user_usernames (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    username TEXT NOT NULL,
    is_current INTEGER NOT NULL DEFAULT 1,
    changed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    released_at TEXT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_user_usernames_lookup ON user_usernames(username, is_current);
CREATE INDEX IF NOT EXISTS idx_user_usernames_user ON user_usernames(user_id, changed_at);

CREATE TABLE IF NOT EXISTS user_contacts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    contact_type TEXT NOT NULL, -- email | phone
    contact_value TEXT NOT NULL UNIQUE, -- lowercased email or E.164 phone
    is_primary INTEGER NOT NULL DEFAULT 1,
    verification_status TEXT NOT NULL DEFAULT 'not_started', -- not_started | pending | verified | expired | failed
    verified_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_user_contacts_user ON user_contacts(user_id, contact_type);

CREATE TABLE IF NOT EXISTS contact_verifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    contact_id INTEGER NOT NULL,
    contact_type TEXT NOT NULL, -- email | phone
    contact_value TEXT NOT NULL,
    otp_hash TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending', -- not_started | pending | verified | expired | failed
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 5,
    expires_at TEXT NOT NULL,
    resend_available_at TEXT NOT NULL,
    verified_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (contact_id) REFERENCES user_contacts(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_contact_verifications_lookup ON contact_verifications(user_id, contact_type, status);

CREATE TABLE IF NOT EXISTS user_password_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    password_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_password_history_user ON user_password_history(user_id, created_at);

CREATE TABLE IF NOT EXISTS user_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    device_fingerprint_hash TEXT NOT NULL,
    device_type TEXT NOT NULL DEFAULT 'desktop', -- desktop | mobile | tablet | unknown
    browser TEXT NOT NULL DEFAULT 'Unknown',
    os TEXT NOT NULL DEFAULT 'Unknown',
    is_trusted INTEGER NOT NULL DEFAULT 0,
    trusted_until TEXT NULL,
    last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_user_devices_user ON user_devices(user_id, device_fingerprint_hash);

CREATE TABLE IF NOT EXISTS user_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_id_hash TEXT NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    device_id INTEGER NULL,
    ip_hash TEXT NOT NULL,
    approximate_location TEXT NULL,
    user_agent TEXT NULL,
    is_current_mfa_verified INTEGER NOT NULL DEFAULT 0,
    expires_at TEXT NOT NULL,
    last_active_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (device_id) REFERENCES user_devices(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_user_sessions_user ON user_sessions(user_id, revoked_at);

CREATE TABLE IF NOT EXISTS user_passkeys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    credential_id TEXT NOT NULL UNIQUE,
    public_key_pem TEXT NOT NULL,
    label TEXT NOT NULL DEFAULT 'Passkey',
    sign_count INTEGER NOT NULL DEFAULT 0,
    transports_json TEXT NOT NULL DEFAULT '["internal"]',
    last_used_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_user_passkeys_user ON user_passkeys(user_id);

CREATE TABLE IF NOT EXISTS user_two_factor (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    method TEXT NOT NULL DEFAULT 'totp', -- totp | email_otp | sms_otp
    secret_encrypted TEXT NOT NULL,
    is_enabled INTEGER NOT NULL DEFAULT 0,
    enabled_at TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_recovery_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    code_hash TEXT NOT NULL,
    used_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_user_recovery_codes_user ON user_recovery_codes(user_id, used_at);

CREATE TABLE IF NOT EXISTS user_privacy_settings (
    user_id INTEGER PRIMARY KEY,
    who_can_follow TEXT NOT NULL DEFAULT 'everyone', -- everyone | approved_users | nobody
    who_can_message TEXT NOT NULL DEFAULT 'everyone', -- everyone | followers | approved_users | nobody
    who_can_see_followers TEXT NOT NULL DEFAULT 'everyone', -- everyone | followers | only_me
    who_can_see_following TEXT NOT NULL DEFAULT 'everyone', -- everyone | followers | only_me
    who_can_find_by_email TEXT NOT NULL DEFAULT 'only_me', -- everyone | followers | only_me | nobody
    who_can_find_by_phone TEXT NOT NULL DEFAULT 'only_me', -- everyone | followers | only_me | nobody
    allow_search_indexing INTEGER NOT NULL DEFAULT 1,
    show_online_status INTEGER NOT NULL DEFAULT 1,
    show_activity_status INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_notification_settings (
    user_id INTEGER PRIMARY KEY,
    account_in_app INTEGER NOT NULL DEFAULT 1,
    account_email INTEGER NOT NULL DEFAULT 1,
    security_in_app INTEGER NOT NULL DEFAULT 1,
    security_email INTEGER NOT NULL DEFAULT 1,
    verification_in_app INTEGER NOT NULL DEFAULT 1,
    verification_email INTEGER NOT NULL DEFAULT 1,
    product_updates_in_app INTEGER NOT NULL DEFAULT 1,
    product_updates_email INTEGER NOT NULL DEFAULT 0,
    announcements_in_app INTEGER NOT NULL DEFAULT 1,
    announcements_email INTEGER NOT NULL DEFAULT 0,
    sms_enabled INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    category TEXT NOT NULL, -- account | security | verification | product_updates | platform_announcements
    title TEXT NOT NULL,
    message TEXT NOT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    action_url TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_notifications_user ON notifications(user_id, is_read, created_at);

CREATE TABLE IF NOT EXISTS identity_verification_cases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    provider_reference TEXT NULL,
    country_code TEXT NOT NULL,
    document_type TEXT NOT NULL, -- passport | national_id | driving_license
    legal_full_name_encrypted TEXT NOT NULL,
    document_number_hash TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'not_submitted', -- not_submitted | draft | submitted | under_review | additional_information_required | approved | rejected | expired | revoked
    consent_given_at TEXT NULL,
    payment_reference TEXT NULL,
    payment_status TEXT NOT NULL DEFAULT 'none', -- none | paid | refunded
    reviewed_by INTEGER NULL,
    reviewed_at TEXT NULL,
    rejection_reason_code TEXT NULL,
    reviewer_notes TEXT NULL,
    retention_delete_after TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_id_verif_user ON identity_verification_cases(user_id, status);

CREATE TABLE IF NOT EXISTS identity_verification_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    case_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    doc_role TEXT NOT NULL, -- front | back | selfie_liveness
    encrypted_storage_path TEXT NOT NULL,
    mime_type TEXT NOT NULL,
    file_size INTEGER NOT NULL,
    sha256_hash TEXT NOT NULL,
    deleted_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (case_id) REFERENCES identity_verification_cases(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_id_docs_case ON identity_verification_documents(case_id);

CREATE TABLE IF NOT EXISTS identity_verification_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    case_id INTEGER NOT NULL,
    actor_type TEXT NOT NULL, -- user | admin | system | provider
    actor_id INTEGER NULL,
    event_type TEXT NOT NULL, -- submitted | opened | doc_accessed | approved | rejected | more_info | appealed | revoked | purged
    details_json TEXT NOT NULL DEFAULT '{}',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (case_id) REFERENCES identity_verification_cases(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_id_events_case ON identity_verification_events(case_id, created_at);

CREATE TABLE IF NOT EXISTS account_recovery_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    contact_hint_hash TEXT NOT NULL,
    method TEXT NOT NULL, -- email | phone | passkey | recovery_code | manual_review
    token_hash TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending', -- pending | challenge_passed | completed | rejected | expired
    risk_score INTEGER NOT NULL DEFAULT 0,
    expires_at TEXT NOT NULL,
    completed_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS data_export_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending', -- pending | ready | expired | failed
    download_token_hash TEXT NULL,
    file_path TEXT NULL,
    expires_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TEXT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS account_deletion_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'deletion_pending', -- deletion_pending | cancelled | completed
    reason TEXT NULL,
    grace_until TEXT NOT NULL,
    confirmed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS blocked_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    blocker_user_id INTEGER NOT NULL,
    blocked_user_id INTEGER NOT NULL,
    relation_type TEXT NOT NULL DEFAULT 'block', -- block | restrict
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(blocker_user_id, blocked_user_id),
    FOREIGN KEY (blocker_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (blocked_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_follows (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    follower_user_id INTEGER NOT NULL,
    target_user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'approved', -- pending | approved
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(follower_user_id, target_user_id),
    FOREIGN KEY (follower_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS security_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    event_type TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'info', -- info | warning | critical
    ip_hash TEXT NOT NULL,
    user_agent TEXT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_security_events_user ON security_events(user_id, created_at);

CREATE TABLE IF NOT EXISTS admin_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_key TEXT NOT NULL UNIQUE, -- super_admin | user_support | verification_reviewer | security_admin | privacy_officer | auditor
    role_name TEXT NOT NULL,
    description TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS admin_permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_id INTEGER NOT NULL,
    permission_key TEXT NOT NULL,
    UNIQUE(role_id, permission_key),
    FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS admin_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    role_id INTEGER NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    assigned_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS admin_audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_user_id INTEGER NOT NULL,
    action TEXT NOT NULL,
    target_type TEXT NOT NULL,
    target_id TEXT NOT NULL,
    reason TEXT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    ip_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_admin_audit_created ON admin_audit_logs(created_at);

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket_key TEXT PRIMARY KEY,
    hits INTEGER NOT NULL DEFAULT 1,
    window_reset_at INTEGER NOT NULL
);
