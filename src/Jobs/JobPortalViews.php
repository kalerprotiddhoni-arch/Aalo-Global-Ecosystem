<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Support\Security;

final class JobPortalViews
{
    private static function fmtSalary(?int $minCents, ?int $maxCents, string $currency): string
    {
        if ($minCents === null && $maxCents === null) {
            return 'Salary negotiable';
        }
        $sym = match (strtoupper($currency)) {
            'BDT' => '৳',
            'EUR' => '€',
            'GBP' => '£',
            default => '$',
        };
        if ($minCents !== null && $maxCents !== null) {
            return $sym . number_format($minCents / 100, 0) . ' – ' . $sym . number_format($maxCents / 100, 0);
        }
        $val = $minCents ?? $maxCents ?? 0;
        return $sym . number_format($val / 100, 0);
    }

    public static function directory(array $jobs, array $employerJobs, array $savedJobs, ?array $user, string $query, string $workMode, ?string $flash = null): string
    {
        $h = '<div class="card" style="padding:24px;margin-bottom:20px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">'
            . '<div><h1 style="margin:0 0 6px;font-size:26px;">Alo Job Portal</h1>'
            . '<p style="margin:0;color:#52525b;">Discover verified roles, remote careers, and opportunities across the Alo Global Ecosystem.</p></div>'
            . ($user ? '<a class="btn btn-secondary" href="/applications">My Applications</a>' : '<a class="btn btn-primary" href="/login">Sign In to Apply</a>')
            . '</div>'
            . ($flash ? '<div class="alert alert-success" style="margin-top:14px;">' . Security::e($flash) . '</div>' : '')
            . '<form method="get" action="/jobs" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px;">'
            . '<input class="field" type="text" name="q" value="' . Security::e($query) . '" placeholder="Search roles, companies, or skills..." style="flex:1;min-width:200px;">'
            . '<select class="field" name="work_mode" style="width:auto;min-width:140px;">'
            . '<option value="">All Work Modes</option>'
            . '<option value="remote"' . ($workMode === 'remote' ? ' selected' : '') . '>Remote</option>'
            . '<option value="hybrid"' . ($workMode === 'hybrid' ? ' selected' : '') . '>Hybrid</option>'
            . '<option value="onsite"' . ($workMode === 'onsite' ? ' selected' : '') . '>On-site</option>'
            . '</select>'
            . '<button class="btn btn-primary" type="submit">Search Jobs</button>'
            . '</form></div>';

        if ($user) {
            $h .= '<div class="card" style="padding:20px;margin-bottom:20px;">'
                . '<h2 style="margin:0 0 12px;font-size:18px;">Post a Job Opening</h2>'
                . '<form method="post" action="/jobs" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">'
                . '<input type="hidden" name="csrf_token" value="' . Security::e(Security::csrfToken()) . '">'
                . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Job Title</label><input class="field" name="title" required maxlength="140" placeholder="Senior PHP Engineer"></div>'
                . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Company Name</label><input class="field" name="company_name" required maxlength="120" placeholder="Alo Tech"></div>'
                . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Location</label><input class="field" name="location" value="Remote" maxlength="120"></div>'
                . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Work Mode</label><select class="field" name="work_mode"><option value="remote">Remote</option><option value="hybrid">Hybrid</option><option value="onsite">On-site</option></select></div>'
                . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Type</label><select class="field" name="employment_type"><option value="full_time">Full-time</option><option value="part_time">Part-time</option><option value="contract">Contract</option><option value="internship">Internship</option></select></div>'
                . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Currency</label><select class="field" name="currency"><option value="USD">USD</option><option value="BDT">BDT</option><option value="EUR">EUR</option><option value="GBP">GBP</option></select></div>'
                . '<div style="grid-column:1 / -1;"><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Description</label><textarea class="field" name="description" rows="2" placeholder="Role overview and responsibilities..."></textarea></div>'
                . '<div style="grid-column:1 / -1;"><button class="btn btn-primary" type="submit">Publish Job</button></div>'
                . '</form></div>';
        }

        if ($employerJobs) {
            $h .= '<div class="card" style="padding:20px;margin-bottom:20px;"><h2 style="margin:0 0 12px;font-size:18px;">Your Posted Jobs</h2><div style="display:flex;flex-direction:column;gap:10px;">';
            foreach ($employerJobs as $ej) {
                $h .= '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding:10px 12px;border:1px solid #e4e4e7;border-radius:10px;">'
                    . '<div><strong>' . Security::e((string)$ej['title']) . '</strong> <span style="color:#52525b;font-size:13px;">(' . Security::e((string)$ej['status']) . ' · ' . (int)$ej['application_count'] . ' applicants)</span></div>'
                    . '<div style="display:flex;gap:8px;"><a class="btn btn-secondary" href="/jobs/' . Security::e((string)$ej['slug']) . '">View</a>'
                    . '<a class="btn btn-primary" href="/jobs/' . Security::e((string)$ej['slug']) . '/applicants">Manage Applicants</a></div>'
                    . '</div>';
            }
            $h .= '</div></div>';
        }

        $h .= '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;">';
        if (!$jobs) {
            $h .= '<div class="card" style="padding:24px;grid-column:1 / -1;"><p style="margin:0;color:#52525b;">No open job postings matched your filter.</p></div>';
        }
        foreach ($jobs as $j) {
            $sal = self::fmtSalary(isset($j['salary_min_cents']) ? (int)$j['salary_min_cents'] : null, isset($j['salary_max_cents']) ? (int)$j['salary_max_cents'] : null, (string)$j['currency']);
            $h .= '<div class="card" style="padding:18px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">'
                . '<div><div style="font-size:12px;font-weight:700;color:#E72B83;text-transform:uppercase;">' . Security::e((string)$j['work_mode']) . ' · ' . Security::e(str_replace('_', ' ', (string)$j['employment_type'])) . '</div>'
                . '<h3 style="margin:4px 0 4px;font-size:18px;">' . Security::e((string)$j['title']) . '</h3>'
                . '<div style="font-size:14px;font-weight:600;">' . Security::e((string)$j['company_name']) . ' · ' . Security::e((string)$j['location']) . '</div>'
                . '<p style="margin:8px 0 0;color:#52525b;font-size:13px;">' . Security::e(mb_substr((string)$j['description'], 0, 140)) . '</p></div>'
                . '<div style="display:flex;justify-content:space-between;align-items:center;padding-top:8px;border-top:1px solid #f4f4f5;">'
                . '<span style="font-size:13px;font-weight:700;">' . Security::e($sal) . '</span>'
                . '<a class="btn btn-primary" href="/jobs/' . Security::e((string)$j['slug']) . '">View Role</a>'
                . '</div></div>';
        }
        $h .= '</div>';

        if ($savedJobs) {
            $h .= '<div class="card" style="padding:20px;margin-top:20px;"><h2 style="margin:0 0 10px;font-size:18px;">Saved Jobs</h2><div style="display:flex;flex-wrap:wrap;gap:10px;">';
            foreach ($savedJobs as $sj) {
                $h .= '<a class="btn btn-secondary" href="/jobs/' . Security::e((string)$sj['slug']) . '">' . Security::e((string)$sj['title']) . ' — ' . Security::e((string)$sj['company_name']) . '</a>';
            }
            $h .= '</div></div>';
        }
        return $h;
    }

