# kj7t-lightaprs

Status page for KJ7T's LightAPRS 1-watt VHF digipeater and iGate at Mason Lake, Washington.

Published at https://kj7t.github.io/kj7t-lightaprs/

## What it shows

The gateway has two halves that can fail independently, so the page has two lights:

- **Digipeater (RF):** when KJ7T's RF beacon was last heard on the air and gated to the internet by another station's iGate (path contains `qAR`).
- **iGate (internet):** when the `KJ7T-IG` object was last received. The gateway sends that object only over its own APRS-IS connection, so it goes quiet when the iGate loses internet.

Green means heard in the last 75 minutes, amber up to 3 hours, red longer.

## How it works

Nothing polls aprs.fi in the background. aprs.fi's API terms ask that data be requested only when a user actually needs it, so the page asks only when a visitor clicks **Check now**.

- `index.html` calls `https://kj7t.net/aprs-status.php` when the button is clicked. It does nothing on page load or on a timer.
- `server/aprs-status.php` runs on KJ7T's own web server (Apache with PHP, plus the curl extension). It asks the aprs.fi API about `KJ7T` and `KJ7T-IG` only, takes no input, reuses an answer for 10 minutes, backs off exponentially when aprs.fi fails (serving the last good answer meanwhile), sends a User-Agent naming this project, and allows cross-site requests only from `https://kj7t.github.io`.
- The aprs.fi API key is in `/etc/kj7t/aprsfi.key` on the server (owner `root`, group `www-data`, mode 640), outside the web folder. It never appears in the page or the repo.

Status data courtesy of [aprs.fi](https://aprs.fi/).

### Using this for your own station

Change the constants at the top of `server/aprs-status.php` and the `ENDPOINT` in `index.html`. Get your **own** aprs.fi API key (log in at aprs.fi, then My account); aprs.fi's terms require one key per user. Keep the click-only design: don't add page-load fetches, timers, or scheduled jobs that query aprs.fi. If you plan to distribute an application built on this, contact aprs.fi first, as its terms ask.

Server setup, as root:

```
install -d -m 750 -o root -g www-data /etc/kj7t
read -rsp "Paste your aprs.fi API key, then press Enter: " K; echo; printf '%s\n' "$K" > /etc/kj7t/aprsfi.key; unset K
chown root:www-data /etc/kj7t/aprsfi.key; chmod 640 /etc/kj7t/aprsfi.key
install -d -m 750 -o www-data -g www-data /var/cache/kj7t-aprs
cp server/aprs-status.php /var/www/html/ && chmod 644 /var/www/html/aprs-status.php
```

## Gateway setup

The iGate light depends on this line in `/home/pico/direwolf.conf` on the gateway, in place of the old `PBEACON sendto=IG ...` line:

```
OBEACON sendto=IG delay=0:30 every=30:00 objname=KJ7T-IG symbol="igate" overlay=T lat=47^19.34N long=122^57.66W comment="LightAPRS 1W Digi & iGate"
```

## License

MIT
