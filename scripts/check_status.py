#!/usr/bin/env python3
"""Check KJ7T LightAPRS gateway health via the aprs.fi API and update status.json.

Two things are tracked separately, because they fail separately:

  rf     - KJ7T's own RF beacon, heard on the air and gated to the internet by
           some iGate (path contains qAR/qAO). Shows the digipeater is alive.
  igate  - The KJ7T-IG object, sent ONLY over the internet by the gateway's own
           APRS-IS connection (Direwolf OBEACON sendto=IG). Shows the iGate is
           connected.

Needs the environment variable APRSFI_KEY. Uses only the Python standard library.
"""

import json
import os
import sys
import time
import urllib.parse
import urllib.request

STATION = "KJ7T"
IGATE_OBJECT = "KJ7T-IG"
STATUS_FILE = os.path.join(os.path.dirname(__file__), "..", "status.json")
USER_AGENT = "kj7t-lightaprs-status/1.0 (+https://kj7t.github.io/kj7t-lightaprs/)"


def load_status():
    try:
        with open(STATUS_FILE, encoding="utf-8") as f:
            return json.load(f)
    except (FileNotFoundError, json.JSONDecodeError):
        return {}


def fetch_entries(key):
    query = urllib.parse.urlencode({
        "name": f"{STATION},{IGATE_OBJECT}",
        "what": "loc",
        "apikey": key,
        "format": "json",
    })
    req = urllib.request.Request(
        f"https://api.aprs.fi/api/get?{query}",
        headers={"User-Agent": USER_AGENT},
    )
    with urllib.request.urlopen(req, timeout=30) as resp:
        data = json.load(resp)
    if data.get("result") != "ok":
        raise RuntimeError(f"aprs.fi error: {data.get('description', data)}")
    return {e.get("name"): e for e in data.get("entries", [])}


def last_igate(path):
    """Return the iGate callsign that delivered an RF packet (the hop after qAx)."""
    parts = [p.strip() for p in path.split(",")]
    for i, p in enumerate(parts):
        if p.startswith("qA") and i + 1 < len(parts):
            return parts[i + 1]
    return None


def main():
    key = os.environ.get("APRSFI_KEY")
    if not key:
        sys.exit("APRSFI_KEY is not set")

    status = load_status()
    rf = status.get("rf", {})
    ig = status.get("igate", {})

    entries = fetch_entries(key)

    station = entries.get(STATION)
    if station:
        path = station.get("path", "")
        heard = int(station.get("lasttime") or station.get("time") or 0)
        # Count it as RF only if it arrived over the air (qAR / qAO and lowercase forms).
        if any(q in path for q in ("qAR", "qAr", "qAO", "qAo")) and heard > rf.get("last_heard", 0):
            rf = {"last_heard": heard, "via": last_igate(path), "path": path}

    obj = entries.get(IGATE_OBJECT)
    if obj:
        heard = int(obj.get("lasttime") or obj.get("time") or 0)
        if heard > ig.get("last_heard", 0):
            ig = {"last_heard": heard, "path": obj.get("path", "")}

    new_status = {
        "station": STATION,
        "igate_object": IGATE_OBJECT,
        "checked": int(time.time()),
        "rf": rf,
        "igate": ig,
    }

    with open(STATUS_FILE, "w", encoding="utf-8") as f:
        json.dump(new_status, f, indent=2)
        f.write("\n")
    print(json.dumps(new_status, indent=2))


if __name__ == "__main__":
    main()
