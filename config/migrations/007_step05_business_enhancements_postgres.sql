-- Step 05 Enhancements: Media, Post Editing, and Private Verification Documents (PostgreSQL)

ALTER TABLE business_pages ADD COLUMN IF NOT EXISTS logo_path TEXT NOT NULL DEFAULT '';
ALTER TABLE business_pages ADD COLUMN IF NOT EXISTS cover_path TEXT NOT NULL DEFAULT '';

ALTER TABLE business_page_posts ADD COLUMN IF NOT EXISTS image_path TEXT NOT NULL DEFAULT '';
ALTER TABLE business_page_posts ADD COLUMN IF NOT EXISTS visibility TEXT NOT NULL DEFAULT 'public';
ALTER TABLE business_page_posts ADD COLUMN IF NOT EXISTS edited_at TIMESTAMPTZ NULL;

ALTER TABLE business_page_verifications ADD COLUMN IF NOT EXISTS doc_path TEXT NOT NULL DEFAULT '';
ALTER TABLE business_page_verifications ADD COLUMN IF NOT EXISTS doc_mime TEXT NOT NULL DEFAULT '';
ALTER TABLE business_page_verifications ADD COLUMN IF NOT EXISTS doc_size INTEGER NOT NULL DEFAULT 0;
