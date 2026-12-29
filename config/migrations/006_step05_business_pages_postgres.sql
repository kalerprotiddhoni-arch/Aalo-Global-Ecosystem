-- Step 05: Business Pages & Organization Profiles (PostgreSQL)

CREATE TABLE IF NOT EXISTS business_pages (
    id BIGSERIAL PRIMARY KEY,
    slug TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    page_type TEXT NOT NULL DEFAULT 'business',
    category TEXT NOT NULL DEFAULT 'general',
    tagline TEXT NOT NULL DEFAULT '',
    about TEXT NOT NULL DEFAULT '',
    website_url TEXT NOT NULL DEFAULT '',
    contact_email TEXT NOT NULL DEFAULT '',
    location_text TEXT NOT NULL DEFAULT '',
    visibility TEXT NOT NULL DEFAULT 'public',
    verification_status TEXT NOT NULL DEFAULT 'unverified',
    status TEXT NOT NULL DEFAULT 'active',
    created_by BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_business_pages_status_vis ON business_pages(status, visibility);

CREATE TABLE IF NOT EXISTS business_page_members (
    id BIGSERIAL PRIMARY KEY,
    page_id BIGINT NOT NULL REFERENCES business_pages(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    role TEXT NOT NULL DEFAULT 'editor',
    status TEXT NOT NULL DEFAULT 'active',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(page_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_bp_members_user ON business_page_members(user_id, status);

CREATE TABLE IF NOT EXISTS business_page_followers (
    id BIGSERIAL PRIMARY KEY,
    page_id BIGINT NOT NULL REFERENCES business_pages(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(page_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_bp_followers_user ON business_page_followers(user_id);

CREATE TABLE IF NOT EXISTS business_page_posts (
    id BIGSERIAL PRIMARY KEY,
    page_id BIGINT NOT NULL REFERENCES business_pages(id) ON DELETE CASCADE,
    author_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title TEXT NOT NULL DEFAULT '',
    body TEXT NOT NULL,
    is_pinned SMALLINT NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'active',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    deleted_at TIMESTAMPTZ NULL
);
CREATE INDEX IF NOT EXISTS idx_bp_posts_page ON business_page_posts(page_id, status, is_pinned, id);

CREATE TABLE IF NOT EXISTS business_page_verifications (
    id BIGSERIAL PRIMARY KEY,
    page_id BIGINT NOT NULL REFERENCES business_pages(id) ON DELETE CASCADE,
    submitted_by BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    registration_number TEXT NOT NULL DEFAULT '',
    official_domain TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    review_notes TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_bp_verif_page_status ON business_page_verifications(page_id, status);
