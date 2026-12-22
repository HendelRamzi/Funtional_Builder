# Règles métier et décisions confirmées

Mettre à jour ce document si l'utilisateur modifie une décision. Les
points ouverts ne doivent pas être supposés.

## Projets et Fonctionnels

-   Chaque Fonctionnel appartient à un seul Projet.
-   Un chef de projet peut transférer un Fonctionnel entre ses projets.
    Le brouillon suit le nouveau projet et les révisions publiées
    conservent leurs métadonnées.
-   Plusieurs Fonctionnels peuvent partager le même code projet.
-   Le code projet peut exceptionnellement changer.
-   En cas de changement, avertir lors de la consultation d'anciennes
    révisions utilisant l'ancien code, particulièrement si elles ont
    déjà été appliquées en production.
-   Le Fonctionnel n'est pas révisionné ; ses Révisions le sont.
-   Suppression d'un Fonctionnel : hard delete s'il n'a aucune révision
    ; soft delete s'il en possède.

## Révisions

-   En développement interne : révisions alphabétiques.
-   Après passage en production PLC/client : révisions numériques à
    partir de 0.
-   Une seule révision non publiée/en cours par Fonctionnel.
-   L'ingénieur démarre explicitement une révision.
-   Les brouillons n'affectent pas la révision publiée/courante.
-   Export Word du brouillon autorisé avant publication.
-   L'export Word inclut les sections du catalogue dans l'ordre configuré,
    y compris les sections vides.
-   Une nouvelle révision reprend les discussions de sa révision de référence
    sur les équipements et rubriques conservés.
-   L'ingénieur peut publier en développement.
-   Le chef de projet réalise le passage en production.
-   Une révision non publiée peut être annulée/supprimée ; conserver qui
    l'a supprimée.
-   Si un ingénieur est désactivé, son brouillon reste. Un successeur
    peut continuer ou supprimer et recommencer.
-   Sauvegarde manuelle des brouillons en V1.
-   Avant de quitter une page avec des modifications non enregistrées,
    avertir et proposer de quitter sans sauvegarder.
-   Verrouillage du Fonctionnel pendant l'édition retenu comme approche
    ; afficher un message explicatif lorsqu'il est verrouillé.

## Import

V1 : Word standardisé, sections connues, document supposé correct, prise
en charge des Fonctionnels déjà en production avec révision numérique.
V2 : traitement des sections inconnues/absentes/modifiées. Cas
particulier évoqué : en développement interne seulement, un client
fournit un autre Fonctionnel alors que le premier est toujours en
programmation ; des sections peuvent être ajoutées/supprimées/modifiées.
À concevoir explicitement si inclus dans le périmètre.

## Équipements et rubriques

-   Types d'équipements configurables (Vanne, Moteur, PID,
    Indicateur...).
-   Le texte d’équipement est autorisé par défaut et peut être désactivé
    dans la configuration de chaque type.
-   Rubriques distinctes et réutilisables (Alarmes, Enclavements,
    Contrôle, Conditions marche/arrêt, Généralités...).
-   Une rubrique peut être liée à plusieurs types d'équipements.
-   Structure identique pour une rubrique réutilisée ; pas de variante
    par type sans nouvelle décision.
-   Ordre des rubriques configurable.
-   Structures composées d'éléments contrôlés par les développeurs et
    configurés par l'administrateur.
-   Plusieurs formats peuvent être autorisés pour un groupe (paragraphe
    OU liste à puces) ; l'ingénieur choisit parmi les formats permis.
-   Listes imbriquées nécessaires, au moins deux niveaux.
-   Séparer schéma de rubrique et contenu saisi.
-   Préserver les anciennes révisions lors des changements de
    configuration : versionnement/snapshot requis en conception,
    mécanisme à décider.
-   Filament Builder et Repeater pour la configuration administrateur et
    la saisie ingénieur ; configuration et contenu restent séparés.
