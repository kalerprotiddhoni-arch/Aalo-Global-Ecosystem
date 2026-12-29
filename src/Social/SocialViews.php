<?php
declare(strict_types=1);

namespace App\Social;

use App\Support\Security;
use App\View\Icons;

/**
 * Renders responsive, accessible Phase 02 Social Network Core UI pages.
 */
final class SocialViews
{
    public static function renderPostCard(array $p, ?array $viewer = null, bool $showDetailLink = true): string
    {
        $csrf = Security::e(Security::csrfToken());
        $pid = (int)$p['id'];
        $uname = (string)($p['username'] ?? '');
        $authorUrl = $uname !== '' ? '/profile/' . Security::e($uname) : '#';
        $badge = !empty($p['identity_verified_badge']) ? ' <span class="badge badge-info">Verified</span>' : '';
        $edited = !empty($p['edited_at']) ? ' &middot; <span>Edited</span>' : '';
        $visLabel = ucfirst(str_replace('_', ' ', (string)($p['visibility'] ?? 'public')));

        $avatar = !empty($p['author_photo_url'])
            ? '<img src="' . Security::e((string)$p['author_photo_url']) . '" alt="' . Security::e((string)$p['display_name']) . '" style="width:42px;height:42px;border-radius:50%;object-fit:cover;border:1px solid var(--color-border);flex-shrink:0;">'
            : '<div style="width:42px;height:42px;border-radius:50%;background:var(--color-primary);color:#FFFFFF;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0;">' . Security::e(strtoupper(substr((string)$p['display_name'], 0, 1))) . '</div>';

        // Format hashtags & mentions safely after escaping
        $safeBody = Security::e((string)$p['content']);
        $safeBody = preg_replace('/#([a-zA-Z0-9_\p{Bengali}]{2,50})/u', '<a href="/hashtag/$1">#$1</a>', $safeBody) ?? $safeBody;
        $safeBody = preg_replace('/@([a-z0-9_.]{3,30})/i', '<a href="/profile/$1">@$1</a>', $safeBody) ?? $safeBody;

        $repostHtml = '';
        if (!empty($p['repost_original'])) {
            $orig = $p['repost_original'];
            $repostHtml = '<div style="border:1px solid var(--color-border);border-radius:8px;padding:12px;margin:10px 0;background:var(--color-bg);">
              <div class="text-secondary" style="margin-bottom:4px;">Reposted from <strong>' . Security::e((string)$orig['display_name']) . '</strong> (@' . Security::e((string)$orig['username']) . ')</div>
              <div style="white-space:pre-wrap;">' . Security::e((string)$orig['content']) . '</div>
            </div>';
        }

        $mediaHtml = '';
        if (!empty($p['media'])) {
            $mediaHtml .= '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px;margin-top:12px;">';
            foreach ($p['media'] as $m) {
                $mUrl = Security::e((string)$m['url']);
                if ($m['media_type'] === 'video') {
                    $mediaHtml .= '<video controls preload="metadata" style="width:100%;max-height:360px;border-radius:8px;background:#0F172A;"><source src="' . $mUrl . '" type="' . Security::e((string)$m['mime_type']) . '"></video>';
                } else {
                    $mediaHtml .= '<img src="' . $mUrl . '" alt="Post attachment" loading="lazy" style="width:100%;max-height:360px;object-fit:cover;border-radius:8px;border:1px solid var(--color-border);">';
                }
            }
            $mediaHtml .= '</div>';
        }

        $myReact = (string)($p['my_reaction'] ?? '');
        $totalReacts = (int)($p['total_reactions'] ?? 0);
        $emojiMap = ['like' => '👍', 'love' => '❤️', 'haha' => '😂', 'wow' => '😮', 'sad' => '😢', 'angry' => '😡'];
        $reactBtns = '';
        if ($viewer) {
            $mainCls = $myReact !== '' ? ' active' : '';
            $mainIcon = $myReact !== '' ? '<span aria-hidden="true">' . ($emojiMap[$myReact] ?? '👍') . '</span>' : Icons::svg('thumbs-up', 16);
            $mainLbl = $myReact !== '' ? ucfirst($myReact) : 'Like';
            $pickerItems = '';
            foreach (['like' => 'Like', 'love' => 'Love', 'haha' => 'Haha', 'wow' => 'Wow', 'sad' => 'Sad', 'angry' => 'Angry'] as $rKey => $rLbl) {
                $cnt = (int)($p['reactions'][$rKey] ?? 0);
                $pCls = $myReact === $rKey ? ' active' : '';
                $pickerItems .= '<button type="button" class="icon-btn-sm' . $pCls . ' js-react-btn" data-post="' . $pid . '" data-type="' . $rKey . '" data-active="' . ($myReact === $rKey ? '1' : '0') . '" title="' . $rLbl . '">' . $emojiMap[$rKey] . ' ' . $rLbl . ($cnt > 0 ? " ({$cnt})" : '') . '</button>';
            }
            $reactBtns = '<div class="popover-wrap">
              <button type="button" class="icon-btn-sm' . $mainCls . ' js-popover-toggle" data-target="react-pop-' . $pid . '" title="React to post" aria-label="Choose reaction">'
                . $mainIcon . '<span>' . $mainLbl . ($totalReacts > 0 ? " ({$totalReacts})" : '') . '</span>
              </button>
              <div class="popover-menu" id="react-pop-' . $pid . '" role="menu" style="flex-wrap:wrap;min-width:280px;">' . $pickerItems . '</div>
            </div>';
        }

        // Top-right three-dot menu (Edit, Delete, Hide, Report)
        $topMenu = '';
        if ($viewer) {
            $menuItems = '';
            if (!empty($p['is_owner'])) {
                $menuItems .= '<a class="popover-item" href="/post/' . $pid . '#edit">' . Icons::svg('edit-3', 16) . '<span>Edit Post</span></a>';
                $menuItems .= '<form method="post" action="/post/' . $pid . '/delete" style="margin:0;" onsubmit="return confirm(\'Delete this post?\');"><input type="hidden" name="csrf_token" value="' . $csrf . '"><button class="popover-item" type="submit" style="color:var(--color-danger);">' . Icons::svg('trash-2', 16) . '<span>Delete Post</span></button></form>';
            }
            $menuItems .= '<form method="post" action="/post/' . $pid . '/hide" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><button class="popover-item" type="submit">' . Icons::svg('eye-off', 16) . '<span>Hide Post</span></button></form>';
            $menuItems .= '<a class="popover-item" href="/post/' . $pid . '#report">' . Icons::svg('flag', 16) . '<span>Report Post</span></a>';

            $topMenu = '<div class="popover-wrap">
              <button type="button" class="icon-btn-sm js-popover-toggle" data-target="post-menu-' . $pid . '" title="Post options" aria-label="Post options">' . Icons::svg('more-horizontal', 16) . '</button>
              <div class="popover-menu top-right" id="post-menu-' . $pid . '" role="menu">' . $menuItems . '</div>
            </div>';
        }

        $viewerActions = '';
        if ($viewer) {
            $saveLbl = !empty($p['is_saved']) ? 'Saved' : 'Save';
            $saveCls = !empty($p['is_saved']) ? ' active' : '';
            $viewerActions = '
              <form method="post" action="/post/' . $pid . '/repost" style="display:inline;margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><button class="icon-btn-sm" type="submit" title="Repost" aria-label="Repost">' . Icons::svg('repeat-2', 16) . '<span>Repost</span></button></form>
              <button type="button" class="icon-btn-sm js-share-btn" data-url="/post/' . $pid . '" title="Share Post" aria-label="Share Post">' . Icons::svg('share-2', 16) . '<span>Share</span></button>
              <button type="button" class="icon-btn-sm' . $saveCls . ' js-save-btn" data-post="' . $pid . '" data-saved="' . (!empty($p['is_saved']) ? '1' : '0') . '" title="' . $saveLbl . '" aria-label="' . $saveLbl . '">' . Icons::svg('bookmark', 16) . '<span>' . $saveLbl . '</span></button>';
        }

        $detailLink = $showDetailLink ? '<a class="icon-btn-sm" href="/post/' . $pid . '" title="Comments" aria-label="Comments">' . Icons::svg('message-circle', 16) . '<span>' . (int)$p['comment_count'] . '</span></a>' : '';

        return '<article class="card" style="padding:20px;" aria-label="Post by ' . Security::e((string)$p['display_name']) . '">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:12px;flex-wrap:nowrap;">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;flex:1;">
              ' . $avatar . '
              <div style="min-width:0;">
                <div style="word-break:break-word;"><a href="' . $authorUrl . '" style="font-weight:600;color:var(--color-text);">' . Security::e((string)$p['display_name']) . '</a>' . $badge . '</div>
                <div class="text-secondary" style="word-break:break-word;">@' . Security::e($uname !== '' ? $uname : 'member') . ' &middot; ' . Security::e((string)$p['created_at']) . ' &middot; ' . Security::e($visLabel) . $edited . '</div>
              </div>
            </div>
            <div style="flex-shrink:0;">' . $topMenu . '</div>
          </div>
          <div style="white-space:pre-wrap;word-break:break-word;font-size:15px;">' . $safeBody . '</div>
          ' . $repostHtml . $mediaHtml . '
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid var(--color-border);">
            <div style="display:flex;gap:6px;flex-wrap:wrap;">' . $reactBtns . '</div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">' . $detailLink . $viewerActions . '</div>
          </div>
        </article>';
    }

