<?php
trait toniesState {
    private const TOPIC_FIELDS = [
        'metrics/battery'=>['percent','status'],
        'online-state'=>['onlineState'],
        'playback/state'=>['tonieRef','figure','paused','ended','chapter','chapterDuration','chapterUntilMs','downloading','blocked'],
        'volume/state'=>['level','hardwarePercentage'],
        'app-reply/bedtime-state'=>['timer']
    ];
    private const SETTINGS = ['maxVolume','maxHeadphoneVolume','firmwareVersion','lightringBrightness',
        'skippingEnabled','scrubbingEnabled','offlineMode','settingsApplied','bedtimeMaxVolume'];

    private static function validId($id) {
        return is_string($id) && preg_match('/^[a-f0-9]{64}$/D', $id);
    }

    private static function validMetric($key, $value) {
        switch ($key) {
            case 'figure':
                return is_string($value) && ($value==='—' || preg_match('/^[a-zA-Z0-9:-]{1,64}$/D',$value));
            case 'onlineState':
                return in_array($value,['online','offline','unknown','connected','disconnected'],true);
            case 'status':
                return in_array($value,['charging','discharging','unknown','full'],true);
            case 'timer':
                return in_array($value,['on','off'],true);
            case 'chapter':
                return is_int($value) && $value>=0 && $value<=100000;
            case 'level':
                return is_int($value) && $value>=0 && $value<=13;
            case 'hardwarePercentage': case 'percent': case 'chapterDuration': case 'chapterUntilMs':
                return (is_int($value) || is_float($value)) && $value>=0 &&
                    $value<=(in_array($key,['percent','hardwarePercentage'],true) ? 100 : 9007199254740991);
            default:
                return is_bool($value);
        }
    }

    private function currentInfo($key) {
        $cmd = $this->getCmd('info',$key);
        return $cmd ? $cmd->execCmd() : null;
    }

    // Même les commandes configurées pour répéter un événement ne doivent pas
    // redéclencher un scénario sur un instantané inchangé.
    private function updateInfo($key, $value) {
        $cmd = $this->getCmd('info',$key);
        if (!$cmd) return false;
        if (is_bool($value)) $value = (int)$value;
        $old = $cmd->execCmd();
        if ((string)$old === (string)$cmd->formatValue($value)) return false;
        return $this->checkAndUpdateCmd($key,$value);
    }

    private function artwork($library, $titles, $changed) {
        $figure = (string)$this->currentInfo('figure');
        $present = $figure!=='' && $figure!=='—';
        $title = $present ? self::titleFor($figure,$titles) : '';
        if ($title!==null || $changed || !$this->currentInfo('figureTitle')) {
            $this->updateInfo('figureTitle',$title ?? 'Inconnue');
        }
        $art = $present ? ($library[$figure] ?? null) : null;
        $tracks = $this->getConfiguration('chapterTracks');
        if ($art || $changed || !$present) {
            $this->updateInfo('figureImage',$art['image'] ?? '');
            $this->updateInfo('figureCover',$art['cover'] ?? '');
            if (isset($art['tracks']) || $changed || !$present) {
                $tracks = $art['tracks'] ?? [];
                $this->updateInfo('figureTracks',count($tracks));
                $stored = $tracks ?: '';
                if (($this->getConfiguration('chapterTracks') ?: '') !== $stored) {
                    $this->setConfiguration('chapterTracks',$stored);
                    $this->save();
                }
            }
        }
        $chapter = $this->currentInfo('chapter');
        $this->updateInfo('chapterTitle',is_array($tracks) && is_numeric($chapter) ? ($tracks[(int)$chapter] ?? '') : '');
    }

    private function applyBox($values, $library, $titles, $direct, $snapshot, $at) {
        $previous = (string)$this->currentInfo('figure');
        foreach (self::TOPIC_FIELDS as $keys) {
            foreach ($keys as $key) {
                if (isset($values[$key]) && self::validMetric($key,$values[$key])) {
                    $this->updateInfo($key,$values[$key]);
                }
            }
        }
        $newFigure = $previous !== (string)$this->currentInfo('figure');
        if ($newFigure) {
            // Le compte à rebours de l'ancienne histoire ne s'applique plus.
            foreach (['chapter','chapterDuration','chapterUntilMs'] as $key) {
                if (!isset($values[$key])) $this->updateInfo($key,0);
            }
        }
        if ($snapshot || $newFigure || isset($values['figure']) || isset($values['chapter'])) {
            $this->artwork($library,$titles,$newFigure);
        }
        if (isset($values['received'])) $this->updateInfo('received',$values['received']);
        $date = date('Y-m-d H:i:s',$at);
        if ($direct) $this->updateInfo('lastLive',$date);
        if ($snapshot || !empty($values['received'])) $this->updateInfo('collected',$date);
    }

