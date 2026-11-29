#!/usr/bin/env python3
"""Independent BORME worker; run as www-data, never writes the main DualFP JSON."""
import datetime as dt
import fcntl
import json
import os
import sys
import tempfile
from pathlib import Path
from zoneinfo import ZoneInfo
import borme_candidates as b

def status(path, state):
    fd,tmp=tempfile.mkstemp(prefix=".borme-status-",dir=path.parent)
    try:
        with os.fdopen(fd,"w",encoding="utf-8") as f:
            json.dump(state,f,ensure_ascii=False)
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def main():
    os.umask(0o077)
    root=Path(sys.argv[1] if len(sys.argv)>1 else "/var/lib/fpdual").resolve(strict=True)
    with (root/"borme-worker.lock").open("a") as lock:
        try:
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            return 0
        if not (root/"borme-enabled").is_file():
            return 0
        state={"state":"running","started":b.stamp(),"processed":0,"cached":0,"missing":0}
        target=root/"borme-status.json"
        status(target,state)
        db=None
        try:
            db=b.open_store(root/"borme.sqlite")
            today=dt.datetime.now(ZoneInfo("Atlantic/Canary")).date()
            for offset in range(7,-1,-1):
                if not (root/"borme-enabled").is_file():
                    state["state"]="paused"
                    break
                day=today-dt.timedelta(days=offset)
                state["day"]=day.isoformat()
                result=b.scan_day(db,day)
                state[result]+=1
                status(target,state)
            else:
                state["state"]="completed"
            return 0
        except Exception as exc:
            state["state"]="error"
            state["error"]=type(exc).__name__
            print("BORME:",type(exc).__name__,file=sys.stderr)
            return 1
        finally:
            if db is not None:
                db.close()
            state["finished"]=b.stamp()
            status(target,state)

if __name__=="__main__":
    sys.exit(main())
