"""Charge le vrai code PHP dans une arborescence Jeedom factice et sans réseau."""
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


class PluginTests(unittest.TestCase):
    def test_php(self):
        tests = Path(__file__).resolve().parent
        with tempfile.TemporaryDirectory(dir=tests) as tmp:
            root = Path(tmp)
            plugin = root/'plugins/tonies_control'
            (root/'core/php').mkdir(parents=True)
            (root/'core/php/core.inc.php').touch()
            shutil.copytree(tests.parent/'core/class', plugin/'core/class')
            (plugin/'resources').mkdir()
            (plugin/'resources/cloud.py').write_text("""
import json, sys
from pathlib import Path
request = json.load(sys.stdin)
assert request['mode'] == 'cloud'
base = Path(request['cache_dir'])
assert not request['action'] or request['allow']
print((base/'response.json').read_text())
""")
            result = subprocess.run(['/usr/bin/php', '-d', 'allow_url_fopen=0', '-d',
                                     'error_reporting=-1', str(tests/'plugin.php'), tmp],
                                    capture_output=True, timeout=15, text=True)
            self.assertEqual(result.returncode, 0, result.stderr + result.stdout)
            self.assertEqual(result.stderr, '')
            self.assertEqual(result.stdout.strip(), 'OK')
