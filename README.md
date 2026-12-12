# kj7t-lightaprs

Status page for KJ7T's LightAPRS 1-watt VHF digipeater and iGate at Mason Lake, Washington.

Published at https://kj7t.github.io/kj7t-lightaprs/

## What it shows

The gateway has two halves that can fail independently, so the page has two lights:

- **Digipeater (RF):** when KJ7T's RF beacon was last heard on the air and gated to the internet by another station's iGate (path contains `qAR`).
- **iGate (internet):** when the `KJ7T-IG` object was last received. The gateway sends that object only over its own APRS-IS connection, so it goes quiet when the iGate loses internet.

Green means heard in the last 75 minutes, amber up to 3 hours, red longer.

## How it works

`.github/workflows/status.yml` runs `scripts/check_status.py` about every 15 minutes. The script asks the aprs.fi API about `KJ7T` and `KJ7T-IG`, updates `status.json`, and the workflow commits it. `index.html` reads `status.json` in the visitor's browser.

The aprs.fi API key is stored as the repository secret `APRSFI_KEY`. It never appears in the page or the repo.

## Gateway setup

The iGate light depends on this line in `/home/pico/direwolf.conf` on the gateway, in place of the old `PBEACON sendto=IG ...` line:

```
OBEACON sendto=IG delay=0:30 every=30:00 objname=KJ7T-IG symbol="igate" overlay=T lat=47^19.34N long=122^57.66W comment="LightAPRS 1W Digi & iGate"
```

## License

MIT
