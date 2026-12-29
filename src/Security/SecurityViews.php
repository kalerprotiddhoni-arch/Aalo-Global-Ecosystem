<?php
declare(strict_types=1);

namespace App\Security;

use App\Profile\ProfileViews;
use App\Support\Security;

/**
 * Renders Security Center (/settings/security) with 2FA, Passkeys, Password Management, and Activity.
 */
final class SecurityViews
{
    public static function render(array $dash, ?array $totpSetup = null, ?array $recoveryCodes = null, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $statusBadge = $dash['account_security_protected']
            ? '<span class="badge badge-success">Account Security Protected</span>'
            : '<span class="badge badge-warning">Standard Password Only</span>';

        $recoveryHtml = '';
        if ($recoveryCodes) {
            $recoveryHtml = '<div class="alert alert-warning"><strong>Save these one-time recovery codes now. They will not be shown again:</strong><br><code>' .
                Security::e(implode('   ', $recoveryCodes)) . '</code></div>';
        }

        $twoFaHtml = '';
        if ($dash['two_factor']['enabled']) {
            $twoFaHtml = '<p><span class="badge badge-success">2FA Enabled (TOTP)</span> &middot; Unused recovery codes: <strong>' . (int)$dash['two_factor']['unused_recovery_codes'] . '</strong></p>
              <form method="post" action="/settings/security" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="disable_2fa">
                <input class="form-input" type="password" name="current_password" required placeholder="Current password to disable 2FA" style="max-width:260px;">
                <button class="btn btn-danger" type="submit">Disable 2FA</button>
              </form>';
        } elseif ($totpSetup) {
            $twoFaHtml = '<div class="alert alert-warning">Add this secret key to your Authenticator app: <code>' . Security::e($totpSetup['secret']) . '</code></div>
              <form method="post" action="/settings/security" style="display:flex;gap:8px;flex-wrap:wrap;">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="enable_2fa">
                <input class="form-input" name="code" required pattern="\d{6}" maxlength="6" placeholder="6-digit code" style="max-width:180px;">
                <button class="btn btn-primary" type="submit">Confirm &amp; Enable 2FA</button>
              </form>';
        } else {
            $twoFaHtml = '<form method="post" action="/settings/security">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="start_2fa">
              <button class="btn btn-primary" type="submit">Set Up Authenticator App (2FA)</button>
            </form>';
        }

        $pkRows = '';
        foreach ($dash['passkeys'] as $pk) {
            $pkRows .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--color-border);gap:10px;flex-wrap:wrap;">
              <div><strong>' . Security::e((string)$pk['label']) . '</strong> <span class="text-secondary">Added ' . Security::e((string)$pk['created_at']) . '</span></div>
              <form method="post" action="/settings/security" style="display:flex;gap:8px;margin:0;">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="remove_passkey">
                <input type="hidden" name="passkey_id" value="' . (int)$pk['id'] . '">
                <input class="form-input" type="password" name="current_password" required placeholder="Current password" style="height:36px;max-width:170px;">
                <button class="btn btn-secondary" type="submit" style="height:36px;">Remove</button>
              </form>
            </div>';
        }
        if ($pkRows === '') {
            $pkRows = '<p class="text-secondary">No passkeys registered yet.</p>';
        }

        $evRows = '';
        foreach ($dash['recent_events'] as $ev) {
            $evRows .= '<tr><td>' . Security::e((string)$ev['event_type']) . '</td><td>' . Security::e((string)$ev['severity']) . '</td><td>' . Security::e((string)$ev['created_at']) . '</td></tr>';
        }
        if ($evRows === '') {
            $evRows = '<tr><td colspan="3" class="text-secondary">No recent security events.</td></tr>';
        }

        return '<div class="app-shell">' . ProfileViews::sidebar('security') . '<div style="display:flex;flex-direction:column;gap:20px;">
          <section class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
              <div><h1 class="h1" style="margin-bottom:4px;">Security Center</h1><p class="text-secondary" style="margin:0;">Account Security Protected is separate from Identity Verification.</p></div>
              ' . $statusBadge . '
            </div>
          </section>
          ' . $errHtml . $okHtml . $recoveryHtml . '
          <section class="card">
            <h2 class="h2">Two-Factor Authentication (2FA)</h2>
            ' . $twoFaHtml . '
          </section>

          <section class="card">
            <h2 class="h2">Passkeys (WebAuthn / FIDO2)</h2>
            <form id="passkey-reg-form" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
              <input class="form-input" id="passkey-label" placeholder="Passkey label (e.g. Laptop TouchID)" style="max-width:260px;">
              <button class="btn btn-primary" type="submit">Register Passkey</button>
            </form>
            ' . $pkRows . '
          </section>

          <section class="card">
            <h2 class="h2">Change Password</h2>
            <form method="post" action="/settings/security">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="change_password">
              <div class="form-group"><label class="form-label" for="cur_pw">Current Password</label><input class="form-input" id="cur_pw" name="current_password" type="password" required></div>
              <div class="form-row-2">
                <div class="form-group"><label class="form-label" for="new_pw">New Password (min 12 chars)</label><input class="form-input" id="new_pw" name="new_password" type="password" required minlength="12"></div>
                <div class="form-group"><label class="form-label" for="conf_pw">Confirm New Password</label><input class="form-input" id="conf_pw" name="confirm_password" type="password" required minlength="12"></div>
              </div>
              <button class="btn btn-primary" type="submit">Update Password</button>
            </form>
          </section>

          <section class="card">
            <h2 class="h2">Recent Security Activity</h2>
            <div class="table-wrap"><table class="table"><thead><tr><th>Event</th><th>Severity</th><th>Time</th></tr></thead><tbody>' . $evRows . '</tbody></table></div>
          </section>
        </div></div>
        <script>
        (function(){
          const form = document.getElementById("passkey-reg-form");
          if (!form) return;
          form.addEventListener("submit", async function(e) {
            e.preventDefault();
            const label = document.getElementById("passkey-label").value.trim() || "Device Passkey";
            if (!window.PublicKeyCredential) {
              alert("WebAuthn Passkeys are not supported in this browser.");
              return;
            }
            const challenge = new Uint8Array(32);
            crypto.getRandomValues(challenge);
            const userId = new Uint8Array(16);
            crypto.getRandomValues(userId);
            try {
              const cred = await navigator.credentials.create({
                publicKey: {
                  challenge,
                  rp: { name: "Alo Global Ecosystem" },
                  user: { id: userId, name: label, displayName: label },
                  pubKeyCredParams: [{ type: "public-key", alg: -7 }],
                  timeout: 60000
                }
              });
              const credId = btoa(String.fromCharCode(...new Uint8Array(cred.rawId)));
              const res = await fetch("/api/v1/security/passkeys/register", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": "' . $csrf . '" },
                body: JSON.stringify({ credential_id: credId, public_key: "webauthn-cose-registered", label })
              });
              if (res.ok) location.reload();
            } catch (err) {
              alert("Passkey registration cancelled or unavailable on this origin.");
            }
          });
        })();
        </script>';
    }
}
