# Tonies Control · Guide Jeedom

![Tonies Control](../images/banniere.png)

**0.2.0 · Bêta • Intégration indépendante, non affiliée à Tonies.**

Une carte par Toniebox 2. Le volume, la lecture et les autres états transmis par le cloud arrivent dans Jeedom sans attendre le prochain cycle de cinq minutes. Les Tonies Créatifs restent en consultation. Aucune modification du firmware, aucun broker MQTT à installer. Les captures utilisent les vues du plugin avec un thème de démonstration, des données fictives et une illustration originale.

## 01 · Installer ou migrer

Sauvegardez Jeedom avant toute installation bêta. Prévoyez Jeedom 4.6 ou supérieur, PHP CLI 8.2 avec POSIX et proc_open, Linux avec /proc et pidfd accessibles, utilisateur www-data, Python 3.11 recommandé. Plateforme de référence : Debian 12. Les conteneurs doivent autoriser ces fonctions. Ne désactivez pas leur isolation pour contourner une erreur.

Sur Debian, si les modules manquent, exécutez en administrateur sur la machine Jeedom :

`sudo apt install python3 python3-requests python3-paho-mqtt coreutils php-cli`

Contrôle : `sudo -u www-data /usr/bin/python3 -c 'import requests, paho.mqtt.client, os, signal; print(os.pidfd_open(os.getpid())); print(signal.pidfd_send_signal)'`. Un numéro puis la fonction doivent apparaître. Vérifiez aussi `php -v`. Le plugin ne lance pas d’installation système à votre place.

Dans la gestion des plugins, installez l’archive ZIP fournie avec cette version, sous l’identifiant **tonies_control**. Le ZIP contient directement plugin_info, core, desktop et resources. Lors d’une migration, mettez à jour le même plugin sans supprimer ses équipements. Vérifiez les noms, les droits et les scénarios. N’utilisez pas une branche plus ancienne pour installer le temps réel.

## 02 · Relier le compte

![Configuration du plugin](../images/configuration.png)

1. Activez le plugin. Dans Configuration, choisissez **Cloud Tonies**. Utilisez une session Jeedom sécurisée et le compte auquel vos enceintes sont déjà associées.
2. Saisissez votre adresse et votre mot de passe. Laissez **Autoriser le pilotage expérimental** décoché pendant la découverte. Sauvegardez. Lors d’une mise à jour, vérifiez le réglage existant : il est conservé.
3. Dans Plugins → Multimédia → Tonies Control, cliquez sur **Synchroniser**. Attendez la fin de l’inventaire. Ce bouton ne met pas une enceinte en lecture.
4. Retournez dans la gestion du plugin. Activez la gestion automatique du démon et démarrez-le si nécessaire. Rouvrez la configuration après quelques secondes. Cherchez **Abonnement MQTT confirmé** et vérifiez le nombre de box avec réception. Le statut du processus seul ne confirme pas le lien cloud.
5. Après changement de compte, relancez la synchronisation, contrôlez le démon et désactivez les anciens équipements : ils ne sont pas supprimés automatiquement.

## 03 · Afficher les équipements

![Gestion et liste des équipements](../images/equipements.png)

Dans **Mes Tonies**, cherchez une enceinte par son nom. Ouvrez-la, sélectionnez son objet parent (par exemple Chambre), cochez **Activer** et **Visible**, puis sauvegardez. Faites-le pour chaque équipement à afficher. Les nouvelles fiches sont masquées au départ. Utilisez le tableau ou les cartes selon votre préférence.

Une Toniebox 2 reçoit la carte de lecture. Un Tonie Créatif utilise la tuile standard avec le nombre de chapitres, la durée enregistrée, le temps disponible et les informations de traitement. Le plugin ne permet ni l’envoi ni la suppression de pistes audio.

**Vérifier le direct sans lancer d’histoire.** Ouvrez le dashboard et l’onglet Commandes de la même box. Sur une enceinte réveillée, changez le volume d’un cran avec une oreille puis remettez-le à sa valeur initiale. Vérifiez le niveau, la date du dernier événement direct et l’absence de changement sur l’autre enceinte. Il n’est pas nécessaire d’autoriser le pilotage pour ce test.

## 04 · Lire la carte

![Exemple de carte avec pilotage actif](../images/widget.png)

**En haut**, la connexion et la batterie concernent l’enceinte. **Au centre**, la figurine, la couverture et le titre de la piste dépendent des données disponibles. 3/8 signifie troisième chapitre sur huit. Le temps restant est une estimation calculée par le navigateur, pas une mesure audio.

**En bas**, si le pilotage est autorisé : redémarrage du chapitre, précédent, lecture/pause, suivant, veille et volume de 0 à 13. Pour les activer, cochez l’option de pilotage, sauvegardez et synchronisez. La minuterie de 1 à 120 minutes et son annulation sont accessibles par les commandes Jeedom. Pas de réveil à distance. Une commande envoyée ne garantit pas que la box l’a exécutée : contrôlez le retour d’état.

