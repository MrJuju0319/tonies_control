<?php
try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  if (init('action') === 'widgetStates' && isConnect()) {
    ajax::init();
    ajax::success(tonies_control::widgetStates(explode(',',(string)init('ids'))));
    return;
  }
  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();
  if (init('action') == 'sync') {
    $count = tonies_control::sync();
    ajax::success(['count' => $count]);
  }
  throw new Exception(__('Action inconnue', __FILE__));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}