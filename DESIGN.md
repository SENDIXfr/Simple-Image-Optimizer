---
name: Simple Image Optimizer
description: Une interface d’administration WordPress native, lisible et discrètement signée SENDIX.
colors:
  sendix-blue: "#00a7e1"
  action-blue: "#006d94"
  action-blue-hover: "#005b7c"
  sendix-light-blue: "#55beed"
  ink: "#1d1d1b"
  muted: "#50575e"
  canvas: "#f0f0f1"
  surface: "#ffffff"
  border: "#dcdcde"
  status-background: "#edf6fa"
  status-text: "#005a7a"
  progress-track: "#e7e9eb"
  log-warning: "#6e4b00"
  log-error: "#9b1c20"
typography:
  headline:
    fontFamily: "inherit"
    fontSize: "27px"
    fontWeight: 600
    lineHeight: 1.3
  title:
    fontFamily: "inherit"
    fontSize: "18px"
    lineHeight: 1.4
  body:
    fontFamily: "inherit"
    fontSize: "13px"
    lineHeight: 1.6
  label:
    fontFamily: "inherit"
    fontSize: "12px"
    fontWeight: 600
  metric:
    fontFamily: "inherit"
    fontSize: "28px"
    fontWeight: 600
    lineHeight: 1.2
  result:
    fontFamily: "inherit"
    fontSize: "20px"
    fontWeight: 600
rounded:
  panel: "0px"
  progress: "2px"
  status: "3px"
spacing:
  control-gap: "8px"
  field-gap: "12px"
  compact: "16px"
  medium: "20px"
  panel: "24px"
  progress-top: "28px"
  result-column-gap: "32px"
components:
  button-primary:
    backgroundColor: "{colors.action-blue}"
    textColor: "{colors.surface}"
  button-primary-hover:
    backgroundColor: "{colors.action-blue-hover}"
    textColor: "{colors.surface}"
  panel:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.panel}"
    padding: "{spacing.panel}"
  status:
    backgroundColor: "{colors.status-background}"
    textColor: "{colors.status-text}"
    typography: "{typography.label}"
    rounded: "{rounded.status}"
    padding: "4px 10px"
  progress:
    backgroundColor: "{colors.progress-track}"
    rounded: "{rounded.progress}"
    height: "10px"
    width: "100%"
---

# Design System: Simple Image Optimizer

## Overview

**Creative North Star: "Le poste de travail WordPress"**

L’interface prolonge l’administration WordPress. Elle privilégie les composants natifs, la lecture des états et la maîtrise du traitement. La signature SENDIX reste discrète : filet bleu, progression, action principale et lien d’auteur.

Les surfaces sont blanches, bordées et plates sur le fond gris de WordPress. Les libellés français, les explications proches des options et les informations numériques structurent l’écran. Aucun visuel généré, aucune composition promotionnelle ni affirmation marketing ne fait partie de ce système.

**Key Characteristics:**

- Composants et typographie de l’administration WordPress.
- Accents SENDIX mesurés et texte sombre.
- Panneaux plats, densité fonctionnelle et états explicites.
- Contrôles qui se replient sans masquer les explications.

## Colors

La palette associe le bleu SENDIX à des neutres WordPress ; les couleurs fonctionnelles servent à lire les états.

### Primary

- **Bleu SENDIX** (`sendix-blue`) : filet supérieur des statistiques et remplissage de la progression.
- **Bleu d’action** (`action-blue`) : fond et bordure des actions principales, lien d’auteur et contour de focus personnalisé. Son assombrissement au survol utilise `action-blue-hover`.
- **Bleu clair SENDIX** (`sendix-light-blue`) : primitive de marque déclarée dans la feuille de style, sans affectation visible actuelle. Ne pas lui inventer un rôle.

### Neutral

- **Encre SENDIX** (`ink`) : texte de la zone du plugin et titre principal.
- **Gris de lecture secondaire** (`muted`) : descriptions, légendes des compteurs et chemin du fichier courant.
- **Fond WordPress** (`canvas`) : fond hérité de l’administration ; le plugin ne le redéfinit pas.
- **Blanc de panneau** (`surface`) et **gris de séparation** (`border`) : surfaces, bordures et divisions internes.
- **Rail de progression** (`progress-track`) : contraste discret avec la portion traitée.

L’état textuel utilise `status-text` sur `status-background`. Les lignes d’avertissement et d’erreur du journal utilisent `log-warning` et `log-error`, accompagnés de préfixes textuels. Les notices, champs, cases, radios et boutons secondaires gardent les couleurs du thème d’administration WordPress actif.

**The Native Controls Rule.** Conserver les états et couleurs natifs de WordPress sur les contrôles non personnalisés ; les accents SENDIX ne remplacent pas le thème global d’administration.

## Typography

**Body Font:** police système héritée de WordPress. Le plugin ne charge aucune police et ne redéfinit aucune famille. Le WordPress examiné utilise la pile système commençant par `-apple-system`, `BlinkMacSystemFont`, `Segoe UI`, puis les alternatives système sans empattement.

**Character:** sobre, familier et compact. Les tailles expriment la hiérarchie opérationnelle ; aucune typographie d’affiche ni police distincte pour les chiffres.

### Hierarchy

- **Headline** : titre de page ; passe à (24px) sur les petits écrans.
- **Title** : titres des panneaux.
- **Body** : texte courant hérité de WordPress ; les paragraphes des panneaux utilisent l’interligne du token `body` et une largeur maximale de (78ch).
- **Label** : badge d’état. Les descriptions et légendes secondaires emploient aussi une taille compacte, avec une graisse normale.
- **Metric** : quatre compteurs de synthèse ; taille réduite à (25px), puis (23px), aux seuils responsive correspondants.
- **Result** : résultats cumulés dans le panneau de traitement.

