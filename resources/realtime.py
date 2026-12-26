"""Abonnement seul. Le réseau et les rappels Paho restent sur un seul thread."""
from datetime import datetime, timezone
import math
import hmac
import json
from pathlib import Path
import random
import signal
import subprocess
import time

if __package__:
    from . import cloud
else:
    import cloud

BRIDGE = str(Path(__file__).resolve().parents[1] / 'core/php/realtime.php')


class StopDaemon(BaseException):
    pass


def deliver(cfg, event):
    body = json.dumps(dict(event, at=int(time.time())), allow_nan=False).encode()
    key = (cfg['email'] + '\0' + cfg['password']).encode()
    signature = hmac.new(key, body, 'sha256').hexdigest().encode()
    result = subprocess.run(['/usr/bin/php', BRIDGE], input=signature+b'\n'+body,
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=12)
    if result.returncode == 3:
        raise StopDaemon()
    if result.returncode == 4:
        return False
    if result.returncode:
        raise RuntimeError()


def code(reason):
    # ReasonCodes de Paho 1.6.1 et ReasonCode de Paho 2.
    return getattr(reason, 'value', reason)


def source_time(packet):
    data = json.loads(packet.payload)
    raw = data.get('timestamp', data.get('ts'))
    if isinstance(raw, bool):
        return None
    try:
        stamp = float(raw)
    except (ValueError, TypeError, OverflowError):
        if isinstance(raw, str):
            try:
                dt = datetime.fromisoformat(raw.replace('Z', '+00:00'))
                return (dt if dt.tzinfo else dt.replace(tzinfo=timezone.utc)).timestamp()
            except (ValueError, OverflowError, OSError):
                pass
        return None
    if math.isfinite(stamp):
        return stamp / 1000 if stamp >= 1e12 else stamp


def covered(times, now):
    return len(times) == 2 and min(times.values()) > now - 600


class Stream:
    def __init__(self, cfg, status, user, devices, history=None):
        self.cfg, self.status, self.devices = cfg, status, devices
        self.account = cloud.identity(user, 'account', '')
        self.mid = None
        self.ready = False
        self.history = history if history is not None else {}
        self.receipts = {}
        self.phase = 'mqtt'

    @property
    def seen(self):
        now = time.monotonic()
        return {box for box, times in self.receipts.items()
                if covered(times, now)}

    def connected(self, client, userdata, flags, reason, properties=None):
        if code(reason) != 0:
            raise ConnectionError()
        rc, self.mid = client.subscribe(cloud.subscriptions(self.devices))
        if rc != 0:
            raise ConnectionError()

    def subscribed(self, client, userdata, mid, reasons, properties=None):
        if (mid != self.mid or len(reasons) != len(self.devices)*len(cloud.TOPICS)
                or any(code(reason) >= 128 for reason in reasons)):
            raise ConnectionError()
        self.ready = True
        self.status.write('connected', self.seen, force=True)

    def message(self, client, userdata, packet):
        parsed = cloud.parse_message(packet, self.devices)
        if not parsed:
            return
        mac, topic, values = parsed
        if topic == 'metrics/headphones':
            return  # Aucune commande Jeedom associée.
        key = self.account, mac, topic
        stamp = source_time(packet)
        previous, was_direct = self.history.get(key, (None, False))
        direct = not packet.retain and not packet.dup
        if previous is not None and stamp is not None:
            if stamp < previous or (stamp == previous and not direct):
                return
        elif was_direct and not direct:
            return

        box = self.devices[mac]['id']
        times = self.receipts.get(box, {}).copy()
        now = time.monotonic()
        for field in ('onlineState', 'percent'):
            if field in values:
                times[field] = now
        complete = covered(times, now)
        before = covered(self.receipts.get(box, {}), now)
        self.phase = 'bridge'
        accepted = deliver(self.cfg, dict(account=self.account, box=box, topic=topic,
                                          direct=direct, covered=complete, values=values))
        self.phase = 'mqtt'
        if accepted is False:
            return
        self.history[key] = (stamp if stamp is not None else previous), direct or was_direct
        self.receipts[box] = times
        if self.ready and before != complete:
            self.status.write('connected', self.seen, force=True)

    def listen(self, user, token, until, heartbeat):
        client = cloud.mqtt_client(user, token)
        client.on_connect = self.connected
        client.on_subscribe = self.subscribed
        client.on_message = self.message
        try:
            client.connect('ici.tonie.cloud', 443, 60)
            deadline = time.monotonic() + 15
            while time.monotonic() < until:
                if client.loop(timeout=0.5) != 0:
                    raise ConnectionError()
                if not self.ready and time.monotonic() >= deadline:
                    raise TimeoutError()
                heartbeat('connected' if self.ready else 'mqtt', self.seen)
        finally:
            client.disconnect()


def run(cfg, status):
    def terminate(*_):
        raise StopDaemon()

    signal.signal(signal.SIGTERM, terminate)
    signal.signal(signal.SIGINT, terminate)
    next_check = 0
    history = {}

    def heartbeat(phase, seen=()):
        nonlocal next_check
        status.write(phase, seen)
        if time.monotonic() >= next_check:
            deliver(cfg, {'ping': True})
            next_check = time.monotonic() + 30

    delay = 1
    try:
        while True:
            stream = None
            started = time.monotonic()
            phase = 'bridge'
            try:
                heartbeat(phase)
                phase = 'auth'
                status.write(phase, force=True)
                with cloud.requests.Session() as session:
                    token, renew = cloud.login(session, cfg)
                    phase = 'inventory'
                    status.write(phase, force=True)
                    user, devices, *_ = cloud.inventory(session, token)
                if not devices:
                    phase = 'empty'
                    raise ValueError()
                if time.monotonic() >= renew:
                    raise TimeoutError()
                stream = Stream(cfg, status, user, devices, history)
                status.write('mqtt', force=True)
                stream.listen(user, token, renew, heartbeat)
                delay = 1
                continue
            except Exception:
                if stream:
                    phase = stream.phase
                    if stream.ready and time.monotonic()-started > 60:
                        delay = 1
                phase = 'retry_'+phase
                status.write(phase, force=True)
            end = time.monotonic() + random.uniform(delay*0.8, delay)
            delay = min(120, delay*2)
            while time.monotonic() < end:
                status.write(phase)
                time.sleep(0.5)
    except StopDaemon:
        pass