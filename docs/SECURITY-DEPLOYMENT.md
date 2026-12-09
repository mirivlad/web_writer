# Legacy security hotfix — staging only until verification

The branch is not a complete security audit. Never expose the previous installation or restore an untrusted executable tree. Build from trusted source. Restore database records and re-encode verified images offline; do not copy the old uploads directory wholesale. Rotate passwords, database credentials, session secrets and sharing tokens exposed by the incident.

## Required isolation
- Run a dedicated unprivileged Writer UID, never in docker, sudo or administrative groups.
- Read-only application code and configuration, writable media and session storage only. Store media outside the document root; set COVERS_PATH and AVATARS_PATH with trailing slash in trusted configuration.
- For a container: no Docker socket, host root mounts, privileged mode, host network/PID namespace or secrets of other services. Drop all capabilities, no-new-privileges, read-only root, bounded memory/CPU/PIDs and writable data/tmp mounts only. Rootless runtime or separate VM for stronger isolation.
- Nginx must dispatch only the fixed index.php script to the dedicated FPM pool. Use the example locations in deploy/nginx-writer.conf.example; check nginx -t and stage before deployment. No generic PHP handler, no direct uploads or vendor access.
- FPM: supported PHP, GD + Fileinfo, session.use_strict_mode=1, session.cookie_httponly=1, session.cookie_secure=1 (HTTPS), session.cookie_samesite=Lax, display_errors=Off; dedicated session directory. Limit upload_max_filesize=5M, post_max_size=6M, memory_limit=256M and request execution time. Configure SITE_URL explicitly to the canonical HTTPS origin.
- Database account restricted to Writer schema, no global privileges or filesystem access. Provision offline. Web installer is disabled, including fresh installs; previous schema in Git history is migration reference only, not a safe provisioning procedure.
- WRITER_REGISTRATION defaults to closed; explicitly set approval for moderated registration or open for immediate activation. With PHP-FPM pass the environment explicitly to the dedicated pool. Existing sessions must be invalidated before reopening.
- Images are always re-encoded as JPEG or PNG; animated GIF/WebP becomes static. Reject unsupported and oversized images. Existing filenames are not trusted. Newly generated files are mode 0640.
- Keep immutable off-host backups; verify restores, monitor errors and unusual outbound traffic.

## Release blockers
- Integration tests: login, admin permission and deactivation, CRUD ownership including series, public/private draft visibility and share revocation, upload and removal, export all formats, safe rich HTML rendering, static route and PHP denial through actual Nginx/FPM. Test with two users and one admin. Inspect bundled dependencies and update supported versions.
- No live deployment is authorized by this hotfix. Existing DB backup is required. Do not use the compromised server to test.

## Next architecture
Preserve features and URLs; prefer a maintained framework with built-in auth/CSRF/templating/ORM (Django with SQLite for modest concurrent usage is a candidate). Keep Quill/Bootstrap/Sortable if supported; sanitize rich content server-side; keep export libraries and test fidelity. One application, one data volume, existing reverse proxy; no Redis, Node service, separate database server unless measured demand requires them. Provide explicit admin bootstrap, import tool for old MySQL data and validated image migration. Never migrate sessions or executable uploads. Evaluate existing PHP framework/Go alternatives before final choice.
