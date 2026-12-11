# Chapters

Permission: **content** (the chapters settings, currencies, the country
chooser and the member check: *super admin*).

Chapters are the parts of your organisation in different places: a country,
a state or region, a town. Gather calls them **Branches** until you choose
another word. Everything on this page works the same whichever word you
pick.

## Setting up chapters

**Admin → Branches** (or Chapters, or Groups) → **New**.

- **Name** and **URL slug**. The chapter's page is `/chapters/` followed by
  the slug.
- **Level**: **National**, **State or region** or **Local**.
- **Part of**: the chapter above it. A local chapter sits under a state or
  national one. A state chapter sits under a national one.
- **Place**: the country, then the state or region, then the local area,
  from Gather's own location lists. A national chapter has a country only.
  A state chapter has no local area. Without JavaScript, press
  **Update the lists** after choosing the country.
- **Area (as text)**: shown only while no place is chosen. Chapters made
  before places existed keep their old text here.
- **Coordinator**: one of your [leaders](leaders.md), or type a name in
  **Coordinator's name**.
- **Email**, **Phone** and **Meeting place**.
- **Description**.
- **Status** and **Order** (lower first).

A chapter cannot sit under itself or under one of its own local chapters,
and its place cannot go deeper than its level. Gather tells you when
something does not fit.

## Choosing the word

**Admin → Branches → Settings** *(super admin)*:

- **What the site calls them**: Branches, Chapters or Groups. The word is
  used in headings, menus, sections, forms and members' accounts.
- **Show how many members each has**: off by default. When on, a chapter's
  page shows its number of active members (with its local chapters). The
  count always comes from your real members.
- **Fill their pages with the organisation's news and events too**: a
  chapter page shows its own news and events first. With this on, it then
  adds the organisation's general news and events to fill the list.

## The public pages

- `/chapters` lists every published chapter, grouped by country, with a
  search box and a country filter. A chapter with no place of its own is
  listed under the country of the chapter above it. The old `/branches`
  address still works.
- `/chapters/{slug}` shows the chapter's place, the chapter it is part of,
  the coordinator's desk, its leaders, upcoming events, latest news, its
  local chapters, a contact form and **Join this chapter**. Parts with
  nothing to show are left out, so a new chapter's page stays short and
  tidy.
- The contact form appears only when the chapter has an email address.
  Messages go to that address and to your [inbox](inbox.md).
- **Join this chapter** opens the joining form with the country (and
  state) already chosen.
- **Choose what the public sees.** On each chapter, the ticks under the
  photo decide which details appear on its page and in lists: the
  coordinator, the email, the phone, the meeting place and the postal
  address. Everything except the postal address is shown until you untick
  it. With the email hidden, the contact form still reaches it, so people
  can write to the coordinator without seeing the address.

Draft chapters have no page and are not listed.

## The coordinator's desk

A short message from the coordinator, at the top of the chapter's page.
Fill in **Coordinator's desk** (rich text) and, if you like,
**Coordinator's photo**. The message is signed with the coordinator's name.
Leave both empty and the desk is not shown.

## Chapter news and events

Posts, events, albums, downloads and leaders have a **Branch** field
(the word follows your setting). Leave it on **None (the whole site)** for
content that belongs to everyone.

- A chapter's page lists its own news and events, and those of its local
  chapters.
