# Lookout Relay

Let your Flarum forum help confirm outages for other forums.

[Lookout](https://ernestdefoe.online/lookout) watches forums and websites and tells their owners when they stop
answering. Before anyone gets an alert, the failure is checked again from more places. Lookout Relay makes
your forum one of those places, if you choose to.

- **Off until you switch it on.** Admin, then Lookout Relay: tick "Help check other forums" and paste your
  relay key from Lookout on ernestdefoe.online.
- **Only during outages.** Your forum is asked only when a watched site already looks down, never for routine
  checks. Most minutes it's asked nothing, and never more than your per-minute limit (30 by default).
- **One address, public sites only.** Every request is signed for your forum alone, expires within a minute and
  can't be replayed. Your forum then fetches that one address once: http or https on ports 80 and 443, never a
  private, internal or reserved address, and no redirects followed.
- **Nothing else changes.** No forum JavaScript or CSS, no new tables, nothing added to your pages.

A relay's answer is one vote among several: Lookout never sends or clears an alert on a relay's word alone.

## Install

```bash
composer require ernestdefoe/lookout-relay
php flarum extension:enable ernestdefoe-lookout-relay
```

## License

MIT
