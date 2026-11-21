# Contexte du projet

## Objectif

Créer une application interne de gestion de documents fonctionnels
industriels aujourd'hui maintenus manuellement sous Word. Les documents
décrivent notamment des vannes, moteurs, PID, indicateurs et pompes. Le
processus manuel provoque des incohérences, par exemple des numéros de
révision erronés.

L'application doit permettre de rédiger le contenu dans des structures
contrôlées, gérer les révisions, importer des Word standardisés,
exporter au format de l'entreprise et conserver une traçabilité. La
configuration du contenu doit être administrable sans changement de code
pour les cas ordinaires.

## Environnement communiqué (à vérifier dans le dépôt)

-   PHP 8.3
-   Laravel 13.x (13.39.0 évoqué ; contrainte antérieure `^13.17`)
-   Filament 5.11
-   PHPWord 1.4
-   Vite
-   PHPUnit, Pint et Laravel Boost côté développement.

Ne considère pas ces versions comme garanties : vérifie `composer.json`,
`composer.lock` et les sources.

## Domaine

-   Un Projet regroupe des Fonctionnels.
-   Un Fonctionnel appartient à exactement un Projet.
-   Plusieurs Fonctionnels peuvent partager le même code projet.
-   Le Fonctionnel n'est pas lui-même révisionné : ses Révisions le
    sont.
-   Le contenu comprend des équipements et des rubriques configurables
    et réutilisables.

## Modèle de contenu envisagé

-   Les types d'équipements (Vanne, Moteur, PID, Indicateur...) sont
    configurables dans l'administration.
-   Les rubriques (Alarmes, Enclavements, Généralités, Conditions
    marche/arrêt...) sont des entités distinctes et réutilisables.
-   Une rubrique peut être associée à plusieurs types d'équipements,
    avec ordre configurable.
-   La structure d'une rubrique reste identique lorsqu'elle est
    réutilisée.
-   L'administrateur compose la structure via Filament Builder et
    Repeater, à partir d'éléments contrôlés définis par les
    développeurs.
-   Formats envisagés : paragraphe, liste à puces, liste numérotée,
    titres et listes imbriquées (au moins deux niveaux dans certains
    cas).
-   Un groupe de contenu peut autoriser plusieurs formats ; l'ingénieur
    choisit parmi ceux autorisés.
-   Le schéma/configuration doit être séparé du contenu saisi.
-   Les anciennes révisions doivent rester interprétables après
    évolution de la configuration : versionnement ou snapshot
    nécessaire, mécanisme exact à décider.
-   La composition et la saisie ingénieur utilisent également Filament
    Builder et Repeater, avec aperçus Blade et édition en modale.
-   Ce choix est confirmé le 14 novembre 2026. La configuration admin
    reste distincte du contenu des révisions, même avec les mêmes composants UI.

## Import/export Word

V1 : importer un document Word standardisé, parser les sections connues
et les associer au Fonctionnel. Hypothèse initiale : documents corrects
et uniquement composés de sections connues. L'import doit aussi
supporter un Fonctionnel déjà en production avec révision numérique. V2
: gérer les sections inconnues, absentes, modifiées ou structurellement
différentes. L'export doit respecter le format Word de l'entreprise. Le
modèle Word réel n'avait pas encore été fourni lors de la conception ;
inspecter le modèle avant de figer le rendu.

## Contenu et traçabilité des révisions

Lorsqu'un texte existant est modifié ou supprimé, l'ancien texte n'est
pas effacé de la représentation historique : il apparaît en rouge et
barré. En cas de modification, le nouveau texte apparaît juste en
dessous. Enregistrer l'auteur et la date de chaque modification.
Historique V1 sous forme de liste ; interface plus riche éventuellement
en V2. Cette règle visuelle doit être soutenue par un modèle de données
traçable et être compatible avec l'export Word.

## UX de composition Filament

L'utilisateur préfère une saisie contrôlée par formulaires et modales.
Le document contient des sections typées (Valves, Moteurs, Controladores,
Indicadores dans le prototype), puis des équipements avec tag, description
et rubriques. Le type est imposé par la section ; il n'est pas ressaisi dans
chaque équipement. Les rubriques respectent un ordre fixe, sans insertion
intermédiaire ni déplacement libre. Les aperçus Blade affichent le contenu
et les modifications visuelles. L'insertion alphabétique et les invariants
métier définitifs restent à garantir dans l'implémentation applicative.
Les exemples XV-101/XV-102 sont des données de prototype uniquement.

## Accès et rôles

Chef de projet : accès aux projets qui lui sont affectés, gestion des
Fonctionnels de ces projets, création/ajout d'ingénieurs, affectation,
suppression de Fonctionnels et passage en production. Ingénieur : voit
uniquement les Fonctionnels auxquels il est affecté ; l'affectation
donne accès au contexte Projet ; peut avoir plusieurs Fonctionnels. Un
ingénieur par Fonctionnel est habituel, plusieurs restent possibles.
Super admin : seul rôle d'administration complet envisagé initialement ;
certains droits pourront être confiés aux chefs de projet plus tard.
Toutes les autorisations doivent être appliquées côté serveur.

## Architecture

Point de départ attendu : monolithe modulaire Laravel avec Filament. Des
frontières métier peuvent être introduites si elles clarifient les
responsabilités, sans microservices ni DDD lourd prématuré. Domaines
candidats : projets/affectations, fonctionnels/équipements, schémas de
rubriques, révisions/audit, import-export Word, archivage. Le schéma DB
et les frontières exactes restent à concevoir sur le code réel et à
valider avec l'utilisateur.
