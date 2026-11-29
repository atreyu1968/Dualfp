import datetime as dt
import importlib.util
import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/"tools"))
spec=importlib.util.spec_from_file_location("borme_worker",ROOT/"ubuntu/borme-worker.py")
w=importlib.util.module_from_spec(spec)
spec.loader.exec_module(w)

class WorkerTest(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        self.request=self.root/"borme-run-request.json"
        self.flag=self.root/"borme-enabled"
        self.today=dt.datetime.now(w.ZoneInfo("Atlantic/Canary")).date()
        w.status(self.root/"borme-daily.json",{"day":self.today.isoformat()})

    def run_worker(self, scan):
        with patch.object(sys,"argv",["worker",str(self.root)]), patch.object(w.b,"scan_day",side_effect=scan) as mocked:
            self.assertEqual(w.main(),0)
            return mocked.call_count

    def test_initialization_is_idempotent(self):
        path=self.root/"borme.sqlite"
        with w.b.open_store(path) as db:
            db.execute("INSERT INTO days VALUES (?,?,?)",("2025-01-02","test",0))
        with w.b.open_store(path) as db:
            self.assertEqual(db.execute("SELECT COUNT(*) FROM days").fetchone()[0],1)
        self.assertFalse(self.flag.exists())

    def test_disabled_keeps_request(self):
        w.status(self.request,{"requested":"test"})
        self.assertEqual(self.run_worker(lambda *a:"cached"),0)
        self.assertTrue(self.request.exists())

    def test_manual_request_and_no_repeated_download(self):
        self.flag.touch()
        w.status(self.request,{"requested":"test"})
        self.assertEqual(self.run_worker(lambda *a:"cached"),8)
        self.assertFalse(self.request.exists())
        self.assertEqual(self.run_worker(lambda *a:"cached"),0)

    def test_request_during_scan_remains_queued(self):
        self.flag.touch()
        w.status(self.request,{"requested":"first"})
        def scan(*args):
            w.status(self.request,{"requested":"second"})
            return "cached"
        self.assertEqual(self.run_worker(scan),8)
        self.assertEqual(json.loads(self.request.read_text())["requested"],"second")
        self.assertEqual(self.run_worker(lambda *a:"cached"),8)
        self.assertFalse(self.request.exists())

if __name__=="__main__":
    unittest.main()
