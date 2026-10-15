<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap sio" id="sio-app">
	<header class="sio-header">
		<div><h1><?php esc_html_e( 'Simple Image Optimizer', 'simple-image-optimizer' ); ?></h1><p><?php esc_html_e( 'Right-sized images, same addresses.', 'simple-image-optimizer' ); ?></p></div>
		<a class="sio-author" href="https://sendix.fr" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'By', 'simple-image-optimizer' ); ?> <strong>SENDIX</strong><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'simple-image-optimizer' ); ?></span></a>
	</header>
	<?php if ( get_option( 'sio_setup_error' ) ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( get_option( 'sio_setup_error' ) ); ?> <?php esc_html_e( 'Reactivate the plugin after correcting the problem.', 'simple-image-optimizer' ); ?></p></div>
	<?php endif; ?>
	<?php if ( ! $sendix_sio_environment['can_optimize'] ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Optimization is unavailable. Check Server requirements below: local writable uploads, flock() and a supported WordPress image editor are required.', 'simple-image-optimizer' ); ?></p></div>
	<?php endif; ?>
	<noscript><div class="notice notice-error"><p><?php esc_html_e( 'Enable JavaScript to use batch processing.', 'simple-image-optimizer' ); ?></p></div></noscript>
	<div id="sio-notice" class="notice inline hidden" role="alert"><p></p></div>
	<section class="sio-metrics" aria-label="<?php esc_attr_e( 'Media library statistics', 'simple-image-optimizer' ); ?>">
		<dl><dt><?php esc_html_e( 'Images in the media library', 'simple-image-optimizer' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $sendix_sio_image_count ) ); ?></dd></dl>
		<dl><dt><?php esc_html_e( 'Oversized files at analysis', 'simple-image-optimizer' ); ?></dt><dd id="sio-eligible">—</dd></dl>
		<dl><dt><?php esc_html_e( 'Storage in this scope', 'simple-image-optimizer' ); ?></dt><dd id="sio-bytes">—</dd></dl>
		<dl><dt><?php esc_html_e( 'Estimated potential savings', 'simple-image-optimizer' ); ?></dt><dd id="sio-estimate">—</dd></dl>
	</section>
	<p class="description sio-estimate-note"><?php esc_html_e( 'Job statistics fill in during analysis. They cover selected files, including originals kept by WordPress. Potential savings are estimated before optimization from the removed image area; actual savings depend on encoding.', 'simple-image-optimizer' ); ?></p>
	<div class="sio-layout">
		<main class="sio-main">
			<section class="sio-panel" aria-labelledby="sio-treatment-title">
				<div class="sio-section-heading"><h2 id="sio-treatment-title"><?php esc_html_e( 'Media library processing', 'simple-image-optimizer' ); ?></h2><span class="sio-status" id="sio-status"><?php esc_html_e( 'Ready', 'simple-image-optimizer' ); ?></span></div>
				<p id="sio-job-description"><?php esc_html_e( 'Start by analyzing your images. You can then simulate resizing or start optimization.', 'simple-image-optimizer' ); ?></p>
				<div class="sio-actions" id="sio-start-actions">
					<button type="button" class="button" data-sio-start="analyze"><?php esc_html_e( 'Analyze', 'simple-image-optimizer' ); ?></button>
					<button type="button" class="button" data-sio-start="simulate"><?php esc_html_e( 'Simulate', 'simple-image-optimizer' ); ?></button>
					<button type="button" class="button button-primary" data-sio-start="optimize"><?php esc_html_e( 'Start optimization', 'simple-image-optimizer' ); ?></button>
				</div>
				<div class="sio-progress-wrap">
					<div class="sio-progress-label"><label for="sio-progress" id="sio-progress-text"><?php esc_html_e( 'Waiting for analysis', 'simple-image-optimizer' ); ?></label><span id="sio-percent"></span></div>
					<progress id="sio-progress" value="0" max="100">0 %</progress>
					<p class="sio-current" id="sio-current"><?php esc_html_e( 'No file in progress.', 'simple-image-optimizer' ); ?></p>
					<p class="sio-live" id="sio-live" role="status" aria-live="polite" aria-atomic="true"></p>
				</div>
				<div class="sio-actions">
					<button type="button" class="button" id="sio-pause" disabled><?php esc_html_e( 'Pause', 'simple-image-optimizer' ); ?></button>
					<button type="button" class="button button-primary" id="sio-resume" disabled><?php esc_html_e( 'Resume', 'simple-image-optimizer' ); ?></button>
					<button type="button" class="button" id="sio-stop" disabled><?php esc_html_e( 'Stop', 'simple-image-optimizer' ); ?></button>
				</div>
				<p class="description"><?php esc_html_e( 'Pause and stop take effect after the current batch. Images already optimized are kept. You can reload this page; closing the browser suspends new batch requests.', 'simple-image-optimizer' ); ?></p>
				<dl class="sio-results">
					<div><dt><?php esc_html_e( 'Saved since installation', 'simple-image-optimizer' ); ?></dt><dd id="sio-total-saved"><?php esc_html_e( '0 bytes', 'simple-image-optimizer' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Files optimized', 'simple-image-optimizer' ); ?></dt><dd id="sio-total-changed">0</dd></div>
					<div><dt><?php esc_html_e( 'Errors logged', 'simple-image-optimizer' ); ?></dt><dd id="sio-total-errors">0</dd></div>
				</dl>
				<p class="description" id="sio-backup-space"><?php esc_html_e( 'Savings are gross; optional backups take additional disk space.', 'simple-image-optimizer' ); ?></p>
			</section>
			<section class="sio-panel" aria-labelledby="sio-log-title">
				<div class="sio-section-heading"><h2 id="sio-log-title"><?php esc_html_e( 'Operation log', 'simple-image-optimizer' ); ?></h2><a class="button hidden" id="sio-log-download" href="#"><?php esc_html_e( 'Download log', 'simple-image-optimizer' ); ?></a></div>
				<p class="description"><?php esc_html_e( 'The last 20 operations in this job. The download contains the complete log in JSONL format.', 'simple-image-optimizer' ); ?></p>
				<div class="sio-table-wrap"><table class="widefat striped sio-log"><thead><tr><th scope="col"><?php esc_html_e( 'File', 'simple-image-optimizer' ); ?></th><th scope="col"><?php esc_html_e( 'Result', 'simple-image-optimizer' ); ?></th></tr></thead><tbody id="sio-log-body"><tr><td colspan="2"><?php esc_html_e( 'The log will appear after the first analysis.', 'simple-image-optimizer' ); ?></td></tr></tbody></table></div>
			</section>
			<details class="sio-panel"><summary><?php esc_html_e( 'Original image backups', 'simple-image-optimizer' ); ?></summary>
				<p><?php esc_html_e( 'Optional backups are encrypted. Download the original files using the links below. Automatic restoration is not provided: restore the file and its metadata from your site backup.', 'simple-image-optimizer' ); ?></p>
				<ul id="sio-backup-list"><li><?php esc_html_e( 'No backups.', 'simple-image-optimizer' ); ?></li></ul>
				<p class="description"><?php esc_html_e( 'The 10 most recent backups are shown. Keep the database with the .sio files: it contains the decryption key. Uninstalling keeps these backups and their key.', 'simple-image-optimizer' ); ?></p>
			</details>
		</main>
		<aside class="sio-panel sio-settings" aria-labelledby="sio-settings-title">
			<h2 id="sio-settings-title"><?php esc_html_e( 'Settings', 'simple-image-optimizer' ); ?></h2>
			<form id="sio-settings-form">
				<fieldset><legend class="screen-reader-text"><?php esc_html_e( 'Dimensions and quality', 'simple-image-optimizer' ); ?></legend>
					<label for="sio-height"><?php esc_html_e( 'Maximum height', 'simple-image-optimizer' ); ?> <span>(px)</span></label><input type="number" id="sio-height" name="max_height" min="1" max="20000" required value="<?php echo esc_attr( $sendix_sio_settings['max_height'] ); ?>">
					<label for="sio-width"><?php esc_html_e( 'Maximum width', 'simple-image-optimizer' ); ?> <span>(px)</span></label><input type="number" id="sio-width" name="max_width" min="0" max="20000" required aria-describedby="sio-width-help" value="<?php echo esc_attr( $sendix_sio_settings['max_width'] ); ?>"><p class="description" id="sio-width-help"><?php esc_html_e( '0 disables the width limit.', 'simple-image-optimizer' ); ?></p>
					<div class="sio-field-pair"><div><label for="sio-quality"><?php esc_html_e( 'Quality', 'simple-image-optimizer' ); ?> <span>(%)</span></label><input type="number" id="sio-quality" name="quality" min="1" max="100" required value="<?php echo esc_attr( $sendix_sio_settings['quality'] ); ?>"></div><div><label for="sio-batch"><?php esc_html_e( 'Files per batch', 'simple-image-optimizer' ); ?></label><input type="number" id="sio-batch" name="batch_size" min="1" max="20" required value="<?php echo esc_attr( $sendix_sio_settings['batch_size'] ); ?>"></div></div>
					<p class="description"><?php esc_html_e( 'Quality applies to JPEG and WebP. No format conversion or upscaling.', 'simple-image-optimizer' ); ?></p>
				</fieldset>
				<fieldset class="sio-options"><legend><?php esc_html_e( 'Processing scope', 'simple-image-optimizer' ); ?></legend>
					<label><input type="radio" name="scope" value="library" <?php checked( $sendix_sio_settings['scope'], 'library' ); ?>> <?php esc_html_e( 'Media library images', 'simple-image-optimizer' ); ?></label>
					<p class="description"><?php esc_html_e( 'The main file and original kept by WordPress, including -scaled versions.', 'simple-image-optimizer' ); ?></p>
					<label><input type="checkbox" name="thumbnails" value="1" <?php checked( $sendix_sio_settings['thumbnails'] ); ?>> <?php esc_html_e( 'Include WordPress thumbnails', 'simple-image-optimizer' ); ?></label>
					<p class="description"><?php esc_html_e( 'Optional. Only thumbnails exceeding the limits are reduced. Their metadata dimensions are updated; some uses require a large size.', 'simple-image-optimizer' ); ?></p>
					<label><input type="radio" name="scope" value="orphans" <?php checked( $sendix_sio_settings['scope'], 'orphans' ); ?>> <?php esc_html_e( 'Unreferenced files only', 'simple-image-optimizer' ); ?></label>
					<p class="description"><?php esc_html_e( 'Separate mode: a file without a media library reference may be used by a theme or page builder. Review the simulation before optimizing. No file is deleted.', 'simple-image-optimizer' ); ?></p>
				</fieldset>
				<fieldset class="sio-options"><legend><?php esc_html_e( 'Protection and new uploads', 'simple-image-optimizer' ); ?></legend>
					<label><input type="checkbox" name="backup" value="1" <?php checked( $sendix_sio_settings['backup'] ); ?>> <?php esc_html_e( 'Back up before replacement', 'simple-image-optimizer' ); ?></label>
					<p class="description"><?php esc_html_e( 'Encrypted backup of each changed source. Uses disk space and does not replace a complete site backup.', 'simple-image-optimizer' ); ?></p>
					<label><input type="checkbox" name="auto_upload" value="1" <?php checked( $sendix_sio_settings['auto_upload'] ); ?>> <?php esc_html_e( 'Optimize new images', 'simple-image-optimizer' ); ?></label>
					<p class="description"><?php esc_html_e( 'Runs before thumbnail generation. If optimization fails, WordPress continues the upload normally.', 'simple-image-optimizer' ); ?></p>
				</fieldset>
				<button type="submit" class="button" id="sio-save"><?php esc_html_e( 'Save settings', 'simple-image-optimizer' ); ?></button>
				<p class="description"><?php esc_html_e( 'Each job uses the settings selected when it starts. Changes apply to the next job.', 'simple-image-optimizer' ); ?></p>
			</form>
			<details class="sio-environment" id="sio-environment" <?php echo ! $sendix_sio_environment['can_optimize'] ? 'open' : ''; ?>>
				<summary><?php esc_html_e( 'Server requirements', 'simple-image-optimizer' ); ?></summary>
				<ul>
					<?php foreach ( $sendix_sio_environment['checks'] as $sendix_sio_check ) : ?>
						<li><strong><?php echo esc_html( $sendix_sio_check['label'] ); ?>: <?php echo esc_html( $sendix_sio_check['available'] ? __( 'Available', 'simple-image-optimizer' ) : __( 'Check required', 'simple-image-optimizer' ) ); ?></strong><br><?php echo esc_html( $sendix_sio_check['detail'] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'Unsupported formats are skipped. The plugin never installs extensions or changes your server configuration.', 'simple-image-optimizer' ); ?></p>
			</details>
		</aside>
	</div>
</div>
