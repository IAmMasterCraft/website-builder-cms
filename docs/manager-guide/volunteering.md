# Volunteering

Permission: **volunteers**. Feature: **Volunteering** (off until a super
admin switches it on in [Site kind and features](site-kind-features.md)).

Members offer to volunteer in the areas you list. Each application waits
for an admin, who approves or declines it with a note the member sees.
Members follow their applications in their account under **Volunteering**.

## Volunteering areas

**Admin → Volunteering areas** (or **Volunteering areas** at the top of the
Volunteers screen) holds one list for the whole site.

- **Add an area**: a **Name**, a **Description** (members see it when they
  apply), the **Order** (lower numbers first) and **Open for
  applications**.
- Click an area to edit it. Untick **Open for applications** to close it:
  members can no longer apply, and its applications stay.
- An area can only be deleted while no one has applied for it. Close it
  instead.

The table shows how many applications each area has and how many are
approved. Click the number to see them.

Only admins who work on the whole site can change the areas. Chapter admins
cannot (see [Chapters](chapters.md)).

## How members apply

In their account, **Volunteering → Apply to volunteer**: they tick one or
more open areas, describe their **skills and experience** and **when they
are available**, and send. Each ticked area becomes its own application.

A member has at most one open application per area: while one is waiting
or approved, that area is not offered to them again. After a decline, or if
they withdraw, they can apply again.

## The Volunteers screen

**Admin → Volunteers** lists applications by status: **Waiting**,
**Approved**, **Declined**, **Withdrawn** and **All**, with the number in
each. Filter by **area**, by chapter, or search by name, email or member
number. The bell and the **Volunteers** link show how many are waiting.

Click a member's name to open the application: their details, chapter,
skills, availability, their other applications and the history of every
change (who did it and when).

## Approving or declining

On the application, under **Decision**:

1. Choose **Approve** or **Decline**.
2. Optionally write a **Note for the member** (for example who will contact
   them, or why the area is full). They see it in their account and in the
   email.
3. Click **Save decision**.

The member gets an email ("Volunteer application approved" or "declined";
you can change the wording in [Email templates](email-templates.md)). You
can change a decision later (for example decline someone who is no longer
available); the member is emailed again. Saving the same decision with a
new note only updates the note.

Members can **withdraw** an application at any time. A withdrawn
application cannot be decided.

## Chapters

An application belongs to the member's chapter. Chapter admins with the
volunteers permission see and decide only the applications of their
chapters' members, and their bell counts only those. When a member moves
to another chapter, their applications move with them.

## Export

**Export CSV** downloads the applications shown (the same status, area,
chapter and search): member number, name, email, chapter, area, status,
skills, availability, the note, and the dates. Every export is in the
[Audit log](audit-log.md), as are applications, withdrawals and decisions.
