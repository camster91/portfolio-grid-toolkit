=== Ashbi Portfolio Grid ===
Contributors: camster91
Tags: portfolio, video portfolio, filterable grid, shortcode, gallery
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your video and design work in a filterable grid that fits any theme. One click makes your portfolio page.

== Description ==

Ashbi Portfolio Grid turns your projects into a clean, filterable grid. Click a project and its video plays in a pop-up with the credits. Projects without a video open with their image and credits. It uses your theme's fonts and colors, so it looks like it belongs on your site.

**Simple to start**

* Add a project: title, image, video link and credits.
* In **Grid Studio**, press **Create portfolio page**. You get a draft page with your grid on it.
* Preview it, then press **Publish**.
* Or add the **Portfolio** block to any page, or paste the shortcode into Elementor or a classic page.

**Powerful when you need it**

* Three layouts: grid, bento (big and small tiles) and list.
* Seven looks: Minimal, Editorial, Bold, Glass, Glow, Brutal and Aura. One accent color.
* Corners: keep the look's own, or choose Sharp, Soft or Round.
* Shadow (None, Soft or Hard) and Font (Serif, Grotesk or Mono, all built into devices, so nothing is downloaded).
* Match my site: one click in Grid Studio fills in your theme's accent, corners and light or dark setting.
* Light, dark or automatic colors.
* A Portfolio block with a live preview and the same settings as Grid Studio.
* Filter buttons by Collection or by tag, plus Artists to group work.
* Drag and drop, or use the Move up and Move down buttons, to set the order.
* Plays YouTube (including youtube-nocookie.com links), Vimeo (including unlisted videos) and video files.

**Safe and private**

* No tracking, no ads and no account. Nothing loads from another site until a visitor plays a YouTube or Vimeo video.
* Works with keyboards and screen readers. The pop-up returns focus when it closes.
* The styles and scripts only load on pages that show the grid.
* Deleting the plugin keeps your projects. They're your content.

