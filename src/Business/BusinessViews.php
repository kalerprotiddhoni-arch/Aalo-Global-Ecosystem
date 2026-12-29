<?php
declare(strict_types=1);

namespace App\Business;

use App\Support\Security;

final class BusinessViews
{
    public static function renderDirectory(array $pages, string $query, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $cards = '';
        foreach ($pages as $p) {
            $slug = Security::e((string)$p['slug']);
            $verif = $p['verification_status'] === 'verified'
                ? ' <span class="badge" style="background:#FDF2F8;color:#E72B83;">Verified</span>'
                : '';
            $roleBadge = !empty($p['viewer_role'])
                ? ' <span class="badge">' . Security::e(ucfirst((string)$p['viewer_role'])) . '</span>'
                : '';
            $cards .= '<a href="/b/' . $slug . '" class="card" style="display:block;text-decoration:none;color:inherit;">'
                . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">'
                . '<strong>' . Security::e((string)$p['name']) . '</strong>'
                . '<div><span class="badge">' . Security::e(ucfirst(str_replace('_', ' ', (string)$p['page_type']))) . '</span>' . $verif . $roleBadge . '</div>'
                . '</div>'
                . '<p class="muted" style="margin:0 0 8px;font-size:.88rem;">' . Security::e((string)$p['tagline'] ?: mb_substr((string)$p['about'], 0, 120)) . '</p>'
                . '<div class="muted" style="font-size:.8rem;">' . Security::e((string)$p['category']) . ' &middot; ' . (int)$p['follower_count'] . ' followers</div>'
                . '</a>';
        }
        if ($cards === '') {
            $cards = '<div class="card muted">No business pages or organizations found yet. Create the first page!</div>';
        }

        $createHtml = $user ? '<form method="POST" action="/pages" class="card" style="display:flex;flex-direction:column;gap:10px;margin-bottom:18px;">'
            . '<h3 style="margin:0;">Create Business or Organization Page</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">'
            . '<input class="form-input" name="name" placeholder="Organization / Business name" required maxlength="100">'
            . '<select class="form-select" name="page_type"><option value="business">Business</option><option value="organization">Organization</option><option value="nonprofit">Nonprofit</option><option value="institution">Institution</option><option value="media">Media</option><option value="community_org">Community Org</option></select>'
            . '<input class="form-input" name="category" placeholder="Category (e.g. Technology)" maxlength="64">'
            . '</div>'
            . '<input class="form-input" name="tagline" placeholder="Short tagline" maxlength="160">'
            . '<textarea class="form-textarea" name="about" placeholder="Describe your organization..." style="min-height:68px;"></textarea>'
            . '<div><button class="btn btn-primary" type="submit">Create Page</button></div></form>' : '';

        return '<div class="container" style="max-width:1040px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">'
            . '<div><h1 style="margin:0;">Business Pages &amp; Organizations</h1><p class="muted" style="margin:4px 0 0;">Official brand pages, institutions, and verified organization profiles</p></div>'
            . '<form method="GET" action="/pages" style="display:flex;gap:8px;"><input class="form-input" name="q" value="' . Security::e($query) . '" placeholder="Search pages..."><button class="btn" type="submit">Search</button></form>'
            . '</div>'
            . $flashHtml . $createHtml
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;">' . $cards . '</div></div>';
    }

    public static function renderPage(array $page, array $posts, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$page['slug']);
        $vm = $page['viewer_membership'] ?? null;
        $role = $vm['role'] ?? null;
        $canManage = in_array($role, ['owner', 'admin'], true);
        $canPost = in_array($role, ['owner', 'admin', 'editor'], true);
        $canDash = in_array($role, ['owner', 'admin', 'editor', 'analyst'], true);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $verifBadge = $page['verification_status'] === 'verified'
            ? '<span class="badge" style="background:#FDF2F8;color:#E72B83;">Verified</span>'
            : '<span class="badge">' . Security::e(ucfirst((string)$page['verification_status'])) . '</span>';

