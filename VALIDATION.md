# Validation — Simple Image Optimizer 1.0.0

Vérifications locales réalisées le **14 octobre 2026**. Le plugin n’a pas été déployé sur un site client.

## Environnement réellement utilisé

- Windows, PHP **8.4.22** avec GD, EXIF, OpenSSL, mbstring et PDO SQLite activés explicitement.
- WordPress **7.1.3**, téléchargé depuis wordpress.org, avec l’intégration SQLite officielle du WordPress Performance Team uniquement pour ce site de test jetable.
- Moteur d’image réellement testé : **WP_Image_Editor_GD**. Aucun moteur simulé pour les redimensionnements et la transparence.
- Chromium / Playwright sur le serveur WordPress local, avec session administrateur réelle et appels AJAX natifs.

## Résultats

**55 assertions d’intégration PHP réussies**, dont :

- JPEG 4000 × 3000 → 2560 × 1920, petit JPEG strictement inchangé, largeur facultative.
- PNG et WebP avec transparence, format WebP préservé.
- Orientation EXIF 6 avant calcul du ratio, orientation de sortie normalisée.
- JPEG corrompu/tronqué, marqueurs PNG et WebP animés : refus et conservation des sources.
- Permissions, disque plein, quota en cours de sauvegarde et échec de rename : erreurs injectées dans le processus de test ; aucun bypass ni filtre de panne n’est présent dans le plugin livré.
- Refus avant décodage lorsque le budget mémoire est insuffisant.
- Sauvegarde chiffrée, déchiffrement et égalité de l’empreinte de la source.
- Résultat plus lourd conservé à l’identique ; tentative sans gain non répétée.
- Protection contre les chemins extérieurs, traversées et fichiers internes.
- Verrou flock sur deux handles et refus d’une seconde file active.
- Simulation sans modification des fichiers, pause et reprise depuis l’état serveur.
- Dimensions/filesize WordPress, originaux `-scaled`, `original_image`, miniatures optionnelles et fichiers partagés entre deux pièces jointes.
- Interruption entre rename et métadonnées : réconciliation du reçu sans recompter le gain.
- Arrêt avec remplacement interrompu : métadonnées finalisées avant fermeture de la file.
- Interruption pendant encodage : temporaire identifié, nettoyé et fichier repris.
- Index séparé des orphelins et protection des sauvegardes de retouche WordPress.
- Hook d’upload natif, URL inchangée et génération réelle des miniatures WordPress après optimisation.

**18 vérifications navigateur réussies**, dont : page administrateur, JSON authentifié, nonce invalide, valeurs hors limites et visiteur anonyme refusés ; pause, actualisation, reprise de la même file et arrêt ; export JSONL, téléchargement JPEG déchiffré ; réponse HTML de WAF injectée au niveau réseau du navigateur, diagnostic et reprise ; absence d’erreur JavaScript et de débordement horizontal à **1440, 390 et 320 px**.

Les trois captures ont été ouvertes et revues. La revue visuelle indépendante conclut **ship** sur cette interface native WordPress. Le détecteur mécanique a signalé une transition de largeur sur la progression ; elle a été retirée.

**Charge de 2 000 fichiers physiques et pièces jointes supplémentaires** : simulation terminée, **443 appels** du contrôleur, jamais plus de **5 fichiers traités par appel**, toutes les empreintes inchangées. Mesure locale : **36,37 s**, pic mémoire **52 Mo**, génération des données comprise. Les appels du contrôleur ont été exécutés dans un processus PHP local ; cette durée ne mesure pas 443 allers-retours HTTP et ne prédit pas l’encodage de 2 000 photos volumineuses. Les fichiers de cette épreuve mesuraient 8 × 8 px ; les grandes images ont été vérifiées dans la suite fonctionnelle séparée.

**Concurrence entre deux processus PHP indépendants** : le premier détient le verrou ; le second reçoit le refus prévu (409). Le verrou est libéré à la fin du processus.

**Contrôles statiques** : syntaxe de tous les fichiers PHP et du JavaScript, recherche des fonctions système interdites et endpoints publics de modification. Aucun `exec`, `shell_exec`, `system`, `passthru` ou `eval` dans le plugin.

**Archive** : uniquement le dossier `simple-image-optimizer/`, avec en-tête WordPress, uninstall, readme, licence, classes et assets. CRC de tous les membres vérifié, empreinte SHA-256 fournie. Installation réussie avec **Plugin_Upgrader**, l’installateur natif WordPress, dans un dossier vierge ; en-tête et empreintes de tous les fichiers installés conformes aux sources. Le script autonome, le site `.dev`, les comptes de test et les fixtures sont exclus.

## Vérifications restant propres à l’hébergement

- Imagick, PHP 8.1 exact et WordPress 6.5 exact : compatibilité prévue par les API utilisées, non exécutée sur ces versions/moteurs pendant cette session.
- MySQL/MariaDB réels, Linux/ISPConfig/PHP-FPM, propriétaires et groupes POSIX, ACL et quotas utilisateurs du serveur.
- Comportement du verrou sur NFS ou un stockage partagé entre plusieurs serveurs.
- Images réelles des clients avec profils ICC/CMJN, variantes EXIF 2–5/7–8, fichiers atypiques ou animations complètes provenant de leurs appareils. Le test d’animation vérifie les marqueurs de conteneur ; ce n’est pas un catalogue exhaustif de formats animés.
- Elementor, WooCommerce, plugins d’offload/conversion, caches et CDN dans la configuration du site concerné. Les URLs sont conservées dans les tests WordPress ; aucune extension tierce n’a été installée pour prétendre valider toutes ses intégrations.

Ces limites n’empêchent pas l’installation du ZIP. Elles définissent la portée de la validation locale et les contrôles de préproduction avant un traitement client.
