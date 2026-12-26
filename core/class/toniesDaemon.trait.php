<?php
trait toniesDaemon {
    private static function runtime($file) {
        return jeedom::getTmpFolder(__CLASS__).'/'.$file;
    }

    private static function lockFile($file) {
        $lock = fopen(self::runtime($file), 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Verrou Jeedom indisponible');
        return $lock;
    }

    private static function readState($name) {
        $data = json_decode((string)@file_get_contents(self::runtime($name)), true);
        return is_array($data) ? $data : [];
    }

    private static function cloudConfig() {
        return [
            'mode'=>config::byKey('mode', __CLASS__, 'cloud', true),
            'email'=>config::byKey('email', __CLASS__, '', true),
            'password'=>config::byKey('password', __CLASS__, '', true),
            'cache_dir'=>jeedom::getTmpFolder(__CLASS__)
        ];
    }

    private static function enabled() {
        return (string)config::byKey('active', __CLASS__, 0, true) === '1';
    }

    private static function daemonScript() {
        return realpath(__DIR__.'/../../resources/daemon.py');
    }

    private static function daemonStatus() {
        $s = self::readState('daemon.json');
        $pid = $s['pid'] ?? null;
        if (!is_int($pid) || $pid < 2 || !is_int($s['start'] ?? null)
            || !is_int($s['heartbeat'] ?? null) || !is_array($s['boxes'] ?? null)
            || !is_string($s['phase'] ?? null) || !function_exists('posix_getpwnam')) return [];
        $proc = '/proc/'.$pid;
        clearstatcache();
        $uid = posix_getpwnam('www-data')['uid'] ?? -1;
        if (@fileowner($proc) !== $uid ||
            @file_get_contents($proc.'/cmdline') !== "/usr/bin/python3\0-B\0".self::daemonScript()."\0start\0") return [];
        $stat = explode(' ', (string)@file_get_contents($proc.'/stat'));
        if (($stat[21] ?? '') !== (string)$s['start']) return [];
        $lock = @fopen(self::runtime('daemon.lock'), 'r');
        if (!$lock || flock($lock, LOCK_SH | LOCK_NB)) return [];
        $age = time() - $s['heartbeat'];
        $s['fresh'] = $age >= 0 && $age <= 45;
        return $s;
    }

    private static function liveBoxes() {
        $s = self::daemonStatus();
        return !empty($s['fresh']) && $s['phase'] === 'connected' ? $s['boxes'] : [];
    }

    private static function pythonPrefix() {
        if (!function_exists('posix_geteuid') || !function_exists('proc_open')) return [];
        $uid = posix_getpwnam('www-data')['uid'] ?? -1;
        $python = ['/usr/bin/python3', '-B'];
        if (posix_geteuid() === $uid) return $python;
        if (posix_geteuid() === 0 && is_executable('/usr/sbin/runuser')) {
            return array_merge(['/usr/sbin/runuser','-u','www-data','--'], $python);
        }
        return [];
    }

    private static function control($args, $input) {
        $prefix = self::pythonPrefix();
        if (!$prefix) return false;
        $body = json_encode($input, JSON_THROW_ON_ERROR);
        if (strlen($body)>16384) return false;
        $proc = proc_open(array_merge($prefix, $args), [
            0=>['pipe','r'], 1=>['file','/dev/null','a'], 2=>['file','/dev/null','a']
        ], $pipes);
        if (!is_resource($proc)) return false;
        $written = @fwrite($pipes[0], $body);
        fclose($pipes[0]);
        return proc_close($proc) === 0 && $written === strlen($body);
    }

    public static function deamon_info() {
        $cfg = self::cloudConfig();
        $s = self::daemonStatus();
        $error = '';
        if (!self::enabled()) $error = 'Plugin désactivé';
        elseif ($cfg['mode'] !== 'cloud') $error = 'Mode Cloud Tonies requis';
        elseif (!is_string($cfg['email']) || !trim($cfg['email']) || !is_string($cfg['password']) || $cfg['password']==='') $error = 'Compte Tonies incomplet';
        elseif (!is_executable('/usr/bin/php') || !self::daemonScript() || !self::pythonPrefix()
            || !is_writable($cfg['cache_dir']) || !is_readable(__DIR__.'/../php/realtime.php')
            || !self::control(['-c','import os, signal, requests, paho.mqtt.client as m; os.pidfd_open; signal.pidfd_send_signal; m.MQTTv5'], [])) {
            $error = 'Vérifier www-data, répertoire temporaire, PHP CLI, POSIX, Python 3, pidfd, requests et Paho MQTT';
        }
        $phase = $s['phase'] ?? 'stopped';
        if (!in_array($phase, ['starting','auth','inventory','mqtt','connected','retry_auth','retry_inventory','retry_empty','retry_mqtt','retry_bridge'], true)) $phase='stopped';
        if ($s && !$s['fresh']) $phase='stale';
        return ['log'=>__CLASS__, 'state'=>!empty($s['fresh']) ? 'ok' : 'nok',
            'launchable'=>$error==='' ? 'ok' : 'nok', 'launchable_message'=>$error,
            'phase'=>$phase, 'heartbeat'=>$s['heartbeat'] ?? 0, 'boxes'=>count($s['boxes'] ?? [])];
    }

    private static function stopLocked() {
        if (!self::control([self::daemonScript(), 'stop'], ['cache_dir'=>jeedom::getTmpFolder(__CLASS__)])) {
            throw new RuntimeException('Arrêt du démon impossible, vérifier son identité et ses droits');
        }
    }

    public static function deamon_start($_auto = false) {
        $lock = self::lockFile('control.lock');
        $info = self::deamon_info();
        if ($info['launchable'] !== 'ok') throw new RuntimeException($info['launchable_message']);
        if ($info['state'] === 'ok') return true;
        self::stopLocked();
        if (self::control([self::daemonScript(), 'start'], self::cloudConfig())) {
            for ($i=0; $i<40; ++$i) {
                usleep(100000);
                if (!empty(self::daemonStatus()['fresh'])) return true;
            }
        }
        throw new RuntimeException('Échec du démarrage du démon Tonies');
    }

    public static function deamon_stop() {
        $lock = self::lockFile('control.lock');
        if (is_file(self::runtime('daemon.lock'))) self::stopLocked();
        return true;
    }

    private static function configChanged() {
        self::deamon_stop();
        $lock = self::lockFile('apply.lock');
        @unlink(self::runtime('inventory.json'));
    }
    public static function postConfig_email($_value) { self::configChanged(); }
    public static function postConfig_password($_value) { self::configChanged(); }
    public static function postConfig_mode($_value) { self::configChanged(); }
    public static function postConfig_active($_value) {
        if ((string)$_value !== '1') self::configChanged();
    }

    // Appelé uniquement par core/php/realtime.php. Le code 3 invalide le processus.
    public static function receiveDaemon($signature, $body) {
        if (PHP_SAPI !== 'cli') return 3;
        $lock = self::lockFile('apply.lock');
        $status = self::daemonStatus();
        if (!self::enabled() || empty($status['fresh']) || $status['pid'] !== posix_getppid()) return 3;
        $cfg = self::cloudConfig();
        if ($cfg['mode'] !== 'cloud' || !$cfg['email'] || $cfg['password']===''
            || !hash_equals(hash_hmac('sha256', $body, $cfg['email']."\0".$cfg['password']), $signature)) return 3;
        $event = json_decode($body, true, 6, JSON_THROW_ON_ERROR);
        if (!is_int($event['at'] ?? null) || abs(time()-$event['at']) > 30) return 1;
        if (($event['ping'] ?? false) === true) return 0;
        return self::applyPacket($event);
    }
}
