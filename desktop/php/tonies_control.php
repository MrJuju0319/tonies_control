<?php
if (!isConnect('admin')) throw new Exception('{{401 - Accès non autorisé}}');
sendVarToJS('eqType', 'tonies_control');
include_file('desktop', 'tonies_control', 'css', 'tonies_control');
$esc = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$devices = eqLogic::byType('tonies_control');
usort($devices, static function ($a, $b) {
    $ra = $a->getConfiguration('kind') === 'box' ? 0 : 1;
    $rb = $b->getConfiguration('kind') === 'box' ? 0 : 1;
    return $ra !== $rb ? $ra <=> $rb : strcasecmp($a->getName(), $b->getName());
});
?>
<div class="row row-overflow" id="tcAdmin">
  <div class="col-xs-12 eqLogicThumbnailDisplay">
    <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
    <div class="eqLogicThumbnailContainer">
      <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf" tabindex="0" role="button">
        <i class="fas fa-wrench"></i><br><span>{{Configuration}}</span>
      </div>
      <div class="cursor logoSecondary" id="bt_tcSync" tabindex="0" role="button">
        <i class="fas fa-sync"></i><br><span>{{Synchroniser}}</span>
      </div>
    </div>
    <legend><i class="fas fa-music"></i> {{Mes Tonies}}</legend>
    <?php if (!$devices) { ?>
      <div class="alert alert-info">{{Aucun équipement détecté. Enregistre ton compte dans Configuration, puis recharge cette page après la prochaine collecte (toutes les cinq minutes).}}</div>
    <?php } else { ?>
    <div class="input-group" style="margin:5px;">
      <input class="form-control roundedLeft" placeholder="{{Rechercher}}" aria-label="{{Rechercher}}" id="in_searchEqlogic">
      <div class="input-group-btn">
        <a class="btn" id="bt_resetSearch" style="width:30px" title="{{Effacer la recherche}}" aria-label="{{Effacer la recherche}}"><i class="fas fa-times"></i></a>
        <a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0" aria-label="{{Changer de vue}}"><i class="fas fa-grip-lines"></i></a>
      </div>
    </div>
    <div class="eqLogicThumbnailContainer">
      <?php foreach ($devices as $dev) { $kind = $dev->getConfiguration('kind') === 'box' ? 'box' : 'creative'; ?>
      <div class="eqLogicDisplayCard cursor <?= $dev->getIsEnable() ? '' : 'disableCard' ?>" data-eqLogic_id="<?= (int)$dev->getId() ?>" tabindex="0" role="button">
        <img alt="" src="plugins/tonies_control/<?= $kind === 'box' ? 'plugin_info/tonies_control_icon.png' : 'desktop/img/creative.png' ?>">
        <br>
        <span class="name"><?= $dev->getHumanName(true, true) ?></span>
        <span class="hiddenAsCard displayTableRight hidden">
          <span class="label label-info"><?= $kind === 'box' ? 'Toniebox' : 'Tonie Créatif' ?></span>
          <i class="fas <?= $dev->getIsVisible() ? 'fa-eye' : 'fa-eye-slash' ?>" title="<?= $dev->getIsVisible() ? '{{Visible}}' : '{{Masqué}}' ?>"></i>
        </span>
      </div>
      <?php } ?>
    </div>
    <?php } ?>
  </div>
  <div class="col-xs-12 eqLogic" hidden>
    <div class="pull-right tcTools">
      <button type="button" class="btn btn-sm btn-default eqLogicAction" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</button>
      <button type="button" class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</button>
    </div>
    <ul class="nav nav-tabs" role="tablist">
      <li><a class="eqLogicAction cursor" role="button" tabindex="0" data-action="returnToThumbnailDisplay" aria-label="{{Retour aux équipements}}"><i class="fas fa-arrow-circle-left"></i></a></li>
      <li class="active"><a href="#eqlogictab" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
      <li><a href="#commandtab" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
    </ul>
    <div class="tab-content">
      <div class="tab-pane active" id="eqlogictab">
        <form class="form-horizontal"><div class="row">
          <div class="col-sm-7"><fieldset>
            <legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
            <input type="hidden" class="eqLogicAttr" data-l1key="id">
            <div class="form-group"><label class="col-sm-4 control-label" for="tcName">{{Nom de l’équipement}}</label>
              <div class="col-sm-8"><input id="tcName" class="form-control eqLogicAttr" data-l1key="name"></div></div>
            <div class="form-group"><label class="col-sm-4 control-label" for="sel_object">{{Objet parent}}</label>
              <div class="col-sm-8"><select class="form-control eqLogicAttr" id="sel_object" data-l1key="object_id"><option value="">{{Aucun}}</option>
              <?php foreach (jeeObject::buildTree(null, false) as $obj) { ?>
                <option value="<?= (int)$obj->getId() ?>"><?= str_repeat('&nbsp;', max(0,(int)$obj->getConfiguration('parentNumber'))*3).$esc($obj->getName()) ?></option>
              <?php } ?></select></div></div>
            <div class="form-group"><span class="col-sm-4 control-label">{{Catégories}}</span><div class="col-sm-8">
              <?php foreach (jeedom::getConfiguration('eqLogic:category') as $key=>$cat) { ?>
              <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="<?= $esc($key) ?>"> <?= $esc($cat['name']) ?></label>
              <?php } ?></div></div>
            <div class="form-group"><span class="col-sm-4 control-label">{{Options}}</span><div class="col-sm-8">
              <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable"> {{Activer}}</label>
              <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible"> {{Visible}}</label>
            </div></div>
            <div class="form-group"><label class="col-sm-4 control-label" for="tcNotes">{{Commentaire}}</label><div class="col-sm-8"><textarea id="tcNotes" class="form-control eqLogicAttr autogrow" data-l1key="comment" rows="3"></textarea></div></div>
          </fieldset></div>
          <div class="col-sm-5"><fieldset>
            <legend><i class="fas fa-info-circle"></i> {{Dernières informations}}</legend>
            <div class="text-center"><img id="img_device" width="96" height="96" alt=""></div>
            <dl id="tcReadings"></dl><p class="help-block">{{La date de collecte indique la consultation du cloud. Les mesures peuvent être plus anciennes.}}</p>
          </fieldset></div>
        </div></form>
      </div>
      <div class="tab-pane" id="commandtab"><div class="table-responsive">
        <table class="table table-condensed table-bordered" id="table_cmd"><thead><tr>
          <th>{{ID}}</th><th>{{Nom}}</th><th>{{Type}}</th><th>{{Options}}</th><th>{{État}}</th><th>{{Actions}}</th>
        </tr></thead><tbody></tbody></table>
      </div></div>
    </div>
  </div>
</div>
<?php
include_file('desktop','tonies_control','js','tonies_control');
include_file('core','plugin.template','js');