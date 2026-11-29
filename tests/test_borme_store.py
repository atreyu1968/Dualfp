import datetime as dt
import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from urllib.error import HTTPError

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"tools"))
import borme_candidates as b

DAY=dt.date(2026,1,12)
ID="BORME-A-2026-7-38"
ID2="BORME-A-2026-8-38"
TEXT="12345 - EMPRESA FICTICIA SL (R.M. TENERIFE). Domicilio: CALLE PRUEBA 1 (ADEJE)."
SOURCE=b.BASE+"/diario_borme/txt.php?id="+ID

class StoreTest(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.path=Path(self.tmp.name)
        self.db=b.open_store(self.path/"test.sqlite")
        self.addCleanup(self.tmp.cleanup)
        self.addCleanup(self.db.close)
        self.sleep=patch.object(b.time,"sleep")
        self.sleep.start()
        self.addCleanup(self.sleep.stop)

    def test_persistence(self):
        with patch.object(b,"get",return_value=json.dumps({"data":{"id":ID}})) as get, patch.object(b,"read_document",return_value=(TEXT,SOURCE,True)) as read:
            self.assertEqual(b.scan_day(self.db,DAY),"processed")
            self.assertEqual(b.scan_day(self.db,DAY),"cached")
            self.assertEqual(get.call_count,1)
            self.assertEqual(read.call_count,1)
        other=b.open_store(self.path/"test.sqlite")
        try:
            self.assertEqual(other.execute("SELECT COUNT(*) FROM candidates").fetchone()[0],1)
            with patch.object(b,"get",side_effect=AssertionError("unexpected network")):
                self.assertEqual(b.scan_day(other,DAY),"cached")
        finally:
            other.close()

    def test_interruption(self):
        with patch.object(b,"get",return_value=json.dumps({"data":[ID,ID2]}).replace('"data": [','"data": {"items": [').replace(']}',']}}')):
            with patch.object(b,"read_document",side_effect=[(TEXT,SOURCE,True),RuntimeError("network interrupted")]):
                with self.assertRaises(RuntimeError):
                    b.scan_day(self.db,DAY)
            self.assertEqual(self.db.execute("SELECT COUNT(*) FROM days").fetchone()[0],0)
            self.assertEqual(self.db.execute("SELECT COUNT(*) FROM documents").fetchone()[0],1)
            with patch.object(b,"read_document",return_value=(TEXT,b.BASE+"/diario_borme/txt.php?id="+ID2,True)) as read:
                self.assertEqual(b.scan_day(self.db,DAY),"processed")
                read.assert_called_once_with(ID2,DAY)
        self.assertEqual(self.db.execute("SELECT COUNT(*) FROM candidates").fetchone()[0],2)

    def test_missing_day(self):
        with patch.object(b,"get",side_effect=HTTPError(SOURCE,404,"missing",{},None)):
            self.assertEqual(b.scan_day(self.db,DAY),"missing")
        self.assertEqual(self.db.execute("SELECT COUNT(*) FROM days").fetchone()[0],0)

    def test_invalid_document(self):
        with patch.object(b,"get",return_value=json.dumps({"data":{"id":ID}})),patch.object(b,"read_document",return_value=("unrecognized",SOURCE,True)):
            with self.assertRaises(ValueError):
                b.scan_day(self.db,DAY)
        self.assertEqual(self.db.execute("SELECT COUNT(*) FROM documents").fetchone()[0],0)
        self.assertEqual(self.db.execute("SELECT COUNT(*) FROM days").fetchone()[0],0)

    def test_export(self):
        with patch.object(b,"get",return_value=json.dumps({"data":{"id":ID}})),patch.object(b,"read_document",return_value=(TEXT,SOURCE,True)):
            b.scan_day(self.db,DAY)
        target=self.path/"candidates.jsonl"
        b.export_candidates(self.db,DAY,DAY,target)
        row=json.loads(target.read_text())
        self.assertEqual(row["municipio"],"ADEJE")
        self.assertFalse(row["centro_trabajo_confirmado"])
        with self.assertRaises(FileExistsError):
            b.export_candidates(self.db,DAY,DAY,target)

if __name__=="__main__":
    unittest.main()
