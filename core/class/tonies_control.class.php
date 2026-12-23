<?php
require_once __DIR__.'/../../../../core/php/core.inc.php';
class tonies_control extends eqLogic {
    public static $_encryptConfigKey = ['email','password'];
    const MODES = ['cloud'=>'Cloud Tonies','local'=>'Local natif','teddycloud'=>'TeddyCloud'];
    const BOX = [
        'onlineState'=>'Connexion','percent'=>'Batterie|%','status'=>'Charge','hardwarePercentage'=>'Volume|%',
        'level'=>'Niveau|','tonieRef'=>'Référence présente|b','figure'=>'ID figurine','chapter'=>'Chapitre (base 0)|',
        'chapterDuration'=>'Durée chapitre|s','paused'=>'Pause|b','ended'=>'Terminé|b','blocked'=>'Bloqué|b',
        'downloading'=>'Téléchargement|b','timer'=>'Minuterie','firmwareVersion'=>'Firmware',
        'maxVolume'=>'Plafond volume|','maxHeadphoneVolume'=>'Plafond casque|','bedtimeMaxVolume'=>'Plafond nuit|',
        'lightringBrightness'=>'Anneau lumineux|','skippingEnabled'=>'Saut autorisé|b','scrubbingEnabled'=>'Avance autorisée|b',
        'offlineMode'=>'Mode hors ligne|b','settingsApplied'=>'Réglages appliqués|b','received'=>'Réception MQTT|b','lastLive'=>'Dernier événement direct'];
    const FIG = ['chaptersPresent'=>'Chapitres|','secondsPresent'=>'Durée|s','secondsRemaining'=>'Temps libre|s','live'=>'Mode Live|b','transcoding'=>'Conversion|b'];
    const ACTIONS = ['start'=>'Reprendre','pause'=>'Pause lecture','level'=>'Volume 0 à 13','timer'=>'Minuterie en minutes','cancel'=>'Annuler minuterie','sleep'=>'Mettre en veille'];
    private static function cfg($key,$default='') {return config::byKey($key,__CLASS__,$default);}
    public static function cron5() {
        if (self::cfg('email')!=='' && self::cfg('password')!=='') self::sync();
    }
    public static function sync() {return self::request(null,null,null);}
    public static function request($eq,$action,$value) {
        $mode=self::cfg('mode','cloud');
        if ($mode!=='cloud') throw new Exception('Transport indisponible : aucun repli cloud.');
        $allow=(string)self::cfg('allow','0')==='1';
        if ($action!==null && (!$allow || !isset(self::ACTIONS[$action]) || !($eq instanceof self) || !$eq->getIsEnable() || $eq->getConfiguration('kind')!=='box')) throw new Exception('Pilotage désactivé');
        $lock=fopen(jeedom::getTmpFolder(__CLASS__).'/sync.lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new Exception('Synchronisation en cours');
        $cfg=['mode'=>$mode,'email'=>self::cfg('email'),'password'=>self::cfg('password'),'allow'=>$allow,'target'=>$eq?$eq->getLogicalId():null,'action'=>$action,'value'=>$value];
        if (!$cfg['email'] || $cfg['password']==='') throw new Exception('Renseigne ton compte Tonies.');
        $p=proc_open(['/usr/bin/timeout','-k','3','45','/usr/bin/python3',__DIR__.'/../../resources/cloud.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);
        if (!is_resource($p)) throw new Exception('Python indisponible');
        fwrite($pipes[0],json_encode($cfg));fclose($pipes[0]);
        $out=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);
        if (proc_close($p)!==0 || !is_array($out)) throw new Exception('Échec cloud : vérifier compte, accès Internet et dépendances Python.');
        if ($action!==null) return !empty($out['sent']);
        if (self::cfg('email')!==$cfg['email'] || self::cfg('mode','cloud')!==$mode) throw new Exception('Configuration modifiée');
        $count=0;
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
            foreach ($item['values'] as $key=>$v) {
                if (!is_scalar($v) || (is_string($v) && !preg_match('/^[a-zA-Z0-9 .:_—-]{1,80}$/uD',$v))) continue;
                $dev->checkAndUpdateCmd($key,is_bool($v)?intval($v):$v);
            }
            $dev->checkAndUpdateCmd('collected',date('Y-m-d H:i:s'));$count++;
        }
        if ($out['partial']) log::add(__CLASS__,'warning','Collecte incomplète : certaines valeurs restent anciennes.');
        return $count;
    }
    private function ensureCommands($allow) {
        $box=$this->getConfiguration('kind')==='box';
        $fields=($box?self::BOX:self::FIG)+['collected'=>'Dernière collecte'];
        if ($allow && $box) foreach (self::ACTIONS as $key=>$name) $fields['do_'.$key]=$name;
        foreach ($fields as $key=>$spec) {
            if (is_object($this->getCmd(null,$key))) continue;
            $parts=explode('|',$spec);$u=$parts[1]??null;
            $cmd=new tonies_controlCmd();$cmd->setEqLogic_id($this->getId());$cmd->setLogicalId($key);$cmd->setName($parts[0]);
            $act=strpos($key,'do_')===0;
            $cmd->setType($act?'action':'info');$cmd->setSubType($act?'other':($u===null?'string':($u==='b'?'binary':'numeric')));
            if ($u && $u!=='b') $cmd->setUnite($u);
            if (in_array($key,['do_level','do_timer'])) {
                $cmd->setSubType('slider');$cmd->setConfiguration('minValue',$key==='do_level'?0:1);$cmd->setConfiguration('maxValue',$key==='do_level'?13:120);
            }
            $cmd->setIsVisible((int)in_array($key,['percent','onlineState','hardwarePercentage','status','collected','chaptersPresent','secondsRemaining','received']));$cmd->save();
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
