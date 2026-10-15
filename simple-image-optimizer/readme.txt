=== Simple Image Optimizer ===
Contributors: sendix
Tags: images, resize, media, optimization, uploads
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Resize oversized JPEG, PNG and WebP images locally, in resumable batches, with unchanged URLs and optional encrypted backups.

== Description ==

Simple Image Optimizer reduces oversized images on your own server. By SENDIX, https://sendix.fr.

Default settings: maximum height 1920 px, no width limit, JPEG/WebP quality 85 and five files per batch. Aspect ratio is preserved, small images are never enlarged and formats are never converted.

The tool is available under Tools > Simple Image Optimizer. It includes analysis, a read-only simulation, resumable AJAX batches, pause/resume/stop, operation logs and optional encrypted backups. Automatic optimization of standard WordPress uploads is disabled by default.

Processing uses the native WordPress image editor, normally preferring Imagick and falling back to GD. No image is sent to an API, external service or CDN. No telemetry, account or subscription is required.

The interface and messages are available in English and French. WordPress selects the administrator's language; English is the source language. The plugin includes French PHP and JavaScript catalogs for offline use and a POT file for additional translations. Historical log entries retain the language used when they were recorded.

== Installation ==

1. Back up your complete site, including the database and uploads.
2. Upload the plugin ZIP under Plugins > Add New > Upload Plugin, then activate it.
3. Open Tools > Simple Image Optimizer and review Server requirements.
4. Select your scope and limits, then Analyze or Simulate before optimization.
5. Enable automatic uploads or encrypted backups only if you need them.

On multisite, activate and configure the plugin separately for each site. Network activation is not supported.

== Server requirements ==

* WordPress 6.5 or later; PHP 8.1 or later for code compatibility. Use a PHP branch still receiving security updates in production, preferably PHP 8.3 or later.
* Production database targets: MySQL 8.0+ or MariaDB 10.11+. The plugin uses native wpdb APIs and custom tables. SQLite is used for isolated development tests and is not a production support commitment.
* Imagick or GD with read/write support for the formats you process. Unsupported formats are skipped. Analysis and simulation do not require an image encoder.
* A local uploads directory, readable and writable by PHP, on a filesystem supporting same-directory atomic rename and reliable flock locks.
* 256 MB PHP memory is a recommended baseline; 512 MB is recommended for large smartphone photos. This is not a guarantee for every image: a per-file memory budget may refuse very large images.
* OpenSSL with AES-256-GCM is required only for encrypted backups.
* A modern browser with JavaScript and access to WordPress admin-ajax.php.

The Server requirements panel reports memory, available image formats, local access, locking and backup support. Missing optimization requirements block optimization while preserving analysis where possible. The plugin never installs extensions, changes PHP limits or edits server configuration.

Files outside uploads, remote/offloaded files, descendant symlinks, unsupported formats, animated PNG/WebP images and multipage JPEGs are excluded. A shared filesystem must provide a lock shared by every worker; otherwise it is outside the supported production setup.

A batch normally yields after a short time budget, but one image can still hit a PHP/proxy execution limit. Reduce the batch size for slow hosts; reducing a batch does not reduce the memory required for a single image.

== Processing and safety ==

= Media library, originals and thumbnails =

By default, the plugin selects the main attachment file, including -scaled versions, and the original_image file retained by WordPress. Original files may be resized but are never deleted. Attachment URLs, GUIDs, names, extensions and paths are kept.

WordPress edit backups listed in _wp_attachment_backup_sizes are protected. Thumbnails are a separate option: only oversized selected intermediate files are reduced, and their stored dimensions/filesize are updated. Excluded thumbnails remain unchanged, even if larger than the new main file. No general thumbnail regeneration or unused-file deletion takes place.

Choose limits appropriate for product zoom, printing or other high-resolution uses. Test third-party builders, galleries, offload/conversion plugins and caches in your own staging environment. Existing URLs are preserved; purge relevant caches/CDNs after replacing files.

= Unreferenced files =

This is a separate opt-in scope. The plugin first indexes media references, then traverses uploads using a persistent directory queue. It does not follow symlinks. References are checked again before processing.

A file with no attachment reference can still be used in content, CSS, a theme or a page builder. This mode is not proof that a file is unused, and it never deletes files. Review the simulation before using it. Avoid major directory changes during an inventory; run a new analysis afterward to include new media.

= Simulation and estimates =

Analysis and simulation do not encode, resize or modify image files, backups, thumbnails or attachment metadata. They retain progress, references and logs in the database. The lock file is prepared during activation and opened for reading when acquiring flock.

The total image count refers to image attachments in WordPress, across all formats. Other counters refer to unique physical JPEG/PNG/WebP files in the selected scope and fill in as they are examined.

Potential savings use an approximate formula: source bytes × removed pixel area × 0.7. This is not a compression or disk-quota guarantee. Simulation checks headers and dimensions, not the complete encoder pipeline. An oversized image may remain unchanged if its encoded result is not smaller.

