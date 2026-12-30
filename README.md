# SecurityUI

A UI-driven security plugin for PocketMine-MP 5 with FormAPI: anti-cheat checks, login/2FA, chat filtering and an admin panel built from forms.

## Requirements

- PocketMine-MP **5.24.0** (last release for Minecraft Bedrock **1.21.50**, API **5.x.x**)
  - Release: https://github.com/pmmp/PocketMine-MP/releases/tag/5.24.0
- FormAPI fork for PocketMine-MP 5:
  - https://github.com/Azvyl/FormAPI-PM (libFormAPI 2.1.1, `api: [4.0.0, 5.0.0]`, provided plugin name `FormAPI`)
  - Alternative fork: https://github.com/ClickedTran/FormAPI
- PHP 8.1+ (PocketMine-MP 5.24.0 requires PHP 8.1/8.2)
- This plugin declares `depend: [FormAPI]` in `plugin.yml`.

## Installation

1. Put `FormAPI.phar` (built from the fork above) in `plugins/`.
2. Build this plugin into `SecurityUI.phar` and put it in `plugins/`:

   ```bash
   php -d phar.readonly=0 build.php
   cp SecurityUI.phar /path/to/server/plugins/
   ```

3. Restart the server. Files are created in `plugin_data/SecurityUI/`:
   - `config.yml`
   - `data.yml` (bans, whitelist, mutes, password hashes, 2FA secrets, alerts, violations)
   - `messages_en.yml`
   - `messages_fa.yml`

## Features

### Anti-cheat (thresholds in config, alerts to staff)

| Check | Detects | Main settings |
| --- | --- | --- |
| speed | moving too fast | `max-blocks-per-second` |
| fly | staying in the air without falling | `max-air-seconds` |
| reach | hitting from too far | `max-distance` |
| killaura | too many hits per second, hitting behind, multi-target hits | `max-hits-per-second`, `max-angle` |
| nuker | breaking too many blocks per second or far blocks | `max-blocks-per-second`, `max-distance` |
| scaffolding | placing blocks too fast or too far | `max-blocks-per-second`, `max-distance` |
| fastbreak | breaking a block faster than `min-break-millis` | `min-break-millis` |

Each check has `enabled` and `max-violations`. Violations decay after `violation-decay-seconds`. A player is kicked when a check reaches its `max-violations` or the total reaches `kick-after`.

### Join security and login

- Banned names and banned IPs from config and from the admin panel (`data.yml` also supports them).
- Optional whitelist (`login.whitelist.enabled`, managed from the panel).
- VPN / proxy check hook: set `login.vpn-check.api-url` with `{ip}`. The API must return JSON with `"proxy": true` (or `"vpn"` / `"blocked"`).
- Spam and command flood protection: automatic mute after too many messages / commands.
- Login UI form with password hash (`password_hash` / `password_verify`). Players set a password on first join and log in with a form on later joins.
- Staff with `security.staff` must use 2FA: a TOTP secret is created, shown in a form, confirmed with a 6-digit code, then asked on each new login.
- Unauthenticated players are frozen, cannot chat, use commands, break, place, interact or hit.

### Chat filter

- XSS filter removes HTML tags and `<` `>` plus control characters.
- Link filter blocks URLs and common domains unless they match `chat.allowed-links`.
- Blacklist words are blocked and reported in alerts.
- Anti-spam mutes players who send too many messages in a short window.

### Admin panel (all forms)

`/security panel` (or `/security` for admins) opens the panel:

- View recent alerts.
- Manage players: kick, mute 5m / 30m / 1h, unmute, ban name, ban IP, view violations.
- Whitelist management: add, remove, enable/disable.
- Ban management: ban/unban names and IPs.
- Config editor: language, timeouts, 2FA, VPN, whitelist, chat filter, anti-spam, all anti-cheat checks and thresholds. Saves to `config.yml`.
- Reload config and data.

## Commands

| Command | Description | Permission |
| --- | --- | --- |
| `/security` or `/security panel` | Open the admin panel (admins) | `security.admin` |
| `/security login` | Open login / register form | `security.use` |
| `/security totp` | Open 2FA setup or verify form | `security.use` |
| `/security alerts` | Open alerts list | `security.admin` |
| `/security reload` | Reload config and data | `security.admin` |
| `/security help` | Show help | `security.use` |

Aliases: `/sec`, `/guard`.

## Permissions

| Permission | Default | Description |
| --- | --- | --- |
| `security.use` | true | Use `/security` |
| `security.staff` | op | Staff: gets anti-cheat alerts and must use 2FA (when `login.staff-2fa` is true) |
| `security.admin` | op | Admin panel, bans, mutes, whitelist, config editor, reload |

## Default config (`resources/config.yml`)

```yaml
language: en
auto-language: true
login:
  enabled: true
  timeout: 60
  password-min-length: 4
  staff-2fa: true
  max-attempts: 3
  ban-list:
    names: []
    ips: []
  vpn-check:
    enabled: false
    api-url: "https://example.com/vpn?ip={ip}"
    block-on-error: false
  whitelist:
    enabled: false
    names: []
chat:
  xss-filter: true
  link-filter: true
  allowed-links: []
  blacklist: ["badword1", "badword2"]
  anti-spam:
    enabled: true
    max-messages: 3
    window-seconds: 5
    mute-seconds: 30
  command-flood:
    enabled: true
    max-commands: 4
    window-seconds: 3
    mute-seconds: 15
anticheat:
  enabled: true
  alert-staff: true
  violation-decay-seconds: 30
  kick-after: 12
  checks:
    speed: {enabled: true, max-blocks-per-second: 7.5, max-violations: 6}
    fly: {enabled: true, max-air-seconds: 3.0, max-violations: 6}
    reach: {enabled: true, max-distance: 4.2, max-violations: 8}
    killaura: {enabled: true, max-hits-per-second: 8, max-angle: 120.0, max-violations: 8}
    nuker: {enabled: true, max-blocks-per-second: 8, max-distance: 5.5, max-violations: 6}
    scaffolding: {enabled: true, max-blocks-per-second: 7, max-distance: 5.5, max-violations: 6}
    fastbreak: {enabled: true, min-break-millis: 25, max-blocks-per-second: 4, max-violations: 6}
```

## Build check

```bash
find src -name '*.php' -print0 | xargs -0 -n1 php -l
```