    private static function applyPacket($event) {
        $id = $event['box'] ?? null;
        $topic = $event['topic'] ?? null;
        $values = $event['values'] ?? null;
        if (!self::validId($id) || !self::validId($event['account'] ?? null)
            || !is_string($topic) || !isset(self::TOPIC_FIELDS[$topic])
            || !is_bool($event['direct'] ?? null) || !is_array($values) || !$values) return 1;
        foreach ($values as $key=>$v) {
            if (!in_array($key,self::TOPIC_FIELDS[$topic],true) || !self::validMetric($key,$v)) return 1;
        }
        $inventory = self::readState('inventory.json');
        if (($inventory['account'] ?? null) !== $event['account'] ||
            !in_array($id,$inventory['boxes'] ?? [],true)) return 4;
        $dev = self::byLogicalId($id,__CLASS__);
        if (!($dev instanceof self) || !$dev->getIsEnable() || $dev->getConfiguration('kind')!=='box') return 4;
        // Frontière d'écriture par enceinte, y compris si le démon tombe avant la fin d'un cron.
        $index = array_search($topic,array_keys(self::TOPIC_FIELDS),true);
        if (file_put_contents(self::runtime($id.'.topic-'.$index),(string)hrtime(true))===false) return 1;
        if (!empty($event['covered']) && file_put_contents(self::runtime($id.'.live'),(string)hrtime(true))===false) return 1;
        if (($event['covered'] ?? false) === true) $values['received'] = true;
        $dev->applyBox($values,$inventory['library'],isset($values['figure']) ? self::loadTitles() : [],
            $event['direct'],false,$event['at']);
        return 0;
    }

    private static function filterSnapshot($id,$started,$values) {
        foreach (array_values(self::TOPIC_FIELDS) as $index=>$fields) {
            if ((int)@file_get_contents(self::runtime($id.'.topic-'.$index)) >= $started) {
                foreach ($fields as $field) unset($values[$field]);
            }
        }
        return $values;
    }

    private static function protectedBox($id, $started, $live) {
        return in_array($id,$live,true) || (int)@file_get_contents(self::runtime($id.'.live')) >= $started;
    }

    private static function saveInventory($account, $items, $library) {
        if (!self::validId($account)) throw new RuntimeException('Inventaire invalide');
        $old = self::readState('inventory.json');
        $cache = ($old['account'] ?? '') === $account ? $old['library'] : [];
        $boxes = [];
        foreach ($items as $item) {
            if (($item['type'] ?? '')==='box' && self::validId($item['id'] ?? null)) $boxes[]=$item['id'];
        }
        foreach ($library as $uid=>$entry) {
            if (!self::validMetric('figure',(string)$uid) || !is_array($entry)) continue;
            $art = $cache[$uid] ?? [];
            foreach (['image','cover'] as $key) {
                $url = $entry[$key] ?? '';
                $art[$key] = is_string($url) && self::validValue('figureImage',$url) ? $url : '';
            }
            if (is_array($entry['tracks'] ?? null)) {
                $art['tracks'] = [];
                foreach (array_slice($entry['tracks'],0,1000) as $track) {
                    $art['tracks'][] = is_string($track) && preg_match('/^[^<>\x00-\x1F\x7F]{0,160}$/uD',$track) ? $track : '';
                }
            }
            $cache[$uid] = $art;
        }
        $path = self::runtime('inventory.json');
        $tmp = tempnam(dirname($path),'inventory-');
        $data = json_encode(['account'=>$account,'boxes'=>$boxes,'library'=>$cache], JSON_THROW_ON_ERROR);
        if (!$tmp || file_put_contents($tmp,$data)!==strlen($data) || !rename($tmp,$path)) {
            if ($tmp) @unlink($tmp);
            throw new RuntimeException('Cache de l’inventaire indisponible');
        }
        return $cache;
    }
}