        $followBtn = '';
        if ($user) {
            $isFollowing = !empty($page['viewer_following']);
            $followBtn = '<form method="POST" action="/b/' . $slug . '/' . ($isFollowing ? 'unfollow' : 'follow') . '" style="display:inline;">'
                . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
                . '<button class="btn ' . ($isFollowing ? '' : 'btn-primary') . '" type="submit">' . ($isFollowing ? 'Following' : 'Follow') . '</button></form>';
        }
        $manageBtns = ($canDash ? '<a class="btn" href="/b/' . $slug . '/dashboard">Dashboard</a>' : '')
            . ($canManage
            ? '<a class="btn" href="/b/' . $slug . '/team">Team</a>'
              . '<a class="btn" href="/b/' . $slug . '/settings">Settings</a>'
            : '');

        $composer = $canPost ? '<form method="POST" action="/b/' . $slug . '/posts" enctype="multipart/form-data" class="card" style="display:flex;flex-direction:column;gap:10px;margin-bottom:16px;">'
            . '<h3 style="margin:0;">Publish Page Update</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div style="display:grid;grid-template-columns:1fr auto;gap:10px;">'
            . '<input class="form-input" name="title" placeholder="Update headline (optional)" maxlength="160">'
            . '<select class="form-select" name="visibility"><option value="public">Public</option><option value="followers">Followers Only</option></select>'
            . '</div>'
            . '<textarea class="form-textarea" name="body" placeholder="Share an official announcement..." required style="min-height:74px;"></textarea>'
            . '<input class="form-input" type="file" name="image" accept="image/jpeg,image/png,image/webp">'
            . '<div><button class="btn btn-primary" type="submit">Publish Update</button></div></form>' : '';

        $postsHtml = '';
        foreach ($posts as $post) {
            $pid = (int)$post['id'];
            $pinBadge = !empty($post['is_pinned']) ? '<span class="badge" style="background:#FDF2F8;color:#E72B83;">Pinned</span> ' : '';
            $visBadge = (($post['visibility'] ?? 'public') === 'followers') ? '<span class="badge">Followers</span> ' : '';
            $imgHtml = !empty($post['image_path']) ? '<img src="' . Security::e((string)$post['image_path']) . '" alt="Post media" style="max-width:100%;border-radius:8px;margin-top:8px;" loading="lazy">' : '';
            $isPostAuthor = $user && (int)$user['user_id'] === (int)$post['author_user_id'];
            $editPostHtml = ($canManage || ($canPost && $isPostAuthor))
                ? '<details style="margin-top:8px;"><summary class="btn" style="display:inline-flex;cursor:pointer;">Edit Post</summary>'
                  . '<form method="POST" action="/b/' . $slug . '/posts/' . $pid . '/edit" style="display:flex;flex-direction:column;gap:8px;margin-top:8px;">'
                  . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
                  . '<input class="form-input" name="title" value="' . Security::e((string)$post['title']) . '" maxlength="160">'
                  . '<textarea class="form-textarea" name="body" required>' . Security::e((string)$post['body']) . '</textarea>'
                  . '<div><button class="btn btn-primary" type="submit">Save Post</button></div></form></details>'
                : '';
            $postActions = $canManage
                ? '<form method="POST" action="/b/' . $slug . '/posts/' . $pid . '/moderate" style="display:flex;gap:6px;margin-top:10px;">'
                  . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
                  . '<button class="btn" name="action" value="' . (!empty($post['is_pinned']) ? 'unpin' : 'pin') . '" type="submit">' . (!empty($post['is_pinned']) ? 'Unpin' : 'Pin') . '</button>'
                  . '<button class="btn" name="action" value="remove" type="submit">Remove</button></form>'
                : '';
            $postsHtml .= '<article class="card" style="margin-bottom:10px;">'
                . ($post['title'] !== '' ? '<h3 style="margin:0 0 6px;">' . $pinBadge . $visBadge . Security::e((string)$post['title']) . '</h3>' : $pinBadge . $visBadge)
                . '<div class="muted" style="font-size:.82rem;margin-bottom:8px;">' . Security::e((string)$post['author_name']) . ' &middot; ' . Security::e((string)$post['created_at']) . '</div>'
                . '<div>' . nl2br(Security::e((string)$post['body'])) . '</div>'
                . $imgHtml . $postActions . $editPostHtml . '</article>';
        }
        if ($postsHtml === '') {
            $postsHtml = '<div class="card muted">No official updates published yet.</div>';
        }

