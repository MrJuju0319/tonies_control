<?php
require_once __DIR__.'/../../../../core/php/core.inc.php';
class tonies_control extends eqLogic {
    public function toHtml($_version = 'dashboard') {
        $version = jeedom::versionAlias($_version);
        if ($this->getConfiguration('kind') !== 'box' || !in_array($version, ['dashboard', 'mobile'], true)) {
            return parent::toHtml($_version);
        }
        $template = getTemplate('core', 'dashboard', 'eqLogic', __CLASS__);
        if (!$template) return parent::toHtml($_version);
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) return $replace;

        $card = ['name'=>$this->getName(), 'ids'=>[], 'values'=>[]];
        $infos = ['onlineState','received','percent','status','figure','figureTitle','figureImage','figureCover','chapterTitle','figureTracks','paused','ended','chapter','chapterDuration','chapterUntilMs','level','hardwarePercentage','timer','collected'];
        $actions = (string)self::cfg('allow','0') === '1' ? ['do_start','do_pause','do_previous','do_next','do_restart','do_level','do_sleep'] : [];
        foreach ($this->getCmd() as $cmd) {
            $key = $cmd->getLogicalId();
            if ($cmd->getType() === 'info' && in_array($key, $infos, true)) {
                $card['values'][$key] = $cmd->execCmd();
            } elseif ($cmd->getType() !== 'action' || !in_array($key, $actions, true)) {
                continue;
            }
            $card['ids'][$key] = (int)$cmd->getId();
        }
        $esc = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $v = static fn($key) => is_scalar($card['values'][$key] ?? null) ? (string)$card['values'][$key] : '';
        $yes = static fn($value) => in_array(strtolower(trim($value)), ['1','true','on'], true);
        $onlineState = strtolower(trim($v('onlineState')));
        $received = strtolower(trim($v('received')));
        $receivedOff = array_key_exists('received', $card['values']) && in_array($received, ['0','false','off'], true);
        $collectedRaw = trim($v('collected'));
        $collectedTs = $collectedRaw !== '' ? strtotime($collectedRaw) : false;
        $expired = $collectedTs !== false && (time() - $collectedTs) > 720;
        $announcedOffline = in_array($onlineState, ['offline','disconnected'], true);
        $stale = !$announcedOffline && ($receivedOff || $expired);
        $online = !$stale && in_array($onlineState, ['connected','online'], true);
        $offline = !$stale && in_array($onlineState, ['offline','disconnected'], true);
        $connection = $online ? 'online' : ($stale ? 'stale' : ($offline ? 'offline' : 'unknown'));
        $connectionLabel = $online ? 'Connectée' : ($stale ? 'Données indisponibles' : ($offline ? 'Hors ligne' : 'Connexion inconnue'));
        $present = trim($v('figure')) !== '' && trim($v('figure')) !== '—';
        $story = trim($v('figureTitle'));
        $brand = ''; $titleMain = 'Aucune figurine';
        if ($present) {
            $parts = preg_split('/\s+—\s+/u', $story, 2);
            if (is_array($parts) && count($parts) === 2) { $brand = $parts[0]; $titleMain = $parts[1]; }
            else { $titleMain = ($story !== '' && $story !== 'Inconnue') ? $story : 'Figurine inconnue'; }
        }
        $paused = $yes($v('paused'));
        $ended = $yes($v('ended'));
        $resume = $ended || $paused;
        $active = $online && $present && !$resume && in_array(strtolower(trim($v('paused'))), ['0','false','off'], true);
        $chapter = is_numeric(trim($v('chapter'))) ? max(0, (int)$v('chapter')) : null;
        $total = is_numeric(trim($v('figureTracks'))) ? max(0, (int)$v('figureTracks')) : 0;
        $chapterTitle = trim($v('chapterTitle'));
        $chapterLine = !$present ? 'Aucune histoire' : ($chapterTitle !== '' ? $chapterTitle : ($chapter !== null ? 'Chapitre '.($chapter+1) : 'Histoire'));
        $posText = $chapter === null ? '—' : ($total > 0 ? ($chapter+1).'/'.$total : 'Ch.'.($chapter+1));
        $until = is_numeric(trim($v('chapterUntilMs'))) ? (float)$v('chapterUntilMs') : null;
        $remainText = '—';
        if ($present && $ended) $remainText = '-0:00';
        elseif ($online && $active && $until !== null && $until > 0) {
            $sec = max(0, (int)round(($until / 1000) - time()));
            $remainText = '-'.floor($sec / 60).':'.str_pad((string)($sec % 60), 2, '0', STR_PAD_LEFT);
        }
        $playStateText = '';
        if ($present && $online) $playStateText = $ended ? 'Terminée' : ($paused ? 'En pause' : ($active ? 'Lecture' : 'À l’arrêt'));
        $playStateClass = ($playStateText === 'Terminée' || $playStateText === 'À l’arrêt') ? 'is-idle' : '';
        if ($playStateText === 'Terminée') $playStateClass .= ' is-ended';
        $percent = is_numeric(trim($v('percent'))) ? max(0, min(100, (int)$v('percent'))) : null;
        $status = strtolower(trim($v('status')));
        $battWidth = round(14 * ($percent ?? 0) / 100, 1);
        $battSub = $percent === null ? '' : ($status === 'full' ? 'Chargée' : ($status === 'charging' ? 'En charge' : ''));
        $battClass = ($percent !== null && $percent <= 10 ? 'is-critical' : ($percent !== null && $percent <= 20 ? 'is-low' : ''));
        if ($status === 'charging') $battClass = trim($battClass.' is-charging');
        $figureRaw = trim($v('figureImage'));
        $figureUrl = preg_match('#^https://#', $figureRaw) ? $figureRaw : '';
        $coverRaw = trim($v('figureCover'));
        $coverUrl = preg_match('#^https://#', $coverRaw) ? $coverRaw : '';
        $level = is_numeric(trim($v('level'))) ? max(0, min(13, (int)$v('level'))) : null;
        $segments = '';
        for ($i = 0; $i < 13; $i++) $segments .= '<span class="tc-seg'.(($level !== null && $i < $level) ? ' on' : '').'"></span>';
        $stamp = preg_match('/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/', $v('collected'), $match) ? $match[1] : '';
        $dir = __DIR__.'/../../desktop/';
        $assetVersion = substr(md5((string)@filemtime($dir.'css/widget.css').':'.(string)@filemtime($dir.'js/widget.js')), 0, 12);
        $has = static fn($key) => isset($card['ids'][$key]);
        $controlAvailable = $online && $present;
        $playHidden = ($active ? !$has('do_pause') : !$has('do_start')) ? 'hidden' : '';
        $playDisabled = (!$online || !$present || !($active || $resume)) ? 'disabled' : '';
        $playTitle = $active ? 'Mettre en pause' : ($ended ? 'Relancer la lecture' : ($paused ? 'Reprendre la lecture' : 'Lancer la lecture'));
        $transportHidden = ($has('do_start') || $has('do_pause') || $has('do_restart') || $has('do_previous') || $has('do_next') || $has('do_sleep')) ? '' : 'hidden';
        $replace += [
            '#tc_data#' => rawurlencode(json_encode($card, JSON_INVALID_UTF8_SUBSTITUTE)),
            '#tc_assets_version#' => $assetVersion,
            '#tc_name#' => $esc($this->getName()),
            '#tc_online_state#' => $connection,
            '#tc_online_label#' => $connectionLabel,
            '#tc_batt_class#' => $battClass,
            '#tc_batt_width#' => (string)$battWidth,
            '#tc_percent#' => $percent === null ? '—' : $percent.' %',
            '#tc_batt_label#' => $battSub,
            '#tc_playstate_class#' => trim($playStateClass),
            '#tc_playstate_hidden#' => $playStateText === '' ? 'hidden' : '',
            '#tc_playstate#' => $esc($playStateText),
            '#tc_figure_src#' => $esc($figureUrl),
            '#tc_title_attr#' => $esc($titleMain),
            '#tc_figure_img_hidden#' => $figureUrl === '' ? 'hidden' : '',
            '#tc_figure_ph_hidden#' => $figureUrl === '' ? '' : 'hidden',
            '#tc_cover_src#' => $esc($coverUrl),
            '#tc_cover_img_hidden#' => $coverUrl === '' ? 'hidden' : '',
            '#tc_cover_ph_hidden#' => $coverUrl === '' ? '' : 'hidden',
            '#tc_brand_hidden#' => $brand === '' ? 'hidden' : '',
            '#tc_brand#' => $esc($brand),
            '#tc_title_main#' => $esc($titleMain),
            '#tc_chapter_title#' => $esc($chapterLine),
            '#tc_pos#' => $esc($posText),
            '#tc_remain#' => $esc($remainText),
            '#tc_transport_hidden#' => $transportHidden,
            '#tc_restart_hidden#' => $has('do_restart') ? '' : 'hidden',
            '#tc_restart_disabled#' => (!$controlAvailable) ? 'disabled' : '',
            '#tc_prev_hidden#' => $has('do_previous') ? '' : 'hidden',
            '#tc_prev_disabled#' => (!$controlAvailable || $chapter === null || $chapter < 1) ? 'disabled' : '',
            '#tc_play_title#' => $esc($playTitle),
            '#tc_play_hidden#' => $playHidden,
            '#tc_play_disabled#' => $playDisabled,
            '#tc_icon_play_hidden#' => $active ? 'hidden' : '',
            '#tc_icon_pause_hidden#' => $active ? '' : 'hidden',
            '#tc_next_hidden#' => $has('do_next') ? '' : 'hidden',
            '#tc_next_disabled#' => (!$controlAvailable || $chapter === null || ($total > 0 && $chapter + 1 >= $total)) ? 'disabled' : '',
            '#tc_sleep_hidden#' => $has('do_sleep') ? '' : 'hidden',
            '#tc_sleep_disabled#' => $online ? '' : 'disabled',
            '#tc_volume_hidden#' => $has('do_level') ? '' : 'hidden',
            '#tc_segments#' => $segments,
            '#tc_slider_value#' => (string)($level ?? 0),
            '#tc_slider_disabled#' => (!$controlAvailable || !$has('do_level')) ? 'disabled' : '',
            '#tc_mute_title#' => $level === 0 ? 'Rétablir le son' : 'Couper le son',
            '#tc_mute_disabled#' => (!$controlAvailable || !$has('do_level')) ? 'disabled' : '',
            '#tc_icon_vol_hidden#' => ($level !== null && $level > 0) ? '' : 'hidden',
            '#tc_icon_mute_hidden#' => ($level !== null && $level > 0) ? 'hidden' : '',
            '#tc_time#' => $stamp === '' ? '' : (($stale ? 'Dernière tentative ' : 'Mise à jour ').$stamp),
            '#tc_time_title#' => $esc($v('collected')),
        ];
        return template_replace($replace, $template);
    }

    public static $_encryptConfigKey = ['email','password'];
    const MODES = ['cloud'=>'Cloud Tonies','local'=>'Local natif','teddycloud'=>'TeddyCloud'];
    const BOX = [
        'onlineState'=>'Connexion','percent'=>'Batterie|%','status'=>'Charge','hardwarePercentage'=>'Volume|%',
        'level'=>'Niveau|','tonieRef'=>'Référence présente|b','figure'=>'ID figurine','figureTitle'=>'Titre de la figurine',
        'figureImage'=>'Image de la figurine','figureCover'=>'Couverture','chapterTitle'=>'Titre du chapitre','figureTracks'=>'Pistes',
        'chapter'=>'Chapitre (base 0)|','chapterUntilMs'=>'Fin du chapitre (ms)','chapterDuration'=>'Durée chapitre|s','paused'=>'Pause|b','ended'=>'Terminé|b','blocked'=>'Bloqué|b',
        'downloading'=>'Téléchargement|b','timer'=>'Minuterie','firmwareVersion'=>'Firmware',
        'maxVolume'=>'Plafond volume|','maxHeadphoneVolume'=>'Plafond casque|','bedtimeMaxVolume'=>'Plafond nuit|',
        'lightringBrightness'=>'Anneau lumineux|','skippingEnabled'=>'Saut autorisé|b','scrubbingEnabled'=>'Avance autorisée|b',
        'offlineMode'=>'Mode hors ligne|b','settingsApplied'=>'Réglages appliqués|b','received'=>'Réception MQTT|b','lastLive'=>'Dernier événement direct'];
    const FIG = ['chaptersPresent'=>'Chapitres|','secondsPresent'=>'Durée|s','secondsRemaining'=>'Temps libre|s','live'=>'Mode Live|b','transcoding'=>'Conversion|b'];
    const ACTIONS = ['start'=>'Reprendre','pause'=>'Pause lecture','previous'=>'Chapitre précédent','next'=>'Chapitre suivant','restart'=>'Redémarrer le chapitre','level'=>'Volume 0 à 13','timer'=>'Minuterie en minutes','cancel'=>'Annuler minuterie','sleep'=>'Mettre en veille'];
    private static function cfg($key,$default='') {return config::byKey($key,__CLASS__,$default);}
    const TITLES_URL = 'https://raw.githubusercontent.com/MrJuju0319/tonies_control/beta/data/figures.json';
    const TITLES_TTL = 86400;
    // L'annuaire vient de notre dépôt public. Le cache local garde la dernière version valide.
    public static function refreshTitles($force=false) {
        $dir=jeedom::getTmpFolder(__CLASS__);
        $cache=$dir.'/figures.json';
        $stamp=$dir.'/figures.stamp';
        if (!$force && is_file($stamp) && time()-filemtime($stamp)<self::TITLES_TTL) return is_file($cache);
        @touch($stamp);
        $ctx=stream_context_create(['http'=>['timeout'=>8,'follow_location'=>1,'max_redirects'=>2,'user_agent'=>'tonies_control','ignore_errors'=>false],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $in=@fopen(self::TITLES_URL,'rb',false,$ctx);
        if (!$in) { log::add(__CLASS__,'warning','Annuaire des titres indisponible : dernière version locale conservée.'); return is_file($cache); }
        $raw=stream_get_contents($in,1048577);
        fclose($in);
        $titles=is_string($raw)&&strlen($raw)<=1048576?self::parseTitles($raw):null;
        if (!$titles) { log::add(__CLASS__,'warning','Annuaire des titres invalide : dernière version locale conservée.'); return is_file($cache); }
        $tmp=$cache.'.tmp';
        if (file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw) || !rename($tmp,$cache)) { @unlink($tmp); log::add(__CLASS__,'warning','Impossible d’enregistrer l’annuaire des titres.'); }
        return is_file($cache);
    }
    public static function parseTitles($raw) {
        $data=json_decode($raw,true);
        if (!is_array($data) || count($data)>50000) return null;
        $titles=[];
        foreach ($data as $uid=>$title) {
            if (!is_string($uid) || !preg_match('/^[0-9A-F]{16}$/D',strtoupper($uid)) || !is_string($title) || !preg_match('//u',$title)) continue;
            $title=trim(preg_replace('/\s+/u',' ',$title));
            if ($title==='' || preg_match('/[\x00-\x1F\x7F<>]/u',$title)) continue;
            if (function_exists('mb_strlen') && mb_strlen($title,'UTF-8')>120) $title=mb_substr($title,0,119,'UTF-8').'…';
            $titles[strtoupper($uid)]=$title;
        }
        return $titles?:null;
    }
    public static function loadTitles() {
        $cache=jeedom::getTmpFolder(__CLASS__).'/figures.json';
        if (!is_file($cache) || filesize($cache)>1048576) return [];
        $raw=@file_get_contents($cache);
        return is_string($raw)?(self::parseTitles($raw)?:[]):[];
    }
    public static function titleFor($uid,$titles) {
        $uid=strtoupper((string)$uid);
        if (!preg_match('/^[0-9A-F]{16}$/D',$uid) || !is_array($titles)) return null;
        if (isset($titles[$uid])) return $titles[$uid];
        $reversed=strtoupper(bin2hex(strrev(hex2bin($uid))));
        return $titles[$reversed]??null;
    }
    public static function cron5() {
        if (self::cfg('email')!=='' && self::cfg('password')!=='') self::sync();
    }
    private static function validValue($key,$value): bool {
        if (is_bool($value) || is_int($value) || is_float($value)) return true;
        if (!is_string($value)) return false;
        if (in_array($key,['figureImage','figureCover'],true)) {
            return $value==='' || (strlen($value)<=500 && preg_match('#^https://[^\s"\'<>]+$#D',$value)===1);
        }
        if ($key==='chapterTitle') {
            return preg_match('/^[\p{L}\p{N} .,:;!?\'’"()\-—…]{0,160}$/uD',$value)===1;
        }
        return preg_match('/^[a-zA-Z0-9 .:_—-]{1,80}$/uD',$value)===1;
    }
    public static function sync() {return self::request(null,null,null);}
    public static function request($eq,$action,$value) {
        $mode=self::cfg('mode','cloud');
        if ($mode!=='cloud') throw new Exception('Transport indisponible : aucun repli cloud.');
        $allow=(string)self::cfg('allow','0')==='1';
        if ($action!==null && (!$allow || !isset(self::ACTIONS[$action]) || !($eq instanceof self) || !$eq->getIsEnable() || $eq->getConfiguration('kind')!=='box')) throw new Exception('Pilotage désactivé');
        $lock=fopen(jeedom::getTmpFolder(__CLASS__).'/sync.lock','c');
        if (!$lock) throw new Exception('Synchronisation en cours');
        if ($action!==null) {
            $deadline=microtime(true)+12;
            while (!flock($lock,LOCK_EX|LOCK_NB)) {
                if (microtime(true)>=$deadline) throw new Exception('Synchronisation en cours, réessaie dans un instant');
                usleep(150000);
            }
        } elseif (!flock($lock,LOCK_EX|LOCK_NB)) {
            throw new Exception('Synchronisation en cours');
        }
        $cfg=['mode'=>$mode,'email'=>self::cfg('email'),'password'=>self::cfg('password'),'allow'=>$allow,'target'=>$eq?$eq->getLogicalId():null,'action'=>$action,'value'=>$value,'cache_dir'=>jeedom::getTmpFolder(__CLASS__)];
        if (!$cfg['email'] || $cfg['password']==='') throw new Exception('Renseigne ton compte Tonies.');
        $p=proc_open(['/usr/bin/timeout','-k','3','45','/usr/bin/python3',__DIR__.'/../../resources/cloud.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);
        if (!is_resource($p)) throw new Exception('Python indisponible');
        fwrite($pipes[0],json_encode($cfg));fclose($pipes[0]);
        $out=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);
        if (proc_close($p)!==0 || !is_array($out)) {
            if ($action===null) {
                foreach (eqLogic::byType(__CLASS__) as $dev) {
                    if ($dev->getConfiguration('kind')==='box' && is_object($dev->getCmd('info','received'))) $dev->checkAndUpdateCmd('received',0);
                }
            }
            throw new Exception('Échec cloud : vérifier compte, accès Internet et dépendances Python.');
        }
        if ($action!==null) {
            $sent=!empty($out['sent']);
            if ($sent && isset($out['values']) && is_array($out['values'])) {
                $previousFigureCmd=$eq->getCmd('info','figure');
                $previousFigure=$previousFigureCmd?$previousFigureCmd->execCmd():null;
                $allowed=['onlineState','percent','status','figure','figureTitle','figureImage','figureCover','chapterTitle','figureTracks','paused','ended','chapter','chapterUntilMs','chapterDuration','downloading','blocked','level','hardwarePercentage','timer','lastLive'];
                foreach ($out['values'] as $key=>$v) {
                    if (!in_array($key,$allowed,true) || !self::validValue($key,$v)) continue;
                    if (is_object($eq->getCmd('info',$key))) $eq->checkAndUpdateCmd($key,is_bool($v)?intval($v):$v);
                }
                if (isset($out['values']['onlineState']) && isset($out['values']['percent'])) $eq->checkAndUpdateCmd('received',1);
                if (array_key_exists('figure',$out['values']) && ($titleCmd=$eq->getCmd('info','figureTitle'))) {
                    $title=self::titleFor($out['values']['figure'],self::loadTitles());
                    if ($title===null) $title=is_string($out['values']['figure'])&&$out['values']['figure']!=='—'?'Inconnue':'';
                    $eq->checkAndUpdateCmd('figureTitle',$title);
                }
                $newFigure=array_key_exists('figure',$out['values'])?$out['values']['figure']:null;
                if ($newFigure !== null && (string)$newFigure !== (string)$previousFigure) {
                    if (is_object($eq->getCmd('info','figureImage'))) $eq->checkAndUpdateCmd('figureImage','');
                    if (is_object($eq->getCmd('info','figureCover'))) $eq->checkAndUpdateCmd('figureCover','');
                    if (is_object($eq->getCmd('info','figureTracks'))) $eq->checkAndUpdateCmd('figureTracks',0);
                    if (is_object($eq->getCmd('info','chapterTitle'))) $eq->checkAndUpdateCmd('chapterTitle','');
                    if ($eq->getConfiguration('chapterTracks')) { $eq->setConfiguration('chapterTracks',''); $eq->save(); }
                } else {
                    $tracks=$eq->getConfiguration('chapterTracks');
                    if (is_array($tracks) && count($tracks)>0) {
                        $chapterCmd=$eq->getCmd('info','chapter');
                        $chapterRaw=$chapterCmd?$chapterCmd->execCmd():null;
                        $chapter=is_numeric($chapterRaw)?(int)$chapterRaw:null;
                        $eq->checkAndUpdateCmd('chapterTitle',($chapter!==null && $chapter>=0 && $chapter<count($tracks))?(string)$tracks[$chapter]:'');
                    }
                }
                $eq->checkAndUpdateCmd('collected',date('Y-m-d H:i:s'));
            }
            return $sent;
        }
        if (self::cfg('email')!==$cfg['email'] || self::cfg('mode','cloud')!==$mode) throw new Exception('Configuration modifiée');
        self::refreshTitles();
        $titles=self::loadTitles();
        $count=0;
        $library=(isset($out['library']) && is_array($out['library'])) ? $out['library'] : [];
        $libraryAvailable=!empty($library);
        foreach ($out['items'] as $item) {
            $id=$item['id'];$kind=$item['type'];
            if (!preg_match('/^[a-f0-9]{64}$/D',$id) || !in_array($kind,['box','creative'],true)) continue;
            $dev=self::byLogicalId($id,__CLASS__);
            if (!is_object($dev)) {
                $dev=new self();$dev->setEqType_name(__CLASS__);$dev->setLogicalId($id);
                $dev->setName(($kind==='box'?'Toniebox 2 ':'Tonie Créatif ').substr($id,0,6));
                $dev->setConfiguration('kind',$kind);$dev->setIsEnable(1);$dev->setIsVisible(0);$dev->save();
            }
            if (!$dev->getIsEnable()) continue;
            $dev->ensureCommands($allow);
            $previousFigureCmd=$dev->getCmd('info','figure');
            $previousFigure=$previousFigureCmd?$previousFigureCmd->execCmd():null;
            foreach ($item['values'] as $key=>$v) {
                if (!self::validValue($key,$v) || !is_object($dev->getCmd('info',$key))) continue;
                $dev->checkAndUpdateCmd($key,is_bool($v)?intval($v):$v);
            }
            if ($kind==='box') {
                $newFigure=array_key_exists('figure',$item['values']);
                if ($newFigure) {
                    $figure=$item['values']['figure'];
                    $title=is_string($figure)?self::titleFor($figure,$titles):null;
                    if ($title===null) $title=is_string($figure)&&$figure!=='—'?'Inconnue':'';
                    $dev->checkAndUpdateCmd('figureTitle',$title);
                } else {
                    // Enceinte hors ligne : pas de nouvelle figurine dans le flux, mais le titre peut avoir été mis à jour.
                    $figureCmd=$dev->getCmd('info','figure');
                    $figure=$figureCmd?$figureCmd->execCmd():null;
                    $title=is_string($figure)&&$figure!=='—'?self::titleFor($figure,$titles):null;
                    if ($title!==null) $dev->checkAndUpdateCmd('figureTitle',$title);
                }
                $art=(is_string($figure) && isset($library[$figure]) && is_array($library[$figure])) ? $library[$figure] : null;
                $figureChanged=$newFigure && (string)$figure !== (string)$previousFigure;
                $clearTracks=static function($dev){ if ($dev->getConfiguration('chapterTracks')) { $dev->setConfiguration('chapterTracks',''); $dev->save(); } };
                if ($art) {
                    $dev->checkAndUpdateCmd('figureImage',isset($art['image'])&&is_string($art['image'])?$art['image']:'');
                    $dev->checkAndUpdateCmd('figureCover',isset($art['cover'])&&is_string($art['cover'])?$art['cover']:'');
                    if (array_key_exists('tracks',$art) && is_array($art['tracks'])) {
                        $tracks=array_values($art['tracks']);
                        $dev->checkAndUpdateCmd('figureTracks',count($tracks));
                        $chapterCmd=$dev->getCmd('info','chapter');
                        $chapterRaw=$chapterCmd?$chapterCmd->execCmd():null;
                        $chapter=is_numeric($chapterRaw)?(int)$chapterRaw:null;
                        $dev->checkAndUpdateCmd('chapterTitle',($chapter!==null && $chapter>=0 && $chapter<count($tracks))?(string)$tracks[$chapter]:'');
                        if ($dev->getConfiguration('chapterTracks') !== $tracks) { $dev->setConfiguration('chapterTracks',$tracks); $dev->save(); }
                    } elseif ($figureChanged) {
                        $dev->checkAndUpdateCmd('figureTracks',0);
                        $dev->checkAndUpdateCmd('chapterTitle','');
                        $clearTracks($dev);
                    }
                } elseif ($newFigure && ($figure==='—' || $figureChanged || $libraryAvailable)) {
                    $dev->checkAndUpdateCmd('figureImage','');
                    $dev->checkAndUpdateCmd('figureCover','');
                    $dev->checkAndUpdateCmd('figureTracks',0);
                    $dev->checkAndUpdateCmd('chapterTitle','');
                    $clearTracks($dev);
                }
            }
            $dev->checkAndUpdateCmd('collected',date('Y-m-d H:i:s'));$count++;
        }
        if ($out['partial']) log::add(__CLASS__,'warning','Collecte incomplète : certaines valeurs restent anciennes.');
        return $count;
    }
    // Une liste Jeedom unique : chaque action suit son état, même si le pilotage est activé plus tard.
    private const BOX_ORDER = [
            'onlineState','tonieRef','figure','figureTitle','figureImage','figureCover','chapterTitle','figureTracks',
            'paused','do_start','do_pause','do_previous','do_next','do_restart',
            'chapter','chapterUntilMs','chapterDuration','ended','blocked',
            'downloading','hardwarePercentage','level','do_level','maxVolume',
            'maxHeadphoneVolume','bedtimeMaxVolume','timer','do_timer','do_cancel',
            'do_sleep','percent','status','lightringBrightness','skippingEnabled',
            'scrubbingEnabled','offlineMode','settingsApplied','firmwareVersion','received',
            'lastLive','collected'
        ];
    private const CREATIVE_ORDER = [
            'chaptersPresent','secondsPresent','secondsRemaining','live','transcoding',
            'collected'
        ];

    private function ensureCommands($allow) {
        $box=$this->getConfiguration('kind')==='box';
        $fields=($box?self::BOX:self::FIG)+['collected'=>'Dernière collecte'];
        if ($allow && $box) foreach (self::ACTIONS as $key=>$name) $fields['do_'.$key]=$name;
        $order = array_flip($box ? self::BOX_ORDER : self::CREATIVE_ORDER);
        $existing = [];
        $previous = [];
        $unranked = true;
        foreach ($this->getCmd() as $cmd) {
            $key = $cmd->getLogicalId();
            $existing[$key] = $cmd;
            $previous[] = $key;
            if ((int)$cmd->getOrder() !== 0) $unranked = false;
        }
        $missing = array_diff_key($fields, $existing);
        if (!$unranked && !$missing) return;

        // Ne pas écraser un tri manuel. Jeedom renumérote les lignes à la sauvegarde.
        $standard = $unranked || $previous === array_keys(array_intersect_key($order, $existing));
        $last = 0;
        foreach ($existing as $key=>$cmd) {
            $last = max($last, (int)$cmd->getOrder());
            if ($standard && isset($order[$key]) && (int)$cmd->getOrder() !== $order[$key]+1) {
                $cmd->setOrder($order[$key]+1);
                $cmd->save();
            }
        }
        foreach ($missing as $key=>$spec) {
            $parts=explode('|',$spec);$u=$parts[1]??null;
            $cmd=new tonies_controlCmd();$cmd->setEqLogic_id($this->getId());$cmd->setLogicalId($key);$cmd->setName($parts[0]);
            $cmd->setOrder($standard && isset($order[$key]) ? $order[$key]+1 : ++$last);
            $act=strpos($key,'do_')===0;
            $cmd->setType($act?'action':'info');$cmd->setSubType($act?'other':($u===null?'string':($u==='b'?'binary':'numeric')));
            if ($u && $u!=='b') $cmd->setUnite($u);
            if (in_array($key,['do_level','do_timer'])) {
                $cmd->setSubType('slider');$cmd->setConfiguration('minValue',$key==='do_level'?0:1);$cmd->setConfiguration('maxValue',$key==='do_level'?13:120);
            }
            $cmd->setIsVisible((int)in_array($key,['percent','onlineState','hardwarePercentage','status','figureTitle','collected','chaptersPresent','secondsRemaining','received']));$cmd->save();
        }
    }
}
class tonies_controlCmd extends cmd {
    public function execute($_options=[]) {
        if ($this->getType()!=='action') return;
        $v=$_options['slider']??null;
        if ($this->getSubType()==='slider' && filter_var($v,FILTER_VALIDATE_INT)===false) throw new Exception('Valeur entière requise');
        return tonies_control::request($this->getEqLogic(),substr($this->getLogicalId(),3),$v===null?null:(int)$v);
    }
}