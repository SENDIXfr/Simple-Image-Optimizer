<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap sio" id="sio-app">
    <header class="sio-header">
        <div><h1>Simple Image Optimizer</h1><p><?php esc_html_e( 'Des images à la bonne taille, aux mêmes adresses.', 'simple-image-optimizer' ); ?></p></div>
        <a class="sio-author" href="https://sendix.fr" target="_blank" rel="noopener noreferrer">Par <strong>SENDIX</strong><span class="screen-reader-text"> (nouvel onglet)</span></a>
    </header>
    <?php if ( get_option( 'sio_setup_error' ) ) : ?>
        <div class="notice notice-error"><p><?php echo esc_html( get_option( 'sio_setup_error' ) ); ?> Réactivez le plugin après correction.</p></div>
    <?php endif; ?>
    <noscript><div class="notice notice-error"><p>Activez JavaScript pour utiliser le traitement par lots.</p></div></noscript>
    <div id="sio-notice" class="notice inline hidden" role="alert"><p></p></div>
    <section class="sio-metrics" aria-label="Statistiques de la médiathèque">
        <dl><dt>Images dans la médiathèque</dt><dd><?php echo esc_html( number_format_i18n( $image_count ) ); ?></dd></dl>
        <dl><dt>Fichiers hors dimensions à l’analyse</dt><dd id="sio-eligible">—</dd></dl>
        <dl><dt>Stockage du périmètre</dt><dd id="sio-bytes">—</dd></dl>
        <dl><dt>Gain potentiel estimé</dt><dd id="sio-estimate">—</dd></dl>
    </section>
    <p class="description sio-estimate-note">Les compteurs du traitement se remplissent au fil de l’analyse. Ils couvrent les fichiers sélectionnés, dont les originaux WordPress conservés. Le gain potentiel est estimé avant optimisation d’après la surface retirée ; le gain réel dépend de l’encodage.</p>
    <div class="sio-layout">
        <main class="sio-main">
            <section class="sio-panel" aria-labelledby="sio-treatment-title">
                <div class="sio-section-heading"><h2 id="sio-treatment-title">Traitement de la médiathèque</h2><span class="sio-status" id="sio-status">Prêt</span></div>
                <p id="sio-job-description">Commencez par analyser les images. Vous pourrez simuler le redimensionnement ou lancer l’optimisation.</p>
                <div class="sio-actions" id="sio-start-actions">
                    <button type="button" class="button" data-sio-start="analyze">Analyser</button>
                    <button type="button" class="button" data-sio-start="simulate">Simuler</button>
                    <button type="button" class="button button-primary" data-sio-start="optimize">Démarrer l’optimisation</button>
                </div>
                <div class="sio-progress-wrap">
                    <div class="sio-progress-label"><label for="sio-progress" id="sio-progress-text">En attente d’une analyse</label><span id="sio-percent"></span></div>
                    <progress id="sio-progress" value="0" max="100">0 %</progress>
                    <p class="sio-current" id="sio-current">Aucun fichier en cours.</p>
                    <p class="sio-live" id="sio-live" role="status" aria-live="polite" aria-atomic="true"></p>
                </div>
                <div class="sio-actions">
                    <button type="button" class="button" id="sio-pause" disabled>Mettre en pause</button>
                    <button type="button" class="button button-primary" id="sio-resume" disabled>Reprendre</button>
                    <button type="button" class="button" id="sio-stop" disabled>Arrêter</button>
                </div>
                <p class="description">La pause et l’arrêt prennent effet après le lot en cours. Les images déjà optimisées sont conservées. Vous pouvez actualiser la page ; fermer le navigateur suspend l’envoi des lots.</p>
                <dl class="sio-results">
                    <div><dt>Économisés depuis l’installation</dt><dd id="sio-total-saved">0 octet</dd></div>
                    <div><dt>Fichiers optimisés</dt><dd id="sio-total-changed">0</dd></div>
                    <div><dt>Erreurs enregistrées</dt><dd id="sio-total-errors">0</dd></div>
                </dl>
                <p class="description" id="sio-backup-space">Les économies affichées sont brutes ; les sauvegardes éventuelles occupent de l’espace supplémentaire.</p>
            </section>
            <section class="sio-panel" aria-labelledby="sio-log-title">
                <div class="sio-section-heading"><h2 id="sio-log-title">Journal des opérations</h2><a class="button hidden" id="sio-log-download" href="#">Télécharger le journal</a></div>
                <p class="description">Les 20 dernières opérations du traitement. Le téléchargement contient le journal complet au format JSONL.</p>
                <div class="sio-table-wrap"><table class="widefat striped sio-log"><thead><tr><th scope="col">Fichier</th><th scope="col">Résultat</th></tr></thead><tbody id="sio-log-body"><tr><td colspan="2">Le journal apparaîtra après la première analyse.</td></tr></tbody></table></div>
            </section>
            <details class="sio-panel"><summary>Sauvegardes des originaux</summary>
                <p>Les sauvegardes facultatives sont chiffrées. Téléchargez les fichiers d’origine depuis les liens ci-dessous. La restauration automatique n’est pas proposée : restaurez le fichier et ses métadonnées depuis votre sauvegarde du site.</p>
                <ul id="sio-backup-list"><li>Aucune sauvegarde.</li></ul>
                <p class="description">Les 10 plus récentes sont affichées. Conservez la base de données avec les fichiers .sio : elle contient la clé de déchiffrement. La désinstallation conserve ces sauvegardes et leur clé.</p>
            </details>
        </main>
        <aside class="sio-panel sio-settings" aria-labelledby="sio-settings-title">
            <h2 id="sio-settings-title">Paramètres</h2>
            <form id="sio-settings-form">
                <fieldset><legend class="screen-reader-text">Dimensions et qualité</legend>
                    <label for="sio-height">Hauteur maximale <span>(px)</span></label><input type="number" id="sio-height" name="max_height" min="1" max="20000" required value="<?php echo esc_attr( $settings['max_height'] ); ?>">
                    <label for="sio-width">Largeur maximale <span>(px)</span></label><input type="number" id="sio-width" name="max_width" min="0" max="20000" required aria-describedby="sio-width-help" value="<?php echo esc_attr( $settings['max_width'] ); ?>"><p class="description" id="sio-width-help">0 désactive la limite de largeur.</p>
                    <div class="sio-field-pair"><div><label for="sio-quality">Qualité <span>(%)</span></label><input type="number" id="sio-quality" name="quality" min="1" max="100" required value="<?php echo esc_attr( $settings['quality'] ); ?>"></div><div><label for="sio-batch">Fichiers par lot</label><input type="number" id="sio-batch" name="batch_size" min="1" max="20" required value="<?php echo esc_attr( $settings['batch_size'] ); ?>"></div></div>
                    <p class="description">Qualité appliquée au JPEG et WebP. Aucune conversion ni agrandissement.</p>
                </fieldset>
                <fieldset class="sio-options"><legend>Périmètre du traitement</legend>
                    <label><input type="radio" name="scope" value="library" <?php checked( $settings['scope'], 'library' ); ?>> Images de la médiathèque</label>
                    <p class="description">Fichier principal et original conservé par WordPress, y compris les versions -scaled.</p>
                    <label><input type="checkbox" name="thumbnails" value="1" <?php checked( $settings['thumbnails'] ); ?>> Inclure les miniatures WordPress</label>
                    <p class="description">Optionnel. Réduit seulement celles dépassant les limites. Leurs dimensions de métadonnées sont mises à jour ; certains usages nécessitent une grande taille.</p>
                    <label><input type="radio" name="scope" value="orphans" <?php checked( $settings['scope'], 'orphans' ); ?>> Fichiers non référencés uniquement</label>
                    <p class="description">Mode séparé : un fichier sans référence dans la médiathèque peut servir dans un thème ou un constructeur de pages. Vérifiez la simulation avant de l’optimiser. Aucun fichier n’est supprimé.</p>
                </fieldset>
                <fieldset class="sio-options"><legend>Protection et nouveaux uploads</legend>
                    <label><input type="checkbox" name="backup" value="1" <?php checked( $settings['backup'] ); ?>> Sauvegarder avant le remplacement</label>
                    <p class="description">Sauvegarde chiffrée de chaque source modifiée. Elle consomme de l’espace disque et ne remplace pas une sauvegarde complète du site.</p>
                    <label><input type="checkbox" name="auto_upload" value="1" <?php checked( $settings['auto_upload'] ); ?>> Optimiser les nouvelles images</label>
                    <p class="description">Intervient avant la création des miniatures. En cas d’erreur, WordPress poursuit l’upload normalement.</p>
                </fieldset>
                <button type="submit" class="button" id="sio-save">Enregistrer les paramètres</button>
                <p class="description">Chaque traitement utilise les paramètres de son démarrage. Une modification s’applique au suivant.</p>
            </form>
            <details class="sio-environment"><summary>Environnement serveur</summary><ul>
                <?php foreach ( $environment as $name => $available ) : ?><li><?php echo esc_html( $name . ' : ' . ( $available ? 'disponible' : 'indisponible' ) ); ?></li><?php endforeach; ?>
                <li>PHP <?php echo esc_html( PHP_VERSION ); ?> · mémoire <?php echo esc_html( ini_get( 'memory_limit' ) ); ?></li>
            </ul><p class="description">L’éditeur natif WordPress privilégie Imagick et utilise GD en repli. La simulation reste disponible sans moteur d’encodage.</p></details>
        </aside>
    </div>
</div>
