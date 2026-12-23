<?php
if (!isConnect('admin')) throw new Exception('401');
sendVarToJS('eqType','tonies_control');
?>
<div class="eqLogicThumbnailDisplay">
<legend>{{Tonies Control}}</legend>
<a class="btn btn-default eqLogicAction" data-action="gotoPluginConf" style="min-height:44px">{{Configuration}}</a>
<p>{{Les équipements apparaissent après la collecte automatique. Sélectionne une tuile pour la renommer et choisir sa pièce.}}</p>
<?php foreach(['box'=>'Toniebox 2','creative'=>'Tonies Créatifs'] as $type=>$title) { ?>
<legend><?=$title?></legend><div class="eqLogicThumbnailContainer">
<?php foreach(eqLogic::byType('tonies_control') as $eq) {if ($eq->getConfiguration('kind')!==$type) continue; ?>
<div class="eqLogicDisplayCard cursor" data-eqLogic_id="<?=(int)$eq->getId()?>"><img src="plugins/tonies_control/plugin_info/tonies_control_icon.png" alt=""><br><span class="name"><?=htmlspecialchars($eq->getName(),ENT_QUOTES,'UTF-8')?></span></div>
<?php } ?></div><?php } ?></div>
<div class="eqLogic" style="display:none">
<a class="btn btn-default eqLogicAction" data-action="returnToThumbnailDisplay">{{Retour}}</a>
<a class="btn btn-success eqLogicAction pull-right" data-action="save">{{Sauvegarder}}</a>
<fieldset><legend>{{Équipement}}</legend><input type="hidden" class="eqLogicAttr" data-l1key="id">
<label for="tcName">{{Nom}}</label><input id="tcName" class="form-control eqLogicAttr" data-l1key="name">
<label for="tcRoom">{{Objet parent}}</label><select class="form-control eqLogicAttr" id="tcRoom" data-l1key="object_id"><option value="">{{Aucun}}</option>
<?php foreach(jeeObject::all() as $obj) { ?><option value="<?=(int)$obj->getId()?>"><?=htmlspecialchars($obj->getName(),ENT_QUOTES,'UTF-8')?></option><?php } ?></select>
<label><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable"> {{Activer}}</label>
<label><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible"> {{Visible}}</label></fieldset>
<legend>{{Commandes}}</legend><div class="table-responsive"><table class="table" id="table_cmd"><thead><tr><th>{{Nom}}</th><th>{{Afficher}}</th><th>{{Valeur}}</th><th>{{Actions}}</th></tr></thead><tbody></tbody></table></div></div>
<?php include_file('desktop','tonies_control','js','tonies_control');include_file('core','plugin.template','js'); ?>