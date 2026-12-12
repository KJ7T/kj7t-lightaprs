---
layout: page
title: About This Digi & iGate
---

KJ7T's LightAPRS gateway is a small, low-power APRS station at Mason Lake, Washington (grid CN87). It does two jobs on the national APRS frequency, 144.390 MHz.

## Digipeater

It is a 1-watt **fill-in digipeater**. It repeats packets that ask for the `WIDE1-1` hop, which helps nearby mobile and portable stations reach the wider network. It does not repeat `WIDE2` hops; the area's high-level digipeaters handle those.

It beacons its own position over RF every 30 minutes as **KJ7T**, with the comment "LightAPRS fill-in 1-watt."

## iGate

It is also an **iGate**: it passes packets it hears on the air to the internet (APRS-IS), where sites like [aprs.fi](https://aprs.fi/) display them.

It is a two-way iGate. When an APRS message from the internet is addressed to a station this gateway has heard on the air in the last three hours, directly or through one digipeater, the gateway transmits that message on RF so the station can receive it. Those transmissions are rate-limited.

Every 30 minutes it also sends a beacon over its internet connection only, as the object **KJ7T-IG**.

## How the status lights work

The [status page]({{ "/" | relative_url }}) doesn't check anything on its own. When you click **Check now**, it asks a small script on KJ7T's server, which asks the [aprs.fi](https://aprs.fi/) API when the station was last heard. The script reuses an answer for 10 minutes, so repeat clicks don't add load on aprs.fi, and if aprs.fi doesn't answer, the page says so and shows the last good check.

- **Digipeater (RF)** uses KJ7T's RF beacon, as received by other stations' iGates. If it goes quiet, the radio side has a problem.
- **iGate (internet)** uses the KJ7T-IG object, which only arrives if the gateway's own internet connection to APRS-IS is working.

Green means heard in the last 75 minutes, amber up to 3 hours, and red longer.

Status data courtesy of [aprs.fi](https://aprs.fi/). Because the two are watched separately, the page can show that the digipeater is working even while the iGate has lost its internet connection, or the reverse.

## Hardware and software

- LightAPRS Gateway (1-watt VHF), running Ubuntu 22.04 on a Luckfox board
- [Dire Wolf](https://github.com/wb2osz/direwolf) software TNC, digipeater, and iGate

The code for this page is at [github.com/KJ7T/kj7t-lightaprs](https://github.com/KJ7T/kj7t-lightaprs).

Questions about this station can be directed to KJ7T at tsalzer@pm.me or via my [QRZ page](https://www.qrz.com/db/KJ7T).