    public static function feedPage(array $feedData, string $activeFilter, array $viewer, ?string $error = null, ?string $success = null, array $sidebarData = []): string
    {
        $csrf = Security::e(Security::csrfToken());
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $tabs = '';
        foreach (['for_you' => 'For You', 'following' => 'Following', 'latest' => 'Latest'] as $k => $lbl) {
            $cls = $activeFilter === $k ? 'tab-link active' : 'tab-link';
            $tabs .= '<a class="' . $cls . '" href="/feed?filter=' . $k . '">' . $lbl . '</a>';
        }

        $cards = '';
        foreach ($feedData['posts'] as $p) {
            $cards .= self::renderPostCard($p, $viewer, true);
        }
        if ($cards === '') {
            $cards = '<div class="card"><h2 class="h2">No posts yet</h2><p class="text-secondary" style="margin:0;">Create your first post above or explore public profiles to follow.</p></div>';
        }

        $nextPage = !empty($feedData['has_more'])
            ? '<div style="text-align:center;margin-top:8px;"><a class="btn btn-secondary" href="/feed?filter=' . Security::e($activeFilter) . '&page=' . ((int)$feedData['page'] + 1) . '">Load More Posts</a></div>'
            : '';

        $trendingHtml = '';
        foreach (array_slice((array)($sidebarData['trending_hashtags'] ?? []), 0, 5) as $ht) {
            $rawTag = (string)($ht['tag_display'] ?? $ht['tag_normalized'] ?? $ht['tag'] ?? '');
            if ($rawTag === '') { continue; }
            $tag = Security::e($rawTag);
            $cnt = (int)($ht['usage_count'] ?? $ht['post_count'] ?? 0);
            $trendingHtml .= '<a href="/hashtag/' . rawurlencode($rawTag) . '" style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--color-border);text-decoration:none;color:inherit;">'
                . '<div><div style="font-weight:600;">#' . $tag . '</div><div class="text-secondary" style="font-size:12px;">' . $cnt . ' posts</div></div><span>&rsaquo;</span></a>';
        }
        if ($trendingHtml === '') {
            $trendingHtml = '<p class="text-secondary" style="font-size:13px;margin:0;">No trending hashtags yet. Use #hashtags in your posts!</p>';
        }

        $peopleHtml = '';
        foreach (array_slice((array)($sidebarData['suggested_users'] ?? []), 0, 4) as $su) {
            $suName = Security::e((string)($su['display_name'] ?? $su['username'] ?? 'User'));
            $suUname = Security::e((string)($su['username'] ?? ''));
            $peopleHtml .= '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--color-border);">'
                . '<a href="/profile/' . rawurlencode((string)($su['username'] ?? '')) . '" style="font-weight:600;color:inherit;text-decoration:none;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' . $suName . '<div class="text-secondary" style="font-size:12px;font-weight:400;">@' . $suUname . '</div></a>'
                . '<a class="btn btn-secondary" href="/profile/' . rawurlencode((string)($su['username'] ?? '')) . '" style="height:30px;padding:0 10px;font-size:12px;flex-shrink:0;">View</a></div>';
        }
        if ($peopleHtml === '') {
            $peopleHtml = '<p class="text-secondary" style="font-size:13px;margin:0;">Explore public profiles to connect.</p>';
        }

        $leftNav = '<aside class="feed-left-rail" style="display:flex;flex-direction:column;gap:6px;">
            <a href="/feed" class="btn btn-primary" style="justify-content:flex-start;background:#E72B83;border-color:#E72B83;">' . Icons::svg('house', 18) . '<span>Home</span></a>
            <a href="/explore" class="btn btn-secondary" style="justify-content:flex-start;">' . Icons::svg('compass', 18) . '<span>Explore</span></a>
            <a href="/messages" class="btn btn-secondary" style="justify-content:flex-start;">' . Icons::svg('message-circle', 18) . '<span>Messages</span></a>
            <a href="/saved" class="btn btn-secondary" style="justify-content:flex-start;">' . Icons::svg('bookmark', 18) . '<span>Saved</span></a>
            <a href="/settings/profile" class="btn btn-secondary" style="justify-content:flex-start;">' . Icons::svg('settings', 18) . '<span>Settings</span></a>
          </aside>';

        return '<style>.feed-shell{display:grid;grid-template-columns:220px minmax(0,1fr) 280px;gap:20px;align-items:start}@media(max-width:1024px){.feed-shell{grid-template-columns:1fr}.feed-left-rail,.feed-right-rail{display:none!important}}</style>
        <div class="container" style="padding:20px;max-width:1240px;">
          <div class="feed-shell">
            ' . $leftNav . '
            <div style="display:flex;flex-direction:column;gap:16px;min-width:0;">
              <section class="card">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
                  <h1 class="h1" style="margin:0;">Social Feed</h1>
                  <a class="btn btn-secondary" href="/feed?filter=' . Security::e($activeFilter) . '">Refresh</a>
                </div>
                ' . $errHtml . $okHtml . '
                <form method="post" action="/feed" enctype="multipart/form-data" id="post-composer">
                  <input type="hidden" name="csrf_token" value="' . $csrf . '">
                  <div class="form-group" style="margin-bottom:10px;">
                    <label class="form-label" for="post-content">Share an update, #hashtag, or @mention</label>
                    <textarea class="form-textarea" id="post-content" name="content" maxlength="5000" placeholder="What\'s on your mind?" style="min-height:86px;"></textarea>
                    <div class="text-secondary" id="char-count" style="text-align:right;margin-top:4px;">0 / 5000</div>
                  </div>
                  <div id="media-preview" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;"></div>
                  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                      <input class="form-input" id="post-media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" style="width:auto;max-width:250px;">
                      <button type="button" class="btn btn-secondary" id="clear-media-btn" style="display:none;height:36px;">Remove Media</button>
                      <select class="form-select" name="visibility" aria-label="Post audience" style="width:auto;height:40px;">
                        <option value="public">Public</option>
                        <option value="followers">Followers</option>
                        <option value="only_me">Only Me</option>
                      </select>
                    </div>
                    <button class="btn btn-primary" type="submit" style="background:#E72B83;border-color:#E72B83;">Post</button>
                  </div>
                </form>
              </section>
              <div class="tabs" role="navigation" aria-label="Feed Filters">' . $tabs . '</div>
              ' . $cards . $nextPage . '
            </div>
            <aside class="feed-right-rail" style="display:flex;flex-direction:column;gap:16px;">
              <div class="card"><h3 class="h2" style="margin:0 0 10px;font-size:1rem;">Trending Now</h3>' . $trendingHtml . '</div>
              <div class="card"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;"><h3 class="h2" style="margin:0;font-size:1rem;">People You May Know</h3><a href="/explore" style="font-size:12px;">See All</a></div>' . $peopleHtml . '</div>
            </aside>
          </div>
        </div>' . self::socialClientScript($csrf);
    }

