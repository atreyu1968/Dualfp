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

def historical(db, root, state, today):
    request=root/"borme-history.json"
    progress=root/"borme-history-progress.json"
    if not request.is_file():
        return
    config=json.loads(request.read_text(encoding="utf-8"))
    job=config["id"]
    first=dt.date.fromisoformat(config["from"])
    last=dt.date.fromisoformat(config["until"])
    if not dt.date(2009,1,1)<=first<=last<=today:
        raise ValueError("Invalid history range")
    saved=json.loads(progress.read_text(encoding="utf-8")) if progress.is_file() else {}
    if saved.get("id")!=job:
        saved={"id":job,"next":first.isoformat(),"processed":0,"cached":0,"missing":0}
    day=dt.date.fromisoformat(saved["next"])
    if not first<=day<=last+dt.timedelta(days=1):
        raise ValueError("Invalid history checkpoint")
    for _ in range(20):
        if day>last or not (root/"borme-enabled").is_file():
            break
        # A replacement request is picked up on the next run.
        if not request.is_file() or json.loads(request.read_text(encoding="utf-8")).get("id")!=job:
            break
        state["history_day"]=day.isoformat()
        result=b.scan_day(db,day)
        saved[result]+=1
        day+=dt.timedelta(days=1)
        saved["next"]=day.isoformat()
        saved["complete"]=day>last
        saved["updated"]=b.stamp()
        status(progress,saved)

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
        # Short timer polls only run for an explicit request or the daily due time.
        now=dt.datetime.now(ZoneInfo("Atlantic/Canary"))
        request=root/"borme-run-request.json"
        daily=root/"borme-daily.json"
        last=json.loads(daily.read_text(encoding="utf-8")) if daily.is_file() else {}
        due=now.hour*60+now.minute>=570 and last.get("day")!=now.date().isoformat()
        requested=request.is_file()
        if not due and not requested:
            return 0
        # Claim before starting; a new request during work remains queued.
        if requested:
            request.unlink(missing_ok=True)
        if due:
            status(daily,{"day":now.date().isoformat()})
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
                historical(db,root,state,today)
                state["state"]="completed" if (root/"borme-enabled").is_file() else "paused"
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