- `/news` and `/events` have a filter for each chapter that has content.
- Two page sections show chapter content anywhere (see
  [Page builder](page-builder.md#community)): **Chapters** (a list,
  grouped index or rows) and **Chapter news and events** (one chapter's, or
  every chapter's).

## Members and their chapter

A member's chapter is worked out from where they live: the deepest chapter
that matches. A member in Lagos State, Nigeria belongs to the Lagos State
chapter if there is one, otherwise to the Nigeria chapter.

- When you add, move or remove a chapter, Gather recalculates every
  member's chapter in the background, a few hundred at a time. The settings
  screen shows how far it has got. **Recalculate now** starts again.
- To place a member by hand, open the member and choose their chapter. A
  chosen chapter stays until you set it back to **Automatic**.
- Members see their chapter on their account page.
- Campaigns, notices and dues can go to **Members of a chapter (and its
  local chapters)**.

## Chapter admins

An admin can be limited to one or more chapters: **Admin → Users and
roles** → the admin → **Limit to chapters** → **Only the chapters ticked
below** *(super admin)*. See [Users and roles](users-roles.md). Choosing
**The whole site** there is the only way to lift the limit.

A chapter admin can:

- edit their chapters' pages and coordinator's desks, and add local
  chapters under them;
- add and edit news, events, albums, downloads and leaders of their
  chapters;
- see and manage their chapters' members (with the members permission);
- send campaigns to their chapters' members, and to the coordinators,
  chapter admins, approved volunteers or Officers of one of their chapters;
- review payments of their chapters (with the payments permission).
- decide membership type requests of their chapters' members (with the
  members permission) and mark them as Officers;
- review volunteer applications of their chapters' members (with the
  volunteers permission; the list of areas stays with the whole-site
  admins).
- review their chapters' [project proposals](proposals.md) (with the
  proposals permission) and [reports](reports.md) (with the reports
  permission), and open their files; write reports for their chapters
  (the report types and the members' switch stay with the whole-site
  admins).
- see and print their chapters' [inauguration certificates](certificates.md)
  and their members' membership certificates (with the members
  permission; issuing and reissuing stay with the whole-site admins).

A chapter admin cannot change settings, design, menus or features, and
cannot see or change content that belongs to the whole site or to other
chapters. Pages they may not open answer "not found". The audit log names
the chapter of everything they do.

A chapter admin cannot change the place, level, order or parent of the
chapters they were given. A local chapter they add may only have a place
inside their own chapters' places, and never one another chapter already
covers.

## Places and deleting chapters

- A chapter's place must lie inside the place of the chapter it is part of
  (the same country, and the same state or region when that one has one).
- A chapter cannot be deleted while an admin is limited to it (or to a
  chapter below it), or while it has payment items or payments. Change the
  admin's chapters, or keep the chapter as a draft.
- When a chapter is deleted, its news, events, albums, downloads, leaders,
  inbox messages, campaigns and local chapters move to the chapter it was
  part of. A top-level chapter that still has any of these cannot be
  deleted until they are moved or removed.

## Currencies

Each **national** chapter can have its own **Currency** *(super admin)*.
State and local chapters use their national chapter's currency. A chapter
with no currency uses the site's.

- Dues, charges and donation items that **Belong to** a chapter are priced
  in its currency. Items for the whole site stay in the site's currency.
- Receipts always use the payment's own currency.
- Totals are never added across currencies. Reports, the dashboard and
  System health show one total per currency, one under the other.
- A chapter's currency is locked once it has a payment item or a payment.

See [Payments](payments.md).

## Choose your country

An optional chooser in the header for sites with chapters in more than one
country. **Admin → Design → Choose your country** *(super admin)*. Off by
default.

- Visitors pick from the countries that have a published chapter.
- That country's news and events then come first on the home page, on
  `/news` and on `/events`. Nothing is hidden: everything else follows.
- Nobody has to choose. The site never waits for a choice and works the
  same without JavaScript.
- **Clear** (in the header) or **Show in date order** (on the lists) puts
  everything back in date order.
- The choice is kept in a small cookie on the visitor's device. It holds
  only the country code, is set only when the visitor asks for it, and is
  never shared. That is why it needs no cookie banner.

## Public member check

An optional form on `/verify` where anyone can type a member number.
**Admin → Settings → Membership → Public member check** *(super admin)*.
Off by default.

- It answers only for members who allowed it under **My account → Email
  preferences → Let anyone check my membership by my number**. That box
  starts off for every member.
- It shows only the member's name, whether their membership is current and
  their chapter. Nothing else.
- For every other number it says "No public record". Visitors cannot tell
  an unknown number from a member who did not allow checks.
- One address can make 10 checks an hour.
- Checking a full member card, with the photo, still needs the QR code on
  the card.
