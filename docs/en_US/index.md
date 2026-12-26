# Tonies Control 0.2.0 beta

![Dashboard example](../images/widget.png)

Independent cloud integration for Toniebox 2 and read-only Creative Tonies. Screenshots use demo data. No local mode, firmware change or local MQTT broker. Not affiliated with Tonies.

## Install

Back up Jeedom before updating. Use Jeedom 4.6+, PHP CLI 8.2 with POSIX and proc_open, Linux with /proc, www-data and pidfd support. Debian 12 with Python 3.11 is recommended. Install missing packages with `sudo apt install python3 python3-requests python3-paho-mqtt coreutils php-cli`. Allow outbound HTTPS and secure WebSockets on port 443. No inbound port is required.

Install the supplied ZIP as `tonies_control`, enable the plugin, choose Cloud Tonies and save your credentials over HTTPS. Keep remote control disabled initially. Click Synchroniser. Enable automatic daemon management and start the daemon. Reopen configuration and look for Abonnement MQTT confirmé. Assign each device to a room and make it visible.

![Connection settings](../images/configuration.png)

## Verify and troubleshoot

Change the volume physically by one step, check the dashboard and lastLive on that box only, then restore the volume. Messages depend on the provider. Retained state is not a physical placement event. The daemon heartbeat is not evidence that a device is online. Every five minutes Jeedom refreshes inventory and provides fallback when coverage is insufficient.

Optional controls include playback, navigation, volume 0–13, sleep and a 1–120 minute timer. Delivery does not prove execution. No remote wake. Artwork and chapter titles depend on catalog coverage. If disconnected, check account, DNS, clock, TLS, firewall and daemon phase. Resync and restart after account changes. Never share credentials or device identifiers.

To fall back to periodic collection, disable daemon auto-management and stop the daemon without disabling the plugin. Restore the prior backup to roll back. See the [illustrated French manual](../fr_FR/index.md) for all commands.
