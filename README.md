# Ashbi Portfolio Grid

A brand-neutral WordPress plugin for managing portfolio projects and showing them as a responsive, filterable video grid with an accessible playback dialog.

More free plugins from Ashbi: [docs/more-free-plugins.md](docs/more-free-plugins.md).

## What it does

Ashbi Portfolio Grid gives editors a portfolio content type (`ashbpg_project`) with structured credits and a video URL, then renders those projects anywhere through a single shortcode. Clicking a project opens a native `<dialog>` that plays the YouTube, Vimeo or direct video file. The plugin only adds content and a shortcode: it does not change the site's homepage, navigation, contact page, SEO metadata or theme layout, and it ships no brand assets, fonts, client media or contact details.

## Features

- **Portfolio post type** (`ashbpg_project`) with title, featured image, revisions and page attributes. Projects have no public URLs of their own; they appear wherever the shortcode is placed.
- **Prefixed names throughout**: the post type, taxonomies (`ashbpg_collection`, `ashbpg_artist`), meta keys (`ashbpg_client`, `ashbpg_video_link`, ...), option, nonces, AJAX actions and asset handles all start with `ashbpg`, so nothing collides with a theme or another plugin.
- **Opt-in upgrade move** (`includes/migrate.php`): versions up to 1.1.0 used the generic names `portfolio`, `portfolio_collection`, `portfolio_artist` and `subtitle`, `video_link`, `client`, `agency`, `director`, `editor`, `production_credit` (plus the pre-1.0 `image` and `portfolio_text` fields). Nothing moves automatically. A new site with no such data is marked current straight away. If old data exists, administrators see a notice with **Move them over** (renames the data in place, in batches, continuing by WP-Cron or a Continue button) or **Not mine — dismiss** (touches nothing), plus a warning when another theme or plugin registers `portfolio`. Meta on other content is never touched, term IDs and assignments are kept, and each site of a multisite network decides for itself. Old dashboard URLs (`edit.php?post_type=portfolio`, ...) redirect to the new screens.
- **Collection and Artist taxonomies** (`ashbpg_collection`, `ashbpg_artist`; hierarchical collections, flat artists), plus post tags for front-end filtering.
- **Project Details meta box**: grid subtitle, main video URL, and client, agency, director, editor and additional production credits. All fields are registered with `register_post_meta`, exposed to the REST API and sanitized on save.
- **`[ashbi_portfolio]` shortcode** that renders a 3-column grid (2 columns under 1024px, 1 column under 768px) with optional filter buttons by tag or Collection (`filter_by`).
- **Portfolio block** (`ashbpg/portfolio`, `blocks/portfolio/block.json`): server-rendered by the shortcode code, with sidebar settings and a live preview. New blocks show Collection filters; the bar appears only when the grid spans two or more Collections.
- **Create portfolio page** (Grid Studio): makes a draft page holding the block (or the shortcode where pages use the classic editor), remembers it in the `ashbpg_portfolio_page` option, and offers Preview, Edit and Publish. Running it again reuses the page; a trashed or deleted page is replaced.
- **Accessible video dialog**: native `<dialog>` with focus return, Escape to close, a focus-trap fallback for browsers without `showModal()`, and credits rendered with `textContent` so meta values cannot inject markup.
- **Sort Order screen** scoped by status, Collection and Artist: drag and drop (jQuery UI Sortable) or the Move up / Move down buttons on each row, announced to screen readers. Sorting one Collection or Artist keeps every other grid's order. Saves over AJAX and rejects stale or partial orderings.
- **Admin Overview page** with published and draft counts, quick links and a project checklist.
- **Scoped asset loading**: the grid CSS and JS load only where a grid is shown: in the `<head>` of singular pages whose content (or Elementor data) contains `[ashbi_portfolio`, `[pgtk_work` or the Portfolio block, and from the shortcode itself when a grid is rendered elsewhere (widgets, theme templates).
- **Draft previews**: on an authorized WordPress preview, editors also see projects they can edit. Public visitors only see published projects.
- **Safe uninstall**: projects, terms and credits are site content and are left in place when the plugin is deleted. Uninstall removes only the plugin's own bookkeeping on every site: the data-version and migration-status options, the migration lock, the scheduled continue job, the remembered portfolio page ID (the page itself stays), and the Collection hierarchy cache under both the old and new taxonomy names.

## Requirements

- WordPress 6.6 or newer and PHP 8.2 or newer (declared in the plugin header and `readme.txt`).
- Optional: Elementor. The shortcode works inside a Shortcode widget and shows a placeholder in the Elementor editor.

## Installation

1. Build a release zip:

   ```bash
   bash scripts/build-plugin.sh
   ```

   This writes `dist/ashbi-portfolio-grid-<version>.zip`: every file in the repository except those listed in `.distignore` (tests, docs, design sources, scripts, dotfiles, `.wordpress-org/`, source maps).
