<?php
declare(strict_types=1);

namespace App\Verification;

use App\Profile\ProfileViews;
use App\Support\Security;

/**
 * Renders Personal Identity Verification overview, submission form, and status pages.
 */
final class VerificationViews
{
    public static function overview(array $summary): string
    {
        $cBadge = $summary['contact_verified'] ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-warning">Pending</span>';
        $iBadge = $summary['identity_verified'] ? '<span class="badge badge-success">Identity Verified</span>' : '<span class="badge badge-info">Optional / Not Approved</span>';
        $sBadge = $summary['account_security_protected'] ? '<span class="badge badge-success">Protected</span>' : '<span class="badge badge-warning">Basic</span>';

        return '<div class="app-shell">' . ProfileViews::sidebar('verification') . '<div style="display:flex;flex-direction:column;gap:20px;">
          <section class="card">
            <h1 class="h1">Verification Center</h1>
            <p class="text-secondary" style="margin-bottom:20px;">Contact verification, legal identity verification, and account security are separate and never substitute for each other.</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;">
              <div class="card" style="padding:16px;">
                <h2 class="h3">A. Contact Verified</h2>
                <p class="text-secondary">Confirms access to your email or phone.</p>
                ' . $cBadge . '
              </div>
              <div class="card" style="padding:16px;">
                <h2 class="h3">B. Identity Verified</h2>
                <p class="text-secondary">Government ID + legal name + authorized review.</p>
                ' . $iBadge . '
              </div>
              <div class="card" style="padding:16px;">
                <h2 class="h3">C. Account Security</h2>
                <p class="text-secondary">2FA, Passkeys, and recovery methods.</p>
                ' . $sBadge . '
              </div>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:20px;">
              <a class="btn btn-primary" href="/verification/personal">Start Personal Verification</a>
              <a class="btn btn-secondary" href="/verification/status">View Status</a>
            </div>
          </section>
        </div></div>';
    }

    public static function personalForm(?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        return '<div class="app-shell">' . ProfileViews::sidebar('verification') . '<section class="card">
          <h1 class="h1">Personal Identity Verification</h1>
          <p class="text-secondary" style="margin-bottom:16px;">Documents are encrypted at rest in private storage and accessible only to authorized reviewers. Payment alone never guarantees approval.</p>
          ' . $errHtml . $okHtml . '
          <form method="post" action="/verification/personal" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="country_code">Country (2-letter ISO)</label>
                <input class="form-input" id="country_code" name="country_code" required maxlength="2" placeholder="BD">
              </div>
              <div class="form-group">
                <label class="form-label" for="document_type">Document Type</label>
                <select class="form-select" id="document_type" name="document_type" required>
                  <option value="national_id">National ID</option>
                  <option value="passport">Passport</option>
                  <option value="driving_license">Driving License</option>
                </select>
              </div>
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="legal_full_name">Legal Full Name</label>
                <input class="form-input" id="legal_full_name" name="legal_full_name" required maxlength="120">
              </div>
              <div class="form-group">
                <label class="form-label" for="document_number">Document Number</label>
                <input class="form-input" id="document_number" name="document_number" required maxlength="64">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="doc_front">Document Front (JPG, PNG, WebP, or PDF, max 10 MB)</label>
              <input class="form-input" id="doc_front" name="doc_front" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required style="padding:8px;">
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="doc_back">Document Back (Optional)</label>
                <input class="form-input" id="doc_back" name="doc_back" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" style="padding:8px;">
              </div>
              <div class="form-group">
                <label class="form-label" for="doc_selfie">Selfie / Liveness Photo (Optional)</label>
                <input class="form-input" id="doc_selfie" name="doc_selfie" type="file" accept="image/jpeg,image/png,image/webp" style="padding:8px;">
              </div>
            </div>
            <label class="checkbox-row">
              <input type="checkbox" name="consent_given" value="1" required>
              <span>I consent to encrypted processing and authorized review of my identity documents under the retention policy.</span>
            </label>
            <button class="btn btn-primary" type="submit">Submit for Review</button>
          </form>
        </section></div>';
    }

    public static function statusPage(array $summary): string
    {
        $case = $summary['latest_case'];
        if (!$case) {
            return '<div class="app-shell">' . ProfileViews::sidebar('verification') . '<section class="card">
              <h1 class="h1">Verification Status</h1>
              <p class="text-secondary">You have not submitted an identity verification application yet.</p>
              <a class="btn btn-primary" href="/verification/personal">Start Verification</a>
            </section></div>';
        }

        $eventsHtml = '';
        foreach ($summary['events'] as $ev) {
            $eventsHtml .= '<tr><td>' . Security::e((string)$ev['event_type']) . '</td><td>' . Security::e((string)$ev['actor_type']) . '</td><td>' . Security::e((string)$ev['created_at']) . '</td></tr>';
        }

        return '<div class="app-shell">' . ProfileViews::sidebar('verification') . '<section class="card">
          <h1 class="h1">Verification Status</h1>
          <p>Current Status: <span class="badge badge-info">' . Security::e((string)$case['status']) . '</span></p>
          <p class="text-secondary">Document Type: ' . Security::e((string)$case['document_type']) . ' &middot; Country: ' . Security::e((string)$case['country_code']) . '</p>
          ' . (!empty($case['reviewer_notes']) ? '<div class="alert alert-warning">Reviewer Notes: ' . Security::e((string)$case['reviewer_notes']) . '</div>' : '') . '
          <h2 class="h2" style="margin-top:20px;">Audit Timeline</h2>
          <div class="table-wrap"><table class="table"><thead><tr><th>Event</th><th>Actor</th><th>Time</th></tr></thead><tbody>' . $eventsHtml . '</tbody></table></div>
        </section></div>';
    }
}
