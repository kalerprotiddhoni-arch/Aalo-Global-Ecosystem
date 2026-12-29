<?php
declare(strict_types=1);

namespace App\Profile;

use App\Support\Security;

/**
 * Renders responsive Step 4 Personal Profile, Onboarding, and Settings views.
 */
final class ProfileViews
{
    public static function sidebar(string $active): string
    {
        $items = [
            ['href' => '/settings/profile', 'key' => 'profile', 'label' => 'Edit Profile'],
            ['href' => '/settings/account', 'key' => 'account', 'label' => 'Account & Username'],
            ['href' => '/settings/privacy', 'key' => 'privacy', 'label' => 'Privacy & Blocking'],
            ['href' => '/settings/security', 'key' => 'security', 'label' => 'Security Center'],
            ['href' => '/settings/sessions', 'key' => 'sessions', 'label' => 'Sessions & Devices'],
            ['href' => '/settings/notifications', 'key' => 'notifications', 'label' => 'Notifications'],
            ['href' => '/settings/data-privacy', 'key' => 'data_privacy', 'label' => 'Data & Privacy Rights'],
            ['href' => '/verification', 'key' => 'verification', 'label' => 'Identity Verification'],
            ['href' => '/onboarding/profile', 'key' => 'onboarding', 'label' => 'Profile Checklist'],
        ];
        $html = '<aside class="app-sidebar" aria-label="Account Settings Navigation">';
        foreach ($items as $it) {
            $cls = $active === $it['key'] ? 'nav-item active' : 'nav-item';
            $html .= '<a class="' . $cls . '" href="' . $it['href'] . '">' . Security::e($it['label']) . '</a>';
        }
        $html .= '</aside>';
        return $html;
    }

    public static function onboarding(array $profile, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $pct = (int)($profile['completeness'] ?? 0);
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';
        $viewLink = !empty($profile['username'])
            ? '<a class="btn btn-secondary" href="/profile/' . Security::e((string)$profile['username']) . '">View Public Profile</a>'
            : '';

        return '<div class="app-shell">' . self::sidebar('onboarding') . '<section class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
            <div>
              <h1 class="h1">Complete Your Personal Profile</h1>
              <p class="text-secondary" style="margin:0;">Profile completeness: <strong>' . $pct . '%</strong>. Note: Profile completeness is not identity verification.</p>
            </div>
            ' . $viewLink . '
          </div>
          ' . $errHtml . $okHtml . '
          <form method="post" action="/onboarding/profile">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="display_name">Full Name</label>
                <input class="form-input" id="display_name" name="display_name" required minlength="2" maxlength="80" value="' . Security::e((string)$profile['display_name']) . '">
              </div>
              <div class="form-group">
                <label class="form-label" for="username">Username (3–30 chars)</label>
                <input class="form-input" id="username" name="username" required pattern="[a-z0-9._]{3,30}" value="' . Security::e((string)($profile['username'] ?? '')) . '" placeholder="ayesha.rahman">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="bio">Bio</label>
              <textarea class="form-textarea" id="bio" name="bio" maxlength="500" placeholder="Tell people about yourself...">' . Security::e((string)($profile['bio'] ?? '')) . '</textarea>
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label" for="country_code">Country Code (2-letter ISO)</label>
                <input class="form-input" id="country_code" name="country_code" maxlength="2" value="' . Security::e((string)($profile['country_code'] ?? '')) . '" placeholder="BD">
              </div>
              <div class="form-group">
                <label class="form-label" for="city">City</label>
                <input class="form-input" id="city" name="city" maxlength="120" value="' . Security::e((string)($profile['city'] ?? '')) . '" placeholder="Dhaka">
              </div>
            </div>
            <button class="btn btn-primary" type="submit">Save Profile</button>
          </form>
        </section></div>';
    }

