<?php
declare(strict_types=1);

namespace App\Security;

use App\Profile\ProfileViews;
use App\Support\Security;

/**
 * Renders Session & Device Management (/settings/sessions) and Account Recovery (/account/recovery).
 */
final class SessionRecoveryViews
{
    public static function sessionsPage(array $sessions, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $rows = '';
        foreach ($sessions as $s) {
            $curBadge = !empty($s['is_current']) ? ' <span class="badge badge-success">Current Session</span>' : '';
            $actions = '<form method="post" action="/settings/sessions" style="display:inline;margin-right:6px;">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="revoke_one">
                <input type="hidden" name="session_id" value="' . (int)$s['id'] . '">
                <button class="btn btn-secondary" type="submit" style="height:34px;padding:0 12px;font-size:13px;">Log Out</button>
              </form>
              <form method="post" action="/settings/sessions" style="display:inline;">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="report_suspicious">
                <input type="hidden" name="session_id" value="' . (int)$s['id'] . '">
                <button class="btn btn-danger" type="submit" style="height:34px;padding:0 12px;font-size:13px;">Report</button>
              </form>';

            $rows .= '<tr>
              <td><strong>' . Security::e(ucfirst((string)$s['device_type'])) . '</strong> &middot; ' . Security::e((string)$s['browser']) . ' / ' . Security::e((string)$s['os']) . $curBadge . '</td>
              <td>' . Security::e((string)($s['approximate_location'] ?? 'Approximate region unavailable')) . '</td>
              <td>' . Security::e((string)$s['last_active_at']) . '</td>
              <td>' . Security::e((string)$s['login_time']) . '</td>
              <td>' . $actions . '</td>
            </tr>';
        }

        return '<div class="app-shell">' . ProfileViews::sidebar('sessions') . '<section class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
            <div>
              <h1 class="h1" style="margin-bottom:4px;">Active Sessions &amp; Devices</h1>
              <p class="text-secondary" style="margin:0;">Revoking a session immediately terminates its authorization.</p>
            </div>
            <form method="post" action="/settings/sessions" style="margin:0;">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="revoke_others">
              <button class="btn btn-secondary" type="submit">Log Out All Other Devices</button>
            </form>
          </div>
          ' . $errHtml . $okHtml . '
          <div class="table-wrap"><table class="table">
            <thead><tr><th>Device</th><th>Approx. Location</th><th>Last Active</th><th>Login Time</th><th>Actions</th></tr></thead>
            <tbody>' . ($rows !== '' ? $rows : '<tr><td colspan="5" class="text-secondary">No active sessions.</td></tr>') . '</tbody>
          </table></div>
        </section></div>';
    }

    public static function accountRecovery(?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        return '<div class="auth-wrap"><section class="auth-card" style="max-width:540px;">
          <h1 class="h1">Account Recovery</h1>
          <p class="text-secondary" style="margin-bottom:18px;">Recover access using a verified contact, recovery code, or password reset. Support staff will never ask for your password or OTP.</p>
          ' . $errHtml . $okHtml . '
          <form method="post" action="/account/recovery">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-group"><label class="form-label" for="identifier">Email or Phone Number</label><input class="form-input" id="identifier" name="identifier" required></div>
            <div class="form-group"><label class="form-label" for="recovery_code">One-Time Recovery Code</label><input class="form-input" id="recovery_code" name="recovery_code" required placeholder="XXXX-XXXX"></div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="new_password">New Password (min 12 chars)</label><input class="form-input" id="new_password" name="new_password" type="password" required minlength="12"></div>
              <div class="form-group"><label class="form-label" for="confirm_password">Confirm Password</label><input class="form-input" id="confirm_password" name="confirm_password" type="password" required minlength="12"></div>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Recover Account</button>
          </form>
          <p class="text-secondary" style="margin-top:14px;text-align:center;">Prefer email/phone link? <a href="/forgot-password">Use Forgot Password</a></p>
        </section></div>';
    }
}
