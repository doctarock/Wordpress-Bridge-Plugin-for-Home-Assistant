# Nova Site Bridge

This WordPress plugin exposes an authenticated REST API so Nova can publish and update articles, inspect diagnostics, run health checks, manage plugins, and monitor site health from the observer.

## What it supports

- authenticated site handshake
- site diagnostics and debug-log inspection
- authenticated health checks for key public endpoints
- list installed plugins
- activate or deactivate plugins
- update selected plugins or all available plugin updates
- guided recovery workflow with before/after diagnostics and health checks
- scheduled WP-Cron monitor with configurable plugin updates and limited auto-recovery
- create post
- update post by `postId`
- update-or-create by `slug`
- optional category/tag assignment by name or ID
- featured image upload or assignment
- structured post layout with sections and inline images

## Install

1. Copy the `nova-site-bridge` folder into `wp-content/plugins/`.
2. Activate **Nova Site Bridge** in WordPress admin.
3. Go to `Settings -> Nova Site Bridge`.
4. Set:
   - `Key ID`
   - `Shared Secret`
   - optional monitor settings such as interval, auto-update, and suspect plugins to deactivate during recovery

Use a long random shared secret.

## Scheduled monitor

The plugin can run a built-in WP-Cron monitor. When enabled in `Settings -> Nova Site Bridge`, it can:

- run scheduled health checks
- optionally install available plugin updates
- optionally attempt a limited recovery when checks fail
- only deactivate plugins you explicitly list as suspects
- store the last run result in plugin settings for review

This is designed to be cautious. It does not guess which plugin to disable.

## Connect from Nova

Save the site in the observer with the worker tool:

```json
{
  "siteId": "my-site",
  "label": "My Marketing Site",
  "baseUrl": "https://example.com",
  "keyId": "nova-main",
  "sharedSecret": "replace-with-your-secret",
  "defaultStatus": "draft"
}
```

Then test it:

```json
{
  "siteId": "my-site"
}
```

using `wordpress_test_connection`.

## Post create/update

Use `wordpress_upsert_post`.

Create:

```json
{
  "siteId": "my-site",
  "title": "Fresh article title",
  "slug": "fresh-article-title",
  "content": "<p>Hello world</p>",
  "status": "draft",
  "categories": ["News"],
  "tags": ["Nova", "Automation"]
}
```

Update existing by slug:

```json
{
  "siteId": "my-site",
  "slug": "fresh-article-title",
  "title": "Fresh article title",
  "content": "<p>Updated content</p>",
  "status": "publish"
}
```

Update existing by post ID:

```json
{
  "siteId": "my-site",
  "postId": 123,
  "content": "<p>Revised content</p>"
}
```

Create with structured sections and a featured image:

```json
{
  "siteId": "my-site",
  "title": "Fresh article title",
  "slug": "fresh-article-title",
  "status": "draft",
  "excerpt": "A short summary for archive cards and SEO plugins.",
  "featuredImage": {
    "url": "https://example.com/media/hero.jpg",
    "alt": "Hero image alt text"
  },
  "layout": {
    "intro": "Open with a short lead paragraph that sets context.",
    "sections": [
      {
        "heading": "What Changed",
        "body": "Explain the first major idea in plain text.",
        "image": {
          "url": "https://example.com/media/section-image.jpg",
          "alt": "Supporting image"
        }
      },
      {
        "heading": "Why It Matters",
        "html": "<p>You can also pass trusted HTML when you need custom markup.</p>"
      }
    ],
    "conclusion": "Close with a concise summary or next step.",
    "callToAction": "Invite the reader to contact you, subscribe, or keep reading."
  },
  "categories": ["News"],
  "tags": ["Nova", "Automation"]
}
```

## Diagnostics and plugins

Fetch diagnostics with `wordpress_get_diagnostics`:

```json
{
  "siteId": "my-site"
}
```

Run health checks with `wordpress_get_health`:

```json
{
  "siteId": "my-site"
}
```

Fetch monitor status with `wordpress_get_monitor_status`:

```json
{
  "siteId": "my-site"
}
```

List plugins with `wordpress_list_plugins`:

```json
{
  "siteId": "my-site"
}
```

Update selected plugins with `wordpress_update_plugins`:

```json
{
  "siteId": "my-site",
  "plugins": ["akismet/akismet.php", "query-monitor/query-monitor.php"]
}
```

Or update every available plugin update:

```json
{
  "siteId": "my-site",
  "all": true
}
```

Activate or deactivate one plugin with `wordpress_manage_plugin`:

```json
{
  "siteId": "my-site",
  "plugin": "query-monitor/query-monitor.php",
  "action": "deactivate"
}
```

Run a recovery workflow with `wordpress_recover_site`:

```json
{
  "siteId": "my-site",
  "updateAllPlugins": true,
  "deactivatePlugins": ["query-monitor/query-monitor.php"]
}
```

Or use a more targeted repair pass:

```json
{
  "siteId": "my-site",
  "updatePlugins": ["akismet/akismet.php"],
  "deactivatePlugins": ["broken-plugin/broken-plugin.php"],
  "activatePlugins": ["query-monitor/query-monitor.php"]
}
```

Manually trigger the scheduled monitor with `wordpress_run_monitor`:

```json
{
  "siteId": "my-site"
}
```
