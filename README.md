# WordPress Bridge Plugin for Home Assistant

A dual-plugin system that bridges **Local AI Home Assistant** (Observer) with WordPress. This enables automated content publishing, site monitoring, plugin management, and health diagnostics directly from your Home Assistant Observer.

## Architecture

This repository contains two complementary plugins:

### 1. **Observer Plugin** (`wordpress/` directory)
A Node.js plugin for [Local AI Home Assistant](https://github.com/doctarock/local-ai-home-assistant/) that provides:
- WordPress site management and configuration
- REST API tools for WordPress operations
- Secure credential storage with system keychain integration
- Multi-site WordPress support

### 2. **WordPress Plugin** (`wordpress-plugin/nova-site-bridge/` directory)
A PHP plugin for WordPress installations that provides:
- Authenticated REST API bridge
- Post creation and updates with structured layouts
- Site diagnostics and debug log access
- Health checks and monitoring
- Plugin management (list, enable, disable, update)
- Guided recovery workflows
- Scheduled monitoring with optional auto-recovery via WP-Cron

## Features

### Observer Features
- **Multi-site Management**: Configure and manage multiple WordPress sites
- **Secure Secrets**: Credentials stored in system keychain, never exposed in configuration
- **DNS Integration**: Automatic site ID generation from URLs
- **Status Validation**: Real-time connection testing
- **UI Dashboard**: Integrated secrets management tab for easy configuration

### WordPress Plugin Features
- **Authenticated Handshake**: HMAC-SHA256 request signing
- **Post Management**:
  - Create new posts with rich HTML content
  - Update existing posts by ID or slug
  - Support for categories and tags
  - Featured image upload or assignment
  - Structured layout with sections and inline images
  
- **Site Monitoring**:
  - Scheduled health checks via WP-Cron
  - Optional automated plugin updates
  - Limited recovery mode (manually configured suspect plugins)
  - Detailed status tracking with before/after diagnostics

- **Diagnostics**:
  - Plugin list and status
  - WordPress configuration inspection
  - Debug log access (if available)
  - Public endpoint health checks

## Quick Start

### WordPress Plugin Installation

1. **Download & Extract**
   ```bash
   cd /path/to/wordpress/wp-content/plugins/
   # Copy the nova-site-bridge folder here
   ```

2. **Activate Plugin**
   - Go to WordPress Admin → Plugins
   - Find "Nova Site Bridge"
   - Click "Activate"

3. **Configure Bridge**
   - Navigate to Settings → Nova Site Bridge
   - Set a **Key ID** (identifier for this site)
   - Enter a **Shared Secret** (long random string, 32+ characters recommended)
   - Optionally enable monitoring with preferred interval and settings

4. **Save Configuration**
   ```
   Note the Key ID and Shared Secret - you'll need these for the Observer
   ```

### Observer Plugin Setup

1. **Install Observer Plugin**
   ```bash
   # Copy wordpress/ directory to your Observer plugins directory
   ```

2. **Configure WordPress Site**
   Use the `save_wordpress_site` tool:
   ```json
   {
     "siteId": "my-blog",
     "label": "My Blog",
     "baseUrl": "https://myblog.example.com",
     "keyId": "the-key-id-from-plugin-settings",
     "sharedSecret": "the-long-random-secret-from-plugin-settings",
     "defaultStatus": "draft"
   }
   ```

3. **Test Connection**
   Use the `wordpress_test_connection` tool:
   ```json
   {
     "siteId": "my-blog"
   }
   ```

## Usage Examples

### Publishing a Post

```json
{
  "siteId": "my-blog",
  "title": "New Article Title",
  "slug": "new-article-title",
  "content": "<h2>Introduction</h2><p>Article content here...</p>",
  "status": "draft",
  "categories": ["Technology", "News"],
  "tags": ["automation", "ai"]
}
```

### Updating a Post by Slug

```json
{
  "siteId": "my-blog",
  "slug": "new-article-title",
  "title": "Updated Title",
  "content": "<p>Updated content...</p>",
  "status": "publish"
}
```

### Creating Structured Posts

```json
{
  "siteId": "my-blog",
  "title": "Structured Article",
  "slug": "structured-article",
  "layout": {
    "intro": "Introduction paragraph here",
    "sections": [
      {
        "heading": "Section 1",
        "body": "Content for section 1",
        "image": {
          "url": "https://example.com/image.jpg",
          "alt": "Description"
        }
      },
      {
        "heading": "Section 2",
        "gallery": [
          { "url": "https://example.com/img1.jpg", "caption": "Image 1" },
          { "url": "https://example.com/img2.jpg", "caption": "Image 2" }
        ]
      }
    ],
    "conclusion": "Closing paragraph",
    "callToAction": "Call to action text"
  },
  "status": "publish"
}
```

## Security Considerations

### Shared Secrets
- **Use long, random secrets** (32+ characters recommended)
- Secrets should be unique per WordPress site
- Never commit secrets to version control
- Store in environment variables or secure management systems
- Observer stores secrets in system keychain for additional safety

### Authentication
- All requests are signed with HMAC-SHA256
- Requests include timestamp validation (default 5-minute window)
- Both sides must have synchronized secrets
- Only the configured Key ID can authenticate

### HTTPS
- Always use HTTPS URLs for WordPress base URLs
- Unencrypted HTTP communication is not recommended for production

### Plugin Permissions
- Ensure the plugin user has appropriate WordPress capabilities
- Plugin management operations require admin access
- Monitor and review debug log access in production

### Monitoring
- Monitor logs for authentication failures
- Review auto-recovery actions if enabled
- Manually verify auto-updated plugins
- Keep "suspect plugins" list current for recovery mode

## Available Observer Tools

| Tool | Description |
|------|-------------|
| `list_wordpress_sites` | List all configured WordPress sites |
| `save_wordpress_site` | Add or update a WordPress site configuration |
| `remove_wordpress_site` | Remove a WordPress site from configuration |
| `wordpress_test_connection` | Test connection to a WordPress site |
| `wordpress_get_diagnostics` | Get detailed site diagnostics |
| `wordpress_get_health` | Check site health status |
| `wordpress_get_monitor_status` | Get monitor and recovery status |
| `wordpress_list_plugins` | List installed plugins |
| `wordpress_update_plugins` | Update specific or all plugins |
| `wordpress_manage_plugin` | Activate/deactivate plugins |
| `wordpress_recover_site` | Run guided recovery workflow |
| `wordpress_run_monitor` | Manually trigger monitoring |
| `wordpress_upsert_post` | Create or update posts |

## Configuration Reference

### WordPress Plugin Settings

**Connection Settings:**
- `Key ID`: Identifier for authentication (alphanumeric, no spaces)
- `Shared Secret`: Long random string for request signing

**Monitor Settings:**
- `Enable Monitor`: Enable/disable scheduled checks
- `Monitor Interval`: How often to run checks (15 min, hourly, 2x daily, daily)
- `Auto Update Plugins`: Automatically install available plugin updates
- `Auto Recovery`: Attempt recovery if health checks fail
- `Suspect Plugins`: List of plugins to deactivate during recovery (one per line)

## Troubleshooting

### Connection Test Fails
- Verify Key ID matches exactly (case-sensitive)
- Verify Shared Secret matches exactly
- Check site base URL is accessible
- Ensure WordPress is running and accessible
- Verify plugin is activated

### Authentication Errors
- Verify clock synchronization between systems (5-minute window)
- Check HMAC-SHA256 signature implementation
- Ensure secrets haven't changed

### Monitor Not Running
- Verify WP-Cron is enabled: Check Settings → Nova Site Bridge
- Ensure WordPress site is accessible for cron requests
- Check WordPress error logs
- Verify monitor interval is set

### Post Creation Fails
- Verify post title and slug are provided
- Check status is valid (draft, publish, private, pending, future)
- Ensure categories/tags exist before assignment
- Verify featured image URL is accessible

## Development

### Project Structure

```
.
├── wordpress/                          # Observer Plugin
│   ├── wordpress-plugin.js            # Main plugin entry
│   ├── lib/
│   │   └── wordpress-domain.js        # Core domain logic
│   └── public/
│       └── wordpress-secrets-tab.js   # UI integration
├── wordpress-plugin/                   # WordPress Plugins
│   └── nova-site-bridge/              # Main WordPress plugin
│       ├── nova-site-bridge.php       # Plugin entry & REST API
│       └── README.md                  # Plugin documentation
├── README.md                          # This file
└── .gitignore                         # Git configuration
```

### Building & Testing

Ensure all functionality is tested in a safe WordPress environment before production deployment.

## License

GPL-2.0-or-later

The WordPress plugin follows WordPress plugin licensing requirements.

## Contributing

1. Follow existing code style
2. Test thoroughly before submission
3. Never commit secrets or credentials
4. Document new features
5. Update README for user-facing changes

## Support

For issues or questions:
- Check the [Local AI Home Assistant documentation](https://github.com/doctarock/local-ai-home-assistant/)
- Review WordPress plugin error logs
- Enable WordPress debug logging for troubleshooting

## Related Projects

- [Local AI Home Assistant](https://github.com/doctarock/local-ai-home-assistant/)
- [WordPress](https://wordpress.org/)
- [WordPress Plugin Development](https://developer.wordpress.org/)