    public static function editProfile(array $profile, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';
        $avatarInner = !empty($profile['profile_photo_url'])
            ? '<img src="' . Security::e((string)$profile['profile_photo_url']) . '" alt="Profile Photo" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:1px solid var(--color-border);display:block;">'
            : '<div style="width:72px;height:72px;border-radius:50%;background:#EFF6FF;color:var(--color-primary);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:22px;border:1px solid #BFDBFE;">' . Security::e(strtoupper(substr((string)$profile['display_name'], 0, 1))) . '</div>';
        $avatar = '<div class="popover-wrap" style="position:relative;width:72px;height:72px;flex-shrink:0;">' . $avatarInner .
            '<button type="button" id="avatar-cam-btn" title="Photo Options" aria-label="Upload Profile or Cover Photo" style="position:absolute;right:-2px;bottom:-2px;width:28px;height:28px;border-radius:50%;background:var(--color-surface);border:1px solid var(--color-border);display:flex;align-items:center;justify-content:center;cursor:pointer;color:var(--color-text);box-shadow:var(--shadow-sm);">' . \App\View\Icons::svg('camera', 14) . '</button>
            <div class="popover-menu top-right" id="avatar-photo-menu" role="menu" style="left:0;right:auto;min-width:190px;">
              <button type="button" class="popover-item js-pick-photo" data-purpose="profile_photo">' . \App\View\Icons::svg('camera', 15) . '<span>Upload Profile Photo</span></button>
              <button type="button" class="popover-item js-pick-photo" data-purpose="cover_photo">' . \App\View\Icons::svg('camera', 15) . '<span>Upload Cover Photo</span></button>
              <form method="post" action="/settings/profile" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="remove_photo"><input type="hidden" name="purpose" value="profile_photo"><button class="popover-item" type="submit" style="color:var(--color-danger);">' . \App\View\Icons::svg('trash-2', 15) . '<span>Remove Profile Photo</span></button></form>
              <form method="post" action="/settings/profile" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="remove_photo"><input type="hidden" name="purpose" value="cover_photo"><button class="popover-item" type="submit" style="color:var(--color-danger);">' . \App\View\Icons::svg('trash-2', 15) . '<span>Remove Cover Photo</span></button></form>
            </div>
          </div>';

        return '<div class="app-shell">' . self::sidebar('profile') . '<div style="display:flex;flex-direction:column;gap:20px;">
          <section class="card">
            <h1 class="h1">Profile Settings</h1>
            <p class="text-secondary" style="margin-bottom:16px;">Manage your public profile details, photos, languages, and interests.</p>
            ' . $errHtml . $okHtml . '
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:20px;padding-bottom:18px;border-bottom:1px solid var(--color-border);">
              ' . $avatar . '
              <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;flex:1;">
                <form method="post" action="/settings/profile" enctype="multipart/form-data" id="profile-photo-form" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0;">
                  <input type="hidden" name="csrf_token" value="' . $csrf . '">
                  <input type="hidden" name="action" value="upload_photo">
                  <select class="form-select" id="profile-photo-purpose" name="purpose" aria-label="Photo type" style="width:auto;height:40px;">
                    <option value="profile_photo">Profile Photo</option>
                    <option value="cover_photo">Cover Photo</option>
                  </select>
                  <input id="profile-image-input" type="file" name="image" accept="image/jpeg,image/png,image/webp" required style="font-size:13px;max-width:210px;">
                  <button class="btn btn-secondary" type="submit" style="height:40px;">Upload</button>
                </form>
                <form method="post" action="/settings/profile" style="margin:0;">
                  <input type="hidden" name="csrf_token" value="' . $csrf . '">
                  <input type="hidden" name="action" value="remove_photo">
                  <input type="hidden" name="purpose" value="profile_photo">
                  <button class="btn btn-secondary" type="submit" style="height:40px;">Remove Photo</button>
                </form>
              </div>
            </div>
            <script>
            (function(){
              const camBtn = document.getElementById("avatar-cam-btn");
              const camMenu = document.getElementById("avatar-photo-menu");
              const purposeSel = document.getElementById("profile-photo-purpose");
              const fileIn = document.getElementById("profile-image-input");
              if (camBtn && camMenu) {
                camBtn.addEventListener("click", function(e){
                  e.stopPropagation();
                  camMenu.classList.toggle("open");
                });
                document.addEventListener("click", function(){ camMenu.classList.remove("open"); });
              }
              document.querySelectorAll(".js-pick-photo").forEach(function(btn){
                btn.addEventListener("click", function(){
                  if (purposeSel) purposeSel.value = btn.getAttribute("data-purpose") || "profile_photo";
                  if (camMenu) camMenu.classList.remove("open");
                  if (fileIn) fileIn.click();
                });
              });
            })();
            </script>
            <form method="post" action="/settings/profile">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="update_profile">
              <div class="form-row-2">
                <div class="form-group">
                  <label class="form-label" for="display_name">Full Name</label>
                  <input class="form-input" id="display_name" name="display_name" required maxlength="80" value="' . Security::e((string)$profile['display_name']) . '">
                </div>
                <div class="form-group">
                  <label class="form-label" for="profile_visibility">Profile Visibility</label>
                  <select class="form-select" id="profile_visibility" name="profile_visibility">
                    <option value="public"' . ($profile['profile_visibility'] === 'public' ? ' selected' : '') . '>Public</option>
                    <option value="private"' . ($profile['profile_visibility'] === 'private' ? ' selected' : '') . '>Private (Approve Followers)</option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label" for="bio">Bio</label>
                <textarea class="form-textarea" id="bio" name="bio" maxlength="500">' . Security::e((string)($profile['bio'] ?? '')) . '</textarea>
              </div>
              <div class="form-row-2">
                <div class="form-group">
                  <label class="form-label" for="country_code">Country Code</label>
                  <input class="form-input" id="country_code" name="country_code" maxlength="2" value="' . Security::e((string)($profile['country_code'] ?? '')) . '">
                </div>
                <div class="form-group">
                  <label class="form-label" for="city">City</label>
                  <input class="form-input" id="city" name="city" maxlength="120" value="' . Security::e((string)($profile['city'] ?? '')) . '">
                </div>
              </div>
              <div class="form-row-2">
                <div class="form-group">
                  <label class="form-label" for="website">Website</label>
                  <input class="form-input" id="website" name="website" type="url" value="' . Security::e((string)($profile['website'] ?? '')) . '" placeholder="https://example.com">
                </div>
                <div class="form-group">
                  <label class="form-label" for="languages">Languages (comma-separated)</label>
                  <input class="form-input" id="languages" name="languages" value="' . Security::e(implode(', ', $profile['languages'] ?? ['en'])) . '">
                </div>
              </div>
              <div class="form-group">
                <label class="form-label" for="interests">Interests (comma-separated)</label>
                <input class="form-input" id="interests" name="interests" value="' . Security::e(implode(', ', $profile['interests'] ?? [])) . '">
              </div>
              <button class="btn btn-primary" type="submit">Save Changes</button>
            </form>
          </section>
        </div></div>';
    }

