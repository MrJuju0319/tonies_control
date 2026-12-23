<?php
require_once __DIR__.'/../../../core/php/core.inc.php';
if (!isConnect('admin')) throw new Exception('401');
?>
<form class="form-horizontal" autocomplete="off">
<fieldset><legend>{{Communication}}</legend>
<div class="form-group"><label class="col-sm-3 control-label" for="tcMode">{{Mode}}</label><div class="col-sm-6">
<select id="tcMode" class="configKey form-control" data-l1key="mode">
<?php foreach(tonies_control::MODES as $id=>$name) { ?>
<option value="<?=$id?>" <?=$id==='cloud'?'selected':'disabled'?>><?=$name?><?=$id==='cloud'?'':' — prévu'?></option>
<?php } ?></select><p class="help-block">{{Internet requis. Synchronisation toutes les cinq minutes après sauvegarde.}}</p></div></div></fieldset>
<fieldset><legend>{{Compte Tonies}}</legend>
<?php foreach(['email'=>'E-mail','password'=>'Mot de passe'] as $key=>$label) { ?>
<div class="form-group"><label class="col-sm-3 control-label" for="tc<?=$key?>"><?=$label?></label><div class="col-sm-6"><input class="configKey form-control" id="tc<?=$key?>" type="<?=$key?>" data-l1key="<?=$key?>" autocomplete="off"></div></div>
<?php } ?></fieldset>
<fieldset><legend>{{Pilotage}}</legend><div class="form-group"><div class="col-sm-offset-3 col-sm-8"><label style="min-height:44px"><input class="configKey" type="checkbox" data-l1key="allow"> {{Autoriser les commandes sur les enceintes (expérimental)}}</label><p>{{Décoché : lecture seule. Les commandes déjà créées restent bloquées.}}</p></div></div></fieldset></form>
