import sys
import unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"tools"))
from borme_review_csv import convert

def candidate(n=12345,name="Empresa de prueba SL",town="Guía de Isora"):
    return {"referencia":f"BORME-A-2026-10-38:{n}","denominacion":name,"municipio":town,"domicilio_social":"Calle de prueba 1","fuente":"https://www.boe.es/diario_borme/txt.php?id=BORME-A-2026-10-38"}

class ReviewTests(unittest.TestCase):
    def test_only_approved(self):
        a,b=candidate(),candidate(12346,"Otra SL")
        rows=convert([a,b],{a["referencia"]})
        self.assertEqual(len(rows),1)
        self.assertIn("no confirmado",rows[0][-1])
    def test_missing_reference(self):
        with self.assertRaises(ValueError):
            convert([],{candidate()["referencia"]})
    def test_duplicate_name(self):
        a,b=candidate(),candidate(12346)
        with self.assertRaises(ValueError):
            convert([a,b],{a["referencia"],b["referencia"]})
    def test_bad_source(self):
        a=candidate()
        a["fuente"]="https://example.org"
        with self.assertRaises(ValueError):
            convert([a],{a["referencia"]})
    def test_formula(self):
        a=candidate(name="=1+1")
        with self.assertRaises(ValueError):
            convert([a],{a["referencia"]})
    def test_municipality_normalization(self):
        a=candidate(town="GUIA DE ISORA")
        self.assertEqual(convert([a],{a["referencia"]})[0][1],"Guía de Isora")
    def test_repeated_reference(self):
        a=candidate()
        self.assertEqual(len(convert([a,a],{a["referencia"]})),1)
if __name__=="__main__":
    unittest.main()