Part of the free Ashbi plugin family, with [Ashbi Mega Menu](https://wordpress.org/plugins/ashbi-mega-menu/). All Ashbi plugins share the same look and builder.

== Installation ==

1. Install and activate the plugin.
2. Go to **Portfolios → Add Project** and add a few projects. Put them in Collections to get filter buttons.
3. Go to **Portfolios → Grid Studio** and press **Create portfolio page**.
4. Press **Preview**, then **Publish**.

You can also add the **Portfolio** block to any page, or design a grid in Grid Studio and paste its shortcode into an Elementor Shortcode widget or any text area that runs shortcodes.

== Frequently Asked Questions ==

= Which shortcode do I use? =

On block pages, use the **Portfolio** block instead. Elsewhere, use `[ashbi_portfolio]`. Grid Studio writes it for you. Examples:

* `[ashbi_portfolio layout="bento" look="glass" accent="#e4572e"]`
* `[ashbi_portfolio collection="campaigns" filters="show" limit="6"]`
* `[ashbi_portfolio filters="show" filter_by="collection"]`
* `[ashbi_portfolio artist="creator-slug" variant="artist" heading="Selected work"]`

= What can I set? =

`layout` (grid, bento, list), `look` (minimal, editorial, bold, glass, glow, brutal, aura), `corners` (sharp, soft, round), `shadow` (none, soft, hard), `font` (serif, grotesk, mono), `theme` (light, dark, auto), `accent` (a hex color), `columns` (1–6), `limit`, `collection`, `artist`, `category` (a tag), `filters` (show, hide), `filter_by` (tag, collection), `heading`, `variant` (work, artist) and `class`.

= Can I change the corners without changing the look? =

Yes. Pick Corners in Grid Studio or the block, or add `corners="round"` (or sharp, soft) to the shortcode. Leave it on Look default to keep the look's own corners.

= Can I change the shadow or the font? =

Yes. Pick Shadow and Font in Grid Studio or the block, or add `shadow="hard"` or `font="mono"` to the shortcode. Leave them alone to keep the look's shadow and your theme's font.

= I used Portfolio Grid Toolkit. Do my pages still work? =

Yes. `[pgtk_work]` is this plugin's shortcode name from 1.0, when it was called Portfolio Grid Toolkit. It works the same as `[ashbi_portfolio]` and is kept only so pages made with 1.0 keep working. Use `[ashbi_portfolio]` on new pages.

= What changes when I update from 1.1.0 or earlier? =

Earlier versions stored projects under shared names such as the `portfolio` post type and `client` field, which other themes and plugins also use. Version 1.2.0 uses its own names (`ashbpg_project` and so on), so your projects do not show in the grid until you move them.

After the update, administrators see a notice on the dashboard and the Projects screen: "This site has N posts of the type “portfolio”." Many themes use that name too, so only move them if they came from this plugin. Back up your database first, then press **Move them over** to move your projects, Collections, Artists and credits to the new names. Nothing changes until you press it. If another theme or plugin still uses the `portfolio` post type, the posts are its own: the notice only offers **Not mine** and nothing is moved. The move keeps their content, order and IDs, and your shortcodes and old Portfolios bookmarks keep working. Large sites move in batches; the notice shows how many are left and finishes in the background.

If those posts are not from this plugin, press **Not mine** and nothing is touched.

= My theme already has a "portfolio" post type. =

The plugin uses its own post type, so the two do not clash, and it never moves your theme's `portfolio` posts on its own. If it finds `portfolio` posts it asks first. When another theme or plugin registers that post type, the posts belong to it, so only **Not mine** is offered and nothing can be moved. Press **Not mine** to hide the notice.

= Does it collect personal data or use outside services? =

No. The plugin adds no cookies, tracking or analytics and stores nothing about visitors. Project credits (client, director and so on) are content you type in, stored with the project like any other post.

When a visitor opens a project with a YouTube or Vimeo link, the video player loads from that service. YouTube videos use the privacy-enhanced youtube-nocookie.com player and Vimeo videos ask Vimeo not to track the visitor, but the service still receives the visitor's IP address. Mention this in your privacy policy if you use those links. Any other video link (an MP4 file, for example) plays in the browser's own player and loads from wherever that file is stored, usually your own site. See **External services** below for details.

= What happens when I deactivate or delete the plugin? =

Deactivating keeps everything. Deleting the plugin also keeps your projects, credits, Collections and Artists, because they are your content. It removes only the small records the plugin keeps about its data version and the move from earlier versions.

= Does it work with Elementor? =

Yes. Use a Shortcode widget. In the Elementor editor you see a placeholder. The grid shows in the preview and on the live page.

== External services ==

The plugin connects to an outside service only to play a project's video, and only when a visitor opens a project whose video link points to that service. Nothing is loaded from these services when the grid is shown, and nothing is sent to them for other video links.

**YouTube** (by Google), for projects with a YouTube link.

* What it does: plays the video in the pop-up with YouTube's privacy-enhanced player, `https://www.youtube-nocookie.com/embed/`.
* What is sent, and when: only when a visitor opens the project, their browser requests the player and video from YouTube. YouTube receives the video ID, the visitor's IP address, browser details (user agent) and the address of the page.
* Terms of service: https://www.youtube.com/t/terms
* Privacy policy: https://policies.google.com/privacy

**Vimeo**, for projects with a Vimeo link.

* What it does: plays the video in the pop-up with Vimeo's player, `https://player.vimeo.com/video/`, with `dnt=1` set so Vimeo does not track the visitor's session.
* What is sent, and when: only when a visitor opens the project, their browser requests the player and video from Vimeo. Vimeo receives the video ID (and, for an unlisted video, its private link hash), the visitor's IP address, browser details (user agent) and the address of the page.
* Terms of service: https://vimeo.com/terms
* Privacy policy: https://vimeo.com/privacy

== Screenshots ==

1. Grid Studio: pick a layout, look and accent, and see your projects update live.
2. Bento layout on a dark theme.
3. The project pop-up with video and credits.
4. Drag-and-drop ordering.

== Changelog ==

= Unreleased =

* Three new looks from the shared Ashbi UI kit 1.1.0: Glow, Brutal and Aura.
* New Corners option (Sharp, Soft or Round) in Grid Studio, the block and the shortcode. Grids without it look exactly as before.
* New Shadow (None, Soft or Hard) and Font (Serif, Grotesk or Mono) options in the same places. Unset, nothing changes.
* New Match my site button in Grid Studio.

= 1.2.0 =
* Projects, Collections, Artists and credits now use the plugin's own names (`ashbpg_project`, `ashbpg_collection`, `ashbpg_artist`, `ashbpg_client` and so on) instead of names shared with themes and other plugins.
* Moving data from earlier versions is your choice: a notice offers **Move them over** or **Not mine**. Nothing moves on its own, and new sites have nothing to move. When another theme or plugin uses the `portfolio` post type, its posts are left alone and only **Not mine** is offered. Menu links to a portfolio archive are never changed.
* Projects without a video now open in the pop-up with their image and credits, instead of being greyed out.
* Unlisted Vimeo videos, Vimeo showcase links and youtube-nocookie.com links now play.
* The projects list no longer warns about a missing video, as video is optional; the video field says what happens without one.
* Screen readers hear how many projects a filter shows, and the pop-up image is no longer read twice.
* Clicking Create portfolio page twice makes one page. Text on phones is at least 12px.
* Looks: credits are easier to read, Dark (and Auto on a dark system) paints its own panel so it reads on any page, Glass shows each project on a frosted card, the keyboard focus ring always contrasts with the background, and text on the accent colour turns black when the accent is light (such as orange or green).
* Tag filters now hide the projects they filter out, also for tags with non-Latin names or names such as "hidden".
* Sorting one Collection or Artist no longer changes the order of other grids. Projects with the same order keep a stable order.
* Sort Order: each project has Move up and Move down buttons for keyboard and screen-reader users, and moves are announced.
* Videos do not autoplay for visitors who ask for reduced motion.
* Projects are no longer offered in menus or the toolbar, as they have no page of their own.
* Accessibility and class-name fixes in the grid.
* New Portfolio block with a live preview and the same settings as Grid Studio.
* Grid Studio's Tablet and Phone previews now show those layouts, and screen readers hear "Preview updated." instead of the whole preview after each change.
* New **Create portfolio page** button in Grid Studio: a draft page with your grid, then Preview and Publish.
* Filter buttons can group by Collection (`filter_by="collection"`). New blocks do this by default. Existing shortcodes keep tag filters.

= 1.1.0 =
* New name: Ashbi Portfolio Grid.
* New Grid Studio with a live preview and a shortcode that writes itself.
* New bento and list layouts, four looks, an accent color, and light, dark or auto colors.
* New `[ashbi_portfolio]` shortcode. `[pgtk_work]` still works.
* Now licensed GPL-2.0-or-later.
* Grids placed in widgets or theme templates now load their styles and script.
* YouTube videos use the privacy-enhanced player; Vimeo videos ask Vimeo not to track visitors.
* Credit labels and the video player's name can now be translated.

= 1.0.0 =
* First release as Portfolio Grid Toolkit.

== Upgrade Notice ==

= 1.2.0 =
Projects now use the plugin's own names. After updating, open the dashboard and press "Move them over" to move your projects from earlier versions (or "Not mine" to leave them). Grids are empty until you do.

= 1.1.0 =
New name, a visual Grid Studio and new layouts. Your projects and existing shortcodes keep working.
