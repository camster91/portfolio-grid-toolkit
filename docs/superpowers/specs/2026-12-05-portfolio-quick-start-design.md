# Portfolio page in one click — design

Approved by Cameron on 2026-12-05 ("Yes keep working").

## Why

Getting a portfolio on screen takes about 12 steps today: add projects, open
Grid Studio, design, copy a shortcode, make a page, add a Shortcode block,
paste, publish. Redesigning means pasting again. Market research
(`market-research.md`, Portfolio Grid section) names this as the main friction;
the top pick is a native block, filters by Collection on by default, and a
"Create portfolio page" button. Goal: about 4 steps.

## Goals

1. **Portfolio block** (`ashbpg/portfolio`). Server-rendered by the same code
   as the shortcode, so it looks identical, with a live preview in the editor.
   Settings in the sidebar match Grid Studio: Collection, layout, columns,
   look, colors (light/dark/auto), accent, how many, heading, filters.
2. **Filters by Collection.** New `filter_by` attribute on the shared renderer:
   `tag` (today's behavior) or `collection`. New blocks default to filters on,
   by Collection. Collection filters only appear when the grid holds projects
   from two or more Collections.
3. **Create portfolio page** button on Grid Studio. Makes a draft page titled
   "Portfolio" holding the block (or `[ashbi_portfolio filters="show"
   filter_by="collection"]` when the block editor is off for pages). Then shows
   Preview, Edit and Publish. Running it again reuses the page; if the page was
   trashed or deleted it makes a new one.

## Non-goals (later)

Add a project from a video link, responsive images (srcset), image-only
projects, load more, project pages.

## Anti-goals

- Live sites must not change on update: shortcodes keep `filters="hide"` and
  tag filters unless their attributes say otherwise.
- No remote calls, tracking, upsells. No build step for the block script
  (plain `wp.*` globals, like the Testimonials blocks).
- Never publish anything without the user pressing Publish.

## Constraints

WordPress 6.6+, PHP 8.2+. Plugin Check strict must stay clean. Uninstall
removes the new `ashbpg_portfolio_page` option. Assets load on pages that use
the block as well as the shortcode.

## Approaches considered

- **A. Block wraps the shortcode renderer (chosen).** One renderer, identical
  output, server-side preview. Cost: preview is a server round trip.
- B. Fully client-rendered block. Faster preview, but a second renderer to
  keep in step with the shortcode, and video modal logic duplicated.
- C. Only the page button, inserting a shortcode. Least work, but redesigning
  still means editing shortcode text, which is the friction we're removing.

## Decided

- Capability: creating the page needs `edit_pages`; the Publish button needs
  `publish_pages` and `edit_post` on that page. Nonce on every form.
- The page ID is stored in `ashbpg_portfolio_page`.
- Publish uses `wp_publish_post`/`wp_update_post` on our page only.

## Left to the builder

Exact copy of notices; sidebar control types; where the Create button sits on
the Studio screen.