    public static function postDetailPage(array $post, array $comments, ?array $viewer, ?string $error = null, ?string $success = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $pid = (int)$post['id'];
        $errHtml = $error ? '<div class="alert alert-error" role="alert">' . Security::e($error) . '</div>' : '';
        $okHtml = $success ? '<div class="alert alert-success" role="status">' . Security::e($success) . '</div>' : '';

        $editBox = '';
        if (!empty($post['is_owner'])) {
            $editBox = '<section class="card" id="edit">
              <h2 class="h2">Edit Post</h2>
              <form method="post" action="/post/' . $pid . '/edit">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <div class="form-group"><textarea class="form-textarea" name="content" maxlength="5000">' . Security::e((string)$post['content']) . '</textarea></div>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                  <select class="form-select" name="visibility" style="width:auto;">
                    <option value="public"' . ($post['visibility'] === 'public' ? ' selected' : '') . '>Public</option>
                    <option value="followers"' . ($post['visibility'] === 'followers' ? ' selected' : '') . '>Followers</option>
                    <option value="only_me"' . ($post['visibility'] === 'only_me' ? ' selected' : '') . '>Only Me</option>
                  </select>
                  <button class="btn btn-primary" type="submit">Save Edit</button>
                </div>
              </form>
            </section>';
        }

        $commentForm = $viewer
            ? '<form method="post" action="/post/' . $pid . '/comment" style="margin-bottom:16px;">
                 <input type="hidden" name="csrf_token" value="' . $csrf . '">
                 <div class="form-group"><label class="form-label" for="new-comment">Add a comment</label><textarea class="form-textarea" id="new-comment" name="content" required maxlength="2000" style="min-height:70px;"></textarea></div>
                 <button class="btn btn-primary" type="submit">Post Comment</button>
               </form>'
            : '<p class="text-secondary"><a href="/login">Sign in</a> to comment on this post.</p>';

        $cHtml = '';
        foreach ($comments as $c) {
            $cid = (int)$c['id'];
            $indent = $c['parent_comment_id'] ? 'margin-left:28px;border-left:2px solid var(--color-border);padding-left:12px;' : '';
            $isAuthor = $viewer && (int)$viewer['user_id'] === (int)$c['user_id'];
            $delBtn = ($isAuthor && empty($c['is_deleted']))
                ? '<form method="post" action="/comment/' . $cid . '/delete" style="display:inline;margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="post_id" value="' . $pid . '"><button class="btn btn-secondary" type="submit" style="height:28px;padding:0 8px;font-size:12px;">Delete</button></form>'
                : '';
            $replyForm = ($viewer && empty($c['is_deleted']))
                ? '<form method="post" action="/post/' . $pid . '/comment" style="display:flex;gap:6px;margin-top:6px;">
                     <input type="hidden" name="csrf_token" value="' . $csrf . '">
                     <input type="hidden" name="parent_comment_id" value="' . $cid . '">
                     <input class="form-input" name="content" placeholder="Reply..." required style="height:34px;font-size:13px;">
                     <button class="btn btn-secondary" type="submit" style="height:34px;padding:0 10px;font-size:12.5px;">Reply</button>
                   </form>'
                : '';
            $cHtml .= '<div style="padding:10px 0;border-bottom:1px solid var(--color-border);' . $indent . '">
              <div style="display:flex;justify-content:space-between;align-items:center;">
                <div><strong>' . Security::e((string)$c['display_name']) . '</strong> <span class="text-secondary">@' . Security::e((string)($c['username'] ?? '')) . ' &middot; ' . Security::e((string)$c['created_at']) . '</span></div>
                ' . $delBtn . '
              </div>
              <div style="margin-top:4px;white-space:pre-wrap;">' . Security::e((string)$c['content']) . '</div>
              ' . $replyForm . '
            </div>';
        }
        if ($cHtml === '') {
            $cHtml = '<p class="text-secondary" style="margin:0;">No comments yet.</p>';
        }

        $reportBox = $viewer
            ? '<section class="card"><h2 class="h3">Report Post</h2>
               <form method="post" action="/post/' . $pid . '/report" style="display:flex;gap:8px;flex-wrap:wrap;">
                 <input type="hidden" name="csrf_token" value="' . $csrf . '">
                 <input class="form-input" name="reason" required placeholder="Reason for reporting..." style="flex:1;min-width:200px;">
                 <button class="btn btn-secondary" type="submit">Report</button>
               </form></section>'
            : '';

        return '<div class="container" style="padding:24px 20px;max-width:860px;display:flex;flex-direction:column;gap:18px;">
          ' . $errHtml . $okHtml . self::renderPostCard($post, $viewer, false) . $editBox . '
          <section class="card">
            <h2 class="h2">Comments (' . count($comments) . ')</h2>
            ' . $commentForm . $cHtml . '
          </section>
          ' . $reportBox . '
        </div>' . self::socialClientScript($csrf);
    }

