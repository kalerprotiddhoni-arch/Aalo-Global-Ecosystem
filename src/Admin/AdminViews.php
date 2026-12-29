<?php
declare(strict_types=1);

namespace App\Admin;

use App\Support\Security;

/**
 * Renders the granular RBAC Admin Console (/admin).
 */
final class AdminViews
{
    public static function dashboard(array $adminCtx, array $metrics, array $users, array $cases, array $incidents, array $auditLogs, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $metricCards = '';
        $labels = [
            'total_users' => 'Total Users',
            'active_users' => 'Active Users',
            'pending_contact_verifications' => 'Pending Contact Verifications',
            'pending_identity_reviews' => 'Pending Identity Reviews',
            'approved_verifications' => 'Approved Verifications',
            'rejected_applications' => 'Rejected Applications',
            'suspicious_login_alerts' => 'Security Alerts',
            'account_recovery_requests' => 'Recovery Requests',
            'account_deletion_requests' => 'Deletion Requests',
        ];
        foreach ($labels as $k => $lbl) {
            $metricCards .= '<div class="card" style="padding:16px;"><div class="text-secondary">' . Security::e($lbl) . '</div><div style="font-size:26px;font-weight:700;margin-top:4px;">' . (int)($metrics[$k] ?? 0) . '</div></div>';
        }

        $userRows = '';
        foreach ($users as $u) {
            $isSusp = $u['status'] === 'suspended';
            $btn = AdminService::hasPermission($adminCtx, 'users.suspend')
                ? '<form method="post" action="/admin" style="margin:0;display:inline;">
                     <input type="hidden" name="csrf_token" value="' . $csrf . '">
                     <input type="hidden" name="action" value="' . ($isSusp ? 'restore_user' : 'suspend_user') . '">
                     <input type="hidden" name="target_user_id" value="' . (int)$u['id'] . '">
                     <button class="btn ' . ($isSusp ? 'btn-primary' : 'btn-danger') . '" type="submit" style="height:32px;padding:0 10px;font-size:12.5px;">' . ($isSusp ? 'Restore' : 'Suspend') . '</button>
                   </form>'
                : '';
            $userRows .= '<tr>
              <td>' . Security::e((string)($u['display_name'] ?? '')) . '<br><span class="text-secondary">@' . Security::e((string)($u['username'] ?? 'none')) . '</span></td>
              <td><span class="badge badge-info">' . Security::e((string)$u['status']) . '</span></td>
              <td>' . (!empty($u['identity_verified_badge']) ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-warning">Unverified</span>') . '</td>
              <td>' . $btn . '</td>
            </tr>';
        }

        $caseRows = '';
        foreach ($cases as $c) {
            $docsLinks = '';
            if (AdminService::hasPermission($adminCtx, 'verification.docs.read')) {
                foreach ($c['documents'] ?? [] as $d) {
                    $docsLinks .= '<a href="/admin/docs/' . (int)$d['id'] . '" style="margin-right:8px;font-size:12.5px;">' . Security::e((string)$d['doc_role']) . '</a>';
                }
            }
            $actions = AdminService::hasPermission($adminCtx, 'verification.review')
                ? '<form method="post" action="/admin" style="display:flex;gap:6px;flex-wrap:wrap;margin:0;">
                     <input type="hidden" name="csrf_token" value="' . $csrf . '">
                     <input type="hidden" name="action" value="review_case">
                     <input type="hidden" name="case_id" value="' . (int)$c['id'] . '">
                     <button class="btn btn-primary" name="decision" value="approved" type="submit" style="height:32px;padding:0 10px;font-size:12.5px;">Approve</button>
                     <button class="btn btn-secondary" name="decision" value="additional_information_required" type="submit" style="height:32px;padding:0 10px;font-size:12.5px;">More Info</button>
                     <button class="btn btn-danger" name="decision" value="rejected" type="submit" style="height:32px;padding:0 10px;font-size:12.5px;">Reject</button>
                   </form>'
                : '';
            $caseRows .= '<tr>
              <td>#' . (int)$c['id'] . ' ' . Security::e((string)($c['display_name'] ?? '')) . '</td>
              <td>' . Security::e((string)$c['country_code']) . ' / ' . Security::e((string)$c['document_type']) . '</td>
              <td><span class="badge badge-info">' . Security::e((string)$c['status']) . '</span></td>
              <td>' . ($docsLinks !== '' ? $docsLinks : '<span class="text-secondary">Restricted</span>') . '</td>
              <td>' . $actions . '</td>
            </tr>';
        }

        $auditRows = '';
        foreach ($auditLogs as $l) {
            $auditRows .= '<tr><td>' . Security::e((string)$l['role_key']) . '</td><td>' . Security::e((string)$l['action']) . '</td><td>' . Security::e((string)$l['target_type']) . ':' . Security::e((string)$l['target_id']) . '</td><td>' . Security::e((string)$l['created_at']) . '</td></tr>';
        }

        return '<div class="container" style="padding:28px 20px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
            <div>
              <h1 class="h1" style="margin-bottom:4px;">Administration Console</h1>
              <p class="text-secondary" style="margin:0;">Role: <strong>' . Security::e((string)$adminCtx['role_name']) . '</strong></p>
            </div>
          </div>
          ' . $errHtml . $okHtml . '
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin-bottom:24px;">' . $metricCards . '</div>

          <section class="card" style="margin-bottom:20px;">
            <h2 class="h2">User Directory</h2>
            <div class="table-wrap"><table class="table"><thead><tr><th>User</th><th>Status</th><th>Identity</th><th>Actions</th></tr></thead><tbody>' .
            ($userRows !== '' ? $userRows : '<tr><td colspan="4" class="text-secondary">No users or insufficient permission.</td></tr>') .
            '</tbody></table></div>
          </section>

          <section class="card" style="margin-bottom:20px;">
            <h2 class="h2">Identity Verification Queue</h2>
            <div class="table-wrap"><table class="table"><thead><tr><th>Case</th><th>Document</th><th>Status</th><th>Private Docs</th><th>Review</th></tr></thead><tbody>' .
            ($caseRows !== '' ? $caseRows : '<tr><td colspan="5" class="text-secondary">No cases or insufficient permission.</td></tr>') .
            '</tbody></table></div>
          </section>

          <section class="card">
            <h2 class="h2">Admin Audit Logs</h2>
            <div class="table-wrap"><table class="table"><thead><tr><th>Role</th><th>Action</th><th>Target</th><th>Time</th></tr></thead><tbody>' .
            ($auditRows !== '' ? $auditRows : '<tr><td colspan="4" class="text-secondary">No audit logs or insufficient permission.</td></tr>') .
            '</tbody></table></div>
          </section>
        </div>';
    }
}
