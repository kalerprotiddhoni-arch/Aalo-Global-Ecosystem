<?php
declare(strict_types=1);

namespace App\Account;

use App\Profile\ProfileViews;
use App\Support\Security;

/**
 * Renders Data & Privacy Rights (/settings/data-privacy) and Notification Preferences (/settings/notifications).
 */
final class AccountViews
{
    public static function dataPrivacy(array $overview, ?string $downloadUrl = null, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';
        $dlHtml = $downloadUrl ? '<div class="alert alert-success">Export ready: <a href="' . Security::e($downloadUrl) . '"><strong>Download JSON Archive</strong></a> (valid 24 hours).</div>' : '';

        return '<div class="app-shell">' . ProfileViews::sidebar('data_privacy') . '<div style="display:flex;flex-direction:column;gap:20px;">
          <section class="card">
            <h1 class="h1">Data &amp; Privacy Rights</h1>
            <p class="text-secondary" style="margin-bottom:16px;">Export your eligible personal data, temporarily deactivate your account, or request permanent deletion.</p>
            ' . $errHtml . $okHtml . $dlHtml . '
            <h2 class="h2">A. Download My Data</h2>
            <p class="text-secondary">Includes profile, contacts, privacy settings, and security activity summary. Excludes passwords, 2FA secrets, recovery codes, and raw identity documents.</p>
            <form method="post" action="/settings/data-privacy">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="export">
              <button class="btn btn-primary" type="submit">Request Data Export</button>
            </form>
          </section>

          <section class="card">
            <h2 class="h2">B. Deactivate Account</h2>
            <p class="text-secondary">Temporarily hides your profile and signs out active sessions. Signing back in reactivates your account.</p>
            <form method="post" action="/settings/data-privacy" style="display:flex;gap:8px;flex-wrap:wrap;">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="deactivate">
              <input class="form-input" type="password" name="current_password" required placeholder="Current password" style="max-width:260px;">
              <button class="btn btn-secondary" type="submit">Deactivate Account</button>
            </form>
          </section>

          <section class="card">
            <h2 class="h2">C. Delete Account</h2>
            <p class="text-secondary">Your account enters a 14-day grace period before eligible personal data is permanently removed or anonymized. Existing backups expire under our retention policy.</p>
            <form method="post" action="/settings/data-privacy">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="delete">
              <div class="form-group"><label class="form-label" for="del_pw">Current Password</label><input class="form-input" id="del_pw" type="password" name="current_password" required style="max-width:320px;"></div>
              <label class="checkbox-row"><input type="checkbox" name="confirm_delete" value="1" required><span>I understand the consequences and confirm account deletion.</span></label>
              <button class="btn btn-danger" type="submit">Delete Account</button>
            </form>
          </section>
        </div></div>';
    }

    public static function notifications(array $dash, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $p = $dash['preferences'];
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $chk = static fn(string $name, string $label, bool $checked, bool $locked = false): string =>
            '<label class="checkbox-row"><input type="checkbox" name="' . $name . '" value="1"' . ($checked ? ' checked' : '') . ($locked ? ' disabled' : '') . '><span>' . Security::e($label) . ($locked ? ' (Protected)' : '') . '</span></label>';

        $nRows = '';
        foreach ($dash['notifications'] as $n) {
            $nRows .= '<tr>
              <td><span class="badge badge-info">' . Security::e((string)$n['category']) . '</span></td>
              <td><strong>' . Security::e((string)$n['title']) . '</strong><br><span class="text-secondary">' . Security::e((string)$n['message']) . '</span></td>
              <td>' . Security::e((string)$n['created_at']) . '</td>
            </tr>';
        }

        return '<div class="app-shell">' . ProfileViews::sidebar('notifications') . '<div style="display:flex;flex-direction:column;gap:20px;">
          <section class="card">
            <h1 class="h1">Notification Preferences</h1>
            ' . $okHtml . '
            <form method="post" action="/settings/notifications">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <div class="form-row-2">
                <div>
                  <h2 class="h3">In-App &amp; Email</h2>
                  ' . $chk('account_in_app', 'Account Notifications (In-App)', !empty($p['account_in_app'])) . '
                  ' . $chk('account_email', 'Account Notifications (Email)', !empty($p['account_email'])) . '
                  ' . $chk('security_in_app', 'Security Alerts (In-App)', true, true) . '
                  ' . $chk('security_email', 'Security Alerts (Email)', !empty($p['security_email'])) . '
                  ' . $chk('verification_in_app', 'Verification Updates (In-App)', !empty($p['verification_in_app'])) . '
                  ' . $chk('verification_email', 'Verification Updates (Email)', !empty($p['verification_email'])) . '
                </div>
                <div>
                  <h2 class="h3">Optional &amp; SMS</h2>
                  ' . $chk('product_updates_in_app', 'Product Updates (In-App)', !empty($p['product_updates_in_app'])) . '
                  ' . $chk('product_updates_email', 'Product Updates (Email)', !empty($p['product_updates_email'])) . '
                  ' . $chk('announcements_in_app', 'Platform Announcements (In-App)', !empty($p['announcements_in_app'])) . '
                  ' . $chk('announcements_email', 'Platform Announcements (Email)', !empty($p['announcements_email'])) . '
                  ' . $chk('sms_enabled', 'SMS Notifications', !empty($p['sms_enabled'])) . '
                </div>
              </div>
              <button class="btn btn-primary" type="submit" style="margin-top:8px;">Save Preferences</button>
            </form>
          </section>
          <section class="card">
            <h2 class="h2">Recent Notifications</h2>
            <div class="table-wrap"><table class="table"><thead><tr><th>Category</th><th>Message</th><th>Time</th></tr></thead><tbody>' .
            ($nRows !== '' ? $nRows : '<tr><td colspan="3" class="text-secondary">No notifications yet.</td></tr>') .
            '</tbody></table></div>
          </section>
        </div></div>';
    }
}