2. In WordPress, go to **Plugins > Add New > Upload Plugin**, upload the zip and activate it.
3. Add projects under **Portfolios**. Set a featured image and fill in **Project Details** (at least the video URL).
4. Optionally assign a Collection, Artist and tags, then publish.
5. Use **Portfolios > Sort Order** to set the display order.
6. Add `[ashbi_portfolio]` to a page (or an Elementor Shortcode widget).

Do not activate this alongside another plugin that uses the `ashbpg_` prefix. It is a separate plugin, not a drop-in replacement for one that uses different shortcodes or function names.

## Usage

`[ashbi_portfolio]` shows all published projects in display order (highest menu order first).

| Attribute | Example | Effect |
|---|---|---|
| `posts_per_page` | `posts_per_page="6"` | Limit the number of projects (1 to 100). Omit for all. |
| `collection` | `collection="campaigns"` | Only projects in this Collection (slug). |
| `artist` | `artist="creator-slug"` | Only projects for this Artist (slug). |
| `category` | `category="featured"` | Only projects with this post tag (slug). |
| `heading` | `heading="Selected work"` | Adds a visible `h1` above the grid. |
| `variant` | `variant="artist"` | Shows the agency credit (falling back to the subtitle) under each title. |
| `filters` | `filters="show"` | Adds filter buttons above the grid. |
| `filter_by` | `filter_by="collection"` | Filter buttons group by Collection instead of tag (default `tag`). |

Taxonomy filters combine with AND. Examples:

```text
[ashbi_portfolio collection="campaigns" filters="show"]
[ashbi_portfolio artist="creator-slug" heading="Selected work" variant="artist" posts_per_page="6"]
```

A project without a video URL still appears in the grid, but its button is disabled. If a project has no featured image, the grid falls back to a legacy `image` attachment ID meta field when present.

### Permissions

| Screen or action | Capability |
|---|---|
| Overview page | `edit_posts` |
| Sort Order page and saving order | `edit_others_posts`, plus `edit_post` on every reordered project, with a nonce |
| Saving Project Details | `edit_post` on the project, with a nonce |
| Create portfolio page | `edit_pages`, with a nonce |
| Publish the portfolio page | `publish_pages` and `edit_post` on that page, with a nonce |

## Project structure

```text
ashbi-portfolio-grid.php   Plugin header, constants, asset registration
includes/
  migrate.php                One-time rename of the 1.x generic names to ashbpg_ names
  post-type.php              Post type, taxonomies, post meta, meta box, list columns, old admin URL redirects
  shortcode.php              [ashbi_portfolio] renderer and credit helpers
  sort.php                   Sort Order admin page and AJAX handler
  admin.php                  Grid Studio page and plugin action link
  block.php                  Portfolio block registration and render callback
  quick-start.php            Create portfolio page and Publish handlers, Studio panel
blocks/portfolio/block.json  Portfolio block metadata
assets/js/block.js           Portfolio block editor controls (no build step)
assets/
  css/style.css, js/main.js  Front-end grid, filters and video dialog
  css/sort.css, js/sort.js   Sort Order screen
tests/                       Standalone PHP contract tests
tests/integration/           Migration and quick start tests run on real WordPress (wp-env) in CI
tests/browser-quick-start.cjs Playwright flow: Grid Studio, Create portfolio page, block preview
scripts/build-plugin.sh      Builds the release zip into dist/ (honours .distignore)
scripts/check-versions.sh    Checks header, ASHBPG_VERSION and Stable tag agree
scripts/plugin-check-gate.php Fails CI on any Plugin Check error or warning
docs/release-checklist.md    Steps for each release
uninstall.php                Removes the plugin's own options; keeps all content
```

## Development and tests

The tests are plain PHP scripts with lightweight WordPress function stubs, so they run without a WordPress install:

```bash
for test in tests/*-test.php; do php "$test" || break; done
bash scripts/check-versions.sh
```

GitHub Actions (`.github/workflows/ci.yml`) runs these on every push and pull request, along with PHP syntax linting, `node --check` on the JavaScript, the release build and a check of its contents, and WordPress Plugin Check on the unzipped release zip (any error or warning fails the job). A `wordpress` job starts WordPress with `@wordpress/env` (Docker) and runs `tests/integration/migration.php` and `tests/integration/quick-start.php` with `wp eval-file`, then the migration again after converting to multisite. A `browser` job runs `tests/browser-quick-start.cjs` in Chromium. Locally, with Docker:

```bash
npx @wordpress/env start
npx @wordpress/env run cli wp plugin activate ashbi-portfolio-grid
npx @wordpress/env run cli wp eval-file wp-content/plugins/ashbi-portfolio-grid/tests/integration/migration.php
```

Releases to WordPress.org follow [docs/release-checklist.md](docs/release-checklist.md) and are published by `.github/workflows/deploy-wporg.yml`.

## License

GPL-2.0-or-later. Copyright (c) 2026 Cameron Ashley. See [LICENSE](LICENSE). Versions before 1.1.0 were released under MIT.
