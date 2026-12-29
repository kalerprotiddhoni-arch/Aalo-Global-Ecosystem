-- Step 05 Enhancements: Media, Post Editing, and Private Verification Documents (SQLite)

ALTER TABLE business_pages ADD COLUMN logo_path TEXT NOT NULL DEFAULT '';
ALTER TABLE business_pages ADD COLUMN cover_path TEXT NOT NULL DEFAULT '';

ALTER TABLE business_page_posts ADD COLUMN image_path TEXT NOT NULL DEFAULT '';
ALTER TABLE business_page_posts ADD COLUMN visibility TEXT NOT NULL DEFAULT 'public';
ALTER TABLE business_page_posts ADD COLUMN edited_at TEXT NULL;

ALTER TABLE business_page_verifications ADD COLUMN doc_path TEXT NOT NULL DEFAULT '';
ALTER TABLE business_page_verifications ADD COLUMN doc_mime TEXT NOT NULL DEFAULT '';
ALTER TABLE business_page_verifications ADD COLUMN doc_size INTEGER NOT NULL DEFAULT 0;