**Hors ligne** signifie que le service annonce une déconnexion. **Données indisponibles** signale un échec ou une collecte périmée. Les boutons sont alors désactivés ; le dernier visuel peut rester affiché. En lecture seule, les contrôles sont masqués.

## 05 · Comprendre le temps réel

Le démon Python reste abonné au service Tonies par MQTT 5 sur WebSocket sécurisé. Il reçoit uniquement les états des enceintes du compte. Il transmet les valeurs à PHP en local, sans serveur HTTP supplémentaire. Jeedom actualise les commandes et le widget. Le démon ne publie pas de commandes vers les enceintes.

**Trois repères différents** : le signal de vie indique que le processus tourne ; la dernière collecte indique une actualisation ; le dernier événement direct date un message reçu en direct, pas le chargement initial des états mémorisés. Il ne prouve ni la pose physique d’une figurine ni le début d’une histoire. Une enceinte silencieuse peut conserver une date ancienne.

Le cron5 conserve la découverte des appareils, les réglages, les Tonies Créatifs et le secours des états en l’absence de couverture suffisante. À la coupure, les tentatives de connexion sont progressivement espacées ; le démon se réauthentifie pour renouveler la session. Une coupure peut faire perdre des événements intermédiaires. Le délai dépend du cloud et du Wi-Fi.

Les titres sont associés à un annuaire mis en cache et actualisé quotidiennement. Le compte apporte les visuels ; le catalogue communautaire complète les pistes. Une figurine inconnue ne signifie pas que la connexion est en panne. En cas d’erreur de téléchargement, le dernier catalogue valide est conservé.

## 06 · Utiliser les commandes dans un scénario

Dans Jeedom, sélectionnez toujours les commandes de votre équipement avec le sélecteur. Les noms techniques ci-dessous servent à les retrouver, pas à recopier des identifiants numériques d’une autre installation.

- **État** : onlineState, received, lastLive, collected. Avant une action, vérifier la connexion, la réception et la fraîcheur de la collecte.
- **Lecture** : figureTitle, chapterTitle, chapter (indice à partir de zéro), figureTracks, paused, ended. Selon les données disponibles, certains champs restent vides.
- **Son et batterie** : level (0–13), hardwarePercentage, percent (batterie en %), status (état de charge). Ne pas confondre niveau de volume et pourcentage de batterie.
- **Actions** : do_start, do_pause, do_previous, do_next, do_restart, do_level, do_timer, do_cancel et do_sleep. Le pilotage est expérimental.

**Alerte avant le coucher.** Programmez le scénario à 18 h. Si la batterie est connue, sous 20 % et non en charge, avec une collecte récente, envoyez une notification. Une programmation quotidienne évite de répéter le message à chaque mise à jour.

**Bonne nuit.** Au déclenchement manuel du scénario, si la box est connectée et les données valides, réglez le volume à 3 puis la minuterie à 20 minutes. Testez d’abord avec une notification à la place des actions. N’utilisez pas un simple changement de figurine comme preuve d’une manipulation : après une coupure, Jeedom peut restaurer un état mémorisé.

## 07 · Dépanner et revenir en arrière

- **Démon non lançable** : vérifiez compte, PHP CLI, POSIX, droits de www-data sur le répertoire temporaire Jeedom, Python et modules. Le démon doit être lancé par Jeedom, pas à la main avec des identifiants dans la ligne de commande.
- **Échec de l’authentification** : vérifiez le compte dans l’application Tonies puis corrigez-le dans Jeedom. Ne multipliez pas les redémarrages. Si le message persiste, vérifiez la disponibilité du service.
- **Connexion MQTT interrompue** : contrôlez DNS, horloge, certificats et HTTPS/WSS sortant sur 443, notamment ici.tonie.cloud. Aucun port entrant à ouvrir. Le mode local et TeddyCloud ne sont pas pris en charge.
- **Aucune box ou aucun direct** : vérifiez le foyer, réveillez l’enceinte, synchronisez puis relancez le démon après ajout d’une box. Comparez les dates de collecte et de direct. Une box endormie n’émet pas nécessairement.
- **Image ou titre absent** : vérifiez les accès au catalogue, à GitHub et au CDN Tonies. Une figurine peut être absente de l’annuaire français. Indiquez son titre et sa langue dans le signalement, sans publier son UID personnel.
- **Besoin d’isoler une panne** : décochez le pilotage, désactivez la gestion automatique du démon et arrêtez-le. Laissez le plugin actif pour conserver le cron5. Pour annuler la mise à jour, restaurez la sauvegarde Jeedom antérieure en tenant compte des autres changements intervenus depuis.

Pour le support : indiquez versions Jeedom, PHP, Python et plugin, phase du démon, heure et résultat attendu. Masquez comptes, jetons, MAC, UID, prénoms et adresses réseau. Le plugin ne collecte pas l’audio. Le fonctionnement nécessite les services en ligne de Tonies. Code sous AGPL ; marques et visuels distants restent à leurs titulaires.
