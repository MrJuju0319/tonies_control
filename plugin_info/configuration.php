<?php
require_once __DIR__.'/../../../core/php/core.inc.php';
if (!isConnect('admin')) throw new Exception('{{401 - Accès non autorisé}}');
include_file('desktop','tonies_control','css','tonies_control');
$daemon = tonies_control::deamon_info();
$phases = [
    'stopped'=>'Arrêté', 'stale'=>'Signal de vie expiré', 'starting'=>'Démarrage',
    'auth'=>'Authentification', 'inventory'=>'Inventaire', 'mqtt'=>'Abonnement MQTT',
    'connected'=>'Abonnement MQTT confirmé', 'retry_auth'=>'Échec de l’authentification',
    'retry_inventory'=>'Inventaire indisponible', 'retry_mqtt'=>'Connexion MQTT interrompue',
    'retry_empty'=>'Aucune Toniebox 2 détectée', 'retry_bridge'=>'Liaison PHP CLI indisponible'
];
?>
<form id="tcConfig" class="form-horizontal" autocomplete="off">
  <fieldset>
    <legend><i class="fas fa-network-wired"></i> {{Communication}}</legend>
    <div class="form-group">
      <label class="col-sm-3 control-label" for="tcMode">{{Mode de connexion}}</label>
      <div class="col-sm-6">
        <select id="tcMode" class="configKey form-control" data-l1key="mode" aria-describedby="tcModeHelp">
          <?php foreach (tonies_control::MODES as $id=>$name) { ?>
          <option value="<?= $id ?>" <?= $id==='cloud'?'selected':'disabled' ?>><?= $name ?><?= $id==='cloud'?'':' — {{indisponible}}' ?></option>
          <?php } ?>
        </select>
        <span class="help-block" id="tcModeHelp">{{Le cloud nécessite Internet. Toutes les cinq minutes, Jeedom recherche les équipements, actualise le catalogue et interroge les box sans flux actif.}}</span>
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-3 control-label">{{Démon temps réel}}</label>
      <div class="col-sm-6">
        <p class="form-control-static">
          <strong><?= $phases[$daemon['phase']] ?></strong>
          <?php if ($daemon['heartbeat']) { ?>
            · <?= (int)$daemon['boxes'] ?> {{box avec réception}}
            · {{Dernier signal}} <?= date('d/m/Y H:i:s',$daemon['heartbeat']) ?>
          <?php } ?>
        </p>
        <span class="help-block"><?= htmlspecialchars($daemon['launchable_message'],ENT_QUOTES,'UTF-8') ?></span>
        <span class="help-block">{{Utilise la gestion des démons de Jeedom. Après modification du compte ou du mode, vérifie le redémarrage automatique. Le démon écoute uniquement. Seuls les messages directs datent la commande « Dernier événement direct ».}}</span>
        <span class="help-block">{{Prérequis Debian — PHP CLI 8.2 avec POSIX, Python 3, python3-requests, python3-paho-mqtt 1.6.1 ou 2.x et coreutils.}}</span>
      </div>
    </div>
  </fieldset>
  <fieldset>
    <legend><i class="fas fa-user"></i> {{Compte Tonies}}</legend>
    <div class="form-group"><label class="col-sm-3 control-label" for="tcEmail">{{Adresse e-mail}}</label>
      <div class="col-sm-6"><input type="text" inputmode="email" autocomplete="off" class="configKey form-control" id="tcEmail" data-l1key="email"></div>
    </div>
    <div class="form-group"><label class="col-sm-3 control-label" for="tcPassword">{{Mot de passe}}</label>
      <div class="col-sm-6"><input type="password" autocomplete="new-password" class="configKey form-control" id="tcPassword" data-l1key="password"></div>
    </div>
  </fieldset>
  <fieldset>
    <legend><i class="fas fa-sliders-h"></i> {{Pilotage des Toniebox}}</legend>
    <div class="form-group">
      <label class="col-sm-3 control-label" for="tcAllow">{{Commandes à distance}}</label>
      <div class="col-sm-6"><label class="checkbox-inline"><input id="tcAllow" class="configKey" type="checkbox" data-l1key="allow"> {{Autoriser le pilotage expérimental}}</label>
        <span class="help-block">{{Laisse cette option décochée pour rester en lecture seule. Les commandes déjà créées seront bloquées.}}</span>
      </div>
    </div>
  </fieldset>
</form>