-   Décision confirmée le 14 novembre 2026 : toute nouvelle fonctionnalité
    de composition s'appuie sur ces composants et les actions/aperçus Filament.
-   Empêcher les doublons interdits (ex. rubrique Alarmes sur une même
    vanne).

## Cartes équipements

-   Carte avec tag, description et rubriques.
-   Action d'ajout dans le bloc d'équipement existant.
-   Pas d'ajout si ce bloc est absent.
-   Insertion alphabétique.
-   Ajout direct de rubrique différé.
-   XV-101/XV-102 sont des exemples de prototype uniquement.

## Composition et suivi visuel confirmés

-   Hiérarchie : section typée, équipements de ce type, rubriques, contenu.
-   Sections proposées dans le prototype : Valves, Moteurs, Controladores,
    Indicadores. Un équipement hérite du type de sa section.
-   Carte équipement : tag et description, sans champs Type, Zone ou Automate.
-   Les rubriques suivent un ordre imposé, sans ajout intermédiaire ni
    déplacement libre. L'édition reste possible via une modale.
-   Nouvel élément : affichage en rouge. Élément supprimé : conservé en
    rouge barré et non modifiable, avec action de restauration.
-   Un équipement ajouté puis supprimé dans le même brouillon ne constitue
    pas une suppression d'un équipement de la révision de référence.
-   Le même suivi visuel doit être compatible avec l'export Word.
-   Un super administrateur peut retirer définitivement du brouillon un
    équipement, une rubrique ou un élément de son contenu déjà marqué
    supprimé. La suppression prend effet à l’enregistrement du brouillon.

-   La comparaison de référence, les identifiants stables et l'historique
    auteur/date restent à concevoir ; les statuts du prototype sont temporaires.
-   Alarmas : choix AH, AL, WH ou WL, valeur obligatoire en %, retard
    facultatif en secondes. Format exact sans retard : `AH – 100 %`.
    Avec retard : `AH – 100 %, activada despues de 20 s.`.
-   La portée des marques entre révisions (dernière référence ou cumul)
    reste à décider.

## Rôles

Chef de projet : voit/gère les projets affectés, gère leurs
Fonctionnels, ajoute/affecte des ingénieurs, réalise le passage en
production et peut supprimer un Fonctionnel. Ingénieur : voit uniquement
les Fonctionnels affectés ; peut en gérer plusieurs. Super admin :
administration complète initiale.

## Archivage et suppression

-   Projet soft-deleted : délai de grâce d'un mois avant archivage/purge
    s'il n'est pas restauré.
-   Projet vide (aucun Fonctionnel ni donnée associée) : suppression
    immédiate.
-   Avant purge : générer le ZIP, vérifier son intégrité, notifier le
    super admin, puis supprimer les données applicatives.
-   ZIP projet : informations projet, tous ses Fonctionnels et tous les
    Word de toutes les révisions.
-   ZIP Fonctionnel : même structure, limité au Fonctionnel et à ses
    révisions.
-   Ajouter un TXT distinct dans le ZIP avec l'historique et les détails
    de révision, dont le nom de l'ingénieur responsable.
-   Pas de restauration depuis ZIP ; recréer le Fonctionnel dans
    l'application après purge.
-   Délai configurable si pertinent lors de l'implémentation.
-   Notifications Filament en V1 ; pas de système de notification
    personnalisé initialement.

## Décisions encore ouvertes

-   Schéma relationnel final et contraintes DB.
-   Machine à états exacte des révisions et règles de nommage.
-   Stratégie de séquence de révision robuste en concurrence.
-   Durée/expiration/récupération du verrou d'édition.
-   Matrice détaillée des permissions et dérogations.
-   Format des versions/snapshots de schémas de rubriques.
-   Profondeur maximale et validation des listes imbriquées.
-   Structure réelle du modèle Word, styles, en-têtes/pieds et règles de
    parsing.
-   Stockage, sécurité, retry et planification des archives/purges.
-   Présentation des écarts d'import V2.
