# Recruiting New Members

Recruitment adds a new member to the Tracker and performs all associated setup — forum rank and division
assignment, Discord sync, activity recording, and member request creation. The process varies slightly
depending on whether the recruit already has a forum account or is coming through the Discord pending
registration flow.

**Who can recruit:** anyone with the **Recruit** permission, which officers, senior leaders and admins have by default.

---

## Two Recruitment Paths

### Path 1 — Forum Member

Use this path when the recruit already has a forum account.

1. Enter their **forum member ID** (the numeric ID from their forum profile).
2. The Tracker validates the ID against the AOD forums and checks their forum group.
3. If valid, the forum username auto-fills the recruit details form.
4. Complete the remaining steps — in-game handle, rank, unit assignment, agreements, and tasks. Unit assignment follows your division's own structure, one picker per level, and is skipped for divisions without units.
5. Submit. The member is created immediately.

### Path 2 — Pending Discord Registration

Use this path when the recruit signed in via Discord but has not yet been recruited.

1. Select the recruit from the **Pending Discord Registrations** dropdown. It lists people who chose your division when they registered, plus those who did not choose one. Turn on **Show all pending registrations** to see everyone.
2. The form pre-fills with the information they provided during Discord sign-in.
3. Complete the remaining steps as above.
4. Submit. The Tracker queues a job to create or link the forum account and then creates the member record.

If the pending user's forum account already exists (looked up by email), it is linked automatically.
If it does not exist, a forum account is created for them from the details and password they provided when registering.

---

## Member Verification Details

When a forum member ID is validated, the Tracker returns several pieces of information:

| Field | Meaning |
|---|---|
| **Forum group** | Must be `Registered Users` or `Awaiting Moderation` to be eligible |
| **Previous Member badge** | The member ID already exists in the Tracker — this is a re-recruitment |
| **Discord match notice** | A tracker member with the same Discord ID was found — may indicate a duplicate account |

### Discord ID Matching

When a Discord ID match is found, the notice shows the matched member's name and division. This does not
block recruitment but is a signal to investigate before proceeding — the recruit may be re-joining under a
new forum account, or there may be a duplicate registration.

---

## Common Errors

### "Member is not in the Registered Users group"

The forum account exists but is not in an eligible group. Specific reasons:

| Forum group | Reason shown |
|---|---|
| Awaiting Email Confirmation | User has not verified their forum email |
| Banned | User's forum account is banned |
| Already a member | User is already an AOD member on the forums |
| Any other group | User is in forum group: *group name* |

**Resolution:** Ask the recruit to verify their email, or contact an admin if the account appears incorrectly grouped.

### "User not found" / invalid ID

The forum member ID does not correspond to an active account. Double-check the ID from the recruit's forum
profile URL (`https://clanaod.net/forums/member.php?u=XXXXX` — the number after `u=` is their ID).

### No forum account found for this user

Applies to the Discord path only. Shown as "No forum account found for this user and no password is available to create one." Occurs when no forum account matches the email they registered with and no password is stored to create one.

**Resolution:** Have the recruit re-register through Discord. If it keeps happening, contact an admin.

### Failed to create forum account (Discord path)

The automatic forum account creation step failed. This is logged in the recruiting log.

**Resolution:** Report this to an admin, as there may be an issue preventing account creation. 

### Forum account not found for this user

Shown as "Forum account not found for this user. Please contact an administrator." After creating or finding the
forum account, the Tracker links the recruit's Discord ID to their forum profile. If no forum record matches,
recruitment is aborted.

**Resolution:** Contact an admin to investigate the forum database record.

### Division is shut down

The selected division is marked as shut down and cannot receive new members. The form page redirects
back with an error.

---

## Re-Recruiting a Previous Member

If a recruit's forum ID already exists in the Tracker (shown as **Previous Member**) and the member is not currently
in a division, recruitment reuses their record and replaces its activity and assignment. This is expected for returning
members. A member who is still in a division cannot be recruited: the Tracker shows "This member already exists in the
Tracker" and you use the transfer process instead.

Review any existing tags, division history, and notes on the member's profile before proceeding — these
are retained. The member also keeps their original join date, which the forum sync keeps in line with the forum,
so tenure awards are not restarted by re-recruiting.

---

## After Recruitment Completes

Once submitted successfully, the Tracker performs these actions automatically:

- Creates the member record with the assigned rank and unit
- Records an initial activity, rank action and division transfer
- Creates a member request for the division's review queue
- Dispatches a Discord sync job to update the member's Discord roles
- Sends a notification to the division (or the external recruit channel if recruiting into a different division than your own)
