# Tonies Control — bêta Jeedom 4.4+ / PHP 8.2

Intégration indépendante de Tonies. Installer dans plugins/tonies_control. Dépendances Debian : python3-requests, python3-paho-mqtt (1.6 ou 2.x), coreutils. Activer, choisir Cloud Tonies, renseigner le compte sur une connexion sécurisée et sauvegarder. Première découverte au prochain cron5. Les équipements sont masqués par défaut : choisir une pièce et cocher Visible. Le nom généré est stable et modifiable. Désactiver les anciens équipements après changement de compte, ils ne sont pas supprimés.

Local natif et TeddyCloud sont réservés et refusés sans bascule cloud. Le cloud nécessite Internet et une API non officielle. Inventaire REST et instantanés MQTT toutes les cinq minutes, pas de flux permanent. Les valeurs sont les dernières connues, pas une preuve de lecture en cours. Dernière collecte date la consultation, pas la mesure ; surveiller aussi Réception MQTT. Éviter les scénarios sur une pose de figurine déduite d’un instantané. Aucune écoute audio collectée. Les identifiants sont chiffrés par Jeedom.

Pilotage facultatif expérimental : cocher puis attendre la collecte suivante. Actions via scénarios ou commandes visibles : reprise, pause, volume (niveau 0–13), minuterie 1–120 min, annulation et veille. Un envoi MQTT ne garantit pas l’exécution. Aucun réveil distant. Décochez pour bloquer immédiatement les actions suivantes. Les Tonies Créatifs sont en lecture seule. Pas de publication Market à ce stade.

## Titres des figurines (annuaire GitHub)

Lors d’une collecte, le plugin télécharge une fois par 24 h `data/figures.json` depuis le dépôt public `MrJuju0319/tonies_control` (branche `beta`), puis le garde en cache local dans le dossier temporaire du plugin. La commande **Titre de la figurine** associe l’UID MQTT (octets inversés) à son entrée canonique, par exemple `7EB33B27500304E0` → `E0040350273BB37E`. Si la figurine est absente de l’annuaire, la commande affiche `Inconnue` ; un échec réseau ou un JSON invalide conserve la dernière version valide. Aucun identifiant ni jeton GitHub n’est nécessaire.

Format : objet JSON de clés UID `E0040350…` (16 caractères hexadécimaux) vers titres (120 caractères maximum (les titres plus longs sont tronqués), sans balises HTML ni caractères de contrôle). Les titres initiaux proviennent du catalogue libre de 1 043 tags Tonies de `L480/tonies` / `nortakales/flipper-zero-tonies` (majoritairement allemand et anglais, français partiel). Compléter l’annuaire via une modification de `data/figures.json` sur GitHub ; le plugin la prendra au plus tard lors de la prochaine actualisation quotidienne.

## Widget carte Toniebox

Sur le dashboard, chaque Toniebox est rendue par une carte inspirée de l’application Tonies (thème sombre Jeedom) : figurine et couverture officielles, connexion, batterie, histoire et titre de piste, position (ex. `1/5`), temps restant, commandes lecture/pause, chapitre précédent/suivant, redémarrage du chapitre, veille, volume segmenté 0–13 avec coupure du son. Les états se mettent à jour par les événements Jeedom ; aucune commande n’est envoyée sans action de l’utilisateur. Les Tonies Créatifs gardent le widget standard. En lecture seule, les contrôles sont masqués ; hors ligne ou données indisponibles, ils sont désactivés. Largeur par défaut 360 px, pleine largeur sous 480 px.

Les visuels et le nombre de pistes sont récupérés à la synchronisation depuis le compte Tonies (GraphQL) et le catalogue communautaire (cache 24 h) ; si une figurine inconnue est posée, les anciens visuels sont effacés. La page équipement reprend la présentation standard Jeedom (barre Gestion avec Configuration et Synchroniser, liste « Mes Tonies », recherche, mode tableau/cartes, pièce, nom, type et visibilité).
