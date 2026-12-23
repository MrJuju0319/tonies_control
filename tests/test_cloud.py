import unittest
from unittest.mock import patch,MagicMock
from resources.cloud import command,collect,summary,identity

class CloudTest(unittest.TestCase):
    def test_reserved(self):
        for mode in ('local','teddycloud','other'):
            with self.assertRaises(ValueError):collect({'mode':mode})
    def test_guard(self):
        with self.assertRaises(ValueError):collect({'mode':'cloud','action':'pause'})
    def test_ranges(self):
        for value in (14,-1,True,'3'):
            with self.assertRaises(ValueError):command('level',value)
        self.assertEqual(command('timer',5)[1]['duration'],300)
    def test_isolation(self):
        self.assertNotEqual(identity('a','box','1'),identity('b','box','1'))
    def test_unknown(self):
        self.assertNotIn('percent',summary('metrics/battery',{'percent':None}))
    @patch('resources.cloud.mqtt.Client')
    @patch('resources.cloud.requests.Session')
    def test_mqtt_down(self,s,m):
        for stage in ("connect","tls_set"):
            self.check_failure(s,m,stage)

    def check_failure(self,s,m,stage):
        http=s.return_value
        http.post.return_value.status_code=200
        http.post.return_value.json.return_value={'access_token':'fixture'}
        http.get.return_value.status_code=200
        http.get.return_value.json.side_effect=[{'id':1},[{'id':1}],[{'macAddress':'ABCDEF123456','generation':'tng'}],[{'id':2}]]
        getattr(m.return_value,stage).side_effect=ConnectionError()
        r=collect(dict(mode='cloud',email='fixture',password='fixture'))
        self.assertTrue(r['partial']);self.assertEqual(len(r['items']),2)
        self.assertFalse(r['items'][0]['values']['received'])
        m.return_value.publish.assert_not_called()