# Security Report & Practices

## Security Scan Results

A comprehensive security scan of the codebase was performed on April 24, 2026. This document reports findings and security best practices.

### ✅ Findings: No Secrets Detected

**Good News**: The codebase was scanned and no hardcoded credentials, API keys, tokens, or sensitive data were found.

#### Security Practices Observed

1. **Placeholder Values**
   - All example secrets use placeholder text like `"replace-with-your-secret"`
   - Examples clearly indicate values that need to be replaced
   - No actual credentials in documentation examples

2. **Proper Secret Storage**
   - JavaScript plugin stores secrets in system keychain (via provided context functions)
   - WordPress plugin stores secrets in WordPress options
   - Secrets are NOT committed to version control
   - Migration path from in-code to keychain storage is implemented

3. **Input Sanitization**
   - WordPress functions use `sanitize_text_field()`, `wp_unslash()`, `esc_attr()`, `esc_html()`
   - All user inputs are properly escaped before output
   - Configuration values are validated before use

4. **Authentication**
   - HMAC-SHA256 signatures for request authentication
   - Timestamp-based replay attack prevention (5-minute window)
   - Key-based identification without exposing secrets

5. **Debug Logging**
   - Debug functions are properly gated behind `WP_DEBUG` flags
   - No debug output enabled by default
   - Debug log access restricted to authenticated API calls

## Recommendations for Deploying to Production

### 1. Shared Secrets
- **Generate strong secrets**: Use 32+ character random strings
  ```bash
  # Example: Generate a strong secret
  openssl rand -base64 32
  ```
- **Rotate secrets periodically** (recommend every 90 days)
- **Use different secrets per site** (never reuse)
- **Store in secure vault**: Use environment variables or secret management systems

### 2. Network Security
- **Always use HTTPS**: Configure all WordPress site URLs with HTTPS
- **Enable HSTS**: Set `Strict-Transport-Security` header on WordPress sites
- **Verify SSL certificates**: Keep SSL/TLS certificates current

### 3. WordPress Hardening
- **Limit plugin access**: Run WordPress with minimal required capabilities
- **Use application passwords**: If not using shared secret authentication
- **Keep WordPress updated**: Regular security patches
- **Keep plugins updated**: Especially security-related plugins

### 4. API Security
- **Enable debug logging**: Only when investigating issues in production
  ```php
  // wp-config.php
  define('WP_DEBUG', false);
  define('WP_DEBUG_LOG', '/var/log/wordpress-debug.log');
  define('WP_DEBUG_DISPLAY', false);
  ```
- **Monitor authentication failures**: Review logs for failed handshakes
- **Rate limiting**: Implement rate limiting on API endpoints
- **IP allowlisting**: If possible, restrict API calls to known Observer IPs

### 5. Monitoring Setup
- **Enable and configure site monitor**: Use scheduled checks
- **Set up auto-recovery**: List only trusted plugins as "suspect"
- **Review auto-updates**: Monitor which plugins are being updated
- **Access logs**: Regularly review WordPress audit logs

### 6. Deployment Checklist
- [ ] Generate strong unique shared secret (32+ characters)
- [ ] Configure Observer and WordPress with matching secrets
- [ ] Test connection with `wordpress_test_connection` tool
- [ ] Verify HTTPS is working on WordPress site
- [ ] Enable debug logging if troubleshooting
- [ ] Disable debug logging after setup
- [ ] Set up monitoring schedule
- [ ] Review and test recovery mode
- [ ] Document secrets in secure vault (not in code)
- [ ] Review firewall rules
- [ ] Set up log monitoring and alerts

### 7. Incident Response
- **If secret is exposed**: Immediately generate a new secret, update both systems, and audit access logs
- **If connection fails**: Check logs for authentication failures; do not disable signature verification
- **If site appears compromised**: Use recovery mode to disable suspect plugins
- **If unauthorized posts created**: Review post creation logs and user permissions

### 8. File Permissions
```bash
# WordPress plugin directory
chmod 755 wp-content/plugins/nova-site-bridge/
chmod 644 wp-content/plugins/nova-site-bridge/*.php

# Debug log (if enabled)
chmod 640 wp-content/debug.log
chown www-data:www-data wp-content/debug.log
```

### 9. Regular Audits
- Quarterly review of authentication logs
- Monthly review of plugin changes
- Semi-annual security scanning
- Annual penetration testing (recommended)

## Known Limitations & Considerations

1. **Shared Secret Model**: This is symmetric authentication. Both systems must keep the secret secure.
2. **WP-Cron Reliability**: Monitor scheduling depends on WordPress cron, which requires site traffic. Set up a real cron job if needed:
   ```bash
   # Linux crontab
   */5 * * * * curl https://yoursite.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
   ```

3. **Debug Log Access**: Debug logs may contain sensitive information. Restrict access in production.

4. **Plugin Auto-Updates**: Review the suspect plugin list carefully before enabling auto-recovery.

5. **Timestamp Validation**: Ensure server clocks are synchronized (e.g., with NTP).

## Security Headers to Add

For the WordPress site serving the API, consider adding these headers:

```php
// wp-config.php or plugin
header('Content-Security-Policy: default-src \'self\'');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
```

## Reporting Security Issues

If you discover a security vulnerability, please email security details to the project maintainer rather than posting publicly.

## References

- [WordPress Plugin Security](https://developer.wordpress.org/plugins/security/)
- [OWASP API Security](https://owasp.org/www-project-api-security/)
- [Node.js Security Best Practices](https://nodejs.org/en/docs/guides/security/)

---

**Scan Date**: April 24, 2026  
**Status**: ✅ No sensitive data detected in codebase
