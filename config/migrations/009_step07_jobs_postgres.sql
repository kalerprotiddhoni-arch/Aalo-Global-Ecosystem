-- Step 07: Job Portal & Career Ecosystem (PostgreSQL)

CREATE TABLE IF NOT EXISTS job_postings (
    id BIGSERIAL PRIMARY KEY,
    business_page_id BIGINT NULL REFERENCES business_pages(id) ON DELETE SET NULL,
    employer_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    slug TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    company_name TEXT NOT NULL,
    location TEXT NOT NULL DEFAULT 'Remote',
    work_mode TEXT NOT NULL DEFAULT 'remote',
    employment_type TEXT NOT NULL DEFAULT 'full_time',
    category TEXT NOT NULL DEFAULT 'engineering',
    salary_min_cents INTEGER NULL,
    salary_max_cents INTEGER NULL,
    currency TEXT NOT NULL DEFAULT 'USD',
    description TEXT NOT NULL DEFAULT '',
    requirements TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'open',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    deleted_at TIMESTAMPTZ NULL
);
CREATE INDEX IF NOT EXISTS idx_job_postings_status ON job_postings(status, work_mode, id);
CREATE INDEX IF NOT EXISTS idx_job_postings_employer ON job_postings(employer_user_id, status);
CREATE INDEX IF NOT EXISTS idx_job_postings_page ON job_postings(business_page_id, status);

CREATE TABLE IF NOT EXISTS job_applications (
    id BIGSERIAL PRIMARY KEY,
    job_id BIGINT NOT NULL REFERENCES job_postings(id) ON DELETE CASCADE,
    applicant_user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    cover_note TEXT NOT NULL DEFAULT '',
    portfolio_url TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'submitted',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(job_id, applicant_user_id)
);
CREATE INDEX IF NOT EXISTS idx_job_apps_job ON job_applications(job_id, status, id);
CREATE INDEX IF NOT EXISTS idx_job_apps_applicant ON job_applications(applicant_user_id, id);

CREATE TABLE IF NOT EXISTS job_saved (
    id BIGSERIAL PRIMARY KEY,
    job_id BIGINT NOT NULL REFERENCES job_postings(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(job_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_job_saved_user ON job_saved(user_id, id);
