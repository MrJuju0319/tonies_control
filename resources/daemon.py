"""Gestion du processus sous Linux. Aucun identifiant dans les fichiers de suivi."""
import fcntl
import json
import os
from pathlib import Path
import pwd
import resource
import select
import signal
import sys
import tempfile
import time

SCRIPT = Path(__file__).resolve()


def start_ticks(pid):
    return int(Path(f'/proc/{pid}/stat').read_text().rsplit(')', 1)[1].split()[19])


def owns_process(status, uid):
    pid = status['pid']
    if type(pid) is not int or pid <= 1:
        return False
    proc = Path('/proc') / str(pid)
    args = (proc / 'cmdline').read_bytes().split(b'\0')
    return (args == [b'/usr/bin/python3', b'-B', os.fsencode(SCRIPT), b'start', b'']
            and proc.stat().st_uid == uid and start_ticks(pid) == status['start'])


def stop(folder, uid):
    with (folder / 'daemon.lock').open('a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            return
        except BlockingIOError:
            pass
        status = json.loads((folder / 'daemon.json').read_bytes())
        pid = status['pid']
        # Le descripteur reste attaché au même processus, même si le PID est recyclé.
        try:
            fd = os.pidfd_open(pid)
        except ProcessLookupError:
            return
        try:
            if not owns_process(status, uid):
                raise ValueError()
            poller = select.poll()
            poller.register(fd, select.POLLIN)
            for sig, timeout in ((signal.SIGTERM, 3000), (signal.SIGKILL, 1000)):
                signal.pidfd_send_signal(fd, sig)
                if poller.poll(timeout):
                    return
            raise TimeoutError()
        except ProcessLookupError:
            return
        finally:
            os.close(fd)


class Status:
    def __init__(self, folder):
        self.folder = folder
        self.pid = os.getpid()
        self.start = start_ticks(self.pid)
        self.last = 0

    def write(self, phase, boxes=(), force=False):
        now = time.monotonic()
        if not force and now - self.last < 5:
            return
        data = dict(pid=self.pid, start=self.start, heartbeat=int(time.time()),
                    phase=phase, boxes=sorted(boxes))
        with tempfile.NamedTemporaryFile(dir=self.folder, delete=False) as tmp:
            tmp.write(json.dumps(data).encode())
        os.replace(tmp.name, self.folder / 'daemon.json')
        self.last = now


def main():
    uid = pwd.getpwnam('www-data').pw_uid
    if os.getuid() != uid or os.geteuid() != uid or len(sys.argv) != 2:
        raise PermissionError()
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    os.umask(0o077)
    cfg = json.loads(sys.stdin.buffer.read(16385))
    folder = Path(cfg['cache_dir'])
    if not folder.is_absolute() or folder.stat().st_uid != uid:
        raise ValueError()
    if sys.argv[1] == 'stop':
        return stop(folder, uid)
    if sys.argv[1] != 'start' or cfg['mode'] != 'cloud' or not cfg['email'] or not cfg['password']:
        raise ValueError()
    # Les tubes et verrous de Jeedom ne doivent pas rester ouverts dans le fils.
    sys.stdin.close()
    os.open(os.devnull, os.O_RDONLY)
    os.closerange(3, os.sysconf('SC_OPEN_MAX'))
    import realtime
    with (folder / 'daemon.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if os.fork():
            return
        os.setsid()
        os.chdir('/')
        status = Status(folder)
        try:
            status.write('starting', force=True)
            realtime.run(cfg, status)
        finally:
            (folder / 'daemon.json').unlink(missing_ok=True)


if __name__ == '__main__':
    try:
        main()
    except Exception:
        sys.exit(1)
