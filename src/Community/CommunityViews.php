<?php
declare(strict_types=1);

namespace App\Community;

use App\Support\Security;

final class CommunityViews
{
    public static function renderDirectory(array $communities, string $query, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $cards = '';
        foreach ($communities as $c) {
            $slug = Security::e((string)$c['slug']);
            $badge = '<span class="badge">' . Security::e(ucfirst(str_replace('_', ' ', (string)$c['privacy']))) . '</span>';
            $statusBadge = !empty($c['viewer_status']) ? ' <span class="badge" style="background:#FDF2F8;color:#E72B83;">' . Security::e((string)$c['viewer_status']) . '</span>' : '';
            $cards .= '<a href="/c/' . $slug . '" class="card" style="display:block;text-decoration:none;color:inherit;">'
                . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;"><strong>' . Security::e((string)$c['name']) . '</strong><div>' . $badge . $statusBadge . '</div></div>'
                . '<p class="muted" style="margin:0 0 10px;font-size:.88rem;">' . Security::e(mb_substr((string)$c['description'], 0, 140)) . '</p>'
                . '<div class="muted" style="font-size:.8rem;">' . (int)$c['member_count'] . ' members &middot; ' . (int)$c['discussion_count'] . ' discussions</div></a>';
        }
        if ($cards === '') {
            $cards = '<div class="card muted">No communities found yet. Create the first community!</div>';
        }

        $createHtml = $user ? '<form method="POST" action="/communities" class="card" style="display:flex;flex-direction:column;gap:10px;margin-bottom:18px;">'
            . '<h3 style="margin:0;">Create a Community</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">'
            . '<input class="form-input" name="name" placeholder="Community name" required maxlength="100">'
            . '<select class="form-select" name="privacy"><option value="public">Public (Anyone can view)</option><option value="private">Private (Approval required)</option><option value="invite_only">Invite Only (Hidden)</option></select>'
            . '</div>'
            . '<textarea class="form-textarea" name="description" placeholder="What is this community about?" style="min-height:68px;"></textarea>'
            . '<div><button class="btn btn-primary" type="submit">Create Community</button></div></form>' : '';

        return '<div class="container" style="max-width:1040px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">'
            . '<div><h1 style="margin:0;">Communities &amp; Discussions</h1><p class="muted" style="margin:4px 0 0;">Topic-based spaces, threaded discussions, and community polls</p></div>'
            . '<form method="GET" action="/communities" style="display:flex;gap:8px;"><input class="form-input" name="q" value="' . Security::e($query) . '" placeholder="Search communities..."><button class="btn" type="submit">Search</button></form>'
            . '</div>'
            . $flashHtml . $createHtml
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;">' . $cards . '</div></div>';
    }

    public static function renderCommunity(array $comm, ?array $discussions, ?string $accessError, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$comm['slug']);
        $vm = $comm['viewer_membership'] ?? null;
        $isActive = $vm && $vm['status'] === 'active';
        $isMod = $isActive && in_array($vm['role'], ['owner', 'moderator'], true);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $actionBtn = '';
        if ($user) {
            if ($isActive && $vm['role'] !== 'owner') {
                $actionBtn = '<form method="POST" action="/c/' . $slug . '/leave" style="display:inline;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><button class="btn" type="submit">Leave</button></form>';
            } elseif (!$isActive) {
                $lbl = ($vm && $vm['status'] === 'pending') ? 'Request Pending' : (($vm && $vm['status'] === 'invited') ? 'Accept Invite' : 'Join Community');
                $disabled = ($vm && $vm['status'] === 'pending') ? ' disabled' : '';
                $actionBtn = '<form method="POST" action="/c/' . $slug . '/join" style="display:inline;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><button class="btn btn-primary" type="submit"' . $disabled . '>' . $lbl . '</button></form>';
            }
        }
        $modBtn = $isMod ? '<a class="btn" href="/c/' . $slug . '/moderation">Moderation</a>' : '';
        $settingsBtn = ($isActive && $vm['role'] === 'owner') ? '<a class="btn" href="/c/' . $slug . '/settings">Settings</a>' : '';

