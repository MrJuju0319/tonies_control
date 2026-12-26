![Tonies Control](docs/images/banniere.png)

# Tonies Control — 0.2.0 bêta

**Suivez les Toniebox 2 du foyer depuis Jeedom 4.6.** Les messages publiés par le cloud sont transmis au fil de leur réception. Aucune garantie de délai ou de détection physique. Les Tonies Créatifs restent en lecture seule. Pas de modification des box.

[Guide illustré en français](docs/fr_FR/index.md) · [English guide](docs/en_US/index.md) · [Historique](CHANGELOG.md) · [Licence](LICENSE)

![Exemple fictif du widget](docs/images/widget.png)

## Démarrage rapide

1. Sauvegarder Jeedom. Vérifier PHP CLI 8.2, POSIX, Python 3, requests, Paho MQTT et pidfd sous Linux. Voir les commandes dans le guide.
2. Installer le ZIP `tonies_control` et activer le plugin. Sélectionner Cloud Tonies, renseigner le compte sur une connexion sécurisée et sauvegarder.
3. Synchroniser puis contrôler la gestion automatique du démon et la phase « Abonnement MQTT confirmé ». Affecter une pièce aux équipements puis les rendre visibles.
4. Commencer en lecture seule. N’activer le pilotage expérimental qu’après validation des remontées de chaque enceinte.

## Architecture et tests

`resources/daemon.py` gère le processus ; `resources/realtime.py` écoute le flux MQTT et passe les événements à `core/php/realtime.php` par entrée standard. Le cron5 assure inventaire, métadonnées et secours. Les titres utilisent un [annuaire communautaire](data/README.md) et les pistes le catalogue toniebox-reverse-engineering/tonies-json. La couverture française est partielle. L’API distante est non officielle et susceptible de changer. Ni TeddyCloud ni fonctionnement hors Internet.

Depuis la racine : `python3 -m unittest discover tests` (tests isolés avec PHP CLI, sans commandes matérielles). Les illustrations sont des démonstrations, pas des preuves de latence. Pour un signalement, indiquer la phase, les versions et le comportement observé sans données personnelles ni secrets.

Intégration indépendante. Le dépôt de développement est sur la branche beta. Ne pas confondre cette archive candidate avec une version stable publiée sur le Market.
