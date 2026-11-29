#!/usr/bin/env python3
"""Convert explicitly approved BORME references to DualFP import CSV."""
import argparse, csv, json, re, unicodedata
from pathlib import Path
from urllib.parse import urlparse

HEADERS = ["Razón social","Localidad","Domicilio","Tipo","Fuente principal","Observación de ubicación"]
TOWNS = {"arona":"Arona","adeje":"Adeje","guia de isora":"Guía de Isora","santiago del teide":"Santiago del Teide"}
def norm(s):
    return " ".join("".join(c for c in unicodedata.normalize("NFKD",s.casefold()) if not unicodedata.combining(c)).split())
def safe(s, limit):
    if not isinstance(s,str) or not s.strip() or len(s.encode("utf-8"))>limit or any(ord(c)<32 for c in s) or s.lstrip().startswith(("=","+","-","@")):
        raise ValueError("Invalid candidate field")
    return s.strip()
def convert(rows, approved):
    selected = {}
    seen = set()
    for r in rows:
        ref = r["referencia"]
        if ref not in approved:
            continue
        if not re.fullmatch(r"BORME-A-\d{4}-\d+-38:\d{4,8}",ref):
            raise ValueError("Invalid BORME reference")
        ident = ref.split(":")[0]
        url = "https://www.boe.es/diario_borme/txt.php?id="+ident
        pdf_pattern = r"https://www\.boe\.es/borme/dias/\d{4}/\d{2}/\d{2}/pdfs/"+re.escape(ident)+r"\.pdf"
        if r["fuente"] != url and not re.fullmatch(pdf_pattern,r["fuente"]):
            raise ValueError("Unexpected source")
        url = r["fuente"]
        name = safe(r["denominacion"],500)
        town = TOWNS[norm(r["municipio"])]
        address = safe(r["domicilio_social"],500)
        value = (name,town,address,"Empresa",url,"Domicilio social publicado; centro de trabajo no confirmado. "+ref)
        if ref in selected and selected[ref]!=value:
            raise ValueError("Conflicting reference")
        selected[ref]=value
    if set(selected)!=approved:
        raise ValueError("Some approved references are missing")
    result=[]
    for value in selected.values():
        key=(norm(value[0]),norm(value[1]))
        if key in seen:
            raise ValueError("Repeated legal name and town: resolve manually before importing")
        seen.add(key)
        result.append(value)
    if not 1<=len(result)<=2000:
        raise ValueError("Select 1–2000 candidates")
    return result
def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--candidatos",type=Path,required=True)
    p.add_argument("--aprobados",type=Path,required=True,help="One reviewed reference per line")
    p.add_argument("--salida",type=Path,required=True)
    a=p.parse_args()
    approved=set(a.aprobados.read_text(encoding="utf-8").split())
    with a.candidatos.open(encoding="utf-8") as f:
        rows=convert((json.loads(line) for line in f if line.strip()),approved)
    with a.salida.open("x",encoding="utf-8-sig",newline="") as f:
        w=csv.writer(f,delimiter=";")
        w.writerow(HEADERS)
        w.writerows(rows)
if __name__=="__main__":
    main()
