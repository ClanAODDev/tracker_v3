# Voice Activity Sync
Voice activity shown in the tracker is a copy of data the bot records on the forums. It is accurate to about 15 minutes and is not live presence, so a member who just joined voice can take a while to show as active.

### How it flows
1. **Discord to forums, every 15 minutes.** The Discord bot checks every member with the member role. Anyone in any voice channel at that moment gets the current time as their last voice activity. Anyone who joined or moved channels since the last check gets their join time, so a short visit between checks is still counted. Times are rounded down to 15 minute blocks.
2. **Forums to tracker, every hour.** The tracker copies each member's last voice activity and Discord status from the forums. The tracker never writes voice data back.
3. **What you see.** The voice report, member lists and activity indicators all read the tracker's copy.

![Timeline showing a member joining voice at 8:07, the bot recording it at the 8:15 pass, and the tracker showing it after the 9:00 sync](/images/docs/voice-activity-timeline-dark.svg)
![Timeline showing a member joining voice at 8:07, the bot recording it at the 8:15 pass, and the tracker showing it after the 9:00 sync](/images/docs/voice-activity-timeline-light.svg)

Bot passes run every 15 minutes and the tracker syncs hourly. The exact minutes vary.

### What to expect
- A member who joins voice usually shows as active within 15 to 75 minutes, about 40 minutes on average.
- Any voice channel counts. Members do not need to be in a particular channel.
- Last voice activity is accurate to roughly 15 minutes.
- Leaving a channel is not recorded. Only the most recent join, or being in a channel during a check, counts.

### Source of truth
- **Discord** is where activity happens.
- **The forums** are the record for voice activity, Discord status, division and membership. The bot writes there directly.
- **The tracker** is a read-only copy. A mismatch is fixed on the forums, not in the tracker.

### If a member looks wrong
Wait for the next hourly sync first. If they still look wrong, check in this order:
1. Their Discord account is linked on the forums.
2. They have the member role on Discord.
3. Their forum division is set. Members the forums list with no division are skipped by the tracker sync, so their voice activity goes stale. Division officers are alerted in their officers channel when this happens.
4. The division voice report lists them under issues, along with members who never connected, never configured or disconnected from Discord.