Les compteurs, résultats et libellés de progression utilisent des chiffres tabulaires. Les libellés des paramètres utilisent une graisse modérée (500) ; les légendes de groupes et résumés sont renforcés (600). Seule la signature SENDIX reçoit un espacement de lettres spécifique (.06em).

## Layout

La zone du plugin s’insère dans la page Outils de WordPress, avec une largeur maximale de (1480px). Le shell, la navigation et leur comportement mobile appartiennent à WordPress.

La composition actuelle commence par un en-tête et une bande de quatre statistiques. Elle place ensuite le traitement, son avancement, ses commandes, son journal et ses sauvegardes dans la colonne principale ; les paramètres forment une colonne latérale. La grille utilise `minmax(0, 1fr)` et une colonne de paramètres comprise entre (290px) et (340px), séparées de (24px). Cette composition décrit la page livrée ; elle n’impose pas cette grille à toute future surface.

- Jusqu’à (1100px) : colonne de paramètres de (300px), séparation de (16px), panneaux espacés intérieurement de (20px).
- Jusqu’à (850px) : une seule colonne principale ; paramètres après les panneaux de travail. La bande de statistiques devient une grille de deux colonnes.
- Jusqu’à (480px) : en-tête empilé, panneaux espacés intérieurement de (16px), statistiques compactées et texte des boutons autorisé à revenir à la ligne.

Les actions forment des rangées flexibles avec un intervalle de (8px). Le titre et le badge d’état peuvent se replier séparément. Qualité et taille de lot restent deux champs côte à côte, séparés de (12px). Les résultats se replient selon la place disponible. Les chemins et noms longs peuvent se couper partout ; le journal est contenu dans une zone pouvant défiler horizontalement.

## Elevation & Depth

Aucune ombre de surface personnalisée. La profondeur vient du contraste entre le fond d’administration et les panneaux blancs, des bordures fines et des séparations internes. Les traitements de focus natifs des champs restent ceux de WordPress ; le plugin donne aux boutons, liens et résumés un contour visible de (2px), décalé de (3px), en bleu d’action, sans ombre.

**The Flat Surface Rule.** Les panneaux restent plats : distinguer les zones par bordure, espacement et hiérarchie typographique.

## Shapes

Les panneaux et la bande de statistiques sont rectangulaires, à angles droits et bordure de (1px). Le seul filet accentué est celui des statistiques, épais de (3px). Le rail de progression et le badge d’état ont des arrondis légers définis dans les tokens. Les boutons, champs, cases et radios gardent leur géométrie native WordPress ; ne pas les convertir en capsules ou contrôles décoratifs.

## Components

### Buttons

Boutons WordPress avec libellés d’action explicites. L’optimisation et la reprise utilisent la variante principale personnalisée ; analyser, simuler, mettre en pause, arrêter, enregistrer et télécharger gardent le bouton secondaire natif. Le focus clavier personnalisé est commun aux boutons, liens et résumés. Les états désactivés restent natifs et correspondent à la disponibilité réelle de l’action.

### Cards / Containers

Panneaux blancs à bordure fine, sans ombre ni arrondi, avec l’espacement interne du token `panel` sur grand écran. Les titres et actions peuvent partager une rangée qui se replie. Les statistiques forment une bande continue divisée en cellules, plutôt que quatre cartes flottantes.

### Inputs / Fields

Champs numériques, cases et radios WordPress natifs. Les champs numériques prennent toute la largeur et ont une hauteur minimale personnalisée de (36px). Les descriptions se placent immédiatement après le champ ou l’option qu’elles expliquent. Les groupes sont séparés par une ligne et une légende. Les limites, les unités et les conséquences des options restent visibles.

### Status and Progress

Le badge compact nomme l’état en toutes lettres : prêt, en cours, en pause, arrêté, terminé ou connexion interrompue. La progression associe un élément HTML `progress`, une légende numérique, le pourcentage quand il est connu, le fichier courant et une synthèse annoncée poliment aux technologies d’assistance. L’inventaire des fichiers non référencés peut être indéterminé. La progression n’ajoute aucune transition de largeur.

### Operation Log

Tableau WordPress natif à lignes alternées, deux colonnes : fichier et résultat. Il montre les dernières opérations et propose le journal complet en téléchargement. Les avertissements et erreurs combinent texte et couleur ; les noms longs ne doivent pas élargir la page.

### Disclosures and Notices

Éléments `details` / `summary` natifs pour les sauvegardes et l’environnement. Les notices WordPress affichent la réussite ou l’erreur près du haut de page. Une interruption de connexion conserve un état exploitable et explique la reprise ; le traitement ne dépend pas d’une animation pour être compris.

## Do's and Don'ts

### Do:

- **Do** réutiliser les composants et la typographie WordPress avant de créer une variante personnalisée.
- **Do** réserver les accents SENDIX aux repères, à la progression et aux actions principales existantes.
- **Do** garder les explications de risque à côté des miniatures, fichiers non référencés, sauvegardes et uploads automatiques.
- **Do** rendre les états, les actions disponibles et la reprise compréhensibles en texte.
- **Do** vérifier les retours à la ligne des commandes, compteurs et chemins sur les écrans étroits.

### Don't:

- **Don't** ajouter de police, d’illustration, de composition promotionnelle ou d’affirmation marketing à cet outil d’administration.
- **Don't** remplacer les contrôles natifs par des capsules, des cartes flottantes ou des ombres décoratives.
- **Don't** cacher les conséquences des options pour réduire la hauteur de la page.
- **Don't** utiliser la couleur seule pour exprimer un état, un avertissement ou une erreur.
- **Don't** animer la largeur de la progression ou bloquer le retour à la ligne des contrôles mobiles.
