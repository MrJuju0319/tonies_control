<?php
if (PHP_SAPI !== 'cli' || $argc !== 2) exit(1);
date_default_timezone_set('Europe/Paris');
define('ROOT_TEST',$argv[1]);

class config {
    static $data = ['active'=>1,'mode'=>'cloud','email'=>'dummy','password'=>'fixture','allow'=>0];
    static function byKey($key,$plugin,$default='',$fresh=false) { return self::$data[$key] ?? $default; }
}
class jeedom {
    static function getTmpFolder($plugin) { return ROOT_TEST; }
    static function versionAlias($version) { return $version; }
}
class log {
    static function add(...$args) {}
}
function getTemplate(...$args) { return 'widget'; }
function template_replace($tags,$template) { return $tags; }

class cmd {
    public $data = ['Order'=>0];
    public $value = '';
    function __call($method,$args) {
        $key=substr($method,3);
        if (str_starts_with($method,'set')) $this->data[$key]=$args[0];
        else return $this->data[$key] ?? null;
    }
    function save() { eqLogic::$devices[$this->getEqLogic_id()]->commands[$this->getLogicalId()]=$this; }
    function formatValue($v) { return $this->getSubType()==='string' ? (string)$v : $v; }
    function execCmd() { return $this->value; }
}
class eqLogic {
    static $devices = [];
    public $commands = [], $events = [], $config = [], $enabled, $id;
    static function byLogicalId($id,$plugin) { return self::$devices[$id] ?? null; }
    function setEqType_name($type) {}
    function setLogicalId($id) { $this->id=$id; }
    function getLogicalId() { return $this->id; }
    function getId() { return $this->id; }
    function setConfiguration($k,$v) { $this->config[$k]=$v; }
    function getConfiguration($k) { return $this->config[$k] ?? ''; }
    function setName($value) {}
    function getName() { return 'Test'; }
    function preToHtml($v) { return []; }
    function setIsEnable($value) { $this->enabled=$value; }
    function getIsEnable() { return $this->enabled; }
    function setIsVisible($value) {}
    function save() { self::$devices[$this->id]=$this; }
    function getCmd($type=null,$key=null) {
        if ($key===null) return $this->commands;
        return $this->commands[$key] ?? null;
    }
    function checkAndUpdateCmd($key,$value) {
        $cmd=$this->commands[$key];
        $cmd->value=$cmd->formatValue($value);
        $this->events[]=$key;
        return true;
    }
    function value($key) { return $this->commands[$key]->value; }
}
require ROOT_TEST.'/plugins/tonies_control/core/class/tonies_control.class.php';
function same($actual,$expected) {
    if ($actual!==$expected) throw new Exception(var_export([$actual,$expected],true));
}
function response($data) { file_put_contents(ROOT_TEST.'/response.json',json_encode($data)); }
function packet($values,$direct=false,$topic='playback/state',$other=[]) {
    global $account,$box;
    $event=$other+compact('account','box','topic','values','direct')+['at'=>time()];
    return (new ReflectionMethod(tonies_control::class,'applyPacket'))->invoke(null,$event);
}
$account=str_repeat('a',64);
$box=str_repeat('b',64);
$creative=str_repeat('c',64);
$other=str_repeat('d',64);
$uid='7EB33B27500304E0';
$uid2='AAAA000000000000';
$inventory=['account'=>$account,'items'=>[
    ['id'=>$box,'type'=>'box','values'=>['percent'=>84,'onlineState'=>'connected','received'=>true,'figure'=>'—']],
    ['id'=>$other,'type'=>'box','values'=>['level'=>2,'received'=>false]],
    ['id'=>$creative,'type'=>'creative','values'=>['chaptersPresent'=>5]]
], 'library'=>[
    $uid=>['image'=>'https://example.invalid/a','cover'=>'https://example.invalid/b','tracks'=>['Un','','Trois']],
    $uid2=>['image'=>'javascript:bad','tracks'=>['<img>','Deux']]
]];
touch(ROOT_TEST.'/figures.stamp');
file_put_contents(ROOT_TEST.'/figures.json',json_encode(['E0040350273BB37E'=>'Série — Histoire']));
response($inventory);
same(tonies_control::sync(),3);
$dev=eqLogic::$devices[$box];
$partial=eqLogic::$devices[$other];
$partial->getCmd('info','collected')->value='2020-01-01 00:00:00';
same(packet(['level'=>3],false,'volume/state',['box'=>$other,'covered'=>false]),0);
same($partial->value('received'),0);
same($partial->value('collected'),'2020-01-01 00:00:00');
tonies_control::cron5();
same($partial->value('level'),2);
same($dev->value('lastLive'),'');
same($dev->value('received'),1);
same($dev->getCmd('action','do_start'),null);
same(eqLogic::$devices[$creative]->value('chaptersPresent'),5);
same(eqLogic::$devices[$creative]->getCmd('info','figure'),null);
same(packet(['figure'=>$uid,'tonieRef'=>true,'chapter'=>0,'paused'=>false]),0);
same($dev->value('figureTitle'),'Série — Histoire');
same($dev->value('chapterTitle'),'Un');
same($dev->value('figureTracks'),'3');
same($dev->value('lastLive'),'');
same($dev->value('figureCover'),'https://example.invalid/b');
$dev->events=[];
same(packet(['figure'=>$uid,'tonieRef'=>true,'chapter'=>0,'paused'=>false]),0);
same($dev->events,[]);
same(packet(['chapter'=>1],true),0);
same($dev->value('chapterTitle'),'');
same(packet(['chapter'=>2],true),0);
same($dev->value('chapterTitle'),'Trois');
$last=$dev->value('lastLive');
same(strlen($last),19);
$widget=$dev->toHtml();
same($widget['#tc_title_main#'],'Histoire');
same($widget['#tc_chapter_title#'],'Trois');
same($widget['#tc_pos#'],'3/3');
same($widget['#tc_transport_hidden#'],'hidden');
same(packet(['figure'=>$uid2,'chapter'=>1]),0);
same($dev->value('chapterTitle'),'Deux');
same($dev->value('figureImage'),'');
same($dev->value('figureCover'),'');
same($dev->value('lastLive'),$last);
same(packet(['chapter'=>0]),0);
same($dev->value('chapterTitle'),'');
same(packet(['figure'=>'unknown']),0);
same($dev->value('figureTitle'),'Inconnue');
same($dev->getConfiguration('chapterTracks'),'');
same($dev->value('figureTracks'),'0');
same(packet(['figure'=>'—','tonieRef'=>false]),0);
same($dev->value('figureTitle'),'');
$dev->events=[];
foreach ([['account'=>str_repeat('f',64)],['box'=>$creative],['box'=>str_repeat('e',64)]] as $override) {
    same(packet(['chapter'=>1],true,'playback/state',$override),4);
}
foreach ([['do_start'=>true],['level'=>1],['lastLive'=>'bad'],['figureImage'=>'https://test'],
          ['chapter'=>-1],['figure'=>'<script>'],['paused'=>[]],[]] as $values) same(packet($values,true),1);
