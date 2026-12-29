<?php
declare(strict_types=1);

namespace App\View;

use App\Support\Security;

require_once __DIR__ . '/Icons.php';

/**
 * Shared accessible HTML layout with Icon-First Desktop & Mobile Bottom Navigation.
 */
final class Layout
{
    public static function render(string $title, string $bodyHtml, ?array $user = null, string $lang = 'en'): void
    {
        $safeTitle = Security::e($title);
        $csrf = Security::e(Security::csrfToken());
        $curPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        $navItem = static function (string $href, string $icon, string $label, string $activePrefix) use ($curPath): string {
            $isActive = ($curPath === $href) || ($activePrefix !== '/' && str_starts_with($curPath, $activePrefix));
            $cls = 'nav-icon-link' . ($isActive ? ' active' : '');
            $aria = $isActive ? ' aria-current="page"' : '';
            return '<a class="' . $cls . '" href="' . $href . '" title="' . Security::e($label) . '"' . $aria . '>'
                . Icons::svg($icon, 20, 'icon-nav')
                . '<span class="nav-icon-label">' . Security::e($label) . '</span></a>';
        };

        if ($user) {
            $profileHref = !empty($user['username']) ? '/profile/' . rawurlencode((string)$user['username']) : '/settings/profile';
            $isProfileActive = str_starts_with($curPath, '/profile') || str_starts_with($curPath, '/settings') || $curPath === '/saved';
            $desktopNav = $navItem('/search', 'search', 'Search', '/search')
                . $navItem('/notifications', 'bell', 'Notifications', '/notifications')
                . '<div class="popover-wrap">
                     <button type="button" id="header-profile-btn" class="nav-icon-link' . ($isProfileActive ? ' active' : '') . '" aria-haspopup="true" aria-expanded="false" title="Profile &amp; Account">'
                       . Icons::svg('user-round', 20, 'icon-nav')
                       . '<span class="nav-icon-label">Profile</span>
                     </button>
                     <div class="popover-menu top-right" id="header-profile-menu" role="menu">
                       <a class="popover-item" href="' . $profileHref . '">' . Icons::svg('user-round', 16) . '<span>My Profile</span></a>
                       <a class="popover-item" href="/pages">' . Icons::svg('plus-square', 16) . '<span>My Pages / Create Page</span></a>
                       <a class="popover-item" href="/saved">' . Icons::svg('bookmark', 16) . '<span>Saved Posts</span></a>
                       <a class="popover-item" href="/settings/profile">' . Icons::svg('settings', 16) . '<span>Settings</span></a>
                       <form method="post" action="/logout" style="margin:0;">
                         <input type="hidden" name="csrf_token" value="' . $csrf . '">
                         <button class="popover-item" type="submit" style="color:var(--color-danger);">' . Icons::svg('log-out', 16) . '<span>Log Out</span></button>
                       </form>
                     </div>
                   </div>';

            $mobileUtility = '<a class="icon-btn" href="/search" aria-label="Search" title="Search">' . Icons::svg('search', 20) . '</a>
                <a class="icon-btn" href="/settings/profile" aria-label="Settings" title="Settings">' . Icons::svg('settings', 20) . '</a>
                <form method="post" action="/logout" style="margin:0;display:inline;">
                  <input type="hidden" name="csrf_token" value="' . $csrf . '">
                  <button class="icon-btn" type="submit" aria-label="Log Out" title="Log Out">' . Icons::svg('log-out', 20) . '</button>
                </form>';

            $mItem = static function (string $href, string $icon, string $label, string $activePrefix) use ($curPath): string {
                $isActive = ($curPath === $href) || ($activePrefix !== '/' && str_starts_with($curPath, $activePrefix));
                $cls = 'mobile-nav-item' . ($isActive ? ' active' : '');
                $aria = $isActive ? ' aria-current="page"' : '';
                return '<a class="' . $cls . '" href="' . $href . '"' . $aria . '>'
                    . Icons::svg($icon, 22, 'icon-mobile')
                    . '<span>' . Security::e($label) . '</span></a>';
            };

            $mobileBottomNav = '<nav class="mobile-bottom-nav" aria-label="Mobile Navigation">'
                . $mItem('/feed', 'house', 'Home', '/feed')
                . $mItem('/explore', 'compass', 'Explore', '/explore')
                . $mItem('/messages', 'message-circle', 'Messages', '/messages')
                . $mItem('/notifications', 'bell', 'Alerts', '/notifications')
                . $mItem($profileHref, 'user-round', 'Profile', '/profile')
                . '</nav>';
        } else {
            $desktopNav = $navItem('/', 'house', 'Home', '/')
                . $navItem('/explore', 'compass', 'Explore', '/explore')
                . $navItem('/marketplace', 'trending-up', 'Markets', '/marketplace')
                . $navItem('/pages', 'briefcase', 'Business', '/pages')
                . $navItem('/explore#community', 'users', 'Community', '/explore#')
                . $navItem('/jobs', 'briefcase', 'Jobs', '/jobs');
            $mobileUtility = '<a class="icon-btn" href="/explore" aria-label="Explore" title="Explore">' . Icons::svg('compass', 20) . '</a>
                <a class="icon-btn" href="/search" aria-label="Search" title="Search">' . Icons::svg('search', 20) . '</a>
                <button type="button" id="mobile-menu-btn" class="icon-btn" aria-label="Open navigation menu" aria-expanded="false" aria-controls="mobile-nav-drawer" title="Menu">' . Icons::svg('menu', 20) . '</button>';
            $mobileBottomNav = '<div id="mobile-nav-backdrop" class="mobile-drawer-backdrop" hidden></div>
              <aside id="mobile-nav-drawer" class="mobile-drawer" role="dialog" aria-modal="true" aria-label="Mobile Navigation" hidden>
                <div class="mobile-drawer-head">
                  <strong>Alo Navigation</strong>
                  <button type="button" id="mobile-menu-close" class="icon-btn" aria-label="Close navigation menu">' . Icons::svg('x', 20) . '</button>
                </div>
                <nav class="mobile-drawer-links" aria-label="Mobile Menu">
                  <a class="mobile-drawer-link" href="/">' . Icons::svg('house', 18) . '<span>Home</span></a>
                  <a class="mobile-drawer-link" href="/explore">' . Icons::svg('compass', 18) . '<span>Explore</span></a>
                  <a class="mobile-drawer-link" href="/marketplace">' . Icons::svg('trending-up', 18) . '<span>Markets</span></a>
                  <a class="mobile-drawer-link" href="/pages">' . Icons::svg('briefcase', 18) . '<span>Business</span></a>
                  <a class="mobile-drawer-link" href="/explore#community">' . Icons::svg('users', 18) . '<span>Community</span></a>
                  <a class="mobile-drawer-link" href="/jobs">' . Icons::svg('briefcase', 18) . '<span>Jobs</span></a>
                  <a class="mobile-drawer-link mobile-drawer-cta" href="/login">' . Icons::svg('log-in', 18) . '<span>Sign In</span></a>
                </nav>
              </aside>';
        }

        echo '<!DOCTYPE html>
<html lang="' . Security::e($lang) . '">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>' . $safeTitle . ' — Alo Global Ecosystem</title>
  <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/design-system.css?v=2.1">
</head>
<body class="' . ($user ? 'has-mobile-nav' : '') . '">
  <header class="site-header">
    <div class="site-header-inner">
      <a class="brand-link" href="/">
        <img src="/assets/logo.svg" alt="Alo Logo" width="32" height="32" style="border-radius:8px;display:block;flex-shrink:0;">
        <span>Alo Global Ecosystem</span>
      </a>
      <nav class="header-nav desktop-only-nav" aria-label="Primary Navigation">
        ' . $desktopNav . '
      </nav>
      <div class="mobile-only-nav" aria-label="Quick Actions">
        ' . $mobileUtility . '
      </div>
    </div>
  </header>
  <main>' . $bodyHtml . '</main>
  ' . $mobileBottomNav . '
  <script>
  (function(){
    const pBtn = document.getElementById("header-profile-btn");
    const pMenu = document.getElementById("header-profile-menu");
    if (pBtn && pMenu) {
      pBtn.addEventListener("click", function(e){
        e.stopPropagation();
        const open = pMenu.classList.toggle("open");
        pBtn.setAttribute("aria-expanded", open ? "true" : "false");
      });
      document.addEventListener("click", function(){
        pMenu.classList.remove("open");
        pBtn.setAttribute("aria-expanded", "false");
      });
    }
    const mBtn = document.getElementById("mobile-menu-btn");
    const mDrawer = document.getElementById("mobile-nav-drawer");
    const mBackdrop = document.getElementById("mobile-nav-backdrop");
    const mClose = document.getElementById("mobile-menu-close");
    if (mBtn && mDrawer && mBackdrop) {
      const openDrawer = function(){
        mDrawer.hidden = false;
        mBackdrop.hidden = false;
        mBtn.setAttribute("aria-expanded", "true");
        if (mClose) { mClose.focus(); }
      };
      const closeDrawer = function(){
        mDrawer.hidden = true;
        mBackdrop.hidden = true;
        mBtn.setAttribute("aria-expanded", "false");
        mBtn.focus();
      };
      mBtn.addEventListener("click", openDrawer);
      if (mClose) { mClose.addEventListener("click", closeDrawer); }
      mBackdrop.addEventListener("click", closeDrawer);
      mDrawer.querySelectorAll("a").forEach(function(a){
        a.addEventListener("click", function(){ mDrawer.hidden = true; mBackdrop.hidden = true; mBtn.setAttribute("aria-expanded", "false"); });
      });
      document.addEventListener("keydown", function(e){
        if (e.key === "Escape" && !mDrawer.hidden) { closeDrawer(); }
      });
    }
  })();
  </script>
</body>
</html>';
    }
}