        $composer = $isActive ? '<form method="POST" action="/c/' . $slug . '" class="card" style="display:flex;flex-direction:column;gap:10px;margin-bottom:16px;">'
            . '<h3 style="margin:0;">Start a Discussion or Poll</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div style="display:grid;grid-template-columns:1fr auto;gap:10px;">'
            . '<input class="form-input" name="title" placeholder="Discussion title" required maxlength="200">'
            . '<select class="form-select" name="category"><option value="general">General</option><option value="question">Question</option><option value="announcement">Announcement</option><option value="debate">Debate</option><option value="poll">Poll</option></select>'
            . '</div>'
            . '<textarea class="form-textarea" name="body" placeholder="Write your discussion..." style="min-height:74px;"></textarea>'
            . '<details><summary class="muted" style="cursor:pointer;font-size:.85rem;">Optional: Attach a Poll</summary>'
            . '<div style="display:flex;flex-direction:column;gap:8px;margin-top:8px;">'
            . '<input class="form-input" name="poll_question" placeholder="Poll question">'
            . '<input class="form-input" name="poll_options[]" placeholder="Option 1">'
            . '<input class="form-input" name="poll_options[]" placeholder="Option 2">'
            . '<input class="form-input" name="poll_options[]" placeholder="Option 3 (optional)">'
            . '</div></details>'
            . '<div><button class="btn btn-primary" type="submit">Publish Discussion</button></div></form>' : '';

        $listHtml = '';
        if ($accessError) {
            $listHtml = '<div class="card muted">' . Security::e($accessError) . '</div>';
        } elseif (!$discussions) {
            $listHtml = '<div class="card muted">No discussions yet. Start the conversation!</div>';
        } else {
            foreach ($discussions as $d) {
                $did = (int)$d['id'];
                $pins = !empty($d['is_pinned']) ? '<span class="badge" style="background:#FDF2F8;color:#E72B83;">Pinned</span> ' : '';
                $locks = !empty($d['is_locked']) ? '<span class="badge">Locked</span> ' : '';
                $listHtml .= '<a href="/c/' . $slug . '/d/' . $did . '" class="card" style="display:block;text-decoration:none;color:inherit;margin-bottom:10px;">'
                    . '<div style="font-weight:700;margin-bottom:4px;">' . $pins . $locks . Security::e((string)$d['title']) . '</div>'
                    . '<div class="muted" style="font-size:.84rem;">' . Security::e((string)$d['author_name']) . ' &middot; ' . Security::e((string)$d['category']) . ' &middot; ' . (int)$d['comment_count'] . ' replies &middot; ' . (int)$d['reaction_count'] . ' votes</div></a>';
            }
        }