    public static function accountSettings(array $profile, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';
        $contactBadge = (!empty($profile['email_verified_at']) || !empty($profile['phone_verified_at']))
            ? '<span class="badge badge-success">Contact Verified</span>'
            : '<span class="badge badge-warning">Contact Unverified</span>';
        $idBadge = !empty($profile['identity_verified_badge'])
            ? '<span class="badge badge-success">Identity Verified</span>'
            : '<span class="badge badge-info">Identity Not Submitted</span>';

        return '<div class="app-shell">' . self::sidebar('account') . '<section class="card">
          <h1 class="h1">Account &amp; Username</h1>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px;">' . $contactBadge . $idBadge . '</div>
          ' . $errHtml . $okHtml . '
          <form method="post" action="/settings/account">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <div class="form-group">
              <label class="form-label" for="username">Username</label>
              <input class="form-input" id="username" name="username" required pattern="[a-z0-9._]{3,30}" value="' . Security::e((string)($profile['username'] ?? '')) . '">
              <p class="text-secondary" style="margin:6px 0 0;">3–30 characters (letters, numbers, underscores, single periods). Rate-limited to 3 changes per 24 hours.</p>
            </div>
            <button class="btn btn-primary" type="submit">Update Username</button>
          </form>
        </section></div>';
    }

