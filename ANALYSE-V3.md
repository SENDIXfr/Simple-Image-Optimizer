# Analyse du script de référence

Le fichier `resize-wordpress-images.php` fourni a été lu avant l’implémentation. Il reste conservé à la racine comme référence et n’est pas inclus dans le ZIP du plugin.

À conserver : hauteur 1920 px, JPEG/WebP à 85 %, ratio, traitement local, lots AJAX de cinq images éligibles, noms et chemins inchangés, simulation, contrôle des images animées dans Imagick et nettoyage normal des temporaires.

Défauts corrigés :

| Script fourni | Simple Image Optimizer |
|---|---|
| Mot de passe en constante et script public autonome | Capacités WordPress, nonces, endpoints administratifs |
| Arborescence entière listée et triée à chaque appel | Inventaire paginé, file persistante et index des références |
| Curseur et compteurs seulement dans le navigateur | États serveur, reçus par fichier, reprise et comptage idempotent |
| Aucun verrou partagé | Verrou OS pour requêtes, commandes et uploads |
| Imagick obligatoire | API native WordPress, Imagick puis GD |
| Test de hauteur avant orientation | Dimensions orientées avant choix du ratio |
| Temporaire sans extension `.resize_*` | Extension et MIME explicites, filtre de conversion neutralisé pendant l’opération |
| Validation limitée au poids non nul | Format, dimensions, orientation, poids et redécodage validés |
| Remplacement même si le résultat est plus lourd | Source conservée si aucun gain |
| Métadonnées WordPress ignorées | Dimensions/filesize synchronisés, références original_image préservées |
| Originaux, miniatures et orphelins mélangés | Périmètres explicites, miniatures facultatives, sauvegardes de retouche protégées |
| Pas de contrôle mémoire/espace, sauvegarde uniquement externe | Budgets prudents, contrôle d’écriture et sauvegardes chiffrées facultatives |
| Réponse JSON supposée par le client | Diagnostics HTTP, HTML, session, réseau et timeout sans remise à zéro |

Le nouveau nom demandé est **Simple Image Optimizer**, slug `simple-image-optimizer`, auteur **SENDIX**. Le plugin ne réutilise pas la constante ACCESS_KEY du script.