    public static function explorePage(array $data, ?array $viewer): string
    {
        $tags = '';
        foreach ($data['trending_hashtags'] as $t) {
            $tags .= '<a class="badge badge-info" href="/hashtag/' . Security::e((string)$t['normalized_tag']) . '">#' . Security::e((string)$t['normalized_tag']) . ' (' . (int)$t['post_count'] . ')</a> ';
        }
        $users = '';
        foreach ($data['suggested_users'] as $u) {
            $users .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--color-border);">
              <div><strong>' . Security::e((string)$u['display_name']) . '</strong> <span class="text-secondary">@' . Security::e((string)$u['username']) . '</span></div>
              <a class="btn btn-secondary" href="/profile/' . Security::e((string)$u['username']) . '" style="height:32px;padding:0 12px;font-size:12.5px;">View</a>
            </div>';
        }
        $posts = '';
        foreach ($data['posts'] as $p) {
            $posts .= self::renderPostCard($p, $viewer, true);
        }
        return '<div class="container" style="padding:24px 20px;max-width:960px;display:flex;flex-direction:column;gap:18px;">
          <section class="card">
            <h1 class="h1">Explore</h1>
            <p class="text-secondary">Discover trending hashtags, public posts, and verified profiles.</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">' . ($tags !== '' ? $tags : '<span class="text-secondary">No trending hashtags yet.</span>') . '</div>
          </section>
          <section class="card"><h2 class="h2">Suggested Public Profiles</h2>' . ($users !== '' ? $users : '<p class="text-secondary" style="margin:0;">No public profiles to suggest yet.</p>') . '</section>
          ' . ($posts !== '' ? $posts : '<div class="card"><p class="text-secondary" style="margin:0;">No public posts yet.</p></div>') . '
        </div>' . self::socialClientScript(Security::e(Security::csrfToken()));
    }

    public static function searchPage(string $q, array $res, ?array $viewer): string
    {
        $uHtml = '';
        foreach ($res['users'] ?? [] as $u) {
            $uHtml .= '<div style="padding:8px 0;border-bottom:1px solid var(--color-border);"><a href="/profile/' . Security::e((string)$u['username']) . '"><strong>' . Security::e((string)$u['display_name']) . '</strong> @' . Security::e((string)$u['username']) . '</a></div>';
        }
        $hHtml = '';
        foreach ($res['hashtags'] ?? [] as $h) {
            $hHtml .= '<a class="badge badge-info" href="/hashtag/' . Security::e((string)$h['normalized_tag']) . '">#' . Security::e((string)$h['normalized_tag']) . ' (' . (int)$h['post_count'] . ')</a> ';
        }
        $pHtml = '';
        foreach ($res['posts'] ?? [] as $p) {
            $pHtml .= self::renderPostCard($p, $viewer, true);
        }

        return '<div class="container" style="padding:24px 20px;max-width:900px;display:flex;flex-direction:column;gap:18px;">
          <section class="card">
            <h1 class="h1">Search</h1>
            <form method="get" action="/search" style="display:flex;gap:10px;flex-wrap:wrap;">
              <input class="form-input" name="q" value="' . Security::e($q) . '" placeholder="Search people, posts, or #hashtags..." style="flex:1;min-width:220px;">
              <button class="btn btn-primary" type="submit">Search</button>
            </form>
          </section>
          ' . ($q !== '' ? '
          <section class="card"><h2 class="h2">People</h2>' . ($uHtml !== '' ? $uHtml : '<p class="text-secondary" style="margin:0;">No matching people found.</p>') . '</section>
          <section class="card"><h2 class="h2">Hashtags</h2><div>' . ($hHtml !== '' ? $hHtml : '<p class="text-secondary" style="margin:0;">No matching hashtags found.</p>') . '</div></section>
          ' . ($pHtml !== '' ? $pHtml : '<div class="card"><p class="text-secondary" style="margin:0;">No matching public posts found.</p></div>') : '') . '
        </div>' . self::socialClientScript(Security::e(Security::csrfToken()));
    }

    public static function savedPage(array $data, array $viewer): string
    {
        $cards = '';
        foreach ($data['posts'] as $p) {
            $cards .= self::renderPostCard($p, $viewer, true);
        }
        return '<div class="container" style="padding:24px 20px;max-width:860px;display:flex;flex-direction:column;gap:18px;">
          <section class="card"><h1 class="h1" style="margin-bottom:4px;">Saved Posts</h1><p class="text-secondary" style="margin:0;">Only you can see your saved posts.</p></section>
          ' . ($cards !== '' ? $cards : '<div class="card"><p class="text-secondary" style="margin:0;">You have no saved posts yet.</p></div>') . '
        </div>' . self::socialClientScript(Security::e(Security::csrfToken()));
    }

    public static function hashtagPage(string $tag, array $posts, ?array $viewer): string
    {
        $cards = '';
        foreach ($posts as $p) {
            $cards .= self::renderPostCard($p, $viewer, true);
        }
        return '<div class="container" style="padding:24px 20px;max-width:860px;display:flex;flex-direction:column;gap:18px;">
          <section class="card"><h1 class="h1" style="margin:0;">#' . Security::e($tag) . '</h1></section>
          ' . ($cards !== '' ? $cards : '<div class="card"><p class="text-secondary" style="margin:0;">No visible posts for this hashtag.</p></div>') . '
        </div>' . self::socialClientScript(Security::e(Security::csrfToken()));
    }

    public static function followListPage(string $title, array $target, array $users): string
    {
        $rows = '';
        foreach ($users as $u) {
            $rows .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--color-border);">
              <div><strong>' . Security::e((string)$u['display_name']) . '</strong> <span class="text-secondary">@' . Security::e((string)$u['username']) . '</span></div>
              <a class="btn btn-secondary" href="/profile/' . Security::e((string)$u['username']) . '" style="height:32px;padding:0 12px;font-size:12.5px;">View Profile</a>
            </div>';
        }
        return '<div class="container" style="padding:24px 20px;max-width:760px;">
          <section class="card">
            <h1 class="h1">' . Security::e($title) . ' — ' . Security::e((string)$target['display_name']) . '</h1>
            ' . ($rows !== '' ? $rows : '<p class="text-secondary" style="margin:0;">No users to display.</p>') . '
          </section>
        </div>';
    }

    public static function notificationsPage(array $items): string
    {
        $csrf = Security::e(Security::csrfToken());
        $rows = '';
        foreach ($items as $n) {
            $unread = empty($n['is_read']) ? '<span class="badge badge-info">Unread</span> ' : '';
            $link = !empty($n['action_url']) ? '<a href="' . Security::e((string)$n['action_url']) . '">Open</a>' : '';
            $toggle = '<form method="post" action="/notifications" style="display:inline;margin:0;">
              <input type="hidden" name="csrf_token" value="' . $csrf . '">
              <input type="hidden" name="action" value="' . (empty($n['is_read']) ? 'mark_read' : 'mark_unread') . '">
              <input type="hidden" name="notification_id" value="' . (int)$n['id'] . '">
              <button class="btn btn-secondary" type="submit" style="height:30px;padding:0 10px;font-size:12px;">' . (empty($n['is_read']) ? 'Mark Read' : 'Mark Unread') . '</button>
            </form>';
            $rows .= '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--color-border);flex-wrap:wrap;">
              <div>' . $unread . '<strong>' . Security::e((string)$n['title']) . '</strong> &middot; ' . Security::e((string)$n['message']) . ' ' . $link . '<div class="text-secondary">' . Security::e((string)$n['created_at']) . '</div></div>
              ' . $toggle . '
            </div>';
        }

        return '<div class="container" style="padding:24px 20px;max-width:860px;">
          <section class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
              <h1 class="h1" style="margin:0;">Notifications</h1>
              <form method="post" action="/notifications" style="margin:0;">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="mark_all_read">
                <button class="btn btn-secondary" type="submit">Mark All Read</button>
              </form>
            </div>
            ' . ($rows !== '' ? $rows : '<p class="text-secondary" style="margin:0;">You have no notifications yet.</p>') . '
          </section>
        </div>';
    }

    public static function socialClientScript(string $csrf): string
    {
        return '<script>
        (function(){
          const ta = document.getElementById("post-content");
          const cc = document.getElementById("char-count");
          if (ta && cc) {
            ta.addEventListener("input", function(){ cc.textContent = ta.value.length + " / 5000"; });
          }
          const mediaIn = document.getElementById("post-media");
          const preview = document.getElementById("media-preview");
          const clearBtn = document.getElementById("clear-media-btn");
          if (mediaIn && preview && clearBtn) {
            mediaIn.addEventListener("change", function(){
              preview.innerHTML = "";
              clearBtn.style.display = mediaIn.files.length ? "inline-flex" : "none";
              Array.from(mediaIn.files).slice(0, 4).forEach(function(f){
                const chip = document.createElement("span");
                chip.className = "badge badge-info";
                chip.textContent = f.name;
                preview.appendChild(chip);
              });
            });
            clearBtn.addEventListener("click", function(){
              mediaIn.value = "";
              preview.innerHTML = "";
              clearBtn.style.display = "none";
            });
          }
          document.querySelectorAll(".js-popover-toggle").forEach(function(btn){
            btn.addEventListener("click", function(e){
              e.stopPropagation();
              const id = btn.getAttribute("data-target");
              const menu = document.getElementById(id);
              document.querySelectorAll(".popover-menu.open").forEach(function(m){ if (m !== menu) m.classList.remove("open"); });
              if (menu) menu.classList.toggle("open");
            });
          });
          document.addEventListener("click", function(){
            document.querySelectorAll(".popover-menu.open").forEach(function(m){ m.classList.remove("open"); });
          });
          document.querySelectorAll(".js-react-btn, .js-react-main").forEach(function(btn){
            btn.addEventListener("click", async function(){
              const pid = btn.getAttribute("data-post");
              const type = btn.getAttribute("data-type");
              const active = btn.getAttribute("data-active") === "1";
              const res = await fetch("/api/v1/posts/" + pid + "/reaction", {
                method: active ? "DELETE" : "PUT",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": "' . $csrf . '" },
                body: active ? null : JSON.stringify({ reaction_type: type })
              });
              if (res.ok) location.reload();
            });
          });
          document.querySelectorAll(".js-save-btn").forEach(function(btn){
            btn.addEventListener("click", async function(){
              const pid = btn.getAttribute("data-post");
              const saved = btn.getAttribute("data-saved") === "1";
              const res = await fetch("/api/v1/posts/" + pid + "/save", {
                method: saved ? "DELETE" : "POST",
                headers: { "X-CSRF-Token": "' . $csrf . '" }
              });
              if (res.ok) location.reload();
            });
          });
          document.querySelectorAll(".js-share-btn").forEach(function(btn){
            btn.addEventListener("click", async function(){
              const url = window.location.origin + btn.getAttribute("data-url");
              if (navigator.share) {
                try { await navigator.share({ title: "Alo Global Ecosystem", url }); return; } catch(e) {}
              }
              if (navigator.clipboard) {
                await navigator.clipboard.writeText(url);
                btn.textContent = "Copied!";
                setTimeout(function(){ btn.textContent = "Share"; }, 1500);
              }
            });
          });
        })();
        </script>';
    }
}