    public static function privacySettings(array $dash, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $s = $dash['settings'];
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $opt = static function (string $name, string $label, string $current, array $choices): string {
            $html = '<div class="form-group"><label class="form-label" for="' . $name . '">' . Security::e($label) . '</label><select class="form-select" id="' . $name . '" name="' . $name . '">';
            foreach ($choices as $val => $text) {
                $sel = $current === $val ? ' selected' : '';
                $html .= '<option value="' . $val . '"' . $sel . '>' . Security::e($text) . '</option>';
            }
            return $html . '</select></div>';
        };

        $reqHtml = '';
        foreach ($dash['follow_requests'] as $fr) {
            $reqHtml .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--color-border);">
              <div><strong>' . Security::e((string)$fr['display_name']) . '</strong> <span class="text-secondary">@' . Security::e((string)$fr['username']) . '</span></div>
              <div style="display:flex;gap:8px;">
                <form method="post" action="/settings/privacy" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="follow_decision"><input type="hidden" name="follower_user_id" value="' . (int)$fr['follower_user_id'] . '"><input type="hidden" name="decision" value="approve"><button class="btn btn-primary" type="submit">Approve</button></form>
                <form method="post" action="/settings/privacy" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="follow_decision"><input type="hidden" name="follower_user_id" value="' . (int)$fr['follower_user_id'] . '"><input type="hidden" name="decision" value="reject"><button class="btn btn-secondary" type="submit">Reject</button></form>
              </div>
            </div>';
        }
        if ($reqHtml === '') {
            $reqHtml = '<p class="text-secondary" style="margin:0;">No pending follow requests.</p>';
        }

