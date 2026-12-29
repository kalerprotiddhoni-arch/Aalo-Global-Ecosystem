-- Phase 01: Foundation & Personal Profile System (PostgreSQL Production Schema)

CREATE TABLE IF NOT EXISTS users (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    public_id UUID NOT NULL UNIQUE,
    status VARCHAR(32) NOT NULL DEFAULT 'pending_verification',
    account_type VARCHAR(32) NOT NULL DEFAULT 'personal',
    password_hash TEXT NOT NULL,
    email_verified_at TIMESTAMPTZ NULL,
    phone_verified_at TIMESTAMPTZ NULL,
    terms_accepted_at TIMESTAMPTZ NOT NULL,
    privacy_accepted_at TIMESTAMPTZ NOT NULL,
    preferred_language VARCHAR(16) NOT NULL DEFAULT 'en',
    last_login_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    deleted_at TIMESTAMPTZ NULL
);
CREATE INDEX IF NOT EXISTS idx_users_status ON users(status);

CREATE TABLE IF NOT EXISTS media_files (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    visibility VARCHAR(16) NOT NULL DEFAULT 'public',
    purpose VARCHAR(32) NOT NULL,
    storage_key TEXT NOT NULL UNIQUE,
    mime_type VARCHAR(128) NOT NULL,
    file_size BIGINT NOT NULL,
    width INTEGER NULL,
    height INTEGER NULL,
    sha256_hash CHAR(64) NOT NULL,
    is_encrypted BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_profiles (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    display_name VARCHAR(80) NOT NULL,
    username VARCHAR(30) NULL UNIQUE,
    bio TEXT NULL,
    profile_photo_id BIGINT NULL REFERENCES media_files(id) ON DELETE SET NULL,
    cover_photo_id BIGINT NULL REFERENCES media_files(id) ON DELETE SET NULL,
    country_code CHAR(2) NULL,
    city VARCHAR(120) NULL,
    website TEXT NULL,
    date_of_birth DATE NULL,
    gender VARCHAR(32) NULL,
    languages_json JSONB NOT NULL DEFAULT '["en"]'::jsonb,
    interests_json JSONB NOT NULL DEFAULT '[]'::jsonb,
    social_links_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    profile_visibility VARCHAR(16) NOT NULL DEFAULT 'public',
    identity_verified_badge BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_usernames (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    username VARCHAR(30) NOT NULL,
    is_current BOOLEAN NOT NULL DEFAULT TRUE,
    changed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    released_at TIMESTAMPTZ NULL
);
CREATE INDEX IF NOT EXISTS idx_user_usernames_lookup ON user_usernames(username, is_current);

CREATE TABLE IF NOT EXISTS user_contacts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    contact_type VARCHAR(16) NOT NULL,
    contact_value VARCHAR(255) NOT NULL UNIQUE,
    is_primary BOOLEAN NOT NULL DEFAULT TRUE,
    verification_status VARCHAR(24) NOT NULL DEFAULT 'not_started',
    verified_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS contact_verifications (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    contact_id BIGINT NOT NULL REFERENCES user_contacts(id) ON DELETE CASCADE,
    contact_type VARCHAR(16) NOT NULL,
    contact_value VARCHAR(255) NOT NULL,
    otp_hash TEXT NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 5,
    expires_at TIMESTAMPTZ NOT NULL,
    resend_available_at TIMESTAMPTZ NOT NULL,
    verified_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_password_history (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    password_hash TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_devices (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    device_fingerprint_hash CHAR(64) NOT NULL,
    device_type VARCHAR(24) NOT NULL DEFAULT 'desktop',
    browser VARCHAR(80) NOT NULL DEFAULT 'Unknown',
    os VARCHAR(80) NOT NULL DEFAULT 'Unknown',
    is_trusted BOOLEAN NOT NULL DEFAULT FALSE,
    trusted_until TIMESTAMPTZ NULL,
    last_seen_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_sessions (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    session_id_hash CHAR(64) NOT NULL UNIQUE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    device_id BIGINT NULL REFERENCES user_devices(id) ON DELETE SET NULL,
    ip_hash CHAR(64) NOT NULL,
    approximate_location VARCHAR(120) NULL,
    user_agent TEXT NULL,
    is_current_mfa_verified BOOLEAN NOT NULL DEFAULT FALSE,
    expires_at TIMESTAMPTZ NOT NULL,
    last_active_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    revoked_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_passkeys (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    credential_id TEXT NOT NULL UNIQUE,
    public_key_pem TEXT NOT NULL,
    label VARCHAR(80) NOT NULL DEFAULT 'Passkey',
    sign_count BIGINT NOT NULL DEFAULT 0,
    transports_json JSONB NOT NULL DEFAULT '["internal"]'::jsonb,
    last_used_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_two_factor (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    method VARCHAR(24) NOT NULL DEFAULT 'totp',
    secret_encrypted TEXT NOT NULL,
    is_enabled BOOLEAN NOT NULL DEFAULT FALSE,
    enabled_at TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_recovery_codes (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    code_hash CHAR(64) NOT NULL,
    used_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_privacy_settings (
    user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    who_can_follow VARCHAR(24) NOT NULL DEFAULT 'everyone',
    who_can_message VARCHAR(24) NOT NULL DEFAULT 'everyone',
    who_can_see_followers VARCHAR(24) NOT NULL DEFAULT 'everyone',
    who_can_see_following VARCHAR(24) NOT NULL DEFAULT 'everyone',
    who_can_find_by_email VARCHAR(24) NOT NULL DEFAULT 'only_me',
    who_can_find_by_phone VARCHAR(24) NOT NULL DEFAULT 'only_me',
    allow_search_indexing BOOLEAN NOT NULL DEFAULT TRUE,
    show_online_status BOOLEAN NOT NULL DEFAULT TRUE,
    show_activity_status BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_notification_settings (
    user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    account_in_app BOOLEAN NOT NULL DEFAULT TRUE,
    account_email BOOLEAN NOT NULL DEFAULT TRUE,
    security_in_app BOOLEAN NOT NULL DEFAULT TRUE,
    security_email BOOLEAN NOT NULL DEFAULT TRUE,
    verification_in_app BOOLEAN NOT NULL DEFAULT TRUE,
    verification_email BOOLEAN NOT NULL DEFAULT TRUE,
    product_updates_in_app BOOLEAN NOT NULL DEFAULT TRUE,
    product_updates_email BOOLEAN NOT NULL DEFAULT FALSE,
    announcements_in_app BOOLEAN NOT NULL DEFAULT TRUE,
    announcements_email BOOLEAN NOT NULL DEFAULT FALSE,
    sms_enabled BOOLEAN NOT NULL DEFAULT FALSE,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    category VARCHAR(32) NOT NULL,
    title VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    action_url TEXT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS identity_verification_cases (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    provider_reference VARCHAR(128) NULL,
    country_code CHAR(2) NOT NULL,
    document_type VARCHAR(32) NOT NULL,
    legal_full_name_encrypted TEXT NOT NULL,
    document_number_hash CHAR(64) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'not_submitted',
    consent_given_at TIMESTAMPTZ NULL,
    payment_reference VARCHAR(128) NULL,
    payment_status VARCHAR(24) NOT NULL DEFAULT 'none',
    reviewed_by BIGINT NULL,
    reviewed_at TIMESTAMPTZ NULL,
    rejection_reason_code VARCHAR(64) NULL,
    reviewer_notes TEXT NULL,
    retention_delete_after TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS identity_verification_documents (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    case_id BIGINT NOT NULL REFERENCES identity_verification_cases(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    doc_role VARCHAR(32) NOT NULL,
    encrypted_storage_path TEXT NOT NULL,
    mime_type VARCHAR(128) NOT NULL,
    file_size BIGINT NOT NULL,
    sha256_hash CHAR(64) NOT NULL,
    deleted_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS identity_verification_events (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    case_id BIGINT NOT NULL REFERENCES identity_verification_cases(id) ON DELETE CASCADE,
    actor_type VARCHAR(24) NOT NULL,
    actor_id BIGINT NULL,
    event_type VARCHAR(40) NOT NULL,
    details_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS account_recovery_requests (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    contact_hint_hash CHAR(64) NOT NULL,
    method VARCHAR(32) NOT NULL,
    token_hash CHAR(64) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'pending',
    risk_score INTEGER NOT NULL DEFAULT 0,
    expires_at TIMESTAMPTZ NOT NULL,
    completed_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS data_export_requests (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    download_token_hash CHAR(64) NULL,
    file_path TEXT NULL,
    expires_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    completed_at TIMESTAMPTZ NULL
);

CREATE TABLE IF NOT EXISTS account_deletion_requests (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status VARCHAR(24) NOT NULL DEFAULT 'deletion_pending',
    reason TEXT NULL,
    grace_until TIMESTAMPTZ NOT NULL,
    confirmed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    completed_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS blocked_users (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    blocker_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    blocked_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    relation_type VARCHAR(16) NOT NULL DEFAULT 'block',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(blocker_user_id, blocked_user_id)
);

CREATE TABLE IF NOT EXISTS user_follows (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    follower_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    target_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status VARCHAR(16) NOT NULL DEFAULT 'approved',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(follower_user_id, target_user_id)
);

CREATE TABLE IF NOT EXISTS security_events (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    event_type VARCHAR(64) NOT NULL,
    severity VARCHAR(16) NOT NULL DEFAULT 'info',
    ip_hash CHAR(64) NOT NULL,
    user_agent TEXT NULL,
    details_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS admin_roles (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    role_key VARCHAR(40) NOT NULL UNIQUE,
    role_name VARCHAR(80) NOT NULL,
    description TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS admin_permissions (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    role_id BIGINT NOT NULL REFERENCES admin_roles(id) ON DELETE CASCADE,
    permission_key VARCHAR(64) NOT NULL,
    UNIQUE(role_id, permission_key)
);

CREATE TABLE IF NOT EXISTS admin_users (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    role_id BIGINT NOT NULL REFERENCES admin_roles(id) ON DELETE RESTRICT,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    assigned_by BIGINT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS admin_audit_logs (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    admin_user_id BIGINT NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT,
    action VARCHAR(64) NOT NULL,
    target_type VARCHAR(40) NOT NULL,
    target_id VARCHAR(64) NOT NULL,
    reason TEXT NULL,
    details_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    ip_hash CHAR(64) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket_key VARCHAR(128) PRIMARY KEY,
    hits INTEGER NOT NULL DEFAULT 1,
    window_reset_at BIGINT NOT NULL
);
