"""Opt-in live validation; does not write to the DualFP directory."""
import datetime as dt
import os
import sys
import unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"tools"))
import borme_candidates as b

@unittest.skipUnless(os.environ.get("BORME_LIVE_TEST")=="1","Explicit live test only")
class LiveTest(unittest.TestCase):
    def test_pdf(self):
        day=dt.date(2025,8,22)
        ident="BORME-A-2025-159-38"
        text,source=b.pdf_text(ident,day)
        rows=list(b.extract(text,ident,day.isoformat(),source,True))
        self.assertTrue(any(r["denominacion"]=="MANTRA FOODS SL" and r["municipio"]=="ADEJE" for r in rows))
        self.assertTrue(all(not r["centro_trabajo_confirmado"] for r in rows))
    def test_html(self):
        ident="BORME-A-2026-190-38"
        url=b.BASE+"/diario_borme/txt.php?id="+ident
        rows=list(b.extract(b.get(url,"text/html"),ident,"2026-10-01",url))
        self.assertTrue(any(r["denominacion"]=="COTTAGE HOUSE RESTAURACION SL" and r["municipio"]=="ARONA" for r in rows))

if __name__=="__main__":
    unittest.main()