        $websiteLink = $page['website_url'] !== ''
            ? '<a href="' . Security::e((string)$page['website_url']) . '" target="_blank" rel="noopener noreferrer">' . Security::e((string)$page['website_url']) . '</a>'
            : '';

        return '<div class="container" style="max-width:960px;margin:20px auto;padding:0 16px;">'
            . '<div class="card" style="margin-bottom:16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">'
            . '<div><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;"><h1 style="margin:0;">' . Security::e((string)$page['name']) . '</h1>' . $verifBadge . '</div>'
            . '<p class="muted" style="margin:4px 0;">' . Security::e((string)$page['tagline']) . '</p>'
            . '<div class="muted" style="font-size:.85rem;">' . Security::e(ucfirst(str_replace('_', ' ', (string)$page['page_type']))) . ' &middot; ' . Security::e((string)$page['category']) . ' &middot; ' . (int)$page['follower_count'] . ' followers' . ($websiteLink ? ' &middot; ' . $websiteLink : '') . '</div></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;">' . $followBtn . $manageBtns . '<a class="btn" href="/pages">All Pages</a></div>'
            . '</div>'
            . ($page['about'] !== '' ? '<p style="margin:12px 0 0;">' . nl2br(Security::e((string)$page['about'])) . '</p>' : '')
            . '</div>'
            . $flashHtml . $composer . $postsHtml . '</div>';
    }

    public static function renderTeam(array $page, array $members, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$page['slug']);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $rows = '';
        foreach ($members as $m) {
            $remBtn = $m['role'] !== 'owner'
                ? '<form method="POST" action="/b/' . $slug . '/team" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="remove"><input type="hidden" name="target_user_id" value="' . (int)$m['user_id'] . '"><button class="btn" type="submit">Remove</button></form>'
                : '<span class="badge">Owner</span>';
            $rows .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--color-border);">'
                . '<span><strong>' . Security::e((string)$m['display_name']) . '</strong> <span class="badge">' . Security::e(ucfirst((string)$m['role'])) . '</span></span>'
                . $remBtn . '</div>';
        }

        return '<div class="container" style="max-width:860px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Team: ' . Security::e((string)$page['name']) . '</h1><a class="btn" href="/b/' . $slug . '">Back to Page</a></div>'
            . $flashHtml
            . '<form method="POST" action="/b/' . $slug . '/team" class="card" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="add">'
            . '<input class="form-input" name="target_user_id" type="number" min="1" placeholder="User ID" required style="width:140px;">'
            . '<select class="form-select" name="role" style="width:160px;"><option value="editor">Editor</option><option value="admin">Admin</option><option value="analyst">Analyst</option></select>'
            . '<button class="btn btn-primary" type="submit">Add / Update Member</button></form>'
            . '<div class="card">' . $rows . '</div></div>';
    }

    public static function renderSettings(array $page, bool $isOwner, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$page['slug']);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';
        $vis = (string)$page['visibility'];

        $archiveBox = $isOwner ? '<form method="POST" action="/b/' . $slug . '/settings" class="card" style="border-color:var(--color-danger);display:flex;flex-direction:column;gap:10px;margin-top:16px;">'
            . '<h3 style="margin:0;color:var(--color-danger);">Archive Business Page</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="archive">'
            . '<label class="checkbox-row" style="margin:0;"><input type="checkbox" name="confirm_archive" value="1" required> <span>Confirm archiving this business page.</span></label>'
            . '<div><button class="btn btn-danger" type="submit">Archive Page</button></div></form>' : '';

        return '<div class="container" style="max-width:760px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Page Settings</h1><a class="btn" href="/b/' . $slug . '">Back to Page</a></div>'
            . $flashHtml
            . '<form method="POST" action="/b/' . $slug . '/settings" class="card" style="display:flex;flex-direction:column;gap:12px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="update">'
            . '<label class="form-label">Page Name<input class="form-input" name="name" value="' . Security::e((string)$page['name']) . '" required maxlength="100"></label>'
            . '<label class="form-label">Visibility<select class="form-select" name="visibility"><option value="public"' . ($vis === 'public' ? ' selected' : '') . '>Public</option><option value="unlisted"' . ($vis === 'unlisted' ? ' selected' : '') . '>Unlisted</option></select></label>'
            . '<label class="form-label">Tagline<input class="form-input" name="tagline" value="' . Security::e((string)$page['tagline']) . '" maxlength="160"></label>'
            . '<label class="form-label">Website URL<input class="form-input" name="website_url" value="' . Security::e((string)$page['website_url']) . '" placeholder="https://example.com"></label>'
            . '<label class="form-label">About<textarea class="form-textarea" name="about" maxlength="2000">' . Security::e((string)$page['about']) . '</textarea></label>'
            . '<div><button class="btn btn-primary" type="submit">Save Settings</button></div></form>'
            . '<form method="POST" action="/b/' . $slug . '/settings" enctype="multipart/form-data" class="card" style="display:flex;flex-direction:column;gap:10px;margin-top:16px;">'
            . '<h3 style="margin:0;">Brand Logo &amp; Cover Upload</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="media">'
            . '<label class="form-label">Slot<select class="form-select" name="slot"><option value="logo">Logo</option><option value="cover">Cover Banner</option></select></label>'
            . '<input class="form-input" type="file" name="media_file" accept="image/jpeg,image/png,image/webp" required>'
            . '<div><button class="btn" type="submit">Upload Media</button></div></form>'
            . '<form method="POST" action="/b/' . $slug . '/settings" enctype="multipart/form-data" class="card" style="display:flex;flex-direction:column;gap:10px;margin-top:16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;"><h3 style="margin:0;">Request Organization Verification</h3><span class="badge">' . Security::e(ucfirst(str_replace('_', ' ', (string)$page['verification_status']))) . '</span></div>'
            . '<p class="muted" style="margin:0;font-size:.84rem;">Submitted verification documents are encrypted (AES-256-GCM) in private storage and accessible only to authorized platform verification reviewers.</p>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="verify">'
            . '<input class="form-input" name="registration_number" placeholder="Registration / License ID" maxlength="120">'
            . '<input class="form-input" name="official_domain" placeholder="Official domain (e.g. alo.org)" maxlength="120">'
            . '<label class="form-label">Official Document (PDF/JPG/PNG, stored encrypted &amp; private)<input class="form-input" type="file" name="verification_doc" accept="application/pdf,image/jpeg,image/png"></label>'
            . '<div><button class="btn" type="submit">Submit Verification Request</button></div></form>'
            . $archiveBox . '</div>';
    }

    public static function renderDashboard(array $dash): string
    {
        $p = $dash['page'];
        $m = $dash['metrics'];
        $slug = Security::e((string)$p['slug']);
        return '<div class="container" style="max-width:960px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">'
            . '<div><h1 style="margin:0;">Business Dashboard: ' . Security::e((string)$p['name']) . '</h1><p class="muted" style="margin:4px 0 0;">Role: ' . Security::e(ucfirst((string)$dash['viewer_role'])) . '</p></div>'
            . '<a class="btn" href="/b/' . $slug . '">Back to Page</a></div>'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px;">'
            . '<div class="card"><div class="muted">Followers</div><div style="font-size:1.6rem;font-weight:700;">' . (int)$m['followers'] . '</div></div>'
            . '<div class="card"><div class="muted">Published Posts</div><div style="font-size:1.6rem;font-weight:700;">' . (int)$m['posts'] . '</div></div>'
            . '<div class="card"><div class="muted">Pinned Posts</div><div style="font-size:1.6rem;font-weight:700;">' . (int)$m['pinned_posts'] . '</div></div>'
            . '<div class="card"><div class="muted">Team Members</div><div style="font-size:1.6rem;font-weight:700;">' . (int)$m['team_members'] . '</div></div>'
            . '<div class="card"><div class="muted">Verification</div><div style="font-size:1.1rem;font-weight:700;">' . Security::e(ucfirst(str_replace('_', ' ', (string)$m['verification_status']))) . '</div></div>'
            . '</div></div>';
    }
}
