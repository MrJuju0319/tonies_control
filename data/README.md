# Annuaire UID → titre des figurines Tonies

- Clé : UID canonique du tag Tonies (`E0040350…`, 16 caractères hexadécimaux, majuscules).
- Valeur : titre lisible.
- Le plugin convertit l’identifiant reçu par MQTT (`7EB33B27500304E0`) en UID canonique par inversion d’octets.
- Format strict : objet JSON plat, 50 000 entrées maximum, titres de 120 caractères maximum, sans caractères de contrôle ni `<`/`>`.
- Mise à jour automatique par le plugin une fois par 24 h depuis la branche `beta` ; conserver la dernière version valide en cas d’erreur.

Catalogue initial généré depuis `L480/tonies` (source `nortakales/flipper-zero-tonies`, upstream commit `19fb506`, 1 043 entrées). Les titres sont des métadonnées factuelles ; les UID proviennent de tags physiques. Ajouter les figurines manquantes ici (idéalement via une pull request) avec l’UID lu et le titre officiel.
