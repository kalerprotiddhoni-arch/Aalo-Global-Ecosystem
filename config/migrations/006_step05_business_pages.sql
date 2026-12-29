-- Step 05: Business Pages & Organization Profiles (SQLite)

CREATE TABLE IF NOT EXISTS business_pages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    page_type TEXT NOT NULL DEFAULT 'business', -- business | organization | nonprofit | institution | media | community_org
    category TEXT NOT NULL DEFAULT 'general',
    tagline TEXT NOT NULL DEFAULT '',
    about TEXT NOT NULL DEFAULT '',
    website_url TEXT NOT NULL DEFAULT '',
    contact_email TEXT NOT NULL DEFAULT '',
    location_text TEXT NOT NULL DEFAULT '',
    visibility TEXT NOT NULL DEFAULT 'public', -- public | unlisted
    verification_status TEXT NOT NULL DEFAULT 'unverified', -- unverified | pending | verified | rejected
    status TEXT NOT NULL DEFAULT 'active', -- active | archived | suspended
    created_by INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_business_pages_status_vis ON business_pages(status, visibility);

CREATE TABLE IF NOT EXISTS business_page_members (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    role TEXT NOT NULL DEFAULT 'editor', -- owner | admin | editor | analyst
    status TEXT NOT NULL DEFAULT 'active', -- active | removed
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(page_id, user_id),
    FOREIGN KEY (page_id) REFERENCES business_pages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_bp_members_user ON business_page_members(user_id, status);

CREATE TABLE IF NOT EXISTS business_page_followers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(page_id, user_id),
    FOREIGN KEY (page_id) REFERENCES business_pages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_bp_followers_user ON business_page_followers(user_id);

CREATE TABLE IF NOT EXISTS business_page_posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    author_user_id INTEGER NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    body TEXT NOT NULL,
    is_pinned INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'active', -- active | removed
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL,
    FOREIGN KEY (page_id) REFERENCES business_pages(id) ON DELETE CASCADE,
    FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_bp_posts_page ON business_page_posts(page_id, status, is_pinned, id);

CREATE TABLE IF NOT EXISTS business_page_verifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    submitted_by INTEGER NOT NULL,
    registration_number TEXT NOT NULL DEFAULT '',
    official_domain TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pending', -- pending | approved | rejected
    reviewed_by INTEGER NULL,
    review_notes TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (page_id) REFERENCES business_pages(id) ON DELETE CASCADE,
    FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_bp_verif_page_status ON business_page_verifications(page_id, status);
