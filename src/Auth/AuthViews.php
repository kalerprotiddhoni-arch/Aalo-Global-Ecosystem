<?php
declare(strict_types=1);

namespace App\Auth;

use App\Support\Security;

/**
 * Renders responsive, accessible Phase 01 authentication & verification views.
 */
final class AuthViews
{
    public static function signup(?string $error = null, array $old = []): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        return '<style>.alo-auth-grid{display:grid;grid-template-columns:minmax(300px,460px) minmax(320px,520px);justify-content:center;gap:48px;align-items:center}@media(max-width:980px){.alo-auth-grid{grid-template-columns:1fr;gap:24px}.alo-signup-card-col{order:-1}}@media(max-width:768px){.site-header,.alo-signup-info-col{display:none!important}.mobile-auth-logo{display:flex!important}.alo-signup-wrap{min-height:100dvh!important;padding:16px 0!important}}</style>
        <div class="alo-signup-wrap" style="position:relative;overflow:hidden;background:#FFFFFF;min-height:calc(100vh - 68px);display:flex;align-items:center;padding:32px 0;">
          <div id="alo-signup-slides" class="alo-hero-3d" aria-hidden="true" style="position:absolute;inset:0;pointer-events:none;">
            <div class="alo-hero-slide active" style="position:absolute;inset:0;background:url(\'/assets/hero-team.jpg\') center center / cover no-repeat;transform:scaleX(-1);opacity:1;transition:opacity 0.9s ease;"></div>
            <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-business.jpg\') center center / cover no-repeat;transform:scaleX(-1);opacity:0;transition:opacity 0.9s ease;"></div>
            <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-markets.jpg\') center center / cover no-repeat;opacity:0;transition:opacity 0.9s ease;"></div>
            <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-jobs.jpg\') center center / cover no-repeat;opacity:0;transition:opacity 0.9s ease;"></div>
            <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-media.jpg\') center center / cover no-repeat;transform:scaleX(-1);opacity:0;transition:opacity 0.9s ease;"></div>
          </div>
          <div aria-hidden="true" style="position:absolute;inset:0;background:linear-gradient(90deg,rgba(255,255,255,0.42) 0%,rgba(255,255,255,0.12) 50%,rgba(255,255,255,0.18) 100%);pointer-events:none;"></div>
          <div class="container" style="max-width:1120px;padding:0 24px;position:relative;z-index:2;width:100%;">
            <div class="alo-auth-grid">
              <div class="alo-signup-info-col" style="display:flex;flex-direction:column;gap:14px;">
                <h2 style="font-size:clamp(1.7rem,3vw,2.4rem);line-height:1.15;margin:0;font-weight:800;color:#111111;">Join <span style="color:#E72B83;">Alo Global Ecosystem</span></h2>
                <p style="margin:0;color:#111111;font-size:.96rem;">Create one permanent personal account to unlock social networking, messaging, media, and verified identity services.</p>
                <div class="card" style="padding:16px;background:rgba(255,255,255,0.72);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);border:1px solid rgba(255,255,255,0.78);">
                  <strong style="color:#E72B83;display:block;margin-bottom:8px;">Account Benefits</strong>
                  <ul style="margin:0;padding-left:18px;font-size:.88rem;color:#111111;display:flex;flex-direction:column;gap:6px;">
                    <li><strong>One Unified Identity:</strong> Access Social Feed, Direct &amp; Group Messaging, Media Uploads, and WebRTC Calling.</li>
                    <li><strong>Granular Privacy Control:</strong> Manage profile visibility, message requests, block/mute lists, and JSON data export.</li>
                    <li><strong>Strong Security:</strong> Argon2id password hashing, 2FA TOTP, Passkeys, and live device session management.</li>
                  </ul>
                </div>
                <div class="card" style="padding:16px;background:rgba(255,255,255,0.72);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);border:1px solid rgba(255,255,255,0.78);">
                  <strong style="color:#111111;display:block;margin-bottom:8px;">Platform Policies</strong>
                  <ul style="margin:0;padding-left:18px;font-size:.88rem;color:#111111;display:flex;flex-direction:column;gap:6px;">
                    <li><strong>Age &amp; Authenticity:</strong> Minimum age 13+ with accurate contact verification (Email or Phone).</li>
                    <li><strong>Data &amp; Media Protection:</strong> Private verification documents are encrypted at rest (AES-256-GCM) and private media requires authorization.</li>
                    <li><strong>Copyright &amp; Safety:</strong> Automated duplicate fingerprinting, copyright reporting, and community safety rules apply.</li>
                  </ul>
                </div>
              </div>
              <section class="auth-card alo-signup-card-col" aria-labelledby="signup-heading" style="width:100%;max-width:520px;margin:0 auto;background:rgba(255,255,255,0.78);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);border:1px solid rgba(255,255,255,0.8);border-radius:18px;box-shadow:0 20px 48px rgba(17,17,17,0.12);">
                <div class="mobile-auth-logo" style="display:none;justify-content:center;margin-bottom:14px;"><img src="/assets/logo.svg" alt="Alo Logo" width="48" height="48" style="border-radius:12px;"></div>
                <h1 id="signup-heading" class="h1">Create Your Account</h1>
                <p class="text-secondary" style="margin-bottom:20px;">One permanent personal account for your profile, business pages, and platform services.</p>
                ' . $errHtml . '
                <form method="post" action="/signup" novalidate>
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-group">
              <label class="form-label" for="full_name">Full Name</label>
              <input class="form-input" id="full_name" name="full_name" type="text" required minlength="2" maxlength="80" value="' . Security::e((string)($old['full_name'] ?? '')) . '" autocomplete="name">
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input class="form-input" id="email" name="email" type="email" value="' . Security::e((string)($old['email'] ?? '')) . '" autocomplete="email" placeholder="you@example.com">
              </div>
              <div class="form-group">
                <label class="form-label" for="phone">Phone (E.164)</label>
                <input class="form-input" id="phone" name="phone" type="tel" value="' . Security::e((string)($old['phone'] ?? '')) . '" autocomplete="tel" placeholder="+8801700000000">
              </div>
            </div>
            <p class="text-secondary" style="margin:-8px 0 14px;">Provide at least an email address or a phone number (or both).</p>
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="password">Password (min 12 chars)</label>
                <input class="form-input" id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
              </div>
              <div class="form-group">
                <label class="form-label" for="confirm_password">Confirm Password</label>
                <input class="form-input" id="confirm_password" name="confirm_password" type="password" required minlength="12" autocomplete="new-password">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="date_of_birth">Date of Birth</label>
              <input class="form-input" id="date_of_birth" name="date_of_birth" type="date" required value="' . Security::e((string)($old['date_of_birth'] ?? '')) . '" autocomplete="bday">
            </div>
            <label class="checkbox-row">
              <input type="checkbox" name="terms_accepted" value="1" required>
              <span>I accept the Terms of Service.</span>
            </label>
            <label class="checkbox-row">
              <input type="checkbox" name="privacy_accepted" value="1" required>
              <span>I accept the Privacy Policy.</span>
            </label>
            <button class="btn btn-primary btn-block" type="submit">Create Account</button>
          </form>
          <p class="text-secondary" style="margin-top:16px;text-align:center;">Already have an account? <a href="/login">Sign in</a></p>
        </section>
            </div>
          </div>
        </div>
        <script>
          (function(){
            if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
            var slides = document.querySelectorAll("#alo-signup-slides .alo-hero-slide");
            if (slides.length < 2) return;
            var idx = 0;
            setInterval(function(){
              slides[idx].style.opacity = "0";
              idx = (idx + 1) % slides.length;
              slides[idx].style.opacity = "1";
            }, 3000);
          })();
        </script>';
    }

    public static function login(?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';
        return '<style>@media(max-width:768px){.site-header{display:none!important}.mobile-auth-logo{display:flex!important}.auth-wrap{min-height:100dvh!important;padding:16px!important}}</style><div class="auth-wrap"><section class="auth-card" aria-labelledby="login-heading">
          <div class="mobile-auth-logo" style="display:none;justify-content:center;margin-bottom:14px;"><img src="/assets/logo.svg" alt="Alo Logo" width="48" height="48" style="border-radius:12px;"></div>
          <h1 id="login-heading" class="h1">Sign In</h1>
          <p class="text-secondary" style="margin-bottom:20px;">Use your email address or international phone number.</p>
          ' . $errHtml . $okHtml . '
          <form method="post" action="/login">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-group">
              <label class="form-label" for="identifier">Email or Phone Number</label>
              <input class="form-input" id="identifier" name="identifier" type="text" required autocomplete="username" placeholder="you@example.com or +8801700000000">
            </div>
            <div class="form-group">
              <label class="form-label" for="password">Password</label>
              <input class="form-input" id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
              <label class="checkbox-row" style="margin:0;">
                <input type="checkbox" name="remember_device" value="1">
                <span>Remember this device</span>
              </label>
              <a href="/forgot-password" style="font-size:13px;">Forgot password?</a>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Sign In</button>
          </form>
          <p class="text-secondary" style="margin-top:16px;text-align:center;">New here? <a href="/signup">Create an account</a></p>
        </section></div>';
    }

    public static function verifyContact(string $type, ?string $error = null, ?string $info = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $label = $type === 'phone' ? 'Phone Number (OTP)' : 'Email Address';
        $action = $type === 'phone' ? '/verify-phone' : '/verify-email';
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $infoHtml = $info ? '<div class="alert alert-success" role="status">' . Security::e($info) . '</div>' : '';
        return '<div class="auth-wrap"><section class="auth-card" aria-labelledby="verify-heading">
          <h1 id="verify-heading" class="h1">Verify ' . Security::e($label) . '</h1>
          <p class="text-secondary" style="margin-bottom:16px;">Enter the 6-digit verification code. Contact verification confirms access to your contact method.</p>
          ' . $errHtml . $infoHtml . '
          <form method="post" action="' . $action . '" style="margin-bottom:14px;">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <input type="hidden" name="intent" value="verify">
            <div class="form-group">
              <label class="form-label" for="otp">6-Digit Verification Code</label>
              <input class="form-input" id="otp" name="otp" type="text" inputmode="numeric" pattern="\d{6}" maxlength="6" required placeholder="123456">
            </div>
            <button class="btn btn-primary btn-block" type="submit">Verify Code</button>
          </form>
          <form method="post" action="' . $action . '" style="margin-bottom:14px;">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <input type="hidden" name="intent" value="resend">
            <button class="btn btn-secondary btn-block" type="submit">Resend Verification Code</button>
          </form>
          <form method="post" action="' . $action . '" style="border-top:1px solid var(--color-border);padding-top:14px;">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <input type="hidden" name="intent" value="change">
            <div class="form-group">
              <label class="form-label" for="new_contact">Or Update ' . ($type === 'phone' ? 'Phone (E.164)' : 'Email Address') . '</label>
              <input class="form-input" id="new_contact" name="contact_value" type="' . ($type === 'phone' ? 'tel' : 'email') . '" required placeholder="' . ($type === 'phone' ? '+8801700000000' : 'new@example.com') . '">
            </div>
            <button class="btn btn-secondary btn-block" type="submit">Change &amp; Send New Code</button>
          </form>
        </section></div>';
    }

    public static function forgotPassword(?string $error = null, ?string $info = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $infoHtml = $info ? '<div class="alert alert-success" role="status">' . Security::e($info) . '</div>' : '';
        return '<div class="auth-wrap"><section class="auth-card" aria-labelledby="forgot-heading">
          <h1 id="forgot-heading" class="h1">Forgot Password</h1>
          <p class="text-secondary" style="margin-bottom:20px;">Enter your registered email or phone number to start recovery.</p>
          ' . $errHtml . $infoHtml . '
          <form method="post" action="/forgot-password">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-group">
              <label class="form-label" for="identifier">Email or Phone Number</label>
              <input class="form-input" id="identifier" name="identifier" type="text" required>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Send Recovery Instructions</button>
          </form>
        </section></div>';
    }

    public static function resetPassword(string $token = '', ?string $error = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        return '<div class="auth-wrap"><section class="auth-card" aria-labelledby="reset-heading">
          <h1 id="reset-heading" class="h1">Set a New Password</h1>
          ' . $errHtml . '
          <form method="post" action="/reset-password">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-group">
              <label class="form-label" for="token">Recovery Token</label>
              <input class="form-input" id="token" name="token" type="text" required value="' . Security::e($token) . '">
            </div>
            <div class="form-group">
              <label class="form-label" for="password">New Password (min 12 chars)</label>
              <input class="form-input" id="password" name="password" type="password" required minlength="12">
            </div>
            <div class="form-group">
              <label class="form-label" for="confirm_password">Confirm New Password</label>
              <input class="form-input" id="confirm_password" name="confirm_password" type="password" required minlength="12">
            </div>
            <button class="btn btn-primary btn-block" type="submit">Update Password</button>
          </form>
        </section></div>';
    }
}
