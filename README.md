# Nexora HR - Sakura Edition

Portail employé PHP–Odoo pour une présentation à l’ENSA El Jadida. Il permet de consulter et demander des congés et allocations, de déclarer des frais, de retrouver les justificatifs et de traiter les demandes depuis l’espace RH.

## Aperçu des interfaces

Captures du portail **Nexora HR — Sakura Edition**, prises avec des **données fictives**. Le dépôt contient le code source ; il ne constitue pas une démonstration hébergée.

- [Connexion](#connexion) · [Accueil](#accueil) · [Congés](#congés) · [Dépenses](#dépenses) · [Allocations](#allocations) · [Espace RH](#espace-rh)
- [Interfaces complémentaires](#interfaces-complémentaires)

### Accueil

La jauge inspirée de l’ensō donne le solde de congés en jours. Le graphique regroupe les dépenses en MAD du mois choisi. Accéder au calendrier, aux échéances et à l’activité récente.

![Interface Accueil de Nexora HR](docs/screenshots/dashboard.jpg)

### Connexion

S’identifier avec un compte interne Odoo et un mot de passe autorisé pour le RPC ou une clé API individuelle. Aucun menu privé ne s’affiche avant la connexion.

![Interface Connexion de Nexora HR](docs/screenshots/login.jpg)

### Congés

Consulter le solde et le calendrier. Pour une nouvelle demande, choisir le type et les dates, vérifier la durée calculée par Odoo, puis envoyer.

Un salarié peut annuler son propre congé validé si Odoo le permet. Nexora demande un motif et affiche ensuite le statut « Annulé ».

![Interface Congés de Nexora HR](docs/screenshots/leaves.jpg)

### Dépenses

Créer une note avec sa catégorie, son montant ou sa quantité et son justificatif. Enregistrer le brouillon, puis le soumettre depuis la fiche de détail.

![Interface Dépenses de Nexora HR](docs/screenshots/expenses.jpg)

### Allocations

Choisir le type de congé, le nombre de jours et le motif. L’historique et les compteurs décrivent les demandes de la page affichée.

![Interface Allocations de Nexora HR](docs/screenshots/allocations.jpg)

### Espace RH

Filtrer les demandes accessibles par catégorie et selon les droits du compte Odoo. Les personnes habilitées peuvent approuver ou refuser les demandes en attente.

Selon les droits Odoo, les RH peuvent renvoyer un congé validé en attente d’approbation. Une allocation validée est refusable seulement si son solde est inutilisé. Une dépense approuvée ne peut être ni refusée, ni annulée, ni supprimée depuis le portail.

![Interface Espace RH de Nexora HR](docs/screenshots/hr.jpg)

### Interfaces complémentaires

<details>
<summary>Détail d’une dépense</summary>

Lire le statut, télécharger le justificatif ou soumettre le brouillon.

![Interface Détail d’une dépense de Nexora HR](docs/screenshots/expense.jpg)

</details>

<details>
<summary>Profil</summary>

Consulter les informations de sa fiche employé Odoo.

![Interface Profil de Nexora HR](docs/screenshots/profile.jpg)

</details>

<details>
<summary>Notifications</summary>

Retrouver les décisions récentes et marquer les notifications comme lues.

![Interface Notifications de Nexora HR](docs/screenshots/notices.jpg)

</details>

<details>
<summary>Rapports RH</summary>

Analyser les demandes filtrées par statut et les exporter en PDF ou Excel.

![Interface Rapports RH de Nexora HR](docs/screenshots/reports.jpg)

</details>

<details>
<summary>Collaborateurs</summary>

Rechercher les collaborateurs visibles selon les droits Odoo.

![Interface Collaborateurs de Nexora HR](docs/screenshots/people.jpg)

</details>

<details>
<summary>Recherche</summary>

Retrouver congés, dépenses et allocations à partir de leur contenu.

![Interface Recherche de Nexora HR](docs/screenshots/search.jpg)

</details>

<details>
<summary>Apparence</summary>

Choisir clair, sombre ou suivre le système.

![Interface Apparence de Nexora HR](docs/screenshots/settings.jpg)

</details>

<details>
<summary>Aide</summary>

Consulter l’état du lien avec Odoo et demander de l’aide à l’administrateur.

![Interface Aide de Nexora HR](docs/screenshots/help.jpg)

</details>

## Navigation rapide

- Nexora regroupe les lectures Odoo indépendantes pour accélérer l’affichage. À la première visite, les données restent chargées directement depuis Odoo.
- En revenant dans le même onglet sur Accueil, Congés, Dépenses ou Allocations, Nexora peut afficher les dernières données confirmées avec leur heure, puis les remplacer par les données fraîches. L’aperçu expire après deux minutes, reste uniquement en mémoire et ne permet aucune action.
- La soumission et la validation continuent de passer par Odoo. Le cache ne s’applique pas à l’espace RH, ni aux formulaires et justificatifs.
- Mesures locales dans Brave, à titre indicatif : aperçu disponible en 19 à 34 ms sur les retours mesurés avec un cache ; contenu frais en 1,1 à 3,6 s sur les essais chronométrés. Ces délais ne sont pas garantis.


## Installation sous Windows

1. Utilisez une instance **Odoo Online** autorisant les appels JSON-RPC externes, ou une instance Odoo existante. Activez Employés, Congés et Notes de frais. Aucun Odoo ni PostgreSQL local n’est nécessaire avec Odoo Online. Portail testé sur Odoo 20.
2. Associez les utilisateurs internes à leurs fiches employé. Configurez leurs approbateurs, types de congé, catégories de frais, groupes RH et société principale dans Odoo. Activez le MAD et créez au moins une catégorie de frais à montant libre.
3. Installez PHP 8.2, par exemple via XAMPP, avec les extensions `curl`, `fileinfo`, `iconv`, `mbstring`, `pdo_sqlite` et `zip`. Le portail ne nécessite aucun paquet Composer ni téléchargement d’icônes au lancement.
4. Copiez `config.example.ini` en `config.local.ini`. Renseignez l’URL et le nom exact de la base. Les mêmes paramètres peuvent être fournis par les variables `ODOO_URL`, `ODOO_DB` et `NEXORA_TIMEZONE`. Les variables d’environnement ont priorité.
5. Lancez `lancer-nexora.bat` puis ouvrez [Nexora HR en local](http://127.0.0.1:8088/). Entrez l’identifiant Odoo et le mot de passe autorisé pour les appels RPC ou une clé API Odoo individuelle. Le serveur PHP fourni écoute uniquement sur l’interface locale.

Pour Apache, pointez le `DocumentRoot` vers `public/`, configurez HTTPS et conservez `app/`, `config.local.ini` et `var/` en dehors de la racine web. L’utilisateur du serveur doit pouvoir écrire dans `var/`. Vous pouvez utiliser `NEXORA_STORAGE` pour choisir un répertoire privé différent. Réglez `upload_max_filesize` à 5 Mo et `post_max_size` à 8 Mo. Restreignez l’accès au stockage privé par les permissions Windows ou Unix.

## Architecture

| Emplacement | Rôle |
| --- | --- |
| `public/index.php` | Routes, sessions, validations serveur et réponses HTML ou JSON |
| `app/Odoo.php` | Client JSON-RPC avec délais réseau et vérification de version |
| `app/Hr.php` | Requêtes métier, contrôles par compte, création et workflows |
| `app/View.php` et `public/assets/` | Pages en français, thème clair/sombre et navigation responsive |
| `app/Export.php` | Rapports PDF et XLSX construits à partir des demandes autorisées |
| `var/` | Sessions serveur et marqueurs de lecture propres au portail |

Odoo est la source des utilisateurs, des droits, des soldes, des demandes, des justificatifs et de l’état des paiements. PostgreSQL reste géré par Odoo. Le client PHP utilise `/jsonrpc` et appelle les méthodes Odoo au nom de l’utilisateur connecté. L’accès RH dépend des groupes Odoo pour les congés, les dépenses et l’annuaire. Les méthodes métier et les règles d’enregistrement restent appliquées côté Odoo.

- Les congés et allocations utilisent `hr.leave` et `hr.leave.allocation`. Le portail adapte la sélection du type de congé pour Odoo 19 ou 20. Odoo calcule les durées à partir du type, des dates et du calendrier. Le portail demande une estimation par `onchange` et utilise la durée persistée pour l’historique.
- Une note de frais est d’abord enregistrée comme brouillon avec son justificatif, puis soumise à Odoo depuis son détail. Pour une catégorie à prix fixe, Odoo calcule le montant à partir de la quantité lorsque la société utilise le MAD. Le refus RH utilise l’assistant natif. Si l’approbation ouvre la confirmation des doublons d’Odoo, la décision se poursuit dans Odoo.
- L’indicateur mensuel additionne les dépenses saisies en MAD pour le mois choisi. Le total remboursé retient les notes payées par l’employé, dans cette même sélection, pour lesquelles le portail peut vérifier un paiement comptable intégral. Un tiret indique l’absence d’accès nécessaire à la confirmation. Les paiements partiels restent visibles via le statut Odoo.
- Les notifications affichent les dernières demandes dont le statut actuel appelle une notification. Le compteur se synchronise à l’ouverture d’une page employé et toutes les 75 secondes dans un onglet visible. L’état lu est conservé par utilisateur, base et société dans SQLite. Les notifications suivent le statut courant et ne constituent pas un journal exhaustif des transitions.
- Les exports reprennent l’ensemble des résultats autorisés correspondant aux filtres. Le téléchargement des justificatifs exige l’accès serveur à la note de frais correspondante.
- Les icônes Lucide sont intégrées localement dans un sprite SVG. Consultez `public/assets/LICENSE-LUCIDE.txt` pour la licence.

Références pour la configuration et les workflows. [API RPC Odoo 19](https://www.odoo.com/documentation/19.0/developer/reference/external_rpc_api.html) · [Notes de frais Odoo 19](https://www.odoo.com/documentation/19.0/applications/finance/expenses.html) · [Congés Odoo 19](https://www.odoo.com/documentation/19.0/applications/hr/time_off.html)

## Sécurité et reprise de l’ancien portail

L’ancienne version contenait des identifiants administratifs codés en dur, notamment dans les scripts de connexion, de diagnostics, de gestion des droits et dans les sauvegardes PHP suivies par Git. Révoquez les clés concernées et renouvelez les mots de passe associés à ces comptes sur toute instance où ils ont été utilisés. Leur retrait de la branche de refonte ne réécrit pas l’historique public existant.

Le portail utilise des cookies de session HttpOnly, SameSite=Lax et Secure sous HTTPS. Les identifiants d’exécution RPC nécessaires sont gardés dans la session PHP côté serveur. Les données privées doivent rester hors racine web. Les formulaires d’écriture vérifient un jeton CSRF. La taille et le type réel des justificatifs sont contrôlés côté serveur.

La sauvegarde de la copie XAMPP est à conserver comme une archive privée. Les anciennes opérations de modification directe des droits se font dans Odoo avec un compte autorisé.

## Vérification sur une base de démonstration

- Ouvrir le portail avec un compte employé et un compte RH distinct. Vérifier que le premier ne voit pas les routes RH et que le second retrouve uniquement les opérations accordées par Odoo.
- Avec un employé, créer un congé, une allocation et un brouillon de dépense avec justificatif. Soumettre la dépense et confirmer la présence des trois demandes dans Odoo.
- Avec le compte RH, tester le premier niveau puis le second pour un congé à double validation. Tester un refus de dépense avec motif et une allocation. Vérifier les statuts, le justificatif et le compteur de notifications côté employé.
- Pour la démonstration du montant remboursé, faire comptabiliser et rapprocher une note de frais sur la base de démonstration. Vérifier que le compte utilisé peut lire l’écriture comptable correspondante.
- Tester les filtres, ouvrir les deux exports, changer de thème, puis vérifier l’affichage sur un écran étroit.
- Arrêter Odoo sur la base de démonstration et rafraîchir. L’interface indique l’erreur de connexion.

Les contrôles locaux de validation s’exécutent avec `php tests/support.php`. Le scénario complet exige une instance Odoo active avec les modules et comptes nécessaires.