        return '<div class="container" style="max-width:960px;margin:20px auto;padding:0 16px;">'
            . '<div class="card" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">'
            . '<div><h1 style="margin:0;">' . Security::e((string)$comm['name']) . '</h1><p class="muted" style="margin:4px 0 0;">' . Security::e((string)$comm['description']) . ' (' . (int)$comm['member_count'] . ' members)</p></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;">' . $actionBtn . $modBtn . $settingsBtn . '<a class="btn" href="/communities">All Communities</a></div>'
            . '</div>'
            . $flashHtml . $composer . $listHtml . '</div>';
    }

    public static function renderDiscussion(array $disc, ?array $viewerMembership, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$disc['community_slug']);
        $did = (int)$disc['id'];
        $isActive = $viewerMembership && $viewerMembership['status'] === 'active';
        $isMod = $isActive && in_array($viewerMembership['role'], ['owner', 'moderator'], true);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $pollHtml = '';
        if (!empty($disc['poll'])) {
            $poll = $disc['poll'];
            $inputType = !empty($poll['allows_multiple']) ? 'checkbox' : 'radio';
            $opts = '';
            foreach ($poll['options'] as $o) {
                $oid = (int)$o['id'];
                $vc = (int)$o['vote_count'];
                $voteLabel = $vc === 1 ? '1 vote' : $vc . ' votes';
                $checked = in_array($oid, $poll['my_votes'] ?? [], true) ? ' checked' : '';
                $opts .= '<label style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 10px;border:1px solid var(--color-border);border-radius:8px;">'
                    . '<span><input type="' . $inputType . '" name="option_ids[]" value="' . $oid . '"' . $checked . '> ' . Security::e((string)$o['option_text']) . '</span>'
                    . '<span class="muted" style="white-space:nowrap;flex-shrink:0;">' . $voteLabel . '</span></label>';
            }
            $hasVoted = !empty($poll['my_votes']);
            $pollActions = ($isActive && empty($disc['is_locked']))
                ? '<div style="display:flex;gap:8px;flex-wrap:wrap;"><button class="btn btn-primary" type="submit">Vote</button>'
                  . ($hasVoted ? '<button class="btn" type="submit" formaction="/c/' . $slug . '/d/' . $did . '/unvote">Clear Vote</button>' : '')
                  . '</div>'
                : '';
            $pollHtml = '<form method="POST" action="/c/' . $slug . '/d/' . $did . '/vote" class="card" style="margin:12px 0;display:flex;flex-direction:column;gap:8px;">'
                . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="poll_id" value="' . (int)$poll['id'] . '">'
                . '<strong>' . Security::e((string)$poll['question']) . '</strong>' . $opts
                . $pollActions
                . '</form>';
        }

        $reactCount = array_sum(array_map('intval', $disc['reactions'] ?? []));
        $hasReacted = !empty($disc['my_reaction']);
        $reactHtml = $isActive
            ? '<form method="POST" action="/c/' . $slug . '/d/' . $did . '/' . ($hasReacted ? 'unreact' : 'react') . '" style="display:inline-flex;gap:6px;align-items:center;">'
              . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
              . '<button class="btn' . ($hasReacted ? ' btn-primary' : '') . '" name="reaction_type" value="upvote" type="submit">'
              . ($hasReacted ? 'Upvoted (' . $reactCount . ') &times;' : 'Upvote (' . $reactCount . ')') . '</button></form>'
            : '<span class="badge">' . $reactCount . ' upvotes</span>';

        $isAuthor = $user && (int)$user['user_id'] === (int)$disc['author_user_id'];
        $editHtml = ($isAuthor && (empty($disc['is_locked']) || $isMod))
            ? '<details style="margin-top:10px;"><summary class="btn btn-secondary" style="display:inline-flex;cursor:pointer;">Edit Discussion</summary>'
            . '<form method="POST" action="/c/' . $slug . '/d/' . $did . '/edit" style="display:flex;flex-direction:column;gap:8px;margin-top:8px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<input class="form-input" name="title" value="' . Security::e((string)$disc['title']) . '" required maxlength="200">'
            . '<textarea class="form-textarea" name="body" style="min-height:70px;">' . Security::e((string)$disc['body']) . '</textarea>'
            . '<div><button class="btn btn-primary" type="submit">Save Changes</button></div></form></details>' : '';

        $reportHtml = $isActive
            ? '<details style="margin-top:10px;"><summary class="muted" style="cursor:pointer;font-size:.82rem;">Report Discussion</summary>'
            . '<form method="POST" action="/c/' . $slug . '/d/' . $did . '/report" style="display:flex;gap:6px;margin-top:6px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<input class="form-input" name="reason" placeholder="Reason for report..." required style="flex:1;">'
            . '<button class="btn" type="submit">Submit Report</button></form></details>' : '';

        $modHtml = $isMod ? '<form method="POST" action="/c/' . $slug . '/d/' . $did . '/moderate" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<button class="btn" name="action" value="' . (!empty($disc['is_pinned']) ? 'unpin' : 'pin') . '" type="submit">' . (!empty($disc['is_pinned']) ? 'Unpin' : 'Pin') . '</button>'
            . '<button class="btn" name="action" value="' . (!empty($disc['is_locked']) ? 'unlock' : 'lock') . '" type="submit">' . (!empty($disc['is_locked']) ? 'Unlock' : 'Lock') . '</button>'
            . '<button class="btn" name="action" value="remove" type="submit">Remove</button></form>' : '';

        $commentsHtml = '';
        foreach ($disc['comments'] as $cm) {
            $indent = !empty($cm['parent_comment_id']) ? 'margin-left:24px;' : '';
            $commentsHtml .= '<div class="card" style="margin-bottom:8px;' . $indent . '">'
                . '<div style="font-weight:600;font-size:.86rem;">' . Security::e((string)$cm['author_name']) . ' <span class="muted" style="font-weight:400;">' . Security::e((string)$cm['created_at']) . '</span></div>'
                . '<div style="margin-top:4px;">' . nl2br(Security::e((string)$cm['body'])) . '</div></div>';
        }
        if ($commentsHtml === '') {
            $commentsHtml = '<div class="card muted">No replies yet.</div>';
        }

        $replyForm = ($isActive && (empty($disc['is_locked']) || $isMod))
            ? '<form method="POST" action="/c/' . $slug . '/d/' . $did . '/comment" class="card" style="display:flex;gap:8px;margin-bottom:14px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<input class="form-input" name="body" placeholder="Write a reply..." required style="flex:1;">'
            . '<button class="btn btn-primary" type="submit">Reply</button></form>' : '';

        return '<div class="container" style="max-width:860px;margin:20px auto;padding:0 16px;">'
            . '<div style="margin-bottom:12px;"><a class="btn" href="/c/' . $slug . '">&larr; Back to ' . Security::e((string)$disc['community_name']) . '</a></div>'
            . $flashHtml
            . '<article class="card" style="margin-bottom:14px;">'
            . '<h1 style="margin:0 0 6px;">' . Security::e((string)$disc['title']) . '</h1>'
            . '<div class="muted" style="font-size:.85rem;margin-bottom:10px;">By ' . Security::e((string)$disc['author_name']) . ' &middot; ' . Security::e((string)$disc['created_at']) . '</div>'
            . '<div>' . nl2br(Security::e((string)$disc['body'])) . '</div>'
            . $pollHtml
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px;">' . $reactHtml . '</div>'
            . $modHtml . $editHtml . $reportHtml . '</article>'
            . $replyForm . $commentsHtml . '</div>';
    }

    public static function renderModeration(array $comm, array $pending, array $activeMembers, array $reports, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$comm['slug']);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $pendHtml = '';
        foreach ($pending as $p) {
            $pendHtml .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--color-border);">'
                . '<span>' . Security::e((string)($p['display_name'] ?? 'User #' . $p['user_id'])) . '</span>'
                . '<form method="POST" action="/c/' . $slug . '/moderation" style="display:flex;gap:6px;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="target_user_id" value="' . (int)$p['user_id'] . '">'
                . '<button class="btn btn-primary" name="action" value="approve" type="submit">Approve</button><button class="btn" name="action" value="reject" type="submit">Reject</button></form></div>';
        }
        if ($pendHtml === '') { $pendHtml = '<div class="muted">No pending join requests.</div>'; }

        $repHtml = '';
        foreach ($reports as $r) {
            $repHtml .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--color-border);">'
                . '<span>#' . (int)$r['id'] . ' (' . Security::e((string)$r['target_type']) . '): ' . Security::e((string)$r['reason']) . ' [' . Security::e((string)$r['status']) . ']</span>'
                . '<form method="POST" action="/c/' . $slug . '/moderation" style="display:flex;gap:6px;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="report_id" value="' . (int)$r['id'] . '">'
                . '<button class="btn" name="action" value="resolve_report" type="submit">Resolve</button></form></div>';
        }
        if ($repHtml === '') { $repHtml = '<div class="muted">No community reports.</div>'; }

        return '<div class="container" style="max-width:960px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Moderation: ' . Security::e((string)$comm['name']) . '</h1><a class="btn" href="/c/' . $slug . '">Back to Community</a></div>'
            . $flashHtml
            . '<div class="card" style="margin-bottom:16px;"><h3 style="margin-top:0;">Pending Join Requests</h3>' . $pendHtml . '</div>'
            . '<div class="card"><h3 style="margin-top:0;">Community Reports</h3>' . $repHtml . '</div></div>';
    }

    public static function renderSettings(array $comm, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$comm['slug']);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';
        $priv = (string)$comm['privacy'];

        return '<div class="container" style="max-width:760px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Community Settings</h1><a class="btn" href="/c/' . $slug . '">Back to Community</a></div>'
            . $flashHtml
            . '<form method="POST" action="/c/' . $slug . '/settings" class="card" style="display:flex;flex-direction:column;gap:12px;margin-bottom:16px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="update">'
            . '<label class="form-label">Community Name<input class="form-input" name="name" value="' . Security::e((string)$comm['name']) . '" required maxlength="100"></label>'
            . '<label class="form-label">Privacy<select class="form-select" name="privacy">'
            . '<option value="public"' . ($priv === 'public' ? ' selected' : '') . '>Public (Anyone can view)</option>'
            . '<option value="private"' . ($priv === 'private' ? ' selected' : '') . '>Private (Approval required)</option>'
            . '<option value="invite_only"' . ($priv === 'invite_only' ? ' selected' : '') . '>Invite Only (Hidden)</option>'
            . '</select></label>'
            . '<label class="form-label">Description<textarea class="form-textarea" name="description" maxlength="1000">' . Security::e((string)$comm['description']) . '</textarea></label>'
            . '<label class="form-label">Community Rules<textarea class="form-textarea" name="rules_text" maxlength="2000">' . Security::e((string)$comm['rules_text']) . '</textarea></label>'
            . '<div><button class="btn btn-primary" type="submit">Save Settings</button></div></form>'
            . '<form method="POST" action="/c/' . $slug . '/settings" class="card" style="border-color:var(--color-danger);display:flex;flex-direction:column;gap:10px;">'
            . '<h3 style="margin:0;color:var(--color-danger);">Archive Community</h3>'
            . '<p class="muted" style="margin:0;">Archiving removes this community from public listings and disables new posts while preserving existing data.</p>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="delete">'
            . '<label class="checkbox-row" style="margin:0;"><input type="checkbox" name="confirm_archive" value="1" required> <span>I understand and confirm archiving this community.</span></label>'
            . '<div><button class="btn btn-danger" type="submit">Archive Community</button></div></form></div>';
    }
}
