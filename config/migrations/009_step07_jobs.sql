-- Step 07: Job Portal & Career Ecosystem (SQLite)

CREATE TABLE IF NOT EXISTS job_postings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    business_page_id INTEGER NULL,
    employer_user_id INTEGER NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    company_name TEXT NOT NULL,
    location TEXT NOT NULL DEFAULT 'Remote',
    work_mode TEXT NOT NULL DEFAULT 'remote', -- remote | onsite | hybrid
    employment_type TEXT NOT NULL DEFAULT 'full_time', -- full_time | part_time | contract | internship
    category TEXT NOT NULL DEFAULT 'engineering',
    salary_min_cents INTEGER NULL,
    salary_max_cents INTEGER NULL,
    currency TEXT NOT NULL DEFAULT 'USD',
    description TEXT NOT NULL DEFAULT '',
    requirements TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'open', -- open | paused | closed | archived
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL,
    FOREIGN KEY (business_page_id) REFERENCES business_pages(id) ON DELETE SET NULL,
    FOREIGN KEY (employer_user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_job_postings_status ON job_postings(status, work_mode, id);
CREATE INDEX IF NOT EXISTS idx_job_postings_employer ON job_postings(employer_user_id, status);
CREATE INDEX IF NOT EXISTS idx_job_postings_page ON job_postings(business_page_id, status);

CREATE TABLE IF NOT EXISTS job_applications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    job_id INTEGER NOT NULL,
    applicant_user_id INTEGER NOT NULL,
    cover_note TEXT NOT NULL DEFAULT '',
    portfolio_url TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'submitted', -- submitted | shortlisted | interview | offered | rejected | withdrawn
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(job_id, applicant_user_id),
    FOREIGN KEY (job_id) REFERENCES job_postings(id) ON DELETE CASCADE,
    FOREIGN KEY (applicant_user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_job_apps_job ON job_applications(job_id, status, id);
CREATE INDEX IF NOT EXISTS idx_job_apps_applicant ON job_applications(applicant_user_id, id);

CREATE TABLE IF NOT EXISTS job_saved (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    job_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(job_id, user_id),
    FOREIGN KEY (job_id) REFERENCES job_postings(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_job_saved_user ON job_saved(user_id, id);