= Validated replacement =

The source is oriented using EXIF before dimensions are calculated. A temporary file with a matching extension and explicit encoding MIME is created beside the source. Conversion filters are disabled only for this operation.

The output is checked for format, dimensions, orientation, size and successful decoding before replacement. A larger or equal-sized result is discarded. Source permissions, owner and group must be preservable. SHA-256 detects a changed source during encoding. Replacement uses rename on the same volume, with no delete-then-copy fallback.

Temporary files are cleaned in finally and PHP shutdown handlers. A receipt records the temporary path before encoding and the validated output before rename. A killed process can be reconciled when resumed; an immediate cleanup cannot be guaranteed after a system crash.

Available disk space is checked when possible. User quotas are not always reported by disk_free_space, so writes, output validation and synchronization are also checked. Images over 100 megapixels, insufficient memory and incomplete writes fail conservatively without replacing the source.

= Resume and concurrency =

Media inventory is paginated by attachment ID, with a maximum ID fixed at job creation. The persistent queue deduplicates physical paths. Orphan inventory reopens only its current directory and persists the directory frontier and entry offset.

A request-scoped OS lock prevents concurrent optimization requests, including automatic uploads. No expiring worker lease is used. A new job cannot be created while an existing one is running or paused. Several administrator tabs can consume the same queue sequentially.

Receipts reconcile interruptions between file replacement and metadata updates, without counting savings twice. A metadata error pauses the job while retaining its receipt. Stop also reconciles committed replacements before closing the job.

Closing the browser suspends new requests; an already received batch can finish. Reopening the page resumes an active job. Pause and stop take effect after the current batch. HTTP errors, WAF HTML, session expiry and the browser's 45-second request timeout retain saved progress. Resume rereads server state before continuing. Lock retries are bounded to avoid an endless silent retry loop.

Settings are fixed for each job. Files already within the limits are skipped. No-gain results are tracked by content and settings to avoid repeated encoding attempts.

= Automatic uploads =

The optional wp_handle_upload filter handles standard uploads and sideloads after the file is moved into uploads and before WordPress creates attachment metadata and thumbnails. If optimization is unavailable or the lock is busy, WordPress keeps the valid upload and the event is logged. Custom mechanisms bypassing standard hooks may need subsequent library processing.

= Backups and retained data =

Backups are optional and consume additional storage. Original bytes are encrypted in independently authenticated AES-256-GCM chunks under uploads/.sio-private-<random>/*.sio. The entire backup is authenticated and checked against the source checksum before replacement. The independent key is stored in the non-autoload sio_backup_key option.

Administrative downloads require manage_options and a nonce. The ten newest backups are listed in the interface; all backup records are retained. Keep the database and .sio files together. A downloaded source alone does not restore old attachment metadata; use a complete site backup for full rollback. No automatic restoration or purge is provided.

Displayed savings are gross source-byte savings, excluding backups, encryption overhead and database records. With backups enabled, total storage can increase.

Apache/IIS protection files are included in the private directory. Nginx administrators may additionally deny URLs matching /.sio. Backups remain encrypted even when webserver access rules do not block a download.

Tables per site, using its WordPress prefix: sio_jobs, sio_items, sio_refs, sio_dirs, sio_logs, sio_history and sio_backups. Logs and job records grow with use.

Deactivation keeps settings and progress. Uninstall removes operational tables and settings, but intentionally keeps encrypted backup files, sio_backups, sio_backup_key and sio_private_token. Reinstallation restores authenticated backup downloads. No original, thumbnail or uploaded image is deleted during uninstall. Archive and explicitly purge retained backups according to your own policy.

== Security ==

Administrative controls and downloads require manage_options. Mutations use authenticated WordPress AJAX, POST, nonces and validated settings. Displayed data is escaped and JavaScript logs use textContent. Paths are resolved within uploads and are never accepted from the browser. There is no public file-modification endpoint or embedded password.

Native local file handles, flock, fsync and rename are intentional: remote WordPress filesystem transports cannot provide the required same-volume atomic replacement, stream authentication and owner preservation. Custom database queues require fresh native wpdb reads instead of stale object caching.

== Documentation ==

French technical documentation is included in docs/README.fr.md. Technical validation, known limits and translation build instructions are included in docs and languages. Presentation assets and WordPress.org submission are separate release steps.

== Changelog ==

= 1.1.0 =
* Complete English/French PHP and JavaScript localization, including plurals, errors and new logs.
* Server requirements diagnostics and explicit optimization/backup prerequisites.
* Prepared SQL identifiers, stricter input handling and bounded lock retries.
* Compatibility testing and WordPress Plugin Check review.

= 1.0.0 =
* Initial local optimizer with persistent batches, simulation, metadata updates, optional uploads, encrypted backups and operation logs.
