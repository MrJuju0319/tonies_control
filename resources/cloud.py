"""Transport cloud Tonies. Entrée et sortie JSON sur tubes privés."""
import json
import os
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
            'playback/state':('paused','ended','chapter','chapterDuration','chapterUntilMs','downloading','blocked'),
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

CATALOG_URL='https://raw.githubusercontent.com/toniebox-reverse-engineering/tonies-json/release/tonies.json'
GRAPHQL_URL='https://api.prod.tcs.toys/v2/graphql'

def load_catalog(cache_dir):
    if not cache_dir:return None
    path=os.path.join(cache_dir,'tonies-catalog.json')
    stamp=path+'.stamp'
    try:
        fresh=False
        if os.path.isfile(path) and os.path.isfile(stamp):
            try:fresh=time.time()-os.path.getmtime(stamp)<=86400
            except OSError:fresh=False
        if not fresh:
            try:
                r=requests.get(CATALOG_URL,timeout=25)
                if r.status_code==200 and len(r.content)<12000000:
                    data=r.json()
                    if isinstance(data,list) and len(data)>100:
                        tmp=path+'.tmp'
                        with open(tmp,'wb') as f:f.write(r.content)
                        os.replace(tmp,path)
                        with open(stamp,'w') as f:f.write(str(int(time.time())))
            except Exception:pass
        if not os.path.isfile(path):return None
        with open(path,encoding='utf8') as f:data=json.load(f)
        return data if isinstance(data,list) else None
    except Exception:return None

def find_tracks(catalog,sales_id,language):
    if not catalog or not sales_id:return None
    candidates=[x for x in catalog if isinstance(x,dict) and str(x.get('model'))==str(sales_id)]
    if not candidates:return None
    code=(language or '')[:2].lower()
    chosen=next((x for x in candidates if str(x.get('language','')).lower().startswith(code)),candidates[0]) if code else candidates[0]
    out=[]
    for t in chosen.get('tracks') or []:
        title=t.get('title') if isinstance(t,dict) else t
        out.append(title.strip()[:160] if isinstance(title,str) else '')
    return out if any(out) else None

def fetch_library(s,token):
    headers={'Authorization':'Bearer '+token}
    query='query($cursor:String){ myContentTonies(first:100,after:$cursor){ pageInfo{hasNextPage endCursor} edges{ node{ id title series{name} imageUrl coverUrl salesId languageName } } } }'
    out={};cursor=None
    for _ in range(10):
        r=s.post(GRAPHQL_URL,headers=headers,json={'query':query,'variables':{'cursor':cursor}},timeout=12)
        if r.status_code!=200:raise RuntimeError('GraphQL indisponible')
        data=r.json()
        conn=((data.get('data') or {}).get('myContentTonies') or {})
        for edge in conn.get('edges') or []:
            node=(edge or {}).get('node') or {}
            if isinstance(node.get('id'),str) and node['id']:out[node['id']]=node
        page=conn.get('pageInfo') or {}
        if not page.get('hasNextPage') or not page.get('endCursor'):break
        cursor=page['endCursor']
    return out

def enrich_artwork(values,meta,catalog,language):
    image=meta.get('imageUrl')
    cover=meta.get('coverUrl')
    values['figureImage']=image if isinstance(image,str) and image.startswith('https://') else ''
    values['figureCover']=cover if isinstance(cover,str) and cover.startswith('https://') else ''
    tracks=find_tracks(catalog,meta.get('salesId'),language)
    values['figureTracks']=len(tracks) if tracks else 0
    values['chapterTitle']=''
    if tracks:
        chapter=values.get('chapter')
        if isinstance(chapter,int) and 0<=chapter<len(tracks):values['chapterTitle']=tracks[chapter]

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
    devices: dict[str,dict]={}; result=[]; partial=False; creative_meta={}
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
                    if isinstance(item.get('id'),str):creative_meta[item['id']]={'imageUrl':item.get('imageUrl')}
                    result.append({'id':identity(u,'creative',item['id']),'type':'creative','values':{k:item.get(k) for k in ('secondsRemaining','chaptersPresent','secondsPresent','transcoding','live')}})
            except (requests.RequestException,RuntimeError,ValueError,TypeError,KeyError):partial=True
    if not devices:
        if action:raise ValueError()
        return {'items':result,'partial':partial}
    library={}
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
                c.subscribe([('external/toniebox/'+target+'/'+k,1) for k in TOPICS])
                pump(0.3)
                if action in ('previous','next','restart'):
                    deadline=time.monotonic()+1.5
                    while time.monotonic()<deadline and 'chapter' not in devices[target]['values']:
                        pump(0.1)
                    chapter=devices[target]['values'].get('chapter')
                    if not isinstance(chapter,int) or chapter<0:raise ConnectionError()
                    if action=='previous':
                        if chapter<1:return {'sent':False,'values':devices[target]['values']}
                        chapter-=1
                    elif action=='next':chapter+=1
                    kind='playback';payload={'action':'setPosition','chapter':chapter,'ms':0}
                else:
                    kind,payload=command(action,cfg.get('value'))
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
            library={}
            try:content=fetch_library(s,token)
            except Exception:content={}
            catalog=load_catalog(cfg.get('cache_dir'))
            for tid,node in content.items():
                if not isinstance(tid,str) or not isinstance(node,dict):continue
                image=node.get('imageUrl');cover=node.get('coverUrl')
                entry={'image':image if isinstance(image,str) and image.startswith('https://') else '',
                       'cover':cover if isinstance(cover,str) and cover.startswith('https://') else '',
                       'language':node.get('languageName') if isinstance(node.get('languageName'),str) else ''}
                if catalog is not None:entry['tracks']=find_tracks(catalog,node.get('salesId'),entry['language']) or []
                library[tid]=entry
            for tid,meta in creative_meta.items():
                image=meta.get('imageUrl') if isinstance(meta,dict) else None
                if tid not in library:library[tid]={'image':image if isinstance(image,str) and image.startswith('https://') else '','cover':'','tracks':[]}
        finally:c.disconnect();s.close()
    except (OSError,RuntimeError,ValueError,requests.RequestException):
        if action:raise
        partial=True
        for item in devices.values():item['values']['received']=False
    return {'items':list(devices.values())+result,'partial':partial,'library':library}

if __name__=='__main__':
    try:print(json.dumps(collect(json.load(sys.stdin)),allow_nan=False))
    except Exception as e:raise SystemExit(type(e).__name__) from None