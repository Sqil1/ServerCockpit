# Suivi

## État

- Lots 0 à 7, design et mise en ligne : relus et fusionnés dans `develop`. Rien n'est installé sur un serveur.
- « Mêmes gestes », terminé sur `feature/memes-gestes`, à relire : envoi par `bin/deployer-construire`, installation guidée, mise à jour et retour en une commande, copies chez OVH, courriel en cas d'échec. Essayé dans une Debian 13 jetable, jamais sur un vrai serveur ni chez le vrai OVH.
- Aucune étiquette de version.

## Prochaine action exacte

1. Relire `docs/prive/rapports/memes-gestes.md`, puis les décisions D61 à D71.
2. Fusionner `feature/memes-gestes` dans `develop`, puis `develop` dans `main` (D10) : `bin/deployer-construire` envoie `main`.
3. Suivre `docs/INSTALLATION.md`, à partir de « 1. Préparer, sur votre poste ».

## Décisions

« Prise » : choix prudent fait pendant un lot, à relire. « Proposée » : choix prudent, à confirmer ou à changer avant le lot indiqué.

| N° | Décision | Raison | État | Lot |
|---|---|---|---|---|
| D1 | Claude Code écrit le code ; chaque rapport a une partie « À comprendre » | Avancer sans perdre l'apprentissage | Validée | 0 |
| D2 | MySQL ou MariaDB, pas PostgreSQL | La migration existante est écrite pour MySQL | Remplacée par D32 | 0 |
| D3 | `ROLE_USER` consulte le monitoring ; comptes et journal réservés à `ROLE_ADMIN` | La page montre déjà ces chiffres à tout compte connecté | Validée | 1 |
| D4 | Un compte se désactive, il ne se supprime pas | Le journal doit garder son auteur | Validée | 1 |
| D5 | Trop d'essais : on ralentit, on ne verrouille plus automatiquement ; le verrou reste un geste d'administrateur | Sinon, un inconnu peut bloquer le seul administrateur | Validée | 1 |
| D6 | Journal gardé 6 mois, visites de pages 30 jours | Limiter la taille et les données personnelles | Validée | 2 |
| D8 | Développement dans WSL, avec des conteneurs propres au projet ; plus de WAMP | Même système que la cible, rien à installer sur le poste | Validée | 0 |
| D9 | webpack reste en 5.111 | Encore 5 ne copie pas les images avec les versions suivantes | Validée | 0 |
| D10 | Rattacher `main` à la première mise en ligne | Rien n'est en ligne | Validée | 7 |
| D11 | Dix essais par compte et adresse IP, puis un par minute ; cinquante par adresse IP, puis cinq par minute | Valeurs de départ de `docs/SECURITE.md` | Validée | 1 |
| D12 | Un changement de rôle annule aussi « Se souvenir de moi » | Plus prudent : la personne se reconnecte avec ses nouveaux droits | Validée | 1 |
| D13 | Le journal s'écrit en SQL direct dans la transaction de Doctrine | Une ligne n'existe que si le changement existe | Validée | 2 |
| D14 | La purge laisse une ligne au journal quand elle efface | Expliquer l'absence des anciennes lignes | Validée | 2 |
| D15 | Un compteur du serveur qui recule affiche « Première mesure en cours », pas zéro | Un chiffre faux est pire qu'une attente | Validée | 3 |
| D16 | Une mesure en erreur est notée au journal technique une fois toutes les cinq minutes | La page se met à jour toutes les cinq secondes | Validée | 3 |
| D17 | Sous 1100 pixels, chaque ligne de tableau devient une fiche | Lisible sans zoom sur téléphone | Validée | 3 |
| D18 | L'application n'est accessible que par un VPN, jamais depuis Internet. Pas de second code. À revoir si elle s'ouvre à Internet | L'accès demande déjà le VPN et un mot de passe | Validée | 4 |
| D19 | Un refus de connexion dure au moins une seconde | Une ancienne empreinte se calcule moins vite qu'une nouvelle : sans durée commune, la réponse renseignerait sur le compte | Validée | 4 |
| D20 | Une empreinte refaite a sa propre ligne au journal, « mot de passe inchangé » | « Mot de passe modifié » serait faux | Validée | 4 |
| D21 | Un site se contrôle sur les ports 80 et 443 seulement ; une seule adresse privée derrière un nom suffit à le refuser | Ne pas offrir un moyen de fouiller le réseau du serveur | Validée | 5 |
| D22 | Pas de « ? » ni de « # » dans l'adresse d'un site | Une clé s'y cache souvent, et tous les comptes voient l'adresse | Validée | 5 |
| D23 | Vingt sites actifs au plus | Vingt sites muets occupent déjà plus de trois minutes, sur cinq | Validée | 5 |
| D24 | « Lent » au-delà de 2 secondes ; « Contrôle trop ancien » au-delà de 15 minutes | Trois passages manqués : le dernier résultat ne dit plus rien | Validée | 5 |
| D25 | Un contrôle compte jusqu'au suivant, dix minutes au plus ; un échec isolé baisse la disponibilité sans être une panne | Ne jamais compter comme en ligne un temps que personne n'a regardé | Validée | 5 |
| D26 | Un champ imprévu dans le fichier des services fait tout refuser | Il pourrait s'agir d'un secret recopié par erreur | Validée | 5 |
| D27 | Le retour de la migration refuse d'effacer des sites enregistrés | L'ancienne version fonctionne avec ces tables en place | Validée | 5 |
| D28 | Un état est « Introuvable » seulement si l'outil le dit clairement ; toute réponse incomprise est « État inconnu » | Un avertissement de Docker faisait passer tous les conteneurs pour introuvables | Validée | 6 |
| D29 | La protection des formulaires reste liée à la session | Symfony 7.4 propose une variante sans session : ce serait un changement de sécurité non demandé | Validée | 6 |
| D30 | La page d'erreur de Symfony est recopiée au mot près, avec son style dans un fichier | La politique CSP interdit tout style écrit dans la page | Remplacée par D45 | 6 |
| D31 | HTTPS obligatoire pendant un jour après chaque visite en HTTPS | Valeur de départ de `docs/SECURITE.md` ; un an quand tout est stable | Validée | 6 |
| D32 | PostgreSQL 17, en développement comme en ligne. Remplace D2 | Le serveur l'utilise déjà | Validée | 7 |
| D33 | Les cinq anciennes migrations sont remplacées par une seule. Seule exception à la règle « une migration installée ne change jamais » | Aucune version n'a été installée | Validée | 7 |
| D34 | L'adresse e-mail est enregistrée en minuscules. Le nom d'utilisateur garde ses majuscules, mais « Admin », « ADMIN » et « Ádmin » sont le même nom. La base le refuse aussi | PostgreSQL distingue les majuscules et les accents, MySQL non | Validée | 7 |
| D35 | Le retour de la première migration refuse d'effacer une base qui contient des données | Revenir avant la première version n'a de sens que sur une base vide | Validée | 7 |
| D36 | Une demande qui contient un octet nul est refusée (réponse 400) | PostgreSQL couperait le texte sans rien dire | Validée | 7 |
| D37 | Le fichier des services passe en version 2, avec une liste « incus ». L'ancien format est refusé | Un format incompris ne doit jamais dire « En marche ». Rien n'est encore installé | Validée | 7 |
| D38 | Un conteneur Incus en pause est « Arrêté » ; le nombre de redémarrages reste vide | Incus ne donne pas ce nombre | Validée | 7 |
| D39 | Un état inconnu est gris, et non plus orange. Il reste compté comme un problème | Gris veut dire « on ne sait pas » ; jamais vert | Validée | Design |
| D40 | Quand le serveur ne répond plus, tous les tiroirs et toutes les cartes deviennent gris | Un vert ancien serait faux | Validée | Design |
| D41 | Jusqu'à 12 services, chaque tiroir garde sa place. Au-delà, les plus graves passent devant | Une panne se repère mieux quand les places ne changent pas | Validée | Design |
| D42 | Les 30 jours d'une carte sont 30 tranches de 24 heures, comptées depuis maintenant. Gardées cinq minutes au plus, refaites à chaque nouveau contrôle | Même calcul que le pourcentage de la page « Sites » ; la page se met à jour toutes les 5 secondes | Validée | Design |
| D43 | Le bouton « Actualiser » quitte l'accueil. Pause et la fréquence restent | Seuls ces deux réglages sont demandés ; « Reprendre » met à jour tout de suite | Validée | Design |
| D44 | Le tableau des comptes passe de 12 à 8 colonnes, en réunissant des informations voisines | Rien n'est perdu, et il tient sans défilement | Validée | Design |
| D45 | La page d'erreur est redessinée, en français, avec son propre style. Un test compare ses valeurs à celles de l'application. Remplace D30 | Elle doit s'afficher même si les fichiers compilés manquent | Validée | Design |
| D46 | La police Figtree est copiée dans `public/fonts`, avec sa licence, sans nouvelle dépendance | Trois fichiers qui ne changent pas ; la page d'erreur en a besoin aussi | Validée | Design |
| D47 | Le nom français d'une page vue est choisi à l'affichage du journal. La base garde le nom technique | Les anciennes lignes deviennent lisibles sans être modifiées | Validée | Design |
| D48 | Le fichier des services passe en version 3, avec un nom court. L'ancien format est refusé | Même règle que D37 ; rien n'est encore installé | Prise | 7 |
| D49 | Un nom court refusé bloque toute la liste, avec le numéro de ligne | Une erreur se corrige tout de suite, et n'affiche jamais un nom à moitié lu | Prise | 7 |
| D50 | Sur téléphone, les tiroirs passent sur une colonne quand seuls des noms courts sont trop longs | La machine reste affichée | Prise | 7 |
| D51 | L'accord est demandé avant d'ajouter une extension PHP, et le redémarrage de php8.4-fpm est empêché pendant l'ajout | Une autre application PHP serait coupée | Prise | 7 |
| D52 | ServerCockpit a son propre php-fpm, dans un service isolé | Il ne partage ni droits ni redémarrage avec les autres applications | Prise | 7 |
| D53 | Une migration se fait sur une copie de la base, échangée à la fin. L'ancienne reste à côté | Le retour ne dépend pas d'une migration inverse | Prise | 7 |
| D54 | Aucun script n'efface une base. Le propriétaire le fait à la main | Une base effacée par erreur ne revient pas | Prise | 7 |
| D55 | La désinstallation garde bases, sauvegardes, réglages et paquets Debian | Une nouvelle installation les retrouve ; un paquet sert peut-être ailleurs | Prise | 7 |
| D56 | nginx peut écouter l'adresse du VPN même quand elle est absente (`ip_nonlocal_bind`) | Sans cela, un VPN arrêté empêcherait nginx de démarrer, et couperait les autres applications | Prise | 7 |
| D57 | La clé publique des sauvegardes est dans `installation.conf`. La clé privée n'est jamais sur le serveur | Un serveur volé ne permet pas de lire les copies | Prise | 7 |
| D58 | Une archive plus ancienne que la base est refusée ; on revient avec `--retour` | L'ancien programme ne connaît pas la nouvelle base | Prise | 7 |
| D59 | En ligne, les erreurs vont au journal du système, sans les messages sur le cache | php-fpm jetait les erreurs ; le cache est en lecture seule, ne pas pouvoir y écrire est normal | Prise | 7 |
| D60 | Si Incus est installé mais ne répond pas en 10 secondes, l'installation s'arrête avant tout changement | Un de ses réseaux pourrait être repris par le VPN | Prise | 7 |
| D61 | L'archive s'appelle `servercockpit-DATE-HEURE-COMMIT`, sans numéro à choisir, et part de `main` par défaut | Mêmes noms que Duveo et SyndicFacile | Prise | Gestes |
| D62 | Une archive s'ouvre dans `/root/servercockpit-installation`, et c'est la copie de root qui est vérifiée | Un autre compte ne peut pas la changer entre la vérification et l'ouverture | Prise | Gestes |
| D63 | Les nouvelles commandes appellent `installer.sh`, qui garde tous ses contrôles. Un seul « oui », qui montre aussi l'explication sur PHP | Une seule question bien lue vaut mieux que deux | Prise | Gestes |
| D64 | Le retour demande toujours « oui », même quand la base n'a pas changé | La commande est courte, donc facile à lancer par erreur | Prise | Gestes |
| D65 | Copies chez OVH gardées 30 jours. Le ménage ne passe qu'après un envoi réussi | Durée de SyndicFacile ; une panne ne vide jamais l'espace | Prise | Gestes |
| D66 | Chaque copie envoyée est relue en entier, pas seulement mesurée | Une copie abîmée peut avoir la bonne taille | Prise | Gestes |
| D67 | L'espace s'appelle `servercockpit...`, et une clé qui ouvre un autre espace est refusée | Ne jamais mélanger deux applications | Prise | Gestes |
| D68 | Un envoi raté n'arrête ni une mise à jour ni un retour. Il fait échouer la sauvegarde de nuit, donc part un courriel | La copie locale suffit pour revenir ; l'envoi reprend la fois suivante | Prise | Gestes |
| D69 | Sur le serveur : 14 copies des nuits, 5 d'avant un changement, 5 à la main, comptées à part | Plusieurs mises à jour effaçaient les copies des nuits | Prise | Gestes |
| D70 | Le courriel part par une commande Symfony, lancée par `OnFailure=`, sous un compte jetable. Les pages ne voient jamais son mot de passe. Six essais, un toutes les dix minutes | Même moyen que SyndicFacile ; une panne du réseau bloque aussi le courriel | Prise | Gestes |
| D71 | Nouveau paquet sur le serveur : `rclone`, celui de Debian | Déjà utilisé par les deux autres applications | Prise | Gestes |
| D7 | Symfony 7.4 avant la mise en ligne | 6.4 ne reçoit plus que des correctifs de sécurité, jusqu'en novembre 2027 | Validée | 6 |