        $blkHtml = '';
        foreach ($dash['blocked_users'] as $b) {
            $blkHtml .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--color-border);">
              <div><strong>' . Security::e((string)$b['display_name']) . '</strong> <span class="text-secondary">@' . Security::e((string)$b['username']) . ' (' . Security::e((string)$b['relation_type']) . ')</span></div>
              <form method="post" action="/settings/privacy" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="unblock"><input type="hidden" name="target_user_id" value="' . (int)$b['blocked_user_id'] . '"><button class="btn btn-secondary" type="submit">Unblock</button></form>
            </div>';
        }
        if ($blkHtml === '') {
            $blkHtml = '<p class="text-secondary" style="margin:0;">No blocked or restricted users.</p>';
        }

        return '<div class="app-shell">' . self::sidebar('privacy') . '<div style="display:flex;flex-direction:column;gap:20px;">
          <section class="card">
            <h1 class="h1">Privacy Settings</h1>
            <p class="text-secondary" style="margin-bottom:16px;">Control who can view your profile, follow you, message you, or find you.</p>
            ' . $errHtml . $okHtml . '
            <form method="post" action="/settings/privacy">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="save_privacy">
              <div class="form-row-2">
                ' . $opt('profile_visibility', 'Profile Visibility', (string)$s['profile_visibility'], ['public' => 'Public', 'private' => 'Private (Approve Followers)']) . '
                ' . $opt('who_can_follow', 'Who Can Follow Me', (string)$s['who_can_follow'], ['everyone' => 'Everyone', 'approved_users' => 'Approved Users', 'nobody' => 'Nobody']) . '
              </div>
              <div class="form-row-2">
                ' . $opt('who_can_message', 'Who Can Message Me', (string)$s['who_can_message'], ['everyone' => 'Everyone', 'followers' => 'Followers', 'approved_users' => 'Approved Users', 'nobody' => 'Nobody']) . '
                ' . $opt('who_can_see_followers', 'Who Can See My Followers', (string)$s['who_can_see_followers'], ['everyone' => 'Everyone', 'followers' => 'Followers', 'only_me' => 'Only Me']) . '
              </div>
              <div class="form-row-2">
                ' . $opt('who_can_see_following', 'Who Can See My Following', (string)$s['who_can_see_following'], ['everyone' => 'Everyone', 'followers' => 'Followers', 'only_me' => 'Only Me']) . '
                ' . $opt('who_can_find_by_email', 'Who Can Find Me by Email', (string)$s['who_can_find_by_email'], ['everyone' => 'Everyone', 'followers' => 'Followers', 'only_me' => 'Only Me', 'nobody' => 'Nobody']) . '
              </div>
              <div class="form-row-2">
                ' . $opt('who_can_find_by_phone', 'Who Can Find Me by Phone', (string)$s['who_can_find_by_phone'], ['everyone' => 'Everyone', 'followers' => 'Followers', 'only_me' => 'Only Me', 'nobody' => 'Nobody']) . '
              </div>
              <label class="checkbox-row"><input type="checkbox" name="allow_search_indexing" value="1"' . (!empty($s['allow_search_indexing']) ? ' checked' : '') . '><span>Allow search engine indexing of public profile</span></label>
              <label class="checkbox-row"><input type="checkbox" name="show_online_status" value="1"' . (!empty($s['show_online_status']) ? ' checked' : '') . '><span>Show online status</span></label>
              <label class="checkbox-row"><input type="checkbox" name="show_activity_status" value="1"' . (!empty($s['show_activity_status']) ? ' checked' : '') . '><span>Show activity status</span></label>
              <button class="btn btn-primary" type="submit">Save Privacy Settings</button>
            </form>
          </section>

          <section class="card">
            <h2 class="h2">Follow Requests</h2>
            ' . $reqHtml . '
          </section>

          <section class="card">
            <h2 class="h2">Blocked &amp; Restricted Users</h2>
            <form method="post" action="/settings/privacy" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="block_user">
              <input class="form-input" name="target_username" placeholder="Username (e.g. john.doe)" required style="flex:1;min-width:180px;">
              <select class="form-select" name="relation_type" style="width:auto;">
                <option value="block">Block</option>
                <option value="restrict">Restrict</option>
              </select>
              <button class="btn btn-danger" type="submit">Apply</button>
            </form>
            ' . $blkHtml . '
          </section>
        </div></div>';
    }

    public static function publicProfile(array $p, ?array $viewer = null, array $userPosts = [], array $userMediaPosts = []): string
    {
        $csrf = Security::e(Security::csrfToken());
        $coverStyle = !empty($p['cover_photo_url'])
            ? 'background-image:url(\'' . Security::e((string)$p['cover_photo_url']) . '\');background-size:cover;background-position:center;'
            : 'background:#E2E8F0;';
        $avatar = !empty($p['profile_photo_url'])
            ? '<img src="' . Security::e((string)$p['profile_photo_url']) . '" alt="' . Security::e((string)$p['display_name']) . '" style="width:96px;height:96px;border-radius:50%;object-fit:cover;border:4px solid #FFFFFF;background:#FFFFFF;">'
            : '<div style="width:96px;height:96px;border-radius:50%;border:4px solid #FFFFFF;background:var(--color-primary);color:#FFFFFF;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:34px;">' . Security::e(strtoupper(substr((string)$p['display_name'], 0, 1))) . '</div>';
        $badge = !empty($p['identity_verified']) ? ' <span class="badge badge-info">Identity Verified</span>' : '';
        $followLabel = $p['follow_status'] === 'approved' ? 'Following' : ($p['follow_status'] === 'pending' ? 'Requested' : 'Follow');
        $followBtn = ($viewer && !empty($p['can_follow']))
            ? '<form method="post" action="/profile/' . Security::e((string)$p['username']) . '/follow" style="margin:0;">
                 <input type="hidden" name="csrf_token" value="' . $csrf . '">
                 <button class="btn ' . ($p['follow_status'] === 'none' ? 'btn-primary' : 'btn-secondary') . '" type="submit">' . $followLabel . '</button>
               </form>'
            : '';
        $editBtn = !empty($p['is_self']) ? '<a class="btn btn-secondary" href="/settings/profile">Edit Profile</a>' : '';

        $metaParts = [];
        if (!empty($p['city']) || !empty($p['country_code'])) {
            $metaParts[] = 'Location: ' . Security::e(trim(($p['city'] ?? '') . ' ' . ($p['country_code'] ?? '')));
        }
        if (!empty($p['website'])) {
            $metaParts[] = '<a href="' . Security::e((string)$p['website']) . '" target="_blank" rel="noopener noreferrer">' . Security::e((string)$p['website']) . '</a>';
        }
        $metaLine = $metaParts !== [] ? '<div class="text-secondary">' . implode(' &middot; ', $metaParts) . '</div>' : '';

        $aboutHtml = !empty($p['private_notice'])
            ? '<div class="alert alert-warning">' . Security::e((string)$p['private_notice']) . '</div>'
            : '<p style="margin:0 0 12px;">' . Security::e((string)($p['bio'] ?? 'No bio added yet.')) . '</p>' . $metaLine;

        return '<div class="container" style="padding:28px 20px;max-width:960px;">
          <section class="card" style="padding:0;overflow:hidden;">
            <div style="height:180px;' . $coverStyle . '"></div>
            <div style="padding:0 24px 24px;margin-top:-48px;">
              <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                ' . $avatar . '
                <div style="display:flex;gap:8px;flex-wrap:wrap;">' . $followBtn . $editBtn . '</div>
              </div>
              <h1 class="h1" style="margin-bottom:2px;">' . Security::e((string)$p['display_name']) . $badge . '</h1>
              <p class="text-secondary" style="margin:0 0 12px;">@' . Security::e((string)$p['username']) .
              ($p['followers_count'] !== null ? ' &middot; <a href="/followers/' . Security::e((string)$p['username']) . '"><strong>' . (int)$p['followers_count'] . '</strong> Followers</a>' : '') .
              ($p['following_count'] !== null ? ' &middot; <a href="/following/' . Security::e((string)$p['username']) . '"><strong>' . (int)$p['following_count'] . '</strong> Following</a>' : '') .
              ' &middot; <strong>' . count($userPosts) . '</strong> Posts</p>
              <div class="tabs" role="tablist">
                <button type="button" class="tab-link active" role="tab" aria-selected="true" data-tab="about">About</button>
                <button type="button" class="tab-link" role="tab" aria-selected="false" data-tab="posts">Posts (' . count($userPosts) . ')</button>
                <button type="button" class="tab-link" role="tab" aria-selected="false" data-tab="media">Media (' . count($userMediaPosts) . ')</button>
              </div>
              <div id="tab-panel-about" role="tabpanel">' . $aboutHtml . '</div>
              <div id="tab-panel-posts" role="tabpanel" hidden>' .
              (static function () use ($userPosts, $viewer): string {
                  if ($userPosts === []) {
                      return '<p class="text-secondary" style="margin:0;">No visible posts yet.</p>';
                  }
                  $out = '<div style="display:flex;flex-direction:column;gap:14px;">';
                  foreach ($userPosts as $post) {
                      $out .= \App\Social\SocialViews::renderPostCard($post, $viewer, true);
                  }
                  return $out . '</div>';
              })() .
              '</div>
              <div id="tab-panel-media" role="tabpanel" hidden>' .
              (static function () use ($userMediaPosts, $viewer): string {
                  if ($userMediaPosts === []) {
                      return '<p class="text-secondary" style="margin:0;">No visible media uploaded yet.</p>';
                  }
                  $out = '<div style="display:flex;flex-direction:column;gap:14px;">';
                  foreach ($userMediaPosts as $post) {
                      $out .= \App\Social\SocialViews::renderPostCard($post, $viewer, true);
                  }
                  return $out . '</div>';
              })() .
              '</div>
            </div>
          </section>
        </div>
        <script>
        (function(){
          const tabs = document.querySelectorAll("[data-tab]");
          tabs.forEach(function(btn){
            btn.addEventListener("click", function(){
              const target = btn.getAttribute("data-tab");
              tabs.forEach(function(t){
                const active = t === btn;
                t.classList.toggle("active", active);
                t.setAttribute("aria-selected", active ? "true" : "false");
                const panel = document.getElementById("tab-panel-" + t.getAttribute("data-tab"));
                if (panel) panel.hidden = !active;
              });
            });
          });
        })();
        </script>' . ($viewer ? \App\Social\SocialViews::socialClientScript($csrf) : '');
    }
}
