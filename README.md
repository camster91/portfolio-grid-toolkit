# Ashbi Portfolio Grid

Show your projects in a grid on your WordPress site. Click a project and its video plays in a pop-up with the credits. It's free.

![A portfolio page with project tiles and filter buttons](.wordpress-org/screenshot-2.png)

## What it does

- Shows your projects as a grid, a list or a mix of big and small tiles.
- Plays YouTube, Vimeo and video files. Projects without a video open with their picture and credits.
- Adds buttons so visitors can filter by type of work.
- Lets you drag projects into the order you want.
- Works with a keyboard and a screen reader.

It uses your theme's fonts. Nothing loads from YouTube or Vimeo until a visitor plays a video.

![The settings screen, with the layout options beside a live preview](.wordpress-org/screenshot-1.png)

## Get started

This plugin isn't on WordPress.org yet. For now, a developer needs to build the ZIP with this command:

```bash
bash scripts/build-plugin.sh
```

1. In WordPress, go to **Plugins > Add New > Upload Plugin** and choose the ZIP from the `dist` folder.
2. Go to **Portfolios > Add Project** and add a few projects.
3. Open **Portfolios > Grid Studio** and press **Create portfolio page**.
4. Preview the page, then publish it.

You need WordPress 6.6 or later and PHP 8.2 or later. Deleting the plugin keeps your projects.

More free plugins from Ashbi: [docs/more-free-plugins.md](docs/more-free-plugins.md).

## For developers

- [Technical notes](docs/technical-notes.md): shortcode options, permissions, moving from older versions, project files and tests
- [Release checklist](docs/release-checklist.md)

## License

GPL-2.0-or-later. Copyright (c) 2026 Cameron Ashley. See [LICENSE](LICENSE). Versions before 1.1.0 were released under MIT.
