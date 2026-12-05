# Release checklist

Adapted from Ashbi Mega Menu's release checklist for Ashbi Portfolio Grid (slug `ashbi-portfolio-grid`).

Copy this list into the release pull request or tracking issue for each version and tick items only when they have been done for **that** version's commit. Link the evidence (CI run, screenshots, notes) next to each item. Checklist version: 1 (2026-12-03).

Release: `x.y.z` · Commit: `<sha>` · Release pull request: `#…` · CI run: `<CI run URL>`

## 1. Version and notes

- [ ] Version bumped in `ashbi-portfolio-grid.php` (header `Version:` and `ASHBPG_VERSION`) and `readme.txt` (`Stable tag`); `bash scripts/check-versions.sh` passes.
- [ ] `Tested up to` in `readme.txt` matches the newest WordPress version actually tested. `tests/readme-test.php` pins the value, so update it in the same commit.
- [ ] The `readme.txt` changelog describes user-facing changes in plain language, with no claims beyond what was tested.
- [ ] Upgrade notice added to `readme.txt` if existing sites need to do anything.

## 2. Build and package

- [ ] Clean checkout of the release commit: `bash scripts/build-plugin.sh` produces `dist/ashbi-portfolio-grid-x.y.z.zip`.
- [ ] Package contents reviewed with `zipinfo -1 dist/ashbi-portfolio-grid-x.y.z.zip`: `ashbi-portfolio-grid.php`, `uninstall.php`, `includes/`, `assets/`, `readme.txt` and `LICENSE` only. No tests, docs, scripts, dotfiles, `.wordpress-org/`, `node_modules`, source maps, credentials or client content. Anything new to leave out goes in `.distignore` (and `.gitattributes` export-ignore).
- [ ] `tests/package-test.php` passes (it builds a zip from a copy of the repository seeded with files that must never ship).

## 3. Automated checks (all on the release commit)

- [ ] CI (`.github/workflows/ci.yml`) green: PHP syntax, JavaScript syntax, versions agree, every `tests/*-test.php`, the release-boundary check, and **Plugin Check** on the unzipped release zip (no errors; warnings reviewed and either fixed or noted here with a reason).

## 4. Manual QA

On a staging site running the minimum (WordPress 6.6, PHP 8.2) and the newest WordPress, using the release ZIP (not the repository):

- [ ] Fresh install and activation; **Portfolios → Grid Studio** loads with a live preview.
- [ ] Update from the previous release: existing projects, credits, order and shortcodes (`[ashbi_portfolio]` and the old `[pgtk_work]`) render unchanged.
- [ ] Update from 1.1.0 on a copy of a real site: page loads alone move nothing; an administrator sees "Found N projects … Move them over?" on the dashboard and Projects screens; after **Move them over** (and the notice's Continue / cron on large sites) no `portfolio`, `portfolio_collection` or `portfolio_artist` rows remain, `ashbpg_db_version` is `2`, Collections and Artists keep their projects, and an old bookmark to `edit.php?post_type=portfolio` opens the projects list.
- [ ] Fresh install on a site whose theme registers its own `portfolio` post type with posts: activation moves nothing, the notice warns that another theme or plugin owns `portfolio`, and **Not mine** hides it for good without touching any post.
- [ ] Add a project → set order in **Sort Order** → copy a shortcode from Grid Studio → paste into a page (Shortcode block, classic editor, Elementor Shortcode widget) → open a project's video (YouTube, Vimeo and an MP4).
- [ ] A grid in a widget or theme template is styled and its pop-up works.
- [ ] A page without the shortcode loads none of the plugin's CSS or JS.
- [ ] Block theme and classic theme.
- [ ] Current Chrome, Firefox and Safari; record exact versions.
- [ ] Keyboard pass of the grid, filters and pop-up (focus returns to the project on close).
- [ ] Deactivate keeps projects; delete keeps projects, credits, Collections and Artists and removes only the plugin's own options (`ashbpg_db_version`, `ashbpg_migration_status`, `ashbpg_migration_lock`) and its scheduled migration step.

## 5. Directory assets

- [ ] `.wordpress-org/` holds `icon-128x128.png`, `icon-256x256.png` (and `icon.svg`), `banner-772x250.png`, `banner-1544x500.png` and `screenshot-1.png` … `screenshot-4.png`, matching the current UI.
- [ ] Icon and banners are rendered from `design/brand/icon.svg` and `design/brand/banner.svg` with `bash scripts/build-wporg-art.sh` (needs `rsvg-convert`). Edit the SVGs, re-run it and look at each PNG; screenshots are real captures and are not generated.
- [ ] The `== Screenshots ==` captions in `readme.txt` match the images, in order.

## 6. Publish

- [ ] Git tag `vx.y.z` on the release commit; GitHub release created with the changelog.
- [ ] WordPress.org (after directory approval and once the `SVN_USERNAME` / `SVN_PASSWORD` secrets and the `wordpress-org` environment exist): publishing the GitHub release runs **Deploy to WordPress.org** (`.github/workflows/deploy-wporg.yml`), which checks the tag matches the version, runs the tests, builds the ZIP, commits the unzipped package to `trunk`, tags it, updates `assets/` from `.wordpress-org/` and attaches the ZIP and `SHA256SUMS` to the GitHub release. Approve the `wordpress-org` environment when asked.
- [ ] After publication: the plugin page at `https://wordpress.org/plugins/ashbi-portfolio-grid/` shows the new version, banner, icon and screenshots, and the downloaded ZIP has the same files as `dist/ashbi-portfolio-grid-x.y.z.zip`.

## 7. After release

- [ ] Watch new issues and the support forum for a few days.
- [ ] Note any problem found after release here, with the follow-up issue.
