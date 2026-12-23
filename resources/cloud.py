"""Transport cloud Tonies. Entrée et sortie JSON sur tubes privés."""
import json
import sys, hashlib, re
import secrets
import time
from urllib.parse import quote

import paho.mqtt.client as mqtt
import requests

TOPICS = ('metrics/battery','online-state','metrics/headphones','settings-applied',
          'playback/state','volume/state','app-reply/bedtime-state')

def summary(topic,d):
    fields={'metrics/battery':('percent','status'), 'online-state':('onlineState',),
            'playback/state':('paused','ended','chapter','chapterDuration','downloading','blocked'),
            'volume/state':('level','hardwarePercentage'),'metrics/headphones':('connected','speaker')}
    result={k:d[k] for k in fields.get(topic,()) if k in d and type(d[k]) in (bool,int,float)}
    for key in ('status','onlineState'):
        if d.get(key) in ('charging','discharging','full','online','offline','unknown','connected','disconnected'):
            result[key]=d[key]
    if topic=='playback/state' and 'tonie' in d:
        result['tonieRef']=bool(d['tonie'])
        if re.fullmatch('[a-zA-Z0-9:-]{1,64}',str(d['tonie'] or '')):result['figure']=str(d['tonie'])
        elif not d['tonie']:result['figure']='—'
    if topic=='app-reply/bedtime-state' and isinstance(d.get('stl'),dict):
        st=d['stl'].get('state')
        if st in ('on','off'):result['timer']=st
    return result

def identity(user,kind,raw):
    return hashlib.sha256(json.dumps([user,kind,raw]).encode()).hexdigest()

def command(action,value):
    if action in ('start','pause'):return 'playback',{'action':action}
    if action=='sleep':return 'sleep',{}
    if action=='level' and type(value)==int and 0<=value<=13:return 'volume',{'level':value}
    if action=='timer' and type(value)==int and 1<=value<=120:return 'stl',{'state':'on','duration':value*60}
    if action=='cancel':return 'stl',{'state':'off'}
    raise ValueError()

def collect(cfg):
    if cfg.get('mode')!='cloud':raise ValueError()
    action=cfg.get('action')
    if action and cfg.get('allow') is not True:raise ValueError()
    s=requests.Session()
    s.trust_env=False
    r=s.post('https://login.tonies.com/auth/realms/tonies/protocol/openid-connect/token',
             data=dict(client_id='meine-tonies',grant_type='password',scope='openid',
                       username=cfg['email'],password=cfg['password']),
             timeout=12,allow_redirects=False)
    if r.status_code!=200:raise RuntimeError('Authentification refusée')
    token=r.json()['access_token']
    def get(path):
        r=s.get('https://api.tonie.cloud/v2/'+path,headers={'Authorization':'Bearer '+token},
                timeout=12,allow_redirects=False)
        if r.status_code!=200:raise RuntimeError('REST indisponible')
        return r.json()
    me=get('me'); u=str(me.get('uuid') or me['id'])
    devices: dict[str,dict]={}; result=[]; partial=False
    for h in get('households'):
        root='households/'+quote(str(h['id']),safe='')+'/'
        for b in get(root+'tonieboxes'):
            if b.get('generation')!='tng':continue
            mac=b['macAddress'].upper()
            if not re.fullmatch('[0-9A-F]{12}',mac):continue
            key=identity(u,'box',mac)
            if action and key!=cfg['target']:continue
            fields=('maxVolume','maxHeadphoneVolume','firmwareVersion','lightringBrightness','skippingEnabled','scrubbingEnabled','offlineMode','settingsApplied','bedtimeMaxVolume')
            devices[mac]={'id':key,'type':'box','values':{k:b.get(k) for k in fields}}
        if not action:
            try:
                for item in get(root+'creativetonies'):
                    result.append({'id':identity(u,'creative',item['id']),'type':'creative','values':{k:item.get(k) for k in ('secondsRemaining','chaptersPresent','secondsPresent','transcoding','live')}})
            except (requests.RequestException,RuntimeError,ValueError,TypeError,KeyError):partial=True
    if not devices:
        if action:raise ValueError()
        return {'items':result,'partial':partial}
    try:
        opts=dict(client_id=u+'_jeedom_'+secrets.token_hex(6),transport='websockets',protocol=mqtt.MQTTv5)
        if hasattr(mqtt,'CallbackAPIVersion'):opts['callback_api_version']=mqtt.CallbackAPIVersion.VERSION2
        c=mqtt.Client(**opts)
        c.ws_set_options(path='/');c.tls_set();c.username_pw_set(u,token)
        def message(client,userdata,p):
            try:
                _,_,m,k=p.topic.split('/',3)
                d=json.loads(p.payload)
                if m in devices and k in TOPICS and isinstance(d,dict):
                    values=devices[m]['values'];values.update(summary(k,d))
                    if not p.retain:values['lastLive']=time.strftime('%Y-%m-%d %H:%M:%S')
            except (ValueError,TypeError):return
        c.on_message=message
        c.connect('ici.tonie.cloud',443,60)
        def pump(seconds):
            end=time.monotonic()+seconds
            while time.monotonic()<end:
                if c.loop(timeout=0.15)!=0:raise ConnectionError()
        try:
            pump(0.5)
            if not c.is_connected():pump(1)
            if not c.is_connected():raise ConnectionError()
            if action:
                target=next(iter(devices))
                kind,payload=command(action,cfg.get('value'))
                c.subscribe([('external/toniebox/'+target+'/'+k,1) for k in TOPICS])
                pump(0.2)
                topic='external/toniebox/'+target+'/app-control/'+kind
                info=c.publish(topic,json.dumps(payload),qos=1,retain=False)
                pump(2)
                if not info.is_published():raise ConnectionError()
                # Renvoyer l'état capté après la commande pour mettre à jour la carte sans attendre le cron5.
                return {'sent':True,'values':devices[target]['values']}
            c.subscribe([('external/toniebox/'+m+'/'+k,1) for m in devices for k in TOPICS])
            pump(4)
            for item in devices.values():
                v=item['values']; v['received']='onlineState' in v and 'percent' in v
                if not v['received']:partial=True
        finally:c.disconnect();s.close()
    except (OSError,RuntimeError,ValueError,requests.RequestException):
        if action:raise
        partial=True
        for item in devices.values():item['values']['received']=False
    return {'items':list(devices.values())+result,'partial':partial}

if __name__=='__main__':
    try:print(json.dumps(collect(json.load(sys.stdin)),allow_nan=False))
    except Exception as e:raise SystemExit(type(e).__name__) from None