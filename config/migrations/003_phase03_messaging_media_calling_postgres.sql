-- Phase 03: Messaging, Media Processing, Cloud Object Storage, Copyright & Self-Hosted Calling (PostgreSQL Parity)

CREATE TABLE IF NOT EXISTS storage_providers (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    provider_key VARCHAR(40) NOT NULL UNIQUE,
    display_name VARCHAR(120) NOT NULL,
    endpoint TEXT NULL,
    region VARCHAR(64) NULL,
    bucket VARCHAR(128) NULL,
    access_key_encrypted TEXT NULL,
    secret_key_encrypted TEXT NULL,
    is_enabled BOOLEAN NOT NULL DEFAULT FALSE,
    is_default BOOLEAN NOT NULL DEFAULT FALSE,
    last_test_status VARCHAR(24) NOT NULL DEFAULT 'not_tested',
    last_test_message TEXT NULL,
    last_tested_at TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS storage_audit_events (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    admin_user_id BIGINT NULL,
    event_type VARCHAR(64) NOT NULL,
    details_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS upload_sessions (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    upload_uid VARCHAR(64) NOT NULL UNIQUE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    purpose VARCHAR(40) NOT NULL DEFAULT 'message_attachment',
    original_filename VARCHAR(255) NOT NULL,
    declared_mime VARCHAR(128) NOT NULL,
    total_size BIGINT NOT NULL,
    chunk_size INTEGER NOT NULL DEFAULT 1048576,
    total_chunks INTEGER NOT NULL DEFAULT 1,
    uploaded_chunks INTEGER NOT NULL DEFAULT 0,
    expected_sha256 CHAR(64) NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'initiated',
    error_message TEXT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS upload_chunks (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    upload_session_id BIGINT NOT NULL REFERENCES upload_sessions(id) ON DELETE CASCADE,
    chunk_index INTEGER NOT NULL,
    chunk_size INTEGER NOT NULL,
    sha256_hash CHAR(64) NOT NULL,
    temp_path TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(upload_session_id, chunk_index)
);

CREATE TABLE IF NOT EXISTS media_objects (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    object_uid VARCHAR(64) NOT NULL UNIQUE,
    owner_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    storage_provider VARCHAR(40) NOT NULL DEFAULT 'local',
    object_key TEXT NOT NULL UNIQUE,
    media_type VARCHAR(24) NOT NULL,
    mime_type VARCHAR(128) NOT NULL,
    original_size BIGINT NOT NULL,
    width INTEGER NULL,
    height INTEGER NULL,
    duration_seconds DOUBLE PRECISION NULL,
    video_codec VARCHAR(40) NULL,
    audio_codec VARCHAR(40) NULL,
    sha256_checksum CHAR(64) NOT NULL,
    visibility VARCHAR(16) NOT NULL DEFAULT 'private',
    processing_status VARCHAR(24) NOT NULL DEFAULT 'ready',
    copyright_status VARCHAR(24) NOT NULL DEFAULT 'clear',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS media_variants (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    media_object_id BIGINT NOT NULL REFERENCES media_objects(id) ON DELETE CASCADE,
    variant_key VARCHAR(32) NOT NULL,
    object_key TEXT NOT NULL UNIQUE,
    mime_type VARCHAR(128) NOT NULL,
    file_size BIGINT NOT NULL,
    width INTEGER NULL,
    height INTEGER NULL,
    quality_score DOUBLE PRECISION NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(media_object_id, variant_key)
);

CREATE TABLE IF NOT EXISTS media_processing_jobs (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    media_object_id BIGINT NOT NULL REFERENCES media_objects(id) ON DELETE CASCADE,
    job_type VARCHAR(32) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'queued',
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 3,
    last_error TEXT NULL,
    next_retry_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS media_fingerprints (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    media_object_id BIGINT NOT NULL UNIQUE REFERENCES media_objects(id) ON DELETE CASCADE,
    sha256_hash CHAR(64) NOT NULL,
    perceptual_hash VARCHAR(64) NULL,
    text_hash CHAR(64) NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS copyright_reports (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    media_object_id BIGINT NULL REFERENCES media_objects(id) ON DELETE SET NULL,
    reporter_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    claim_type VARCHAR(32) NOT NULL DEFAULT 'copyright_claim',
    similarity_score DOUBLE PRECISION NOT NULL DEFAULT 0,
    evidence_text TEXT NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'open',
    moderator_user_id BIGINT NULL,
    moderator_notes TEXT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS copyright_appeals (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    report_id BIGINT NOT NULL REFERENCES copyright_reports(id) ON DELETE CASCADE,
    appellant_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    reason TEXT NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'open',
    reviewed_by BIGINT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS conversations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    conversation_uid VARCHAR(64) NOT NULL UNIQUE,
    type VARCHAR(16) NOT NULL DEFAULT 'direct',
    title VARCHAR(120) NULL,
    description TEXT NULL,
    avatar_media_id BIGINT NULL,
    created_by BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    is_closed BOOLEAN NOT NULL DEFAULT FALSE,
    last_message_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS conversation_participants (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    conversation_id BIGINT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    role VARCHAR(16) NOT NULL DEFAULT 'member',
    status VARCHAR(24) NOT NULL DEFAULT 'active',
    is_muted BOOLEAN NOT NULL DEFAULT FALSE,
    is_archived BOOLEAN NOT NULL DEFAULT FALSE,
    last_read_message_id BIGINT NOT NULL DEFAULT 0,
    joined_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(conversation_id, user_id)
);

CREATE TABLE IF NOT EXISTS messages (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    conversation_id BIGINT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    sender_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    client_message_id VARCHAR(64) NOT NULL,
    message_type VARCHAR(16) NOT NULL DEFAULT 'text',
    body TEXT NOT NULL DEFAULT '',
    reply_to_message_id BIGINT NULL,
    forwarded_from_message_id BIGINT NULL,
    is_pinned BOOLEAN NOT NULL DEFAULT FALSE,
    status VARCHAR(16) NOT NULL DEFAULT 'sent',
    edited_at TIMESTAMPTZ NULL,
    deleted_for_everyone_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(conversation_id, sender_user_id, client_message_id)
);

CREATE TABLE IF NOT EXISTS message_attachments (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    message_id BIGINT NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
    media_object_id BIGINT NOT NULL REFERENCES media_objects(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS message_reactions (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    message_id BIGINT NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    reaction VARCHAR(32) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(message_id, user_id)
);

CREATE TABLE IF NOT EXISTS message_edits (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    message_id BIGINT NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
    previous_body TEXT NOT NULL,
    edited_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS message_deletions (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    message_id BIGINT NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    deleted_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(message_id, user_id)
);

CREATE TABLE IF NOT EXISTS message_receipts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    message_id BIGINT NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    delivered_at TIMESTAMPTZ NULL,
    read_at TIMESTAMPTZ NULL,
    UNIQUE(message_id, user_id)
);

CREATE TABLE IF NOT EXISTS message_requests (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    conversation_id BIGINT NOT NULL UNIQUE REFERENCES conversations(id) ON DELETE CASCADE,
    sender_user_id BIGINT NOT NULL,
    recipient_user_id BIGINT NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS message_privacy_settings (
    user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    who_can_message VARCHAR(24) NOT NULL DEFAULT 'everyone',
    show_read_receipts BOOLEAN NOT NULL DEFAULT TRUE,
    show_typing BOOLEAN NOT NULL DEFAULT TRUE,
    show_online_status BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS realtime_event_outbox (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    target_user_id BIGINT NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    payload_json JSONB NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS call_sessions (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    call_uid VARCHAR(64) NOT NULL UNIQUE,
    conversation_id BIGINT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    initiator_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    call_type VARCHAR(16) NOT NULL DEFAULT 'audio',
    status VARCHAR(16) NOT NULL DEFAULT 'ringing',
    started_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    connected_at TIMESTAMPTZ NULL,
    ended_at TIMESTAMPTZ NULL,
    duration_seconds INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS call_participants (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    call_session_id BIGINT NOT NULL REFERENCES call_sessions(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'invited',
    joined_at TIMESTAMPTZ NULL,
    left_at TIMESTAMPTZ NULL,
    UNIQUE(call_session_id, user_id)
);

CREATE TABLE IF NOT EXISTS call_signals (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    call_session_id BIGINT NOT NULL REFERENCES call_sessions(id) ON DELETE CASCADE,
    sender_user_id BIGINT NOT NULL,
    target_user_id BIGINT NOT NULL,
    signal_type VARCHAR(24) NOT NULL,
    payload_json JSONB NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
