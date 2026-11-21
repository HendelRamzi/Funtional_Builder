# Avancement technique et prochaine étape

État de passation mis à jour le 14 novembre 2026. Inspecter le dépôt avant
de considérer cet état comme toujours actuel.

## Direction validée

- Filament Builder + Repeater sont retenus pour la composition et la saisie
  des documents de l'application.
- Les formulaires, actions Filament et aperçus Blade constituent la base UI.
- L'ancien éditeur, son intégration, ses assets et ses tests dédiés ont été retirés.
- La configuration administrateur reste séparée du contenu des révisions.
- La page de test doit être conservée pour poursuivre les essais.
- Les migrations et la persistance métier restent différées à la demande
  de l'utilisateur. Aucun schéma métier final n'est encore arrêté.

## Environnement vérifié

- PHP 8.3.30 ; Composer 2.9.5.
- Laravel 13.39.0 ; Filament 5.11.0 ; Livewire 4.4.8 ; PHPWord 1.4.0.
- PHPUnit 12.5.42, Pint et Laravel Boost pour le développement.
- Vite pour les assets applicatifs ; composants natifs Filament pour la saisie.

## Page de test conservée

- `app/Filament/Pages/DocumentBuilderDemo.php`.
- `resources/views/filament/pages/document-builder-demo.blade.php`.
- `resources/views/filament/pages/partials/document-rubric-preview.blade.php`.
- `tests/Feature/DocumentBuilderDemoTest.php`.
- Route `/admin/document-builder-demo`, menu « Test Builder / Repeater ».

La page utilise uniquement des données fictives en mémoire. Un rechargement
réinitialise les modifications. Elle ne représente pas encore une gestion
persistante des documents ou des révisions.

## Comportements du prototype

- Formulaire sur les trois quarts à gauche sur grand écran, pleine largeur
  sur petit écran.
- Builder de sections typées : Valves, Moteurs, Controladores, Indicadores.
- Une section par type dans le prototype. Un Repeater contient ses équipements.
- Le type est porté par la section ; chaque équipement expose tag et description.
- Deux vannes initiales : XV-101 et XV-102.
- Rubriques en ordre fixe, sans insertion intermédiaire ni déplacement.
- Aperçus de lecture et édition des rubriques en modale.
- Formats : paragraphe, liste à puces, liste numérotée, liste à deux niveaux.
- Marcha-paro : deux niveaux sur XV-101, liste simple sur XV-102.
- Alarmas : AH, AL, WH, WL ; valeur numérique obligatoire en % ; retard
  d'activation facultatif et non négatif, en secondes.
- Format exact : `AH – 100 %`, ou `AH – 100 %, activada despues de 20 s.`.
- Ajout : rouge. Suppression d'un élément initial : rouge barré, contenu
  conservé, édition bloquée dans l'interface, action de restauration.
- Suppression d'un nouvel équipement : annulation de l'ajout, sans faux
  élément supprimé historique.
- Restaurer un équipement conserve le statut des rubriques précédemment supprimées.

`config/livewire.php` autorise une profondeur de payload de 20 niveaux pour
les champs imbriqués ; les autres limites conservent les valeurs par défaut.

## Limites à ne pas confondre avec des fonctionnalités terminées

- Les statuts `_revision`, `_restore_revision` et `_equipment_restore_revision`
  sont des marqueurs de démonstration ; ils ne constituent pas un audit fiable.
- La comparaison ancien/nouveau texte lors d'une modification reste à réaliser.
- Identifiants stables, référence de comparaison, snapshots, auteur/date,
  publication et verrouillage restent à concevoir et implémenter.
- La portée des marques rouges entre révisions reste ouverte.
- L'export Word avec suivi visuel n'est pas implémenté.
- Les règles définitives de configuration par type, l'insertion alphabétique
  et les invariants de production ne sont pas tous implémentés dans ce prototype.

## Ressource Word existante

La ressource CRUD Word conserve un champ natif `definition`, cohérent avec
le modèle et la migration existants. Elle n'est pas encore reliée au
compositeur de documents métier. Aucune migration n'a été exécutée pour ce nettoyage.

## Prochaine étape

Poursuivre les essais demandés par l'utilisateur sur la page Builder / Repeater.
Ne pas démarrer les migrations ou généraliser les marqueurs temporaires comme
modèle de révisions sans discussion. Les futurs développements de composition
doivent s'appuyer sur Builder, Repeater, actions Filament et aperçus Blade.

## Vérification et collaboration

- Après le nettoyage : suite PHP complète réussie, 23 tests et 151 assertions,
  dont les 20 tests du prototype conservé et un test du formulaire Word natif.
- Compilation Vite et validation Composer réussies ; fichiers PHP modifiés
  formatés avec Pint.
- Travailler en français, par petites étapes isolées et vérifiées.
- Attendre le retour utilisateur sur chaque essai avant d'aborder l'étape suivante.
