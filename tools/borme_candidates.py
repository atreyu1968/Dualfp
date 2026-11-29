#!/usr/bin/env python3
"""BORME candidate discovery. Read-only; outputs JSONL for manual validation."""
import argparse, datetime as dt, json, re, time, subprocess
from urllib.request import Request, urlopen
from urllib.error import HTTPError
from urllib.parse import urlparse
from html.parser import HTMLParser
from pathlib import Path

MUNICIPIOS = ("ARONA", "ADEJE", "GUIA DE ISORA", "GUÍA DE ISORA", "SANTIAGO DEL TEIDE")
BASE = "https://www.boe.es"
class TextParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.parts = []
    def handle_data(self, data):
        self.parts.append(data)
def get(url, accept, binary=False):
    p = urlparse(url)
    if p.scheme != "https" or p.hostname not in ("www.boe.es", "boe.es"):
        raise ValueError("Unexpected source")
    with urlopen(Request(url, headers={"Accept": accept, "User-Agent": "DualFP-BORME/0.1"}), timeout=30) as r:
        if urlparse(r.geturl()).hostname not in ("www.boe.es", "boe.es"):
            raise ValueError("Unexpected redirect")
        b = r.read(12_000_001)
        if len(b) > 12_000_000:
            raise ValueError("Response too large")
        return b if binary else b.decode("utf-8")
def ids(obj):
    if isinstance(obj, dict):
        for v in obj.values():
            yield from ids(v)
    elif isinstance(obj, list):
        for v in obj:
            yield from ids(v)
    elif isinstance(obj, str):
        yield from re.findall(r"BORME-A-\d{4}-\d+-38\b", obj)
def extract(html, ident, day, source=None, is_text=False):
    if is_text:
        plain = html
    else:
        parser = TextParser()
        parser.feed(html)
        plain = " ".join(parser.parts)
    plain = re.sub(r"\s+", " ", plain)
    blocks = re.split(r"\b(\d{4,8})\s*[-–]\s*", plain)
    for i in range(1, len(blocks)-1, 2):
        number, body = blocks[i:i+2]
        name = re.match(r"(.{2,220}?)\s*\(R\.M\.", body, re.I)
        if not name:
            continue
        address = re.search(r"(?:Cambio de domicilio social\.|Domicilio:)\s*(.{1,350}?)\s*\(("+"|".join(MUNICIPIOS)+r")\)", body, re.I)
        if not address:
            continue
        yield {"denominacion":name.group(1).strip(), "domicilio_social":address.group(1).strip(), "municipio":address.group(2).upper(), "publicacion":day, "referencia":ident+":"+number, "fuente":source or BASE+"/diario_borme/txt.php?id="+ident, "estado":"pendiente_revision", "centro_trabajo_confirmado":False}
def pdf_text(ident, day):
    url = BASE + "/borme/dias/" + day.strftime("%Y/%m/%d") + "/pdfs/" + ident + ".pdf"
    raw = get(url, "application/pdf", binary=True)
    if not raw.startswith(b"%PDF-"):
        raise ValueError("Invalid PDF")
    result = subprocess.run(["pdftotext", "-enc", "UTF-8", "-", "-"], input=raw,
                            capture_output=True, timeout=45, check=True)
    return result.stdout.decode("utf-8"), url

def read_document(ident, day):
    url = BASE + "/diario_borme/txt.php?id=" + ident
    try:
        html = get(url, "text/html")
        if re.search(r"\d{4,8}\s*[-–]", html) and "R.M." in html:
            return html, url, False
    except HTTPError as e:
        if e.code not in (404, 406):
            raise
    text, url = pdf_text(ident, day)
    return text, url, True

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--desde", required=True, type=dt.date.fromisoformat)
    p.add_argument("--hasta", required=True, type=dt.date.fromisoformat)
    p.add_argument("--salida", required=True, type=Path)
    a = p.parse_args()
    if not dt.date(2009,1,1) <= a.desde <= a.hasta <= dt.date.today():
        p.error("Intervalo no válido")
    if (a.hasta-a.desde).days > 30:
        p.error("Máximo 31 días por ejecución")
    day = a.desde
    seen = set()
    with a.salida.open("x", encoding="utf-8") as out:
        while day <= a.hasta:
            try:
                payload = json.loads(get(BASE+"/datosabiertos/api/borme/sumario/"+day.strftime("%Y%m%d"),"application/json"))
            except HTTPError as e:
                if e.code != 404:
                    raise
                print("Sin sumario (404):",day)
                day += dt.timedelta(days=1)
                time.sleep(1)
                continue
            for ident in sorted(set(ids(payload))):
                time.sleep(1)
                document, source, is_text = read_document(ident, day)
                for row in extract(document, ident, day.isoformat(), source, is_text):
                    if row["referencia"] not in seen:
                        seen.add(row["referencia"])
                        out.write(json.dumps(row,ensure_ascii=False)+"\n")
            day += dt.timedelta(days=1)
            time.sleep(1)
if __name__ == "__main__":
    main()
