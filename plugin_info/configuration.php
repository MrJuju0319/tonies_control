<?php
require_once __DIR__.'/../../../core/php/core.inc.php';
if (!isConnect('admin')) throw new Exception('{{401 - Accès non autorisé}}');
include_file('desktop','tonies_control','css','tonies_control');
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
        <span class="help-block" id="tcModeHelp">{{Le cloud nécessite Internet. Jeedom recherche les équipements et actualise les informations toutes les cinq minutes.}}</span>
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
