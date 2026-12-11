# Partner tools

Permission: **members** ("Members and groups"). Feature: **Partner tools**
(off until a super admin switches it on in
[Site kind and features](site-kind-features.md); it needs **Membership**
and **Chapters (branches) and groups**).

Partner tools are for [group accounts](branches-groups.md#groups): the
organisations affiliated with you. With them a group can:

- show its **products and services** on its public page and to your
  members, once you approve each one;
- post **openings** to find members who want to work with it;
- see the **programmes** it takes part in;
- invite other organisations with a **share link**.

Groups are not tied to a chapter, so partner tools are for admins of the
whole site. Chapter admins do not see these screens (see
[Chapters](chapters.md)).

## The group's public page

Every listed group (status **Active**) has its own page at
`/groups/<url-slug>`, linked from the groups directory (`/groups`). It shows
the group's logo, description, contact details and website, and, while
partner tools are on, its **approved** products and services and its
**published** programmes. Hidden and suspended groups have no page.

## Products and services

In its account, **Partner tools → Products and services**, a group adds
items: a **name**, a **description**, an optional **link** (a full web
address starting with `http://` or `https://`) and an optional **image**
(JPEG, PNG or WebP). A group can have up to 50 items.

Every new item **waits for approval**. Nothing shows until an admin
approves it. When the group changes an approved or declined item, it goes
back to **Waiting for approval** and is hidden until it is approved again.

**Admin → Members → Partner offers** lists the items by status:
**Waiting**, **Approved**, **Declined** and **All**, with a filter by group
and a search. The bell and the **Partner offers** link count the items
waiting. Open an item to see its image, link, description and history, then
under **Decision**:

1. Choose **Approve: show it** or **Decline**.
2. Write a **Note for the group** (needed to decline; for example what to
   change). The group sees it in its account and in the email.
3. Click **Save decision**.

If the group changed the item while you were reading it, the decision is
refused ("The item changed while you were looking at it"): check the new
version and decide again. The group gets an email ("Partner item approved or
declined"). **Remove
item** deletes an item for good (for example spam); to hide it, decline it.
**Export CSV** downloads the items shown.

Approved items of listed groups appear:

- on the group's public page;
- in the members-only **Partner offers** list in every member's account,
  with a search.

## Openings ("work with a partner")

A group that wants to work with members posts an **opening** in its
account (**Partner tools → Openings**): a **title**, a **description** and a
**closing date**. Members see open openings under **Work with a partner**
in their account and **express interest** with a short message (one per
opening; they can withdraw it).

The group sees the interested members' **names, email addresses and
messages** on the opening and contacts them itself. Gather collects nothing
else: no bank details, references or guarantors, and openings must not ask
for them. The group gets an email when a member is interested.

An opening takes no new interest once the group **closes** it or its
closing date has passed. The members who already expressed interest stay
on the list until the group deletes the opening.

**Admin → Members → Partner openings** lists the openings (**Open**,
**Closed**, **All**) with the number of interested members. Open one to read
it; **Remove opening** deletes it with its list of interested members (for
example when it asks for things it should not). **Export CSV** gives the
openings without the members' details.

While an admin [views the site as a group](members.md), the list of
interested members is closed: those are other members' details.

## Programmes

**Admin → Members → Programmes** keeps the list of programmes for the whole
site. Each has a **name**, a **web address** (`/programmes/<address>`), a
**description**, an **order**, **Published** and the **groups taking
part** (tick them).

- A **published** programme has a public page listing its groups (listed
  groups only); `/programmes` lists every published programme.
- Each group sees its published programmes in its account
  (**Partner tools → Overview**) and on its public page.
- Deleting a programme does not change the groups.

Add the programmes page to a menu in
[Header, footer and menus](header-footer-menus.md) if you want visitors to
find it.

## Referrals: the share link

A group's **Partner tools → Overview** shows its **share link**:
`/join/group?ref=<code>`. The group copies it into its own emails or
website. When an organisation registers with **Register a group** through
that link, Gather records which group referred it.

**Admin → Groups** shows a **Referrals** column: how many organisations each
group referred that went on to confirm their email address. A group sees
its own number in its account.

Gather **never sends email to addresses people type**: there is no "invite
by email" form. The share code is random; links with an unknown code, or
from a group that is not listed (hidden or suspended), register the new group
without a referral. Suspended groups are not counted as referrals.

## Group accounts also reach

- [Project proposals](proposals.md), when that feature is on;
- [Expense claims](expenses.md), when that feature is on and **Expense
  settings → Partners can claim expenses** is ticked.

## Privacy

- A member's data download includes the openings they expressed interest
  in and their messages; a group's includes its items and openings.
- Deleting a member's account deletes their expressions of interest.
- Deleting a group's account deletes its openings (with the interested
  members' details). A group that confirmed its email stays listed with its
  approved items, as before; an unconfirmed group goes with everything.
