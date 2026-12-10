# WordPress.org assets

These files go in the `assets/` folder of the plugin's **SVN** repository on WordPress.org (not inside the plugin zip). WordPress.org shows them on the plugin page.

| File | Used for |
|---|---|
| `icon-128x128.png`, `icon-256x256.png`, `icon.svg` | Plugin icon (search results, plugin page) |
| `banner-772x250.png`, `banner-1544x500.png` | Plugin page header (normal and high-resolution screens) |
| `screenshot-1.png` … `screenshot-9.png` | Screenshots. Captions come from the `== Screenshots ==` section of `readme.txt`, in the same order |

If you deploy with the `10up/action-wordpress-plugin-deploy` GitHub Action, it uploads this folder automatically.

`docs/images/github-social-preview-1280x640.png` is for GitHub: **Settings → General → Social preview**.
