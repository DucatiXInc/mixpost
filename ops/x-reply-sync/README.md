# Daily X engagement sync

The Mixpost host queues the native X inbox import at 3:20 a.m. Pacific for
each active, authorized X account that supports engagement. Mixpost imports
replies and mentions. The launcher skips accounts that already polled on the
same Pacific date. It clears an expired cursor for the affected account so
the native job can resume within X's seven-day Recent Search window.

Install `dispatch.php` as `/root/mixpost/x-reply-sync.php` with mode `0600`
and both systemd units in `/etc/systemd/system/` with mode `0644`.
Run `systemd-analyze verify` on the units and reload systemd. Disable the
earlier `mixpost-ttb-x-reply-sync.timer` before enabling the daily timer.

Run one sync and inspect the result from the Mixpost host.

```sh
systemctl start mixpost-x-reply-sync.service
journalctl -u mixpost-x-reply-sync.service -n 25
systemctl list-timers mixpost-x-reply-sync.timer
```

A successful service run confirms the eligible jobs were queued. Confirm
`inbox_polled_at` advanced for each account that was due and verify the
new messages in the Engagement Inbox.
To stop future polls, run
`systemctl disable --now mixpost-x-reply-sync.timer`.

The [Inbox frontend patch](../production-patches/x-inbox-daily-next-check-7.8.0.patch)
shows the next scheduled Pacific time for X and preserves the estimates for
other polled channels. Apply it to the licensed Pro package before building
assets on the frozen release path. If the timer changes, update the frontend
schedule in the patch and rerun the focused test against the staged package.

```sh
node ops/x-reply-sync/next-check.test.mjs /path/to/staged/mixpost-pro-team
```