    public static function detail(array $job, ?array $user, ?string $flash = null, ?string $error = null): string
    {
        $isOwner = $user && (int)$user['user_id'] === (int)$job['employer_user_id'];
        $sal = self::fmtSalary(isset($job['salary_min_cents']) ? (int)$job['salary_min_cents'] : null, isset($job['salary_max_cents']) ? (int)$job['salary_max_cents'] : null, (string)$job['currency']);

        $h = '<div class="card" style="padding:24px;margin-bottom:20px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;">'
            . '<div><div style="font-size:12px;font-weight:700;color:#E72B83;text-transform:uppercase;">' . Security::e((string)$job['work_mode']) . ' · ' . Security::e(str_replace('_', ' ', (string)$job['employment_type'])) . '</div>'
            . '<h1 style="margin:4px 0 6px;font-size:26px;">' . Security::e((string)$job['title']) . '</h1>'
            . '<div style="font-size:15px;font-weight:600;">' . Security::e((string)$job['company_name']) . ' · ' . Security::e((string)$job['location']) . ' · ' . Security::e($sal) . '</div></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;">'
            . '<a class="btn btn-secondary" href="/jobs">All Jobs</a>';

        if ($user && !$isOwner) {
            $h .= '<form method="post" action="/jobs/' . Security::e((string)$job['slug']) . '/save" style="margin:0;">'
                . '<input type="hidden" name="csrf_token" value="' . Security::e(Security::csrfToken()) . '">'
                . '<button class="btn btn-secondary" type="submit">' . ($job['is_saved'] ? 'Saved ✓' : 'Save Job') . '</button></form>';
        }
        if ($isOwner) {
            $h .= '<a class="btn btn-primary" href="/jobs/' . Security::e((string)$job['slug']) . '/applicants">Manage Applicants</a>';
        }
        $h .= '</div></div>'
            . ($flash ? '<div class="alert alert-success" style="margin-top:14px;">' . Security::e($flash) . '</div>' : '')
            . ($error ? '<div class="alert alert-danger" style="margin-top:14px;">' . Security::e($error) . '</div>' : '')
            . '<div style="margin-top:18px;"><h3 style="margin:0 0 6px;font-size:16px;">Role Description</h3><p style="margin:0;white-space:pre-line;color:#27272a;">' . Security::e((string)$job['description'] ?: 'No description provided.') . '</p></div>';

        if ((string)$job['requirements'] !== '') {
            $h .= '<div style="margin-top:16px;"><h3 style="margin:0 0 6px;font-size:16px;">Requirements</h3><p style="margin:0;white-space:pre-line;color:#27272a;">' . Security::e((string)$job['requirements']) . '</p></div>';
        }
        $h .= '</div>';

        if ($user && !$isOwner) {
            if (!empty($job['my_application'])) {
                $app = $job['my_application'];
                $h .= '<div class="card" style="padding:20px;"><h2 style="margin:0 0 8px;font-size:18px;">Your Application</h2>'
                    . '<p style="margin:0 0 10px;">Status: <strong>' . Security::e((string)$app['status']) . '</strong></p>'
                    . '<a class="btn btn-secondary" href="/applications">View All My Applications</a></div>';
            } else {
                $h .= '<div class="card" style="padding:20px;"><h2 style="margin:0 0 12px;font-size:18px;">Apply for this Role</h2>'
                    . '<form method="post" action="/jobs/' . Security::e((string)$job['slug']) . '/apply" style="display:flex;flex-direction:column;gap:12px;">'
                    . '<input type="hidden" name="csrf_token" value="' . Security::e(Security::csrfToken()) . '">'
                    . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Portfolio / Resume URL (optional)</label><input class="field" name="portfolio_url" type="url" placeholder="https://example.com/resume.pdf"></div>'
                    . '<div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Cover Note</label><textarea class="field" name="cover_note" rows="3" required placeholder="Why you are a great fit..."></textarea></div>'
                    . '<div><button class="btn btn-primary" type="submit">Submit Application</button></div>'
                    . '</form></div>';
            }
        } elseif (!$user) {
            $h .= '<div class="card" style="padding:20px;"><a class="btn btn-primary" href="/login">Sign In to Apply</a></div>';
        }
        return $h;
    }

