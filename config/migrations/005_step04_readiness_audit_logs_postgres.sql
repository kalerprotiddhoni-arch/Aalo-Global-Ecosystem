-- Step 04 Readiness: Centralized Platform Audit Logs (PostgreSQL)

CREATE TABLE IF NOT EXISTS platform_audit_logs (
    id BIGSERIAL PRIMARY KEY,
    actor_user_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    action_type TEXT NOT NULL,
    target_entity_type TEXT NOT NULL,
    target_entity_id TEXT NOT NULL,
    metadata_json TEXT NOT NULL DEFAULT '{}',
    correlation_id TEXT NOT NULL DEFAULT '',
    ip_hash TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_platform_audit_created ON platform_audit_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_platform_audit_action ON platform_audit_logs(action_type, created_at);
CREATE INDEX IF NOT EXISTS idx_platform_audit_target ON platform_audit_logs(target_entity_type, target_entity_id);
