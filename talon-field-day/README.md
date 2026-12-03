# TALON - Tehachapi Amateur Logging & Online Network

TALON is the Field Day / contest logging subsystem of the TARA "Net Control"
web app (ac6ee.org). It is a shared, multi-operator log: every operator logs
into the same event tables from any device, the public scoreboard updates live,
and the admin exports Cabrillo / ADIF at the end.

## Files
- lib/fieldday.php       Core library: event model, contact store, scoring,
                         Cabrillo + ADIF exporters, end-of-event email.
- fieldday_api.php       JSON API (operator + admin actions).
- fieldday-admin.php     Admin: event setup, open/close, exports, recap, visitors.
- fieldday-log.php       Operator PWA logger (offline-capable, auto-sync).
- fieldday-board.php     Public live scoreboard (embeddable).
- fieldday-score.php     Public score JSON feed.
- fieldday-visit.php     Public visitor sign-in.
- fieldday-sw.js         Service worker (offline shell = logger only; every other
                         .php is network-only so the board never serves stale).
- fieldday-manifest.json PWA manifest.
- seed/pota_parks.json   Seed list of California POTA parks.

## Data layout (NOT in this repo; server-side, web-denied)
    data/fieldday/<event_id>/event.json            locked event definition
    data/fieldday/<event_id>/contacts/<uuid>.json  one file per QSO (race-free)
    data/fieldday/<event_id>/_score.json           derived scoreboard cache
One file per contact, keyed by a client UUID, makes the shared log idempotent
(a QSO entered on the web and later synced from the app collapse to one) and
avoids read-modify-write contention when many operators log at once.

## Scoring
The event `type` selects the ruleset.

### ARRL Field Day (type = arrl_fd)
Total = (QSO points x power multiplier) + fixed bonus points.
QSO points: CW/digital = 2, phone = 1. Power multiplier x1 / x2 / x5.
Bonuses from fd_bonus_catalog().

### Winter Field Day (type = wfd) - WFDA 2026 v3 rules
Total = (QSO points) x OM#, where OM# = 1 (automatic) + the multiplier of every
completed objective. There is NO power multiplier; operating QRP is itself an
objective (x4). Satellite QSOs score no QSO points (they are an objective).
Objectives and their multipliers live in fd_wfd_objectives(); three are detected
automatically from the log (3 QSOs on 6+ bands, 3 QSOs on 12+ bands, multiple
modes used), the rest are claimed by the admin at event setup.

## Exports
fd_cabrillo() emits a Cabrillo 3.0 log with the correct CONTEST (ARRL-FD or WFD)
and the exchange in each QSO line, e.g. AC6EE 2O SJV W1A 1H LAX.
fd_club_adif() emits ADIF with CONTEST_ID, CLASS, ARRL_SECT and STX/SRX strings;
WFD digital QSOs with no explicit sub-mode export as RTTY (FT8 is banned in WFD).

## Open for review / follow-ups
- WFD objective multipliers and Cabrillo/ADIF field choices: please confirm
  against the official rules. (Ray, Will - issues welcome.)
- UDP auto-logging from WSJT-X / fldigi: not yet implemented. A cloud app cannot
  receive LAN UDP directly; the likely path is a small local bridge or ADIF
  import. Tracked as an issue.

## Status
Runs in production at ac6ee.org/net-control. No credentials or private keys are
included in this repo.