## Historique

- 31 décembre 2026 : lecture du dépôt, essai local avec des comptes fictifs, préparation des lots.
- 31 décembre 2026, lot 0 : installation par conteneurs, migrations depuis une base vide, `composer qa`, bibliothèques à jour. Prouvé depuis un clone neuf.
- 31 décembre 2026, lot 1 : droits, état des comptes, règles des mots de passe, limite d'essais, test « route × rôle ».
- 31 décembre 2026, lot 2 : journal écrit avec le changement qu'il décrit, auteurs et dates, purge, index, pagination.
- 31 décembre 2026, lot 3 : mesures testées avec des fichiers fictifs, mise à jour toutes les 5 secondes, menu, téléphone, textes en français, icônes servies par l'application.
- 31 décembre 2026, lot 4 : essais de connexion comptés un par un, durée de réponse commune, argon2id, tableau des comptes et en-tête sur téléphone.
- 31 décembre 2026, lot 5 : sites contrôlés par une commande, services lus dans un fichier écrit par le serveur, résumé sur le tableau de bord. Essayé avec un faux site local, sans site réel.
- 31 décembre 2026, correction 0.6.1 : le script ne mélange plus les avertissements de Docker et ses réponses. Unité essayée avec un vrai systemd et un vrai Docker, dans une machine jetable.
- 31 décembre 2026, lot 6 : Symfony 7.4, politique CSP et en-têtes de protection, Stimulus et Turbo retirés. Écrans comparés à ceux de la 6.4, en mode production.
- 1er janvier 2027, lot 7, étape 1 (0.8.0) : PostgreSQL 17 remplace MariaDB. Différences de majuscules, d'accents, de tri et de dates après 2038 trouvées par des tests, puis corrigées.
- 1er janvier 2027, lot 7, étape 2 (0.9.0) : conteneurs Incus suivis comme ceux de Docker. Essayé avec un vrai Incus 6.0.4 et un vrai systemd, dans une Debian 13 jetable.
- 1er janvier 2027, lot 7, étape 3 (1.0.0), en cours : scripts du VPN, du certificat, de sauvegarde, de restauration et d'archive, réglages nginx et php-fpm, minuteurs. Écrits, pas essayés.
- 1er janvier 2027, design : accueil avec la machine en 3D, autres pages sobres dans le même style, menu en bas. Contrôlé dans Chrome en mode production à 360, 768, 1280 et 1920 pixels, sans essai sur un vrai téléphone.
- 1er janvier 2027, lot 7, retouches : nom court des services, « Conteneur Incus » ou « Conteneur Docker », titres de colonnes entiers.
- 1er janvier 2027, lot 7, étape 3 (1.0.0) : installation, mise à jour, retour, coupures, restauration et désinstallation essayés dans une Debian 13 jetable, avec deux fausses applications voisines interrogées sans arrêt. Aucune demande perdue, SSH jamais coupé. `docs/INSTALLATION.md` suivi mot pour mot.
- 1er janvier 2027, mêmes gestes : envoi, installation guidée, mise à jour, retour, copies chez OVH et courriel. Essayé avec un faux OVH et un faux fournisseur de courriel : mauvaise clé, espace plein, envoi coupé, copie abîmée, OVH muet ou absent, arrêt à chaque question. Deux défauts du lot 7 trouvés et corrigés : le retrait du seul appareil du VPN, et une coupure en toute fin de mise à jour.
