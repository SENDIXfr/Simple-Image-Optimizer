# Validation — Simple Image Optimizer 1.1.0

Contrôles locaux du **15 octobre 2026**, sur Windows. Aucun déploiement client ni soumission à WordPress.org n’est couvert par ce rapport.

## Compatibilité exécutée

| WordPress | PHP | Base de données | Éditeur d’image réel | Résultat |
| --- | --- | --- | --- | --- |
| 6.5 | 8.1.33 | MariaDB 11.4.8, connexion mysqli native | WP_Image_Editor_GD | 55 assertions réussies |
| 7.1.3 | 8.4.22 | Intégration SQLite officielle, site jetable | WP_Image_Editor_Imagick, Imagick 3.8.1 / ImageMagick 7.1.1-46 | 55 assertions réussies |

PHP 8.1 est testé comme minimum technique. Une branche encore maintenue, de préférence 8.3+, reste recommandée en production. MariaDB a été démarré localement sur loopback, sans service système. SQLite n’est ni livré ni requis par le plugin.

Les **55 assertions sur chaque combinaison** couvrent :

- JPEG 4000 × 3000 → 2560 × 1920, petits fichiers inchangés, limite de largeur facultative.
- PNG et WebP transparents, conservation des formats, orientation EXIF 6 normalisée avant calcul du ratio.
- Refus des JPEG corrompus/tronqués, marqueurs PNG/WebP animés, budget mémoire insuffisant.
- Sources inchangées après refus de permissions, disque plein, quota de sauvegarde et échec de remplacement injectés dans le processus de test ; aucun mécanisme d’injection livré dans le plugin.
- Sauvegarde chiffrée, authentification, déchiffrement et égalité SHA-256 avec la source.
- Résultat plus lourd rejeté, tentative inutile non répétée, chemins extérieurs et fichiers internes protégés.
- File persistante, pause/reprise, refus d’une seconde file active et verrou flock.
- Métadonnées, versions -scaled, original_image, miniatures optionnelles et fichiers partagés entre pièces jointes.
- Reçus de remplacement : interruptions avant/après rename, métadonnées réconciliées sans double comptage, arrêt sûr et nettoyage des temporaires.
- Inventaire séparé des fichiers non référencés, protection des sauvegardes de retouche WordPress.
- Hook d’upload natif, URL conservée et génération réelle des miniatures après optimisation.

## Traductions et administration

**238 messages** extraits par WP-CLI 2.12.0 et traduits en français. Paramètres de format et pluriels validés automatiquement. Anglais comme langue source ; POT, PO, MO et catalogue JSON JavaScript inclus.

**8 assertions PHP de langue** : libellés, validations et diagnostic en fr_FR/en_US ; raisons d’exclusion des animations indépendantes de la traduction. Les journaux historiques gardent leur langue d’origine.

**26 contrôles navigateur par langue**, en session WordPress réelle : PHP/JavaScript et pluriels ; AJAX authentifié ; nonce invalide, JSON mal formé, valeurs hors limites et visiteur anonyme refusés ; pause, actualisation, reprise de la même file et arrêt ; export JSONL et téléchargement JPEG déchiffré ; diagnostic et reprise après HTML de WAF ; quatre reprises maximum après un verrou occupé ; panneau des prérequis traduit ; aucune erreur JavaScript ni débordement horizontal à **1440, 390 et 320 px**, panneau ouvert.

Les captures françaises et anglaises sont revues visuellement. Les tests navigateur utilisent analyse/simulation et ne réencodent pas les images du jeu de test.

## Prérequis et mise à jour

**8 assertions de capacités**, dont des processus sans éditeur, avec flock désactivé et sans chiffrement AES disponible : diagnostic et erreurs 400 explicites ; simulation possible sans GD/Imagick ; aucune erreur fatale ni configuration automatique du serveur.

Un contrôle de mise à jour depuis les données 1.0.0 confirme la conservation des réglages personnalisés, de la file courante, des sauvegardes, de la clé et du jeton privé. Les identifiants des options, tables et actions AJAX sont conservés.

## Plugin Check et revue technique

