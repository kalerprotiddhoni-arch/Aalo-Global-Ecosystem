<?php
declare(strict_types=1);

namespace App\Admin;

use App\Support\Security;

final class AdminPhase03Views
{
    public static function renderStorageSettings(array $providers, array $health, array $jobs, array $auditEvents, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $s3 = null;
        $activeKey = 'local';
        foreach ($providers as $p) {
            if ($p['provider_key'] === 's3_compatible') {
                $s3 = $p;
            }
            if ((int) $p['is_default'] === 1) {
                $activeKey = (string) $p['provider_key'];
            }
        }

        $flashHtml = $flash ? '<div class="card" style="border-color:var(--accent);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $jobRows = '';
        foreach ($jobs as $j) {
            $jobRows .= '<tr><td>#' . (int) $j['id'] . '</td><td>' . Security::e((string) $j['status']) . '</td><td>'
                . (int) $j['completed_items'] . '/' . (int) $j['total_items'] . '</td><td>' . (int) $j['failed_items'] . '</td><td>' . Security::e((string) $j['created_at']) . '</td></tr>';
        }
        if ($jobRows === '') {
            $jobRows = '<tr><td colspan="5" class="muted">No migration jobs yet.</td></tr>';
        }

        $auditRows = '';
        foreach ($auditEvents as $a) {
            $auditRows .= '<tr><td>' . Security::e((string) $a['event_type']) . '</td><td><code>' . Security::e((string) $a['details_json']) . '</code></td><td>' . Security::e((string) $a['created_at']) . '</td></tr>';
        }

        return '<div class="container" style="max-width:1100px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:10px;">'
            . '<div><h1 style="margin:0;">Storage & Cloud Object Settings</h1><p class="muted" style="margin:4px 0 0;">Active Default Provider: <strong>' . Security::e($activeKey) . '</strong></p></div>'
            . '<div style="display:flex;gap:8px;"><a class="btn" href="/admin">Admin Home</a><a class="btn" href="/admin/media">Media Manager</a><a class="btn" href="/admin/copyright">Copyright Center</a></div>'
            . '</div>'
            . $flashHtml
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:16px;">'
            . '<div class="card"><div class="muted">Local Objects</div><div style="font-size:1.5rem;font-weight:700;">' . (int) $health['local_objects'] . '</div></div>'
            . '<div class="card"><div class="muted">Cloud Objects</div><div style="font-size:1.5rem;font-weight:700;">' . (int) $health['cloud_objects'] . '</div></div>'
            . '<div class="card"><div class="muted">S3 Test Status</div><div style="font-size:1.2rem;font-weight:700;">' . Security::e((string) ($s3['last_test_status'] ?? 'not_tested')) . '</div></div>'
            . '</div>'
            . '<div class="card" style="margin-bottom:16px;">'
            . '<h3 style="margin-top:0;">S3-Compatible Object Storage Configuration</h3>'
            . '<p class="muted" style="font-size:.85rem;">Credentials are encrypted at rest with AES-256-GCM. Connection test must pass before switching default upload destination.</p>'
            . '<form method="POST" action="/admin/settings/storage" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<input type="hidden" name="action" value="save_s3">'
            . '<div><label class="form-label">Endpoint URL</label><input class="form-input" name="endpoint" value="' . Security::e((string) ($s3['endpoint'] ?? '')) . '" placeholder="https://s3.us-east-1.amazonaws.com"></div>'
            . '<div><label class="form-label">Region</label><input class="form-input" name="region" value="' . Security::e((string) ($s3['region'] ?? 'us-east-1')) . '"></div>'
            . '<div><label class="form-label">Bucket</label><input class="form-input" name="bucket" value="' . Security::e((string) ($s3['bucket'] ?? '')) . '"></div>'
            . '<div><label class="form-label">Access Key (leave blank to keep)</label><input class="form-input" name="access_key" type="password" autocomplete="off"></div>'
            . '<div><label class="form-label">Secret Key (leave blank to keep)</label><input class="form-input" name="secret_key" type="password" autocomplete="off"></div>'
            . '<div style="display:flex;align-items:end;gap:8px;"><button class="btn btn-primary" type="submit">Save S3 Config</button></div>'
            . '</form>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid var(--border);">'
            . '<form method="POST" action="/admin/settings/storage"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="test_s3"><button class="btn" type="submit">Test S3 Connection</button></form>'
            . '<form method="POST" action="/admin/settings/storage"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="set_default"><input type="hidden" name="provider_key" value="local"><button class="btn" type="submit">Set Default: Local</button></form>'
            . '<form method="POST" action="/admin/settings/storage"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="set_default"><input type="hidden" name="provider_key" value="s3_compatible"><button class="btn" type="submit">Set Default: S3-Compatible</button></form>'
            . '</div></div>'
            . '<div class="card" style="margin-bottom:16px;"><h3 style="margin-top:0;">Migration Jobs</h3><table class="table"><thead><tr><th>ID</th><th>Status</th><th>Progress</th><th>Failed</th><th>Created</th></tr></thead><tbody>' . $jobRows . '</tbody></table></div>'
            . '<div class="card"><h3 style="margin-top:0;">Storage Audit Trail</h3><table class="table"><thead><tr><th>Event</th><th>Details</th><th>Time</th></tr></thead><tbody>' . $auditRows . '</tbody></table></div>'
            . '</div>';
    }