    public static function employerDashboard(array $dash, ?string $flash = null): string
    {
        $job = $dash['job'];
        $m = $dash['metrics'];
        $h = '<div class="card" style="padding:24px;margin-bottom:20px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">'
            . '<div><h1 style="margin:0 0 4px;font-size:24px;">Applicants: ' . Security::e((string)$job['title']) . '</h1>'
            . '<p style="margin:0;color:#52525b;">Total Applications: <strong>' . (int)$m['total_applications'] . '</strong> · Shortlisted/Beyond: <strong>' . (int)$m['shortlisted_or_beyond'] . '</strong></p></div>'
            . '<a class="btn btn-secondary" href="/jobs/' . Security::e((string)$job['slug']) . '">Back to Job</a>'
            . '</div>'
            . ($flash ? '<div class="alert alert-success" style="margin-top:12px;">' . Security::e($flash) . '</div>' : '')
            . '</div>';

        $h .= '<div style="display:flex;flex-direction:column;gap:12px;">';
        if (!$dash['applications']) {
            $h .= '<div class="card" style="padding:20px;"><p style="margin:0;color:#52525b;">No applications received yet.</p></div>';
        }
        foreach ($dash['applications'] as $app) {
            $h .= '<div class="card" style="padding:18px;">'
                . '<div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">'
                . '<div><strong>' . Security::e((string)$app['applicant_name']) . '</strong> <span style="color:#52525b;font-size:13px;">(@' . Security::e((string)($app['applicant_username'] ?? 'user')) . ')</span>'
                . '<div style="font-size:13px;margin-top:4px;">Status: <strong style="color:#E72B83;">' . Security::e((string)$app['status']) . '</strong></div>'
                . '<p style="margin:8px 0 0;color:#27272a;font-size:14px;">' . Security::e((string)$app['cover_note']) . '</p>'
                . ((string)$app['portfolio_url'] !== '' ? '<div style="margin-top:6px;"><a href="' . Security::e((string)$app['portfolio_url']) . '" target="_blank" rel="noopener noreferrer">View Portfolio / Resume</a></div>' : '')
                . '</div>'
                . '<form method="post" action="/jobs/' . Security::e((string)$job['slug']) . '/applicants" style="display:flex;gap:8px;align-items:center;">'
                . '<input type="hidden" name="csrf_token" value="' . Security::e(Security::csrfToken()) . '">'
                . '<input type="hidden" name="application_id" value="' . (int)$app['id'] . '">'
                . '<select class="field" name="status" style="width:auto;">'
                . '<option value="submitted"' . ($app['status'] === 'submitted' ? ' selected' : '') . '>Submitted</option>'
                . '<option value="shortlisted"' . ($app['status'] === 'shortlisted' ? ' selected' : '') . '>Shortlisted</option>'
                . '<option value="interview"' . ($app['status'] === 'interview' ? ' selected' : '') . '>Interview</option>'
                . '<option value="offered"' . ($app['status'] === 'offered' ? ' selected' : '') . '>Offered</option>'
                . '<option value="rejected"' . ($app['status'] === 'rejected' ? ' selected' : '') . '>Rejected</option>'
                . '</select>'
                . '<button class="btn btn-primary" type="submit">Update</button>'
                . '</form></div></div>';
        }
        $h .= '</div>';
        return $h;
    }