**Plugin Check officiel 2.1.0 : 0 erreur, 0 avertissement.** Toutes les vérifications disponibles par sa commande WP-CLI, plugin activé dans le site jetable :

~~~powershell
php -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl .dev/wp-cli.phar --path=.dev/wordpress --user=1 --require=.dev/wordpress/wp-content/plugins/plugin-check/cli.php plugin check simple-image-optimizer --format=json
~~~

Le dépôt de développement conserve le rapport brut .dev/plugin-check-final.txt et son JSON vide, normalisé par tools/normalize-plugin-check.py.

Corrections : identifiants SQL préparés avec %i, entrées validées après unslash, refus du JSON invalide, sorties HTML échappées, identifiants globaux préfixés, commentaires de traduction, initialisation sur init et reprises de verrou bornées.

Exceptions ciblées et motivées dans le code :

- Accès natif aux fichiers pour flock, fsync, lecture bornée, préservation propriétaire/groupe et rename atomique ; les transports distants WP_Filesystem ne garantissent pas ces opérations.
- Requêtes wpdb sur les tables propres au plugin, sans cache des états de file. Les valeurs et identifiants variables restent préparés.
- Exceptions conservées comme données JSON ; échappement au rendu HTML, journal inséré par textContent. Le téléchargement binaire authentifié ne peut pas être échappé sans corruption.
- Gestion temporaire des avertissements du décodeur, restaurée en finally ; suppression des temporaires limitée aux chemins validés, sans filtre pouvant rediriger la cible.
- Chargement des catalogues embarqués hors ligne ; suppression intentionnelle des tables opérationnelles à la désinstallation.

Le résultat inclut ces annotations : ce n’est ni un audit de sécurité indépendant ni une approbation WordPress.org. Le formateur WordPress a été appliqué ; les conventions restantes, notamment certains noms de méthodes et docblocks, ne constituent pas une conformité WPCS intégrale.

Syntaxe PHP/JavaScript et absence d’exécution système contrôlées. Aucun exec, shell_exec, system, passthru ou eval dans le plugin.

## Archive

ZIP 1.1.0 limité au dossier simple-image-optimizer/, documentation, licence et catalogues inclus. CRC et SHA-256 vérifiés. Installation par **Plugin_Upgrader**, puis comparaison des en-têtes et empreintes de tous les fichiers installés avec les sources. Aucun runtime, site local, compte de test, fixture ou script autonome livré.

## Éléments antérieurs et limites

La version 1.0.0 avait passé une simulation de **2 000 petits fichiers** et un contrôle de concurrence entre deux processus PHP. Ces épreuves datent du 14 octobre ; elles ne sont pas présentées comme réexécutées sur 1.1.0. La suite actuelle vérifie les grandes images et la file sur les deux environnements ci-dessus.

Restent propres à une préproduction représentative :

- Linux, PHP-FPM/ISPConfig, propriétaires/groupes POSIX, quotas et limites de proxy réels. Les permissions Windows ne prouvent pas ces comportements sur Linux.
- MySQL 8.0 et MariaDB 10.11 exacts : cibles documentées, distinctes du MariaDB 11.4 effectivement exécuté.
- Stockage partagé/NFS : seulement si tous les workers partagent un flock fiable et si le remplacement atomique est garanti. Les fichiers offloadés et liens symboliques descendants sont exclus.
- Profils ICC/CMJN, toutes les orientations EXIF et animations atypiques des appareils clients. Les tests d’animation utilisent des marqueurs de conteneur, pas un catalogue exhaustif d’animations réelles.
- Elementor, WooCommerce, conversion/offload et caches/CDN : URLs WordPress conservées, sans garantie d’intégration universelle. Purger les caches concernés après remplacement.

Une simulation ne valide pas tout l’encodage. Une limite mémoire ou d’exécution peut refuser une grande image ; la source est conservée et l’erreur journalisée.

Les cibles d’hébergement suivent les [recommandations WordPress](https://wordpress.org/about/requirements/) et les [branches PHP maintenues](https://www.php.net/supported-versions.php), consultées le 15 octobre 2026.
