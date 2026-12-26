import fcntl
import hmac
import json
import os
from pathlib import Path
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import Mock, patch

from resources import cloud, daemon, realtime

MAC = 'ABCDEF123456'
BOX = cloud.identity('owner', 'box', MAC)
CFG = dict(mode='cloud', email='fixture@example.invalid', password='private-fixture')
DEVICES = {MAC: {'id': BOX, 'type': 'box', 'values': {}}}


def packet(topic='volume/state', data=None, retain=False, dup=False):
    return SimpleNamespace(topic='external/toniebox/'+MAC+'/'+topic,
                           payload=json.dumps({'level': 6} if data is None else data).encode(),
                           retain=retain, dup=dup)


class StreamTests(unittest.TestCase):
    def setUp(self):
        self.status = Mock()
        self.stream = realtime.Stream(CFG, self.status, 'owner', DEVICES)

    def test_paho_installed_no_socket(self):
        # Exerce le vrai constructeur, TLS, les options v5 et le format des abonnements.
        client = cloud.mqtt_client('owner', 'fixture')
        self.assertEqual(client._protocol, cloud.mqtt.MQTTv5)
        self.assertEqual(client._transport, 'websockets')
        self.assertEqual(client._websocket_path, '/')
        self.assertIsNotNone(client._ssl_context)
        self.assertEqual(client.subscribe(cloud.subscriptions(DEVICES))[0],
                         cloud.mqtt.MQTT_ERR_NO_CONN)

    def test_suback_and_refusals(self):
        client = Mock()
        client.subscribe.return_value = (0, 7)
        with self.assertRaises(ConnectionError):
            self.stream.connected(client, None, {}, 135, None)
        self.stream.connected(client, None, {}, SimpleNamespace(value=0), None)
        client.subscribe.assert_called_once_with(cloud.subscriptions(DEVICES))
        for mid, codes in [(7, []), (23, [1]*len(cloud.TOPICS)), (7, [128]*len(cloud.TOPICS))]:
            with self.assertRaises(ConnectionError):
                self.stream.subscribed(client, None, mid, codes, None)
        self.assertFalse(self.stream.ready)
        self.stream.subscribed(client, None, 7, [SimpleNamespace(value=1)]*len(cloud.TOPICS), None)
        self.assertTrue(self.stream.ready)
        client.publish.assert_not_called()

    @patch.object(realtime, 'deliver')
    def test_filter_and_order(self, send):
        for p in (packet('app-control/volume'), packet('volume/state', []),
                  packet(data={'level': 14}), packet(data={'level': True}),
                  packet('metrics/battery', {'percent': float('nan')}),
                  packet('playback/state', {'tonie': {'id': 'bad'}}),
                  packet('metrics/battery', {'onlineState': 'online'})):
            self.stream.message(None, None, p)
        for topic in ('external/toniebox/000000000000/volume/state', 'other/box/'+MAC+'/volume/state',
                      'external/toniebox/'+MAC+'/volume/state/more'):
            p = packet()
            p.topic = topic
            self.stream.message(None, None, p)
        for payload in (b'{', b'\xff', b'['*2000, b' '*65537):
            p = packet()
            p.payload = payload
            self.stream.message(None, None, p)
        send.assert_not_called()
        for p in (packet(retain=True), packet(dup=True), packet(), packet(retain=True)):
            self.stream.message(None, None, p)
        events = [c.args[1] for c in send.call_args_list]
        self.assertEqual([x['direct'] for x in events], [False, False, True])
        self.assertEqual(events[0]['box'], BOX)
        self.assertEqual(events[0]['account'], cloud.identity('owner', 'account', ''))
        self.assertNotIn(MAC, json.dumps(events))
        self.assertFalse(self.stream.seen)
        self.assertFalse(events[-1]['covered'])

    @patch.object(realtime, 'deliver')
    def test_reconnect(self, send):
        self.stream.message(None, None, packet(data={'level': 6, 'timestamp': 20}))
        stream = realtime.Stream(CFG, self.status, 'owner', DEVICES, self.stream.history)
        for stamp in (None, 19, 20, 21):
            stream.message(None, None, packet(data={'level': 2, 'timestamp': stamp}, retain=True))
        self.assertEqual(send.call_count, 2)

    @patch.object(realtime, 'deliver')
    @patch.object(realtime.time, 'monotonic')
    def test_silent_fallback(self, clock, send):
        clock.return_value = 10
        self.stream.message(None, None, packet('online-state', {'onlineState':'offline'}, True))
        self.assertFalse(self.stream.seen)
        self.stream.message(None, None, packet('metrics/battery', {'percent':0}, True))
        self.assertTrue(send.call_args.args[1]['covered'])
        self.assertEqual(self.stream.seen, {BOX})
        clock.return_value = 611
        self.stream.message(None, None, packet())
        self.assertFalse(self.stream.seen)

    @patch.object(realtime, 'deliver', return_value=False)
    def test_reconnect_old_offline(self, send):
        send.return_value = None
        self.stream.message(None,None,packet('online-state', {'onlineState':'connected'}, False))
        stream = realtime.Stream(CFG, self.status, 'owner', DEVICES, self.stream.history)
        stream.message(None,None,packet('online-state', {'onlineState':'offline'}, True))
        self.assertEqual(send.call_count,1)

    @patch.object(realtime, 'deliver', return_value=False)
    def test_unknown_not_covered(self, send):
        self.stream.message(None, None, packet())
        self.assertFalse(self.stream.seen)

    @patch.object(realtime.subprocess, 'run')
    def test_private_cli(self, run):
        run.return_value.returncode = 0
        realtime.deliver(CFG, {'ping': True})
        args, kwargs = run.call_args
        self.assertEqual(args, (['/usr/bin/php', realtime.BRIDGE],))
        self.assertNotIn(CFG['password'], repr(run.call_args))
        self.assertNotIn(CFG['email'], repr(run.call_args))
        signature, body = kwargs['input'].split(b'\n')
        key = (CFG['email']+'\0'+CFG['password']).encode()
        self.assertEqual(signature.decode(), hmac.new(key, body, 'sha256').hexdigest())
        self.assertTrue(json.loads(body)['ping'])
        run.return_value.returncode = 3
        with self.assertRaises(realtime.StopDaemon):
            realtime.deliver(CFG, {'ping': True})
        run.return_value.returncode = 1
        with self.assertRaises(RuntimeError):
            realtime.deliver(CFG, {'ping': True})

    @patch.object(cloud, 'mqtt_client')
    def test_listener_disconnect(self, factory):
        client = factory.return_value
        client.loop.return_value = 7
        with self.assertRaises(ConnectionError):
            self.stream.listen('owner', 'fixture', float('inf'), Mock())
        client.connect.assert_called_once_with('ici.tonie.cloud', 443, 60)
        client.disconnect.assert_called_once()
        client.publish.assert_not_called()

    def test_expiry(self):
        session = Mock()
        session.post.return_value.status_code = 200
        session.post.return_value.json.return_value = {'access_token': 'fixture', 'expires_in': 100}
        with patch.object(cloud.time, 'monotonic', return_value=10):
            self.assertEqual(cloud.login(session, CFG), ('fixture', 90))

    @patch.object(realtime.signal, 'signal')
    @patch.object(realtime, 'deliver')
    @patch.object(cloud, 'inventory', return_value=('owner', DEVICES))
    @patch.object(cloud, 'login')
    @patch.object(realtime.Stream, 'listen')
    def test_backoff_and_renew(self, listen, login, inventory, send, signals):
        login.side_effect = [OSError(), OSError(), ('token1', 90), ('token2', 1500)]
        listen.side_effect = [None, realtime.StopDaemon()]
        now = [0]
        with patch.object(realtime.time, 'monotonic', side_effect=lambda: now[0]), \
             patch.object(realtime.time, 'sleep', side_effect=lambda s: now.__setitem__(0, now[0]+s)), \
             patch.object(realtime.random, 'uniform', side_effect=lambda a, b: b):
            realtime.run(CFG, self.status)
        self.assertEqual(now[0], 3)
        self.assertEqual(login.call_count, 4)
        self.assertEqual([c.args[1:3] for c in listen.call_args_list], [('token1', 90), ('token2', 1500)])

    @patch.object(cloud, 'build_library', return_value={'creative': {}})
    @patch.object(cloud, 'snapshot')
    @patch.object(cloud, 'inventory')
    @patch.object(cloud, 'login', return_value=('token', 90))
    def test_selective_fallback(self, login, inventory, snapshot, library):
        other = {'id': 'b'*64, 'values': {}}
        inventory.return_value = ('owner', dict(DEVICES, AAAAAAAAAAAA=other), [{'type':'creative'}], False, {})
        out = cloud.collect(dict(CFG, skip_mqtt=[BOX]))
        self.assertEqual(snapshot.call_args.args[2], {'AAAAAAAAAAAA': other})
        self.assertNotIn('received', out['items'][0]['values'])
        self.assertEqual(len(out['items']), 3)
        snapshot.reset_mock()
        out = cloud.collect(dict(CFG, skip_mqtt=[BOX, 'b'*64]))
        snapshot.assert_not_called()
        self.assertEqual(out['library'], {'creative': {}})


class LifecycleTests(unittest.TestCase):
    def test_heartbeat_contains_no_credentials(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            status = daemon.Status(folder)
            status.write('connected', [BOX], force=True)
            data = json.loads((folder/'daemon.json').read_bytes())
            self.assertEqual(set(data), {'pid', 'start', 'phase', 'heartbeat', 'boxes'})
            self.assertFalse(daemon.owns_process(data, os.getuid()))
            self.assertFalse(daemon.owns_process({'pid': 1}, os.getuid()))

    @patch.object(daemon.signal, 'pidfd_send_signal')
    @patch.object(daemon.os, 'pidfd_open')
    def test_unlocked_and_recycled_pid(self, pidfd, send):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            daemon.stop(folder, 33)
            pidfd.assert_not_called()
            with (folder/'daemon.lock').open() as lock:
                fcntl.flock(lock, fcntl.LOCK_EX)
                pidfd.return_value = os.dup(lock.fileno())
                (folder/'daemon.json').write_text('{"pid":42,"start":1}')
                with patch.object(daemon, 'owns_process', return_value=False), self.assertRaises(ValueError):
                    daemon.stop(folder, 33)
            send.assert_not_called()