    public static function myApplications(array $apps, ?string $flash = null): string
    {
        $h = '<div class="card" style="padding:24px;margin-bottom:20px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">'
            . '<h1 style="margin:0;font-size:24px;">My Job Applications</h1>'
            . '<a class="btn btn-secondary" href="/jobs">Browse Jobs</a>'
            . '</div>'
            . ($flash ? '<div class="alert alert-success" style="margin-top:12px;">' . Security::e($flash) . '</div>' : '')
            . '</div><div style="display:flex;flex-direction:column;gap:12px;">';

        if (!$apps) {
            $h .= '<div class="card" style="padding:20px;"><p style="margin:0;color:#52525b;">You have not applied to any jobs yet.</p></div>';
        }
        foreach ($apps as $a) {
            $h .= '<div class="card" style="padding:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">'
                . '<div><a href="/jobs/' . Security::e((string)$a['job_slug']) . '" style="font-weight:700;font-size:17px;">' . Security::e((string)$a['job_title']) . '</a>'
                . '<div style="font-size:13px;color:#52525b;">' . Security::e((string)$a['company_name']) . ' · ' . Security::e((string)$a['location']) . ' · Status: <strong style="color:#E72B83;">' . Security::e((string)$a['status']) . '</strong></div></div>'
                . (!in_array((string)$a['status'], ['withdrawn', 'offered', 'rejected'], true)
                    ? '<form method="post" action="/applications" style="margin:0;">' . '<input type="hidden" name="csrf_token" value="' . Security::e(Security::csrfToken()) . '">' . '<input type="hidden" name="withdraw_id" value="' . (int)$a['id'] . '"><button class="btn btn-secondary" type="submit">Withdraw</button></form>'
                    : '')
                . '</div>';
        }
        $h .= '</div>';
        return $h;
    }
}
