# Functional Builder sur Windows

L’installation cible Windows 10 et 11 x64. Le poste cible peut être hors ligne. Le setup prévoit un mode complet et un mode de réutilisation d’une installation locale existante.

## Compiler le setup avec GitHub Actions

Le workflow **Installer Windows** compile sur un runner Windows x64. Il démarre à chaque push sur la branche `windows-installer`. Une fois le workflow disponible sur la branche par défaut, le bouton **Run workflow** permet aussi de le lancer manuellement.

Quand la compilation réussit, ouvrir son exécution dans **Actions** et télécharger l’artefact **FunctionalBuilder-Windows-x64**. Il contient `FunctionalBuilder-Setup.exe` et son empreinte SHA-256. Le setup produit par ce workflow est sans signature Authenticode.

Le runner télécharge les versions épinglées dans `ci-downloads.json`. Les empreintes proviennent des manifestes Scoop pour Apache, PHP et Composer, de WinGet pour MySQL et de la publication GitHub officielle pour Inno Setup. Apache est téléchargé depuis le miroir indiqué par Scoop. Les deux redistribuables Microsoft viennent des liens Microsoft et leur signature Authenticode est vérifiée avant compilation. Le workflow s’arrête si un téléchargement ou une vérification échoue.

## Compiler le setup sur un poste de build Windows

Installer Inno Setup 6, le SDK .NET 8, Node compatible avec Vite et le runtime Microsoft Visual C++ x64 sur le poste de **build**. Ce poste utilise Internet pour NuGet, Composer et npm. Copier `runtime-inputs.example.json` dans un dossier de préparation et renseigner le nom du fichier et le SHA-256 vérifié pour chaque entrée.

| Entrée | Fichier attendu |
|---|---|
| Apache | Archive Apache HTTP Server 2.4 x64 pour Windows d’une distribution approuvée, avec `bin/httpd.exe` et les modules Apache. |
| PHP | Archive officielle PHP 8.4 x64 **Thread Safe**, avec `php8apache2_4.dll`. |
| MySQL | Archive officielle Oracle MySQL 8.4 x64, **8.4.6 ou ultérieur**, avec `mysqld.exe`, `mysql.exe` et `mysqldump.exe`. |
| Composer | Fichier officiel `composer.phar`, utilisé uniquement pour le build. |
| Visual C++ et WebView2 | Redistribuable Visual C++ x64 et **installateur Evergreen autonome x64** de WebView2, signés par Microsoft. |

Utiliser les sources officielles et les empreintes des fournisseurs ou les empreintes validées par votre processus de distribution. Les archives ne font pas partie du dépôt.

Depuis le dépôt, dans PowerShell :

```powershell
.\packaging\windows\Build.ps1 -RuntimeManifest C:\Build\runtime-inputs.json -Version 1.0.0
```

Le script produit `packaging/windows/dist/FunctionalBuilder-Setup.exe` et son SHA-256. Pour signer le setup et son désinstalleur, passer `-InnoSigningCommand` avec la commande Inno SignTool d’un certificat disponible sur le poste de build. Une empreinte SHA-256 contrôle l’intégrité du fichier et ne remplace pas une signature Authenticode.

## Installer et utiliser

1. Double-cliquer sur `FunctionalBuilder-Setup.exe` et accepter l’élévation Windows. Le setup installe les prérequis locaux et ouvre l’assistant de configuration.
2. Choisir le mode complet pour installer une instance MySQL privée et les services Apache/PHP dédiés. En mode existant, indiquer les dossiers Apache et PHP et le port de MySQL sur `127.0.0.1`. Le setup copie les binaires Apache/PHP sélectionnés vers son propre dossier protégé. Il réutilise le serveur MySQL existant et laisse intactes la configuration Apache et les autres bases.
3. En mode existant, saisir un compte MySQL autorisé à créer des comptes et à déléguer des permissions sur la base de l’application. Les identifiants sont saisis sur le PC. Créer une base dédiée ou saisir explicitement `REUSE` pour une base Functional Builder existante. Dans ce dernier cas, une sauvegarde précède les migrations. Arrêter les autres accès à cette base pendant sa mise à niveau.
4. Pour une base neuve, choisir un dump `.sql` ou continuer avec une base vide. L’export doit viser la base sélectionnée et éviter les directives `CREATE DATABASE`, `USE` vers une autre base, les comptes MySQL et les instructions serveur. Restaurer les fichiers Word existants séparément depuis leur sauvegarde. Avec une base neuve, l’assistant demande un e-mail et un mot de passe administrateur. Les comptes d’une base restaurée sont conservés.
5. Ouvrir **Functional Builder** dans le menu Démarrer. Les services dédiés démarrent avec Windows. Si les ports ne sont pas libres, choisir d’autres ports dans l’assistant.

## Données, mises à jour et désinstallation

- Le programme est installé sous `%ProgramFiles%\Functional Builder`. Les données sont sous `%ProgramData%\Functional Builder`, et le profil WebView2 de chaque utilisateur sous `%LOCALAPPDATA%\Functional Builder`.
- Apache et le MySQL privé écoutent uniquement sur `127.0.0.1`. Les services utilisent des comptes de service Windows distincts. L’application utilise un compte MySQL dédié aux opérations de lecture et d’écriture, et un compte distinct pour les migrations. La configuration et les sauvegardes contenant des secrets sont protégées par leurs ACL Windows.
- Avant une mise à jour, fermer l’application et lancer le nouveau setup. Il arrête son serveur Apache, sauvegarde les données, puis applique les migrations. Conserver une copie des sauvegardes sur un support distinct. Une sauvegarde inclut la clé Laravel, à traiter comme un secret. Pour une sauvegarde manuelle, ouvrir PowerShell en administrateur et lancer :

```powershell
& "$env:ProgramFiles\Functional Builder\install\Configure.ps1" -Operation Backup
```

- Depuis **Applications installées** dans Windows, désinstaller Functional Builder. Le setup retire ses services et garde les données par défaut. La suppression des données locales et des sauvegardes demande deux confirmations. Un serveur MySQL partagé et ses schémas ne sont jamais supprimés par le désinstalleur.
- Si l’import SQL échoue après avoir commencé, le setup conserve la base partiellement importée. Diagnostiquer ou restaurer le dump sur une nouvelle base vide avant une nouvelle installation. Pour les erreurs de démarrage, consulter `%ProgramData%\Functional Builder\storage\logs`.

## Validation du setup sur Windows

Avant distribution, utiliser un Windows de test. Vérifier un PC neuf hors ligne, l’import d’un dump MySQL, l’ouverture d’une révision, le mode existant avec une base tierce, la mise à jour d’une installation, puis les deux parcours de désinstallation. Vérifier également l’accès aux données avec un compte standard et l’absence d’écoute des services privés sur les interfaces réseau. Ce parcours demande Windows, les archives officielles et le compilateur Inno Setup.
