# Guide français — Simple Image Optimizer 1.1.0

Redimensionnez les images trop grandes sur votre serveur, sans changer leurs adresses ni convertir les formats. Par SENDIX, https://sendix.fr.

## Description

Simple Image Optimizer réduit la hauteur des JPEG, PNG et WebP à 1920 px par défaut, avec ratio conservé et qualité JPEG/WebP de 85 %. La largeur maximale est facultative (0 = aucune limite). Les images déjà conformes ne sont pas réencodées.

L'outil se trouve dans Outils > Simple Image Optimizer. Il propose une analyse, une simulation, des lots de 5 fichiers par défaut, une progression persistante, pause/reprise/arrêt, un journal JSONL et des sauvegardes chiffrées facultatives. L'optimisation des nouveaux uploads est désactivée par défaut.

Tout le traitement se déroule sur votre serveur via wp_get_image_editor(). Aucun envoi d'image, API distante, CDN, télémétrie ou exécutable système. WordPress privilégie normalement Imagick et se replie sur GD pour les formats qu'il peut décoder et encoder.

L’interface, les erreurs, les pluriels JavaScript et les nouveaux journaux sont disponibles en français et en anglais. WordPress suit la langue du profil administrateur (Utilisateurs > Profil > Langue), ou celle du site en l’absence de préférence. Les catalogues embarqués fonctionnent hors ligne. Les anciens journaux gardent leur langue d’origine ; les autres langues utilisent l’anglais en attendant une traduction.

## Prérequis serveur

- WordPress 6.5 ou ultérieur. PHP 8.1 minimum pour le code ; branche maintenue, de préférence PHP 8.3 ou ultérieur, conseillée en production.
- MySQL 8.0+ ou MariaDB 10.11+ comme cibles de production. SQLite est réservé aux tests isolés.
- Imagick ou GD avec lecture/écriture des formats traités. Les formats indisponibles sont ignorés. Analyser et Simuler restent possibles sans encodeur.
- Uploads locaux lisibles et modifiables par PHP, remplacement atomique dans le même dossier et flock fiable entre tous les workers.
- 256 Mo de mémoire conseillés ; 512 Mo pour les grandes photos. Le budget nécessaire est aussi contrôlé par fichier : aucune quantité fixe ne garantit le traitement de toute image.
- OpenSSL avec AES-256-GCM uniquement si les sauvegardes chiffrées sont activées.
- Navigateur moderne avec JavaScript et accès à admin-ajax.php.

Le panneau **Prérequis serveur** indique les capacités disponibles et les corrections à effectuer. L’optimisation est indisponible si ses capacités indispensables manquent. Le plugin ne change ni la configuration PHP, ni les limites mémoire, ni les extensions installées.

