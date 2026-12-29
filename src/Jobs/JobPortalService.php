<?php
declare(strict_types=1);

namespace App\Jobs;

require_once dirname(__DIR__) . '/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/Support/ErrorHandler.php';

use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;
use PDO;
use RuntimeException;

final class JobPortalService
{
    private const WORK_MODES = ['remote', 'onsite', 'hybrid'];
    private const EMPLOYMENT_TYPES = ['full_time', 'part_time', 'contract', 'internship'];
    private const CURRENCIES = ['USD', 'BDT', 'EUR', 'GBP'];
    private const JOB_STATUSES = ['open', 'paused', 'closed', 'archived'];
    private const APP_STATUSES = ['submitted', 'shortlisted', 'interview', 'offered', 'rejected'];

    private AuditLogger $audit;
    private string $correlationId = '';
    private string $clientIp = '127.0.0.1';

    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $auth,
        private RateLimiter $limiter,
        ?AuditLogger $audit = null
    ) {
        $this->audit = $audit ?? new AuditLogger($pdo);
    }

    public function setRequestContext(string $correlationId, string $ip): void
    {
        $this->correlationId = $correlationId;
        $this->clientIp = $ip;
    }

    public function createJob(int $employerId, array $in): array
    {
        if (!$this->limiter->allow("job_create:{$employerId}", 10, 3600)) {
            throw new RuntimeException('Job posting rate limit reached.', 429);
        }

        $title = trim((string)($in['title'] ?? ''));
        $company = trim((string)($in['company_name'] ?? ''));
        $location = mb_substr(trim((string)($in['location'] ?? 'Remote')), 0, 120) ?: 'Remote';
        $wmIn = (string)($in['work_mode'] ?? 'remote');
        $workMode = in_array($wmIn, self::WORK_MODES, true) ? $wmIn : 'remote';
        $etIn = (string)($in['employment_type'] ?? 'full_time');
        $empType = in_array($etIn, self::EMPLOYMENT_TYPES, true) ? $etIn : 'full_time';
        $category = mb_substr(trim((string)($in['category'] ?? 'engineering')), 0, 64) ?: 'engineering';
        $currency = strtoupper(trim((string)($in['currency'] ?? 'USD')));
        $description = mb_substr(trim((string)($in['description'] ?? '')), 0, 4000);
        $requirements = mb_substr(trim((string)($in['requirements'] ?? '')), 0, 3000);
        $businessPageId = isset($in['business_page_id']) && (int)$in['business_page_id'] > 0 ? (int)$in['business_page_id'] : null;

        $salaryMin = isset($in['salary_min_cents']) && $in['salary_min_cents'] !== '' ? (int)$in['salary_min_cents'] : null;
        $salaryMax = isset($in['salary_max_cents']) && $in['salary_max_cents'] !== '' ? (int)$in['salary_max_cents'] : null;

        if ($title === '' || mb_strlen($title) > 140) {
            throw new RuntimeException('Job title must be 1 to 140 characters.', 422);
        }
        if ($company === '' || mb_strlen($company) > 120) {
            throw new RuntimeException('Company name must be 1 to 120 characters.', 422);
        }
        if (!in_array($currency, self::CURRENCIES, true)) {
            throw new RuntimeException('Unsupported currency.', 422);
        }
        if ($salaryMin !== null && $salaryMin < 0) {
            throw new RuntimeException('Minimum salary cannot be negative.', 422);
        }
        if ($salaryMin !== null && $salaryMax !== null && $salaryMax < $salaryMin) {
            throw new RuntimeException('Maximum salary must be greater than or equal to minimum salary.', 422);
        }
        if ($businessPageId !== null) {
            $bpSt = $this->pdo->prepare("SELECT 1 FROM business_page_members WHERE page_id = ? AND user_id = ? AND role IN ('owner','admin') AND status = 'active' LIMIT 1");
            $bpSt->execute([$businessPageId, $employerId]);
            if (!$bpSt->fetchColumn()) {
                throw new RuntimeException('You must own or admin the linked business page.', 403);
            }
        }

        $slugBase = strtolower(preg_replace('/[^a-z0-9-]+/i', '-', $title) ?? '');
        $slugBase = trim($slugBase, '-') ?: 'job';
        $slug = substr($slugBase, 0, 50) . '-' . bin2hex(random_bytes(3));

        $this->pdo->prepare(
            "INSERT INTO job_postings (business_page_id, employer_user_id, slug, title, company_name, location, work_mode, employment_type, category, salary_min_cents, salary_max_cents, currency, description, requirements, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open')"
        )->execute([$businessPageId, $employerId, $slug, $title, $company, $location, $workMode, $empType, $category, $salaryMin, $salaryMax, $currency, $description, $requirements]);

        $jobId = (int)$this->pdo->lastInsertId();
        $this->audit->record($employerId, 'jobs.job_created', 'job_posting', $jobId, ['slug' => $slug, 'work_mode' => $workMode], $this->correlationId, $this->clientIp);
        return $this->getJobBySlug($slug, $employerId);
    }

    public function updateJob(int $actorId, int $jobId, array $in): array
    {
        $job = $this->requireJobOwner($jobId, $actorId);
        $title = array_key_exists('title', $in) ? trim((string)$in['title']) : (string)$job['title'];
        $location = array_key_exists('location', $in) ? (mb_substr(trim((string)$in['location']), 0, 120) ?: 'Remote') : (string)$job['location'];
        $workMode = array_key_exists('work_mode', $in) && in_array((string)$in['work_mode'], self::WORK_MODES, true) ? (string)$in['work_mode'] : (string)$job['work_mode'];
        $empType = array_key_exists('employment_type', $in) && in_array((string)$in['employment_type'], self::EMPLOYMENT_TYPES, true) ? (string)$in['employment_type'] : (string)$job['employment_type'];
        $description = array_key_exists('description', $in) ? mb_substr(trim((string)$in['description']), 0, 4000) : (string)$job['description'];
        $requirements = array_key_exists('requirements', $in) ? mb_substr(trim((string)$in['requirements']), 0, 3000) : (string)$job['requirements'];
        $status = array_key_exists('status', $in) && in_array((string)$in['status'], self::JOB_STATUSES, true) ? (string)$in['status'] : (string)$job['status'];

        if ($title === '' || mb_strlen($title) > 140) {
            throw new RuntimeException('Job title must be 1 to 140 characters.', 422);
        }

        $this->pdo->prepare(
            'UPDATE job_postings SET title = ?, location = ?, work_mode = ?, employment_type = ?, description = ?, requirements = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$title, $location, $workMode, $empType, $description, $requirements, $status, $jobId]);

        $this->audit->record($actorId, 'jobs.job_updated', 'job_posting', $jobId, ['status' => $status, 'work_mode' => $workMode], $this->correlationId, $this->clientIp);
        return $this->getJobBySlug((string)$job['slug'], $actorId);
    }

    public function listJobs(string $query = '', ?string $workMode = null, ?string $employmentType = null, ?string $category = null): array
    {
        $sql = "SELECT j.*,
                       (SELECT COUNT(*) FROM job_applications a WHERE a.job_id = j.id AND a.status != 'withdrawn') AS application_count
                FROM job_postings j
                WHERE j.status = 'open' AND j.deleted_at IS NULL";
        $params = [];
        if (trim($query) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
            $like = '%' . $escaped . '%';
            $sql .= " AND (j.title LIKE ? ESCAPE '!' OR j.company_name LIKE ? ESCAPE '!' OR j.description LIKE ? ESCAPE '!' OR j.location LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($workMode !== null && in_array($workMode, self::WORK_MODES, true)) {
            $sql .= ' AND j.work_mode = ?';
            $params[] = $workMode;
        }
        if ($employmentType !== null && in_array($employmentType, self::EMPLOYMENT_TYPES, true)) {
            $sql .= ' AND j.employment_type = ?';
            $params[] = $employmentType;
        }
        if ($category !== null && trim($category) !== '') {
            $sql .= ' AND j.category = ?';
            $params[] = trim($category);
        }
        $sql .= ' ORDER BY j.id DESC LIMIT 40';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getJobBySlug(string $slug, ?int $viewerId = null): array
    {
        $st = $this->pdo->prepare("SELECT * FROM job_postings WHERE slug = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([strtolower(trim($slug))]);
        $job = $st->fetch(PDO::FETCH_ASSOC);
        if (!$job) {
            throw new RuntimeException('Job posting not found.', 404);
        }
        if ($job['status'] !== 'open' && (int)$job['employer_user_id'] !== ($viewerId ?? 0)) {
            throw new RuntimeException('Job posting not found.', 404);
        }
        $job['id'] = (int)$job['id'];
        $job['employer_user_id'] = (int)$job['employer_user_id'];
        $job['is_saved'] = false;
        $job['my_application'] = null;
        if ($viewerId) {
            $sSt = $this->pdo->prepare('SELECT 1 FROM job_saved WHERE job_id = ? AND user_id = ? LIMIT 1');
            $sSt->execute([$job['id'], $viewerId]);
            $job['is_saved'] = (bool)$sSt->fetchColumn();

            $aSt = $this->pdo->prepare('SELECT * FROM job_applications WHERE job_id = ? AND applicant_user_id = ? LIMIT 1');
            $aSt->execute([$job['id'], $viewerId]);
            $job['my_application'] = $aSt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        return $job;
    }

    public function applyToJob(int $applicantId, int $jobId, array $in): array
    {
        if (!$this->limiter->allow("job_apply:{$applicantId}", 20, 600)) {
            throw new RuntimeException('Application rate limit reached.', 429);
        }
        $st = $this->pdo->prepare('SELECT * FROM job_postings WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute([$jobId]);
        $job = $st->fetch(PDO::FETCH_ASSOC);
        if (!$job || $job['status'] !== 'open') {
            throw new RuntimeException('Job is no longer accepting applications.', 422);
        }
        if ((int)$job['employer_user_id'] === $applicantId) {
            throw new RuntimeException('Employers cannot apply to their own job posting.', 422);
        }

        $chk = $this->pdo->prepare('SELECT id FROM job_applications WHERE job_id = ? AND applicant_user_id = ? LIMIT 1');
        $chk->execute([$jobId, $applicantId]);
        if ($chk->fetchColumn()) {
            throw new RuntimeException('You have already applied to this job.', 409);
        }

        $cover = mb_substr(trim((string)($in['cover_note'] ?? '')), 0, 2500);
        $portfolio = trim((string)($in['portfolio_url'] ?? ''));
        if ($portfolio !== '') {
            if (!preg_match('#^https?://#i', $portfolio) || !filter_var($portfolio, FILTER_VALIDATE_URL)) {
                throw new RuntimeException('Portfolio URL must be a valid http(s) URL.', 422);
            }
        }

        $this->pdo->prepare(
            "INSERT INTO job_applications (job_id, applicant_user_id, cover_note, portfolio_url, status) VALUES (?, ?, ?, ?, 'submitted')"
        )->execute([$jobId, $applicantId, $cover, $portfolio]);
        $appId = (int)$this->pdo->lastInsertId();

        $this->audit->record($applicantId, 'jobs.application_submitted', 'job_application', $appId, ['job_id' => $jobId], $this->correlationId, $this->clientIp);
        $this->notify((int)$job['employer_user_id'], 'New Job Application', 'Someone applied for ' . $job['title'] . '.', '/jobs/' . $job['slug'] . '/applicants');

        $out = $this->pdo->prepare('SELECT * FROM job_applications WHERE id = ? LIMIT 1');
        $out->execute([$appId]);
        return $out->fetch(PDO::FETCH_ASSOC);
    }

    public function withdrawApplication(int $applicantId, int $applicationId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM job_applications WHERE id = ? LIMIT 1');
        $st->execute([$applicationId]);
        $app = $st->fetch(PDO::FETCH_ASSOC);
        if (!$app) {
            throw new RuntimeException('Application not found.', 404);
        }
        if ((int)$app['applicant_user_id'] !== $applicantId) {
            throw new RuntimeException('Only the applicant can withdraw this application.', 403);
        }
        if (in_array((string)$app['status'], ['offered', 'rejected'], true)) {
            throw new RuntimeException('Cannot withdraw a finalized application.', 422);
        }
        $this->pdo->prepare("UPDATE job_applications SET status = 'withdrawn', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$applicationId]);
        $this->audit->record($applicantId, 'jobs.application_withdrawn', 'job_application', $applicationId, [], $this->correlationId, $this->clientIp);
        return ['application_id' => $applicationId, 'status' => 'withdrawn'];
    }

    public function updateApplicationStatus(int $actorId, int $applicationId, string $newStatus): array
    {
        if (!in_array($newStatus, self::APP_STATUSES, true)) {
            throw new RuntimeException('Invalid application status.', 422);
        }
        $st = $this->pdo->prepare(
            'SELECT a.*, j.employer_user_id, j.title AS job_title, j.slug AS job_slug
             FROM job_applications a
             JOIN job_postings j ON j.id = a.job_id
             WHERE a.id = ? LIMIT 1'
        );
        $st->execute([$applicationId]);
        $app = $st->fetch(PDO::FETCH_ASSOC);
        if (!$app) {
            throw new RuntimeException('Application not found.', 404);
        }
        if ((int)$app['employer_user_id'] !== $actorId) {
            throw new RuntimeException('Only the employer can update application status.', 403);
        }

        $this->pdo->prepare('UPDATE job_applications SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$newStatus, $applicationId]);
        $this->audit->record($actorId, 'jobs.application_status_updated', 'job_application', $applicationId, ['new_status' => $newStatus], $this->correlationId, $this->clientIp);
        $this->notify((int)$app['applicant_user_id'], 'Application Update: ' . $app['job_title'], 'Your application status is now ' . $newStatus . '.', '/applications');

        return ['application_id' => $applicationId, 'status' => $newStatus];
    }

    public function toggleSaveJob(int $userId, int $jobId): array
    {
        $st = $this->pdo->prepare("SELECT id FROM job_postings WHERE id = ? AND status = 'open' AND deleted_at IS NULL LIMIT 1");
        $st->execute([$jobId]);
        if (!$st->fetchColumn()) {
            throw new RuntimeException('Job posting not found.', 404);
        }
        $chk = $this->pdo->prepare('SELECT id FROM job_saved WHERE job_id = ? AND user_id = ? LIMIT 1');
        $chk->execute([$jobId, $userId]);
        $existing = $chk->fetchColumn();
        if ($existing) {
            $this->pdo->prepare('DELETE FROM job_saved WHERE id = ?')->execute([(int)$existing]);
            return ['saved' => false];
        }
        $this->pdo->prepare('INSERT INTO job_saved (job_id, user_id) VALUES (?, ?)')->execute([$jobId, $userId]);
        return ['saved' => true];
    }

    public function getEmployerDashboard(int $employerId, int $jobId): array
    {
        $job = $this->requireJobOwner($jobId, $employerId);
        $aSt = $this->pdo->prepare(
            "SELECT a.*, COALESCE(up.display_name, up.username, 'Applicant') AS applicant_name, up.username AS applicant_username
             FROM job_applications a
             LEFT JOIN user_profiles up ON up.user_id = a.applicant_user_id
             WHERE a.job_id = ?
             ORDER BY a.id DESC LIMIT 50"
        );
        $aSt->execute([$jobId]);
        $apps = $aSt->fetchAll(PDO::FETCH_ASSOC);

        $shortlisted = count(array_filter($apps, static fn($r) => in_array((string)$r['status'], ['shortlisted', 'interview', 'offered'], true)));
        return [
            'job' => $job,
            'metrics' => [
                'total_applications' => count($apps),
                'shortlisted_or_beyond' => $shortlisted,
            ],
            'applications' => $apps,
        ];
    }

    public function listEmployerJobs(int $employerId): array
    {
        $st = $this->pdo->prepare(
            "SELECT j.*, (SELECT COUNT(*) FROM job_applications a WHERE a.job_id = j.id AND a.status != 'withdrawn') AS application_count
             FROM job_postings j
             WHERE j.employer_user_id = ? AND j.deleted_at IS NULL
             ORDER BY j.id DESC LIMIT 30"
        );
        $st->execute([$employerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listApplicantApplications(int $applicantId): array
    {
        $st = $this->pdo->prepare(
            'SELECT a.*, j.title AS job_title, j.company_name, j.slug AS job_slug, j.location, j.work_mode
             FROM job_applications a
             JOIN job_postings j ON j.id = a.job_id
             WHERE a.applicant_user_id = ?
             ORDER BY a.id DESC LIMIT 40'
        );
        $st->execute([$applicantId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listSavedJobs(int $userId): array
    {
        $st = $this->pdo->prepare(
            "SELECT j.* FROM job_saved s JOIN job_postings j ON j.id = s.job_id WHERE s.user_id = ? AND j.status = 'open' AND j.deleted_at IS NULL ORDER BY s.id DESC LIMIT 30"
        );
        $st->execute([$userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function requireJobOwner(int $jobId, int $userId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM job_postings WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute([$jobId]);
        $job = $st->fetch(PDO::FETCH_ASSOC);
        if (!$job) {
            throw new RuntimeException('Job posting not found.', 404);
        }
        if ((int)$job['employer_user_id'] !== $userId) {
            throw new RuntimeException('Only the employer can manage this job posting.', 403);
        }
        return $job;
    }

    private function notify(int $userId, string $title, string $message, string $actionUrl): void
    {
        $this->pdo->prepare(
            "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'social', ?, ?, ?)"
        )->execute([$userId, mb_substr($title, 0, 140), mb_substr($message, 0, 500), $actionUrl]);
    }
}