    public static function renderMediaManager(array $objects, array $jobs, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--accent);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $objRows = '';
        foreach ($objects as $o) {
            $objRows .= '<tr><td>#' . (int) $o['id'] . '</td><td>' . Security::e((string) $o['media_type']) . '</td><td>' . Security::e((string) $o['mime_type']) . '</td><td>'
                . number_format((int) $o['original_size']) . ' B</td><td>' . Security::e((string) $o['storage_provider']) . '</td><td>'
                . Security::e((string) $o['processing_status']) . '</td><td>' . Security::e((string) $o['copyright_status']) . '</td></tr>';
        }
        if ($objRows === '') {
            $objRows = '<tr><td colspan="7" class="muted">No media objects uploaded yet.</td></tr>';
        }

        $jobRows = '';
        foreach ($jobs as $j) {
            $retryBtn = $j['status'] === 'dead_letter' || $j['status'] === 'failed'
                ? '<form method="POST" action="/admin/media" style="display:inline;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="retry_job"><input type="hidden" name="job_id" value="' . (int) $j['id'] . '"><button class="btn" type="submit">Retry</button></form>'
                : '';
            $jobRows .= '<tr><td>#' . (int) $j['id'] . '</td><td>Media #' . (int) $j['media_object_id'] . '</td><td>' . Security::e((string) $j['job_type']) . '</td><td>' . Security::e((string) $j['status']) . '</td><td>' . (int) $j['attempts'] . '/' . (int) $j['max_attempts'] . '</td><td>' . $retryBtn . '</td></tr>';
        }
        if ($jobRows === '') {
            $jobRows = '<tr><td colspan="6" class="muted">No processing jobs queued.</td></tr>';
        }

        return '<div class="container" style="max-width:1120px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:10px;">'
            . '<h1 style="margin:0;">Admin Media & Queue Management</h1>'
            . '<div style="display:flex;gap:8px;"><a class="btn" href="/admin">Admin Home</a><a class="btn" href="/admin/settings/storage">Storage Settings</a><a class="btn" href="/admin/copyright">Copyright Center</a></div>'
            . '</div>'
            . $flashHtml
            . '<div class="card" style="margin-bottom:16px;"><h3 style="margin-top:0;">Media Objects</h3><table class="table"><thead><tr><th>ID</th><th>Type</th><th>MIME</th><th>Size</th><th>Storage</th><th>Processing</th><th>Copyright</th></tr></thead><tbody>' . $objRows . '</tbody></table></div>'
            . '<div class="card"><h3 style="margin-top:0;">Processing Queue & Dead-Letter Jobs</h3><table class="table"><thead><tr><th>Job</th><th>Media</th><th>Type</th><th>Status</th><th>Attempts</th><th>Action</th></tr></thead><tbody>' . $jobRows . '</tbody></table></div>'
            . '</div>';
    }

    public static function renderCopyrightCenter(array $reports, string $search, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--accent);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $rows = '';
        foreach ($reports as $r) {
            $rid = (int) $r['id'];
            $rows .= '<tr><td>#' . $rid . '</td><td>Media #' . (int) ($r['media_object_id'] ?? 0) . '</td><td>' . Security::e((string) $r['claim_type']) . '</td><td>'
                . Security::e((string) $r['status']) . '</td><td>' . Security::e(mb_substr((string) $r['evidence_text'], 0, 80)) . '</td>'
                . '<td><form method="POST" action="/admin/copyright" style="display:flex;gap:6px;">'
                . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="report_id" value="' . $rid . '">'
                . '<button class="btn" name="decision" value="approved" type="submit">Approve</button>'
                . '<button class="btn" name="decision" value="rejected" type="submit">Reject</button>'
                . '</form></td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="6" class="muted">No copyright reports found.</td></tr>';
        }

        return '<div class="container" style="max-width:1120px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:10px;">'
            . '<h1 style="margin:0;">Copyright & Duplicate Content Center</h1>'
            . '<div style="display:flex;gap:8px;"><a class="btn" href="/admin">Admin Home</a><a class="btn" href="/admin/settings/storage">Storage Settings</a><a class="btn" href="/admin/media">Media Manager</a></div>'
            . '</div>'
            . $flashHtml
            . '<form method="GET" action="/admin/copyright" class="card" style="display:flex;gap:8px;margin-bottom:16px;">'
            . '<input class="form-input" name="q" value="' . Security::e($search) . '" placeholder="Filter by claim type, status, or evidence..." style="flex:1;">'
            . '<button class="btn btn-primary" type="submit">Filter</button></form>'
            . '<div class="card"><table class="table"><thead><tr><th>ID</th><th>Media</th><th>Claim</th><th>Status</th><th>Evidence</th><th>Action</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            . '</div>';
    }
}