Les versions de base et PHP conseillées suivent les [recommandations WordPress](https://wordpress.org/about/requirements/) consultées le 15 octobre 2026. PHP 8.1 reste un minimum technique testé, distinct d’une [branche maintenue](https://www.php.net/supported-versions.php).

Un lot cède normalement après un court budget de temps, mais une seule image peut dépasser une limite PHP ou proxy. Diminuer le lot aide sur un hébergement lent, sans diminuer la mémoire nécessaire à une image.

## Installation

1. Effectuez une sauvegarde complète du site (base de données et uploads).
2. Dans Extensions > Ajouter une extension > Téléverser une extension, sélectionnez simple-image-optimizer-1.1.0.zip.
3. Activez le plugin, puis ouvrez Outils > Simple Image Optimizer.
4. Consultez Prérequis serveur et vérifiez les paramètres, puis lancez Analyser ou Simuler.
5. Lancez l'optimisation après lecture des résultats. La sauvegarde facultative augmente le stockage occupé.

Le dossier uploads et les fichiers à modifier doivent être accessibles en écriture par l'utilisateur PHP-FPM. Un verrou local flock() est indispensable ; un échec de verrouillage bloque le traitement. Sur un stockage partagé entre plusieurs serveurs, vérifiez que flock est effectivement partagé et fiable avant utilisation.

L'activation réseau multisite est refusée : activez et configurez le plugin séparément sur chaque site.

## Fonctionnement

### Périmètres

Par défaut : fichiers principaux référencés par les pièces jointes, y compris les versions -scaled et le fichier original_image conservé par WordPress. Leurs noms, extensions, chemins, GUID et URLs ne changent pas. Les originaux WordPress peuvent donc être redimensionnés, mais ne sont jamais supprimés. Les sauvegardes de retouche _wp_attachment_backup_sizes sont seulement indexées et restent intactes.

Miniatures : option distincte. Les tailles intermédiaires dépassant les limites sont réduites sur place et leurs dimensions/filesize sont mises à jour. Le nom de la taille WordPress (par exemple large) ne change pas. Une miniature exclue reste intacte, même si elle est plus grande que la nouvelle image principale. Aucun fichier n'est supprimé et aucune régénération générale n'est lancée. Si votre thème exige une résolution supérieure, choisissez d'autres limites avant l'optimisation.

Fichiers non référencés : mode séparé. Le plugin indexe d'abord les références de la médiathèque puis parcourt uploads par dossiers, sans suivre de liens symboliques. Une vérification conservatrice de la base est répétée avant traitement. Un fichier sans référence de pièce jointe peut néanmoins servir dans le contenu, le CSS, un thème, Elementor ou une extension ; ce mode ne constitue pas une preuve d'inutilité. Il ne supprime rien. Les fichiers de variantes identifiés dans les métadonnées et les sauvegardes de retouche sont exclus.

Les médias déportés dans un stockage objet ou hors uploads, les liens symboliques descendants, les formats non supportés, les PNG/WebP animés, les conteneurs tronqués et les fichiers incompatibles sont ignorés ou journalisés en erreur. Les images absentes sont signalées sans interrompre les autres fichiers.

### Analyse et simulation

L'analyse et la simulation n'encodent, ne redimensionnent et ne modifient aucun fichier image, miniature, sauvegarde ou métadonnée de pièce jointe. La progression, les références et le journal sont conservés dans des tables WordPress. Le fichier de verrouillage est préparé à l'activation puis ouvert en lecture pour flock().

Le total d'images en tête de page compte les pièces jointes images WordPress, tous formats confondus. Les autres compteurs portent sur les fichiers physiques JPEG/PNG/WebP du périmètre sélectionné et se remplissent au fil de l'analyse. Les doublons de chemins sont dédupliqués.

L'estimation est une heuristique : poids source × surface retirée × 0,7. Elle ne prédit ni le taux de compression ni les quotas réels. La simulation vérifie les en-têtes et dimensions, mais ne prouve pas que l'éditeur du serveur pourra décoder/encoder chaque image. Une image peut rester hors dimensions si le résultat optimisé n'est pas plus léger.

### Intégrité des remplacements

Un temporaire .sio-tmp-<aléatoire>.jpg/.png/.webp est réservé dans le dossier de la source. Le MIME d'encodage est explicite ; les filtres de conversion de format sont neutralisés uniquement pendant l'opération. L'orientation EXIF (1 à 8) est appliquée avant le redimensionnement, y compris lorsque l'extension PHP EXIF n'est pas disponible. La transparence est laissée au moteur natif WordPress.

La sortie est vérifiée (format, dimensions, orientation, poids non nul et décodage par l'éditeur). Si elle est aussi lourde ou plus lourde, la source est conservée. Les permissions, le propriétaire et le groupe doivent pouvoir être préservés. Une empreinte SHA-256 protège contre une modification de la source pendant l'encodage. Le remplacement utilise rename() sur le même volume ; aucun repli par suppression puis copie n'est utilisé.

Les temporaires sont nettoyés dans finally et au shutdown PHP. Lors d'une terminaison brutale, leur chemin est conservé dans le reçu de la file pour nettoyage à la reprise. Un arrêt matériel brutal peut empêcher tout nettoyage immédiat ; les fichiers internes .sio* sont toujours exclus des inventaires.

Les quotas utilisateurs ne sont pas toujours visibles via disk_free_space(). Le plugin vérifie l'espace si disponible, puis les retours d'écriture, la validation du temporaire et les synchronisations. Une image supérieure à 100 mégapixels ou dont le budget mémoire estimé ne tient pas dans memory_limit est refusée prudemment. Un seul encodage très lent peut encore atteindre la limite PHP : réduisez les dimensions des sources hors ligne ou augmentez les ressources du serveur. Diminuer la taille d'un lot ne réduit pas la mémoire requise pour une seule image.

### Reprise et concurrence

L'inventaire de la médiathèque est paginé par identifiant, avec un maximum figé au démarrage. La file contient un enregistrement par fichier, sans rescan général à chaque lot. Le mode orphelins conserve sa file de dossiers et son décalage d'entrée ; seul le dossier en cours est rouvert. Évitez les changements massifs d'arborescence pendant cet inventaire, puis relancez une analyse pour inclure les nouveaux médias.

Chaque fichier a un état persistant et un reçu préparé avant rename(). Après interruption, la reprise compare l'empreinte du fichier au reçu, termine la mise à jour des métadonnées si le remplacement a eu lieu et ne recompte pas les économies. Une erreur de métadonnées met le traitement en pause pour conserver ce reçu. L'action Arrêter réconcilie également les remplacements interrompus avant de fermer le traitement.

Un verrou flock partagé par les actions et les uploads empêche deux requêtes d'optimisation de ce plugin de s'exécuter simultanément. Le verrou est libéré avec le processus, sans bail à expiration risquant de chevaucher un ancien worker. Un deuxième traitement ne peut être créé tant que le premier est actif ou en pause. Plusieurs onglets peuvent consommer la même file en série ; ils ne créent pas une seconde optimisation.

Les paramètres sont figés pour un traitement. Les fichiers sans gain sont reconnus par empreinte et paramètres pour éviter des tentatives répétées. Les fichiers devenus conformes sont ignorés. Un changement de contenu ou de paramètres permet une nouvelle tentative.

Fermer le navigateur empêche l'envoi de nouveaux lots ; le lot déjà reçu peut finir. Réouvrir la page reprend automatiquement un traitement actif. Pause et arrêt attendent la fin du lot reçu. Une erreur réseau, HTML de WAF, HTTP ou délai de 45 secondes arrête la boucle du navigateur sans effacer l'avancement. Utilisez Reprendre pour relire l'état serveur avant de continuer. Une session expirée nécessite une actualisation. En cas de verrou occupé (HTTP 409), le navigateur effectue au maximum quatre reprises avant d’afficher le diagnostic et de proposer Reprendre.

### Nouveaux uploads

L'option désactivée par défaut intervient via wp_handle_upload (upload et sideload), après placement dans uploads et avant la génération standard des métadonnées et miniatures. Elle ne change ni URL ni type. Si le verrou est occupé ou une optimisation échoue, le fichier reste disponible pour WordPress et l'événement est journalisé. Les mécanismes d'upload qui contournent les hooks natifs, ou qui génèrent toutes leurs tailles dans le navigateur, peuvent nécessiter une optimisation ultérieure de la médiathèque.

### Sauvegardes

Chaque source effectivement remplacée peut être sauvegardée avant rename(). Les octets sont chiffrés par blocs AES-256-GCM authentifiés dans uploads/.sio-private-<aléatoire>/<aléatoire>.sio. La sauvegarde entière est relue, authentifiée et comparée à l'empreinte source avant le remplacement. La clé indépendante est stockée dans l'option sio_backup_key (non autoload).

Une sauvegarde et sa clé doivent être conservées ensemble : incluez la base dans vos sauvegardes de site. Le téléchargement administratif vérifie manage_options et un nonce, authentifie le contenu puis restitue les octets du fichier source. Les 10 dernières sauvegardes figurent dans l'interface ; toutes restent enregistrées en base. Aucune restauration ni purge automatique.

Les gains affichés sont les octets retirés des sources, hors sauvegardes, journaux et surcoût de chiffrement. Avec sauvegardes, le stockage total peut augmenter. Exportez et archivez celles-ci selon votre politique de conservation. Un fichier téléchargé seul ne restaure pas les anciennes métadonnées : pour revenir intégralement en arrière, utilisez la sauvegarde complète du site.

Le dossier privé comporte des protections Apache/IIS. Sur Nginx, ajoutez si votre hébergeur le permet :

location ~ /\.sio { deny all; }

Les sauvegardes restent chiffrées même si une règle du serveur ne bloque pas leur téléchargement. Le plugin ne modifie jamais la configuration du serveur.

### Données et désinstallation

Tables par site : sio_jobs, sio_items, sio_refs, sio_dirs, sio_logs, sio_history, sio_backups (avec le préfixe WordPress). Les journaux conservent les chemins relatifs, résultats et gains ; ils peuvent croître sur une médiathèque volumineuse. Aucun chemin absolu n'est envoyé volontairement au navigateur ou dans les exports.

La désactivation conserve progression et réglages. La désinstallation efface les tables opérationnelles et les réglages, mais conserve les fichiers .sio, la table sio_backups, sio_backup_key et sio_private_token pour permettre un téléchargement après réinstallation. Elle ne supprime jamais d'image, d'original ou de miniature. Les sauvegardes nécessitent une purge manuelle explicite après archivage. Les statistiques cumulées opérationnelles repartent de zéro après désinstallation.

## Sécurité

Page, actions et téléchargements réservés à manage_options. Nonces, POST pour AJAX, validation des valeurs, sorties échappées, journal DOM via textContent, chemins résolus à l'intérieur de uploads, aucun endpoint AJAX public ni mot de passe embarqué. Les noms et chemins sont issus de la médiathèque/inventaire serveur et ne sont pas acceptés depuis le navigateur.

## Limites et validation

Consultez le [rapport de validation](VALIDATION.fr.md) inclus pour les tests effectivement exécutés sur GD et Imagick, PHP 8.1/8.4 et MariaDB. La compatibilité avec un hébergement précis, Imagick, les plugins de conversion/offload, les caches/CDN et les constructeurs de pages doit être contrôlée sur une préproduction représentative. Purgez les caches de contenu/CDN après remplacement si nécessaire.

L'interface ne prétend pas mesurer l'espace disque de tous les fichiers uploads : elle mesure les images sélectionnées. Les miniatures ne sont ni régénérées ni supprimées. Les exigences de haute résolution, impression et zoom produits doivent être prises en compte dans le choix des limites.

## Changelog

### 1.1.0
- Traductions complètes français/anglais pour PHP, JavaScript, pluriels et messages de traitement.
- Diagnostic des prérequis serveur, contrôle des capacités d’optimisation et de sauvegarde.
- Identifiants SQL préparés, validation renforcée et reprises de verrou bornées.
- Contrôles de compatibilité et revue Plugin Check.


### 1.0.0
* Première version : files persistantes, API d'images native, orientation, simulation, reprise, métadonnées, uploads facultatifs, sauvegardes chiffrées, journal et interface responsive.

Instructions pour les contributeurs : [traductions](../languages/README.md). Le readme WordPress anglais est fourni à la racine du plugin.
