#!/usr/bin/env python3
"""BORME candidate discovery. Read-only; outputs JSONL for manual validation."""
import argparse, datetime as dt, json, re, time, subprocess, sqlite3, os, tempfile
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
    blocks = re.split(r"\b(\d{4,8})\s*[-–]\s*(?=.{2,220}?\s*\(R\.\s*M\.)", plain)
    for i in range(1, len(blocks)-1, 2):
        number, body = blocks[i:i+2]
        name = re.match(r"(.{2,220}?)\s*\(R\.\s*M\.", body, re.I)
        if not name:
            continue
        if re.search(r"\b(?:Disolución|Extinción)\.",body,re.I):
            continue
        address = re.search(r"(?:Cambio de domicilio social\.|Domicilio:)\s*(.{1,350}?)\s*\(("+"|".join(MUNICIPIOS)+r")\)", body, re.I)
        if not address:
            continue
        yield {"denominacion":name.group(1).strip(), "domicilio_social":address.group(1).strip(), "municipio":address.group(2).upper(), "publicacion":day, "referencia":ident+":"+number, "fuente":source or BASE+"/diario_borme/txt.php?id="+ident, "estado":"pendiente_revision", "centro_trabajo_confirmado":False, "actividad_actual_confirmada":False, "acto":"cambio_domicilio" if re.search(r"Cambio de domicilio social\.",body,re.I) else "domicilio_publicado"}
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

def open_store(path):
    db = sqlite3.connect(path, timeout=30)
    db.execute("PRAGMA journal_mode=WAL")
    db.execute("PRAGMA foreign_keys=ON")
    db.executescript("""
      CREATE TABLE IF NOT EXISTS days (
        day TEXT PRIMARY KEY, completed_at TEXT NOT NULL, documents INTEGER NOT NULL
      );
      CREATE TABLE IF NOT EXISTS documents (
        reference TEXT PRIMARY KEY, day TEXT NOT NULL, source TEXT NOT NULL,
        completed_at TEXT NOT NULL, candidates INTEGER NOT NULL
      );
      CREATE TABLE IF NOT EXISTS candidates (
        reference TEXT PRIMARY KEY, document TEXT NOT NULL REFERENCES documents(reference),
        day TEXT NOT NULL, payload TEXT NOT NULL
      );
      CREATE INDEX IF NOT EXISTS candidate_day ON candidates(day);
    """)
    return db

def stamp():
    return dt.datetime.now(dt.timezone.utc).isoformat()

def scan_day(db, day, refresh=False):
    key = day.isoformat()
    if not refresh and db.execute("SELECT 1 FROM days WHERE day=?", (key,)).fetchone():
        return "cached"
    # A missing sumario is not marked complete: it may be published later.
    try:
        payload = json.loads(get(BASE+"/datosabiertos/api/borme/sumario/"+day.strftime("%Y%m%d"),"application/json"))
    except HTTPError as e:
        if e.code != 404:
            raise
        return "missing"
    if not isinstance(payload, dict) or not isinstance(payload.get("data"), dict):
        raise ValueError("Unexpected BORME sumario structure")
    documents = sorted(set(ids(payload)))
    for ident in documents:
        if not refresh and db.execute("SELECT 1 FROM documents WHERE reference=?", (ident,)).fetchone():
            continue
        time.sleep(1)
        document, source, is_text = read_document(ident, day)
        rows = list(extract(document, ident, key, source, is_text))
        # A document without recognizable entry markers is not a successful parse.
        if not re.search(r"\b\d{4,8}\s*[-–]", document) or not re.search(r"\(R\.\s*M\.",document,re.I):
            raise ValueError("Unrecognized BORME document: "+ident)
        with db:
            db.execute("INSERT INTO documents VALUES(?,?,?,?,?) ON CONFLICT(reference) DO UPDATE SET day=excluded.day,source=excluded.source,completed_at=excluded.completed_at,candidates=excluded.candidates",
                       (ident,key,source,stamp(),len(rows)))
            db.execute("DELETE FROM candidates WHERE document=?", (ident,))
            for row in rows:
                db.execute("INSERT INTO candidates VALUES(?,?,?,?) ON CONFLICT(reference) DO UPDATE SET document=excluded.document,day=excluded.day,payload=excluded.payload",
                           (row["referencia"],ident,key,json.dumps(row,ensure_ascii=False)))
    with db:
        db.execute("INSERT INTO days VALUES(?,?,?) ON CONFLICT(day) DO UPDATE SET completed_at=excluded.completed_at,documents=excluded.documents",
                   (key,stamp(),len(documents)))
    return "processed"

def export_candidates(db, since, until, target):
    # Atomic publication of the export; do not overwrite an existing review file.
    if target.exists():
        raise FileExistsError(target)
    fd, tmp = tempfile.mkstemp(prefix=".borme-", dir=target.parent)
    try:
        with os.fdopen(fd,"w",encoding="utf-8") as out:
            for (row,) in db.execute("SELECT payload FROM candidates WHERE day BETWEEN ? AND ? ORDER BY day,reference",
                                      (since.isoformat(),until.isoformat())):
                out.write(row+"\n")
        os.link(tmp,target)
    finally:
        os.unlink(tmp)

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--desde", required=True, type=dt.date.fromisoformat)
    p.add_argument("--hasta", required=True, type=dt.date.fromisoformat)
    p.add_argument("--salida", required=True, type=Path)
    p.add_argument("--base-datos", type=Path, required=True, help="Persistent SQLite database outside the public web root")
    p.add_argument("--reprocesar", action="store_true", help="Explicitly refresh previously processed publications")
    a = p.parse_args()
    if not dt.date(2009,1,1) <= a.desde <= a.hasta <= dt.date.today():
        p.error("Intervalo no válido")
    if (a.hasta-a.desde).days > 30:
        p.error("Máximo 31 días por ejecución")
    if a.salida.exists():
        p.error("El archivo de salida ya existe; elija otro nombre")
    db = open_store(a.base_datos)
    try:
        day = a.desde
        while day <= a.hasta:
            result = scan_day(db,day,a.reprocesar)
            print(day,result,flush=True)
            day += dt.timedelta(days=1)
            if result != "cached":
                time.sleep(1)
        export_candidates(db,a.desde,a.hasta,a.salida)
    finally:
        db.close()

if __name__ == "__main__":
    main()
