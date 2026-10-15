# Simple Image Optimizer

<!-- impeccable:product-schema 1 -->

## Platform
web

## Stack
Plugin WordPress natif, PHP 8.1+, JavaScript sans dépendance, Imagick puis GD via les API WordPress.

## Users
Administrateurs WordPress et SENDIX, sur plusieurs sites clients, avec des médiathèques contenant des photos de smartphones volumineuses.

## Product Purpose
Réduire le stockage des images sans changer leurs URLs ni convertir les formats. L'intégrité des fichiers et des métadonnées est prioritaire.

## Operating Context
Outils WordPress, hébergement mutualisé ou VPS ISPConfig/PHP-FPM. Traitements par lots, interruptions réseau et reprise après actualisation.

## Capabilities and Constraints
Hauteur 1920 px, largeur optionnelle, qualité 85, lots de 5. Analyse, simulation sans écriture d'image, optimisation, pause/reprise, journal, sauvegardes et upload automatique facultatifs. Traitement séparé des miniatures et fichiers non référencés. Aucune API externe.

## Brand Commitments
Nom confirmé : Simple Image Optimizer. Auteur SENDIX, https://sendix.fr. Interface native WordPress, responsive, avec accents #00A7E1 et #55BEED et texte #1D1D1B. Français et anglais selon le profil WordPress, traductions embarquées.

## Evidence on Hand
Script de référence resize-wordpress-images.php et cahier des charges joint. Aucun résultat de production fourni.

## Product Principles
- Valider avant tout remplacement.
- Garder les chemins, formats et références WordPress.
- Conserver l'avancement côté serveur.
- Rendre les erreurs exploitables et les options à risque explicites.
