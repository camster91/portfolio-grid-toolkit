# Portfolio page in one click — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use `- [ ]`.

**Goal:** A native Portfolio block, Collection filters, and a "Create portfolio page" button on Grid Studio.

**Architecture:** The block is registered from `blocks/portfolio/block.json` with a PHP `render_callback` that maps block attributes to `ashbpg_work_shortcode()`. The editor script is plain JS on `wp.*` globals (no build). The page button is two `admin-post.php` actions in a new `includes/quick-start.php`.

**Tech Stack:** PHP 8.2, WordPress 6.6+, plain JS, wp-env + Playwright in CI.

**Spec:** `docs/superpowers/specs/2026-12-05-portfolio-quick-start-design.md`

## Global Constraints

- WordPress 6.6, PHP 8.2. Text domain `ashbi-portfolio-grid`; translator comments on placeholders.
- Shortcode defaults unchanged: `filters="hide"`, tag filters.
- No remote calls; no build step; Plugin Check strict clean.
- Version stays 1.2.0 (unreleased); changelog lines go under 1.2.0.

## Review Focus

1. A grid whose projects all sit in one Collection: Collection filter bar must not appear (a lone "All" button is noise).
2. A project in two Collections must show under both filters.
3. Create page run twice, or after the page is trashed/permanently deleted: one live page, never two; a trashed page is not reused.
4. A user with `edit_pages` but not `publish_pages` (Contributor-like custom role): can create a draft, sees no Publish button, and a forged Publish POST is refused.
5. A page that uses only the block (no shortcode text) still gets the grid CSS/JS in `<head>`.

---

### Task 1: `filter_by` on the renderer

**Files:** Modify `includes/shortcode.php`, `includes/admin.php` (`ashbpg_preview_atts`, Studio field). Test: `tests/shortcode-items-test.php`, `tests/studio-test.php`.

**Produces:** shortcode attribute `filter_by` = `tag` (default) | `collection`.

- [ ] Test: with `filters="show" filter_by="collection"`, items' `data-tags` hold Collection term IDs and the filter bar lists Collections; with one Collection in the grid, no filter bar; default still uses tags.
- [ ] Test: `ashbpg_preview_atts( array( 'filter_by' => 'collection' ) )['filter_by'] === 'collection'`; junk → `tag`.
- [ ] Run, see FAIL. Implement. Run, see PASS. Commit.

### Task 2: Portfolio block

**Files:** Create `blocks/portfolio/block.json`, `assets/js/block.js`, `includes/block.php`; modify `ashbi-portfolio-grid.php` (require, asset detection). Test: `tests/block-test.php` (contract), `tests/integration/quick-start.php` (wp-env), `tests/browser-block.cjs` (Playwright), CI jobs.

**Produces:** block `ashbpg/portfolio`; `ashbpg_render_block( array $attributes ): string`; `ashbpg_block_atts( array $attributes ): array` (shortcode atts). Defaults: layout grid, columns 3, look minimal, theme light, accent '', collection '', limit 0, heading '', filters true, filterBy 'collection'.

- [ ] Contract test: block.json name/attributes/defaults/`apiVersion` 3; `ashbpg_block_atts` maps camelCase and defaults (`filters` → `show`, `filterBy` → `filter_by` `collection`, limit 0 → no limit) and drops unknown keys.
- [ ] Integration test: block registered; `do_blocks('<!-- wp:ashbpg/portfolio /-->')` contains `ashbpg-container`; a page with only the block enqueues `ashbpg-style` on `wp_enqueue_scripts`.
- [ ] Browser test: insert block in a new post, ServerSideRender shows `.ashbpg-container`, no page errors.
- [ ] Run, see FAIL. Implement. Run, see PASS. Commit.

### Task 3: Create portfolio page

**Files:** Create `includes/quick-start.php`; modify `includes/admin.php` (button + result panel), `uninstall.php`. Test: `tests/integration/quick-start.php`, `tests/uninstall-test.php`.

**Produces:** `ashbpg_portfolio_page_id(): int` (live page or 0), `ashbpg_portfolio_page_content(): string`, actions `admin_post_ashbpg_create_page`, `admin_post_ashbpg_publish_page`; option `ashbpg_portfolio_page`.

- [ ] Tests: create makes one draft page with the block; second run reuses it; after trash, a new page; after force delete, a new page; bad nonce dies; subscriber dies; `edit_pages`-only user can create but publish dies; publish makes it `publish`; publish of a different page ID is refused; content is the shortcode when `use_block_editor_for_post_type` is filtered false; uninstall deletes `ashbpg_portfolio_page`.
- [ ] Run, see FAIL. Implement. Run, see PASS. Commit.

### Task 4: Docs

- [ ] readme.txt (description, installation, changelog 1.2.0), README.md. readme-test passes. Commit.
