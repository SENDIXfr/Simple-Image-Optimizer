# Simple Image Optimizer

Plugin WordPress développé pour SENDIX : redimensionnement local des JPEG, PNG et WebP, file AJAX persistante, simulation, métadonnées synchronisées et optimisation facultative des nouveaux uploads.

Version **1.1.0**, interface complète en **français et en anglais**. WordPress utilise la langue du profil administrateur ; les traductions PHP et JavaScript sont embarquées.

## Installation

[ZIP 1.1.0](dist/simple-image-optimizer-1.1.0.zip) · [Empreinte SHA-256](dist/simple-image-optimizer-1.1.0.zip.sha256)

Extensions → Ajouter une extension → Téléverser une extension → sélectionner le ZIP → activer. Ouvrir **Outils → Simple Image Optimizer**. Effectuer une sauvegarde complète, consulter **Prérequis serveur**, puis analyser ou simuler avant de modifier les images.

## Prérequis

- WordPress **6.5+**, PHP **8.1+** pour la compatibilité du code. En production, utiliser une branche maintenue, de préférence **8.3+**.
- MySQL **8.0+** ou MariaDB **10.11+** comme cibles de production.
- **Imagick ou GD** avec lecture/écriture des formats utilisés. Les formats indisponibles sont ignorés ; l’analyse et la simulation restent possibles sans encodeur.
- Dossier uploads **local**, lisible et modifiable par PHP, avec remplacement atomique dans le même dossier et verrou **flock** fiable entre tous les workers.
- **256 Mo** de mémoire conseillés, **512 Mo** pour les grandes photos. Le budget mémoire est contrôlé par fichier.
- **OpenSSL avec AES-256-GCM** uniquement pour les sauvegardes chiffrées.
- Navigateur moderne avec JavaScript et accès à admin-ajax.php.

Le panneau de diagnostic explique les capacités disponibles. Le plugin ne configure pas le serveur et n’installe aucune extension PHP. PHP 8.3+, MySQL 8.0+ et MariaDB 10.11+ correspondent aux [recommandations WordPress](https://wordpress.org/about/requirements/) consultées le 15 octobre 2026 ; le minimum PHP du code est distinct d’une [branche PHP maintenue](https://www.php.net/supported-versions.php).

Documentation : [guide français](simple-image-optimizer/docs/README.fr.md), [readme WordPress anglais](simple-image-optimizer/readme.txt), [validation et limites](VALIDATION.md), [traductions](simple-image-optimizer/languages/README.md). L’[analyse du script de référence](ANALYSE-V3.md) reste disponible.

## Développement et contrôles

Le code distribuable se trouve exclusivement dans simple-image-optimizer/. Aucun site de test, runtime, compte local, fixture ou script autonome n’est inclus dans le ZIP.

Les tests PHP ciblent un WordPress **jetable** sous .dev/wordpress/. SIO_TEST_WP permet de choisir un autre WordPress jetable sous .dev/ pour la matrice de compatibilité. Le test d’intégration réinitialise ses pièces jointes et tables opérationnelles : ne jamais le lancer sur un site réel. SQLite est un outil de test et n’est pas livré avec le plugin.

Exemple local avec les extensions Windows disponibles :

~~~powershell
php -d extension=gd -d extension=exif -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl -d memory_limit=512M tests/install.php
php -d extension=gd -d extension=exif -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl -d memory_limit=512M tests/integration.php
php -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl tests/locales.php
python tools/package.py
php -d extension=zip -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl tests/package.php
~~~

tests/requirements.php vérifie les capacités manquantes, tests/upgrade.php la conservation des données 1.0.0, et tests/browser.cjs l’administration réelle dans les deux langues. Plugin Check et les limites de validation sont décrits dans [VALIDATION.md](VALIDATION.md).

Sur Windows, l’isolation par ACL peut fausser is_readable()/is_writable() ; les contrôles de fichiers doivent disposer des permissions natives réelles de l’utilisateur PHP.

Le script autonome historique à la racine ne doit pas être déployé avec le plugin.
