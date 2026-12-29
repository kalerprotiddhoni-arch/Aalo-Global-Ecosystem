# HOMEPAGE NEXT UPDATE TASK LIST

| Task ID | Priority | Description | Affected File(s) | Current Status | Expected Result | Dependencies |
|---|---|---|---|---|---|---|
| HP-01 | P1 — High | Remove `#f97316` (orange) from `.alo-bottom-bar` dark-mode media query and enforce strict `#FFFFFF` / `#111111` / `#E72B83` palette | `public/index.php` | Open | Zero orange anywhere on `/` in both light and dark OS color schemes | Owner approval |
| HP-02 | P1 — High | Improve contrast of the hero subtitle (`"A global community platform..."`) over the full-bleed background slideshow | `public/index.php` | Open | Subtitle achieves >= 4.5:1 contrast across all 5 slideshow frames | Owner approval |
| HP-03 | P2 — Medium | Add a responsive mobile/tablet navigation drawer so `Markets`, `Business`, `Community`, and `Jobs` are accessible at `768×1024` and `375×812` | `src/View/Layout.php`, `public/assets/css/design-system.css` | Open | All 6 navigation items reachable on tablet and mobile without horizontal overflow | Owner approval |
| HP-04 | P2 — Medium | Decide and implement `Watch Intro` destination (real intro modal/video or `/explore` label alignment) and clickable links on the 6 feature cards | `public/index.php` | Open | Every feature card and `Watch Intro` CTA leads to an intentional destination | Owner decision |
| HP-05 | P2 — Medium | Wrap footer in semantic `<footer>` landmark and add real `About`, `Privacy`, `Terms`, `Help`, `Contact` routes/pages if required | `public/index.php`, `src/View/Layout.php` | Open | Accessible `<footer>` landmark and working informational pages | Owner decision |
| HP-06 | P2 — Medium | Implement genuine DB-backed statistics strip (real user/post/page counts only) or confirm omission of stats strip | `public/index.php` | Open | Either real SQLite-backed stats or confirmed clean omission (no fake numbers) | Owner decision |
| HP-07 | P3 — Low | Add functional `en`/`bn` language selector in header if multi-language UI switching is enabled for `/` | `src/View/Layout.php`, `src/Support/I18n.php` | Open | Working language switcher in header | Owner decision |
| HP-08 | P3 — Low | Extract `/` inline HTML/CSS into `src/View/HomeViews.php` and `design-system.css`, and lazy-load slides 2–5 | `public/index.php`, `public/assets/css/design-system.css` | Open | Cleaner MVC separation and faster initial page weight | None |