same(packet(['level'=>14],true,'volume/state'),1);
$dev->setIsEnable(0);
same(packet(['chapter'=>1],true),4);
$dev->setIsEnable(1);
same($dev->events,[]);
same(tonies_control::receiveDaemon(str_repeat('0',64),'{}'),3);
same(packet(['level'=>8],true,'volume/state'),0);
same(eqLogic::$devices[$other]->value('level'),2);

// Un changement du volume ne bloque pas la batterie du repli.
file_put_contents(ROOT_TEST.'/'.$box.'.topic-3',PHP_INT_MAX);
$inventory['items'][0]['values']=['level'=>1,'percent'=>57,'received'=>true];
response($inventory);
same(tonies_control::sync(),3);
same($dev->value('level'),8);
same($dev->value('percent'),57);
unlink(ROOT_TEST.'/'.$box.'.topic-3');
// Un paquet arrivé pendant un cron protège uniquement sa box et laisse passer les réglages REST.
$inventory['items'][0]['values']=['level'=>1,'maxVolume'=>11,'received'=>false];
$inventory['items'][1]['values']=['level'=>4,'received'=>true];
file_put_contents(ROOT_TEST.'/'.$box.'.live',PHP_INT_MAX);
response($inventory);
config::$data['allow']=1;
same(tonies_control::sync(),3);
same($dev->value('level'),8);
same($dev->value('maxVolume'),11);
same($dev->value('received'),1);
same(eqLogic::$devices[$other]->value('level'),4);
same($dev->getCmd('action','do_start')->getType(),'action');
same(eqLogic::$devices[$creative]->getCmd('action','do_start'),null);
response([]);
try { tonies_control::sync(); throw new Exception('échec attendu'); }
catch (Exception $e) { same(str_starts_with($e->getMessage(),'Échec cloud'),true); }
same($dev->value('received'),1);
same(eqLogic::$devices[$other]->value('received'),0);
response(['sent'=>true,'values'=>['level'=>5,'figure'=>$uid,'chapter'=>2]]);
same(tonies_control::request($dev,'level',5),true);
same($dev->value('level'),8);
file_put_contents(ROOT_TEST.'/'.$box.'.live','0');
same(tonies_control::request($dev,'level',5),true);
same($dev->value('level'),5);
same($dev->value('chapterTitle'),'Trois');
config::$data['allow']=0;
try { tonies_control::request($dev,'pause',null); throw new Exception('échec attendu'); }
catch (Exception $e) { same($e->getMessage(),'Pilotage désactivé'); }
config::$data['mode']='local';
same(tonies_control::deamon_info()['launchable'],'nok');
tonies_control::postConfig_mode('local');
same(file_exists(ROOT_TEST.'/inventory.json'),false);
config::$data['active']=0;
same(tonies_control::deamon_info()['state'],'nok');
echo "OK\n";