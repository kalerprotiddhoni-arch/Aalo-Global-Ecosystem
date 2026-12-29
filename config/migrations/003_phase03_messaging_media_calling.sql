-- Phase 03: Messaging, Media Processing, Cloud Object Storage, Copyright & Self-Hosted Calling (SQLite)

CREATE TABLE IF NOT EXISTS storage_providers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider_key TEXT NOT NULL UNIQUE, -- local | s3_compatible
    display_name TEXT NOT NULL,
    endpoint TEXT NULL,
    region TEXT NULL,
    bucket TEXT NULL,
    access_key_encrypted TEXT NULL,
    secret_key_encrypted TEXT NULL,
    is_enabled INTEGER NOT NULL DEFAULT 0,
    is_default INTEGER NOT NULL DEFAULT 0,
    last_test_status TEXT NOT NULL DEFAULT 'not_tested', -- not_tested | passed | failed
    last_test_message TEXT NULL,
    last_tested_at TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS storage_audit_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_user_id INTEGER NULL,
    event_type TEXT NOT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS storage_migration_jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    status TEXT NOT NULL DEFAULT 'pending', -- pending | running | paused | completed | failed
    total_items INTEGER NOT NULL DEFAULT 0,
    completed_items INTEGER NOT NULL DEFAULT 0,
    failed_items INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS storage_migration_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    job_id INTEGER NOT NULL,
    media_object_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending', -- pending | verified | failed
    error_message TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (job_id) REFERENCES storage_migration_jobs(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS upload_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    upload_uid TEXT NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    purpose TEXT NOT NULL DEFAULT 'message_attachment', -- message_attachment | post_media | voice_message
    original_filename TEXT NOT NULL,
    declared_mime TEXT NOT NULL,
    total_size INTEGER NOT NULL,
    chunk_size INTEGER NOT NULL DEFAULT 1048576,
    total_chunks INTEGER NOT NULL DEFAULT 1,
    uploaded_chunks INTEGER NOT NULL DEFAULT 0,
    expected_sha256 TEXT NULL,
    status TEXT NOT NULL DEFAULT 'initiated', -- initiated | uploading | paused | uploaded | validating | processing | ready | failed | cancelled
    error_message TEXT NULL,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_upload_sessions_user ON upload_sessions(user_id, status);

CREATE TABLE IF NOT EXISTS upload_chunks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    upload_session_id INTEGER NOT NULL,
    chunk_index INTEGER NOT NULL,
    chunk_size INTEGER NOT NULL,
    sha256_hash TEXT NOT NULL,
    temp_path TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(upload_session_id, chunk_index),
    FOREIGN KEY (upload_session_id) REFERENCES upload_sessions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS media_objects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    object_uid TEXT NOT NULL UNIQUE,
    owner_user_id INTEGER NOT NULL,
    storage_provider TEXT NOT NULL DEFAULT 'local', -- local | s3_compatible
    object_key TEXT NOT NULL UNIQUE,
    media_type TEXT NOT NULL, -- image | video | audio | document
    mime_type TEXT NOT NULL,
    original_size INTEGER NOT NULL,
    width INTEGER NULL,
    height INTEGER NULL,
    duration_seconds REAL NULL,
    video_codec TEXT NULL,
    audio_codec TEXT NULL,
    sha256_checksum TEXT NOT NULL,
    visibility TEXT NOT NULL DEFAULT 'private', -- private | public
    processing_status TEXT NOT NULL DEFAULT 'ready', -- validating | processing | ready | original_stored | failed
    copyright_status TEXT NOT NULL DEFAULT 'clear', -- clear | exact_duplicate | likely_duplicate | similar | claimed | restricted
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_media_objects_owner ON media_objects(owner_user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_media_objects_sha256 ON media_objects(sha256_checksum);

CREATE TABLE IF NOT EXISTS media_variants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    media_object_id INTEGER NOT NULL,
    variant_key TEXT NOT NULL, -- original | high_quality | standard | thumbnail | 360p | 480p | 720p | 1080p
    object_key TEXT NOT NULL UNIQUE,
    mime_type TEXT NOT NULL,
    file_size INTEGER NOT NULL,
    width INTEGER NULL,
    height INTEGER NULL,
    quality_score REAL NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(media_object_id, variant_key),
    FOREIGN KEY (media_object_id) REFERENCES media_objects(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS media_processing_jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    media_object_id INTEGER NOT NULL,
    job_type TEXT NOT NULL, -- image_optimize | video_transcode | audio_process | cloud_upload | fingerprint
    status TEXT NOT NULL DEFAULT 'queued', -- queued | running | completed | failed | dead_letter
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 3,
    last_error TEXT NULL,
    next_retry_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (media_object_id) REFERENCES media_objects(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS media_fingerprints (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    media_object_id INTEGER NOT NULL UNIQUE,
    sha256_hash TEXT NOT NULL,
    perceptual_hash TEXT NULL,
    text_hash TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (media_object_id) REFERENCES media_objects(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_media_fp_sha ON media_fingerprints(sha256_hash);
CREATE INDEX IF NOT EXISTS idx_media_fp_phash ON media_fingerprints(perceptual_hash);

CREATE TABLE IF NOT EXISTS copyright_reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    media_object_id INTEGER NULL,
    reporter_user_id INTEGER NOT NULL,
    claim_type TEXT NOT NULL DEFAULT 'copyright_claim', -- exact_duplicate | likely_duplicate | similar | copyright_claim | licensed_reuse
    similarity_score REAL NOT NULL DEFAULT 0,
    evidence_text TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'open', -- open | under_review | approved | rejected | appealed | resolved
    moderator_user_id INTEGER NULL,
    moderator_notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (media_object_id) REFERENCES media_objects(id) ON DELETE SET NULL,
    FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS copyright_appeals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id INTEGER NOT NULL,
    appellant_user_id INTEGER NOT NULL,
    reason TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'open', -- open | approved | rejected
    reviewed_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (report_id) REFERENCES copyright_reports(id) ON DELETE CASCADE,
    FOREIGN KEY (appellant_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS conversations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_uid TEXT NOT NULL UNIQUE,
    type TEXT NOT NULL DEFAULT 'direct', -- direct | group
    title TEXT NULL,
    description TEXT NULL,
    avatar_media_id INTEGER NULL,
    created_by INTEGER NOT NULL,
    is_closed INTEGER NOT NULL DEFAULT 0,
    last_message_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_conversations_last_msg ON conversations(last_message_at);

CREATE TABLE IF NOT EXISTS conversation_participants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    role TEXT NOT NULL DEFAULT 'member', -- owner | admin | member
    status TEXT NOT NULL DEFAULT 'active', -- active | request_pending | left | removed
    is_muted INTEGER NOT NULL DEFAULT 0,
    is_archived INTEGER NOT NULL DEFAULT 0,
    last_read_message_id INTEGER NOT NULL DEFAULT 0,
    joined_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(conversation_id, user_id),
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_conv_part_user ON conversation_participants(user_id, status);

CREATE TABLE IF NOT EXISTS conversation_member_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL,
    actor_user_id INTEGER NOT NULL,
    target_user_id INTEGER NULL,
    event_type TEXT NOT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL,
    sender_user_id INTEGER NOT NULL,
    client_message_id TEXT NOT NULL,
    message_type TEXT NOT NULL DEFAULT 'text', -- text | media | voice | system
    body TEXT NOT NULL DEFAULT '',
    reply_to_message_id INTEGER NULL,
    forwarded_from_message_id INTEGER NULL,
    is_pinned INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'sent', -- sent | delivered | read
    edited_at TEXT NULL,
    deleted_for_everyone_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(conversation_id, sender_user_id, client_message_id),
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_messages_conv_id ON messages(conversation_id, id);

CREATE TABLE IF NOT EXISTS message_attachments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER NOT NULL,
    media_object_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    FOREIGN KEY (media_object_id) REFERENCES media_objects(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_reactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    reaction TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(message_id, user_id),
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_edits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER NOT NULL,
    previous_body TEXT NOT NULL,
    edited_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_deletions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    deleted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(message_id, user_id),
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_receipts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    delivered_at TEXT NULL,
    read_at TEXT NULL,
    UNIQUE(message_id, user_id),
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL UNIQUE,
    sender_user_id INTEGER NOT NULL,
    recipient_user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending', -- pending | accepted | declined
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER NOT NULL,
    reporter_user_id INTEGER NOT NULL,
    reason TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'open',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_privacy_settings (
    user_id INTEGER PRIMARY KEY,
    who_can_message TEXT NOT NULL DEFAULT 'everyone', -- everyone | followers | nobody
    show_read_receipts INTEGER NOT NULL DEFAULT 1,
    show_typing INTEGER NOT NULL DEFAULT 1,
    show_online_status INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS typing_indicators (
    conversation_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    PRIMARY KEY (conversation_id, user_id)
);

CREATE TABLE IF NOT EXISTS user_presence (
    user_id INTEGER PRIMARY KEY,
    status TEXT NOT NULL DEFAULT 'offline', -- online | offline | invisible
    last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS realtime_event_outbox (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    target_user_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    payload_json TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_rt_outbox_user_id ON realtime_event_outbox(target_user_id, id);

CREATE TABLE IF NOT EXISTS call_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    call_uid TEXT NOT NULL UNIQUE,
    conversation_id INTEGER NOT NULL,
    initiator_user_id INTEGER NOT NULL,
    call_type TEXT NOT NULL DEFAULT 'audio', -- audio | video
    status TEXT NOT NULL DEFAULT 'ringing', -- ringing | active | ended | missed | rejected
    started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    connected_at TEXT NULL,
    ended_at TEXT NULL,
    duration_seconds INTEGER NOT NULL DEFAULT 0,
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (initiator_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS call_participants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    call_session_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'invited', -- invited | joined | left | rejected
    joined_at TEXT NULL,
    left_at TEXT NULL,
    UNIQUE(call_session_id, user_id),
    FOREIGN KEY (call_session_id) REFERENCES call_sessions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS call_signals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    call_session_id INTEGER NOT NULL,
    sender_user_id INTEGER NOT NULL,
    target_user_id INTEGER NOT NULL,
    signal_type TEXT NOT NULL, -- offer | answer | ice_candidate | hangup
    payload_json TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (call_session_id) REFERENCES call_sessions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS call_privacy_settings (
    user_id INTEGER PRIMARY KEY,
    who_can_call TEXT NOT NULL DEFAULT 'followers', -- everyone | followers | nobody
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
