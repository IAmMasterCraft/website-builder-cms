# Comments and reports

> [!NOTE]
> Reported *messages* (private messages between members) have their own
> queue: see [Reported messages](messages.md#reported-messages).

Permission: **content**.

Members can comment on posts that allow it (tick **Allow comments** on the
post; see [Posts](posts.md)). Comments:

- are for **logged-in, verified members** (or, on a site without memberships,
  for [readers who sign in with their email](#reader-accounts));
- are **published straight away**, with no approval needed;
- are plain text (no links or formatting), with one level of replies;
- can be edited by their author for **15 minutes** and deleted at any time;
- can be **reported** by other members (once each, with a reason).

Likes work the same way: members only, instant. Turn them off per post with
**Allow likes**.

## The comments screen

**Admin → Comments** has three tabs:

| Tab | Shows |
|---|---|
| **Reports** | Comments members have reported, and readers' first comments, waiting for you |
| **Hidden** | Comments that are hidden from the site |
| **Published** | All visible comments |

![Comments](../images/admin-comments.webp)

For each comment you see the post it is on, the author, when it was posted,
what it replies to, and the reports with their reasons. Actions:

- **Keep**: the comment is fine; the reports are closed. (If it had been hidden
  automatically, it becomes visible again.)
- **Hide**: removes it from the site but keeps it here. The author still sees
  it, marked as hidden.
- **Show again**: undoes a hide.
- **Delete**: removes it for good. If other members replied to it, it shows
  as "[deleted]" so their replies still make sense.

**Automatic hiding**: a comment reported by **three different members** is
hidden at once, until you look at it. Keep it to show it again. Only reports
from verified members whose account is at least 7 days old count towards
this, so a handful of new accounts cannot silence someone. Comments by
admins are never hidden automatically: they wait in **Reports** for you to
decide. Each member can report up to 10 comments a day.

Reported comments are counted on the dashboard's **Needs attention** and in
the bell at the top.

## Reader accounts

A site without memberships (for example a creator or publisher, where
**Comments** is on and **Membership and ID cards** is off) still needs to know
who is commenting. There, Gather uses light **reader accounts**:

1. Under a post, a visitor clicks **Sign in with your email**, gives the name
   to show with their comments and their email address.
2. Gather emails them a sign-in link. It works once, for 24 hours. Opening it
   shows a **Sign in** button (so email scanners cannot use the link), and
   then they are signed in and can comment, reply, like and report.
3. Next time they ask for a new link the same way. There is no password.

Reader accounts:

- never see members-only posts or pages, and have no member account pages;
  **My account** takes them to a small page where they can change their name,
  sign out or **delete their account** (their name, email and the text of
  their comments are removed);
- are created only when the link is opened: until then Gather keeps just
  the name and address with the link, and removes them once the link has
  expired (this clean-up runs even while Comments is switched off);
- start out checked: a reader's comments wait in the **Reports** tab
  (marked "first comment: waiting") until you publish one with
  **Publish**; after that their comments appear straight away. The reader
  sees their waiting comment marked as such;
- cannot be used to enter a member or admin account. If someone asks for a
  link with an address that already has one, Gather emails "log in with your
  password" instead;
- count towards automatic hiding like members (active for 7 days or more).

The form has the usual spam protection (a hidden trap field, a time check
and limits per address and per connection), and the answer on screen is the
same whether or not the address was already known. The two emails are
**Reader sign-in link** and **Reader sign-in for an existing account** in the
Comments group of [Email templates](email-templates.md).

When **Membership** is on, comments stay members-only and reader sign-in is
not offered.

## Tips

- Agree a simple comment policy with your committee (for example: be kind,
  no adverts, no personal details) and put it on a page.
- Hide first, delete later. Hiding is reversible.
- Members who comment are told by email when someone replies to them.
