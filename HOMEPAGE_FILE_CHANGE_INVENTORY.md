# HOMEPAGE FILE CHANGE INVENTORY

*Note: Git is not initialized in `global-platform` (`GIT_AVAILABLE=NO`), so historical commit-by-commit attribution is not independently verifiable via Git. Below is the verified current inventory of all files powering the public homepage.*

| File Path | Purpose | Implementation Status | Changed / Unchanged (vs Phase 01 Baseline) | New / Existing | Related Section | Identified Issue | Recommended Next Action |
|---|---|---|---|---|---|---|---|
| `public/index.php` | Front controller & `/` public homepage HTML/JS | PARTIAL | Changed | Existing | Hero, Slideshow, 6 Feature Cards, Login Card, Bottom Bar, Footer | Contains `@media(prefers-color-scheme:dark){.alo-bottom-bar{background:#f97316}}`; subtitle contrast low over dark photo regions; inline HTML/CSS | Remove `#f97316`; add subtle text backdrop/contrast; extract view to `HomeViews.php` |
| `src/View/Layout.php` | Shared header, nav, and HTML shell | PARTIAL | Changed | Existing | Header & Navigation | Missing language selector & header `Sign In` button; tablet/mobile hides `Markets`, `Business`, `Community`, `Jobs` without mobile menu | Add mobile menu drawer and confirm if language selector / header `Sign In` are wanted |
| `src/View/Icons.php` | Lucide-style inline SVG icon registry | PASS | Changed | Existing | Header & Feature Card Icons | None | Keep consistent; add globe/chevron icons if language selector is added |
| `src/Auth/AuthViews.php` | `/signup` & `/login` views with 5-slide backdrop | PASS | Changed | Existing | Create Account & Login Pages | None on `/signup` | Keep aligned with `/` brand colors |
| `public/assets/css/design-system.css` | Global CSS tokens (`#FFFFFF`, `#111111`, `#E72B83`) & 3D hover styles | PASS | Changed | Existing | Global Styling & 3D Motion | None | Move inline `/` `<style>` rules here |
| `public/assets/logo.svg` | Official Alo SVG logo (`32×32`) | PASS | Unchanged | Existing | Header Brand | None | Keep as-is |
| `public/assets/hero-team.jpg` | Community slideshow image (`1344×756`, 521 KB) | PASS | New | New | Hero Slideshow | Total 5 JPEGs = 2.45 MB | Optionally optimize/lazy-load slides 2–5 |
| `public/assets/hero-business.jpg` | Business slideshow image (`1344×756`, 386 KB) | PASS | New | New | Hero Slideshow | Same as above | Optionally optimize/lazy-load |
| `public/assets/hero-markets.jpg` | Markets slideshow image (`1344×756`, 656 KB) | PASS | New | New | Hero Slideshow | Same as above | Optionally optimize/lazy-load |
| `public/assets/hero-jobs.jpg` | Jobs slideshow image (`1344×756`, 650 KB) | PASS | New | New | Hero Slideshow | Same as above | Optionally optimize/lazy-load |
| `public/assets/hero-media.jpg` | Explore/Media slideshow image (`1344×756`, 357 KB) | PASS | New | New | Hero Slideshow | Same as above | Optionally optimize/lazy-load |
