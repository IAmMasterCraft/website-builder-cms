# Site kind and features *(super admin)*

Gather builds three kinds of website. Its features can each be switched on
or off. Open **Admin → System → Site kind and features**.

![Site kind and features](../images/admin-features.webp)

## Kind of site

| Kind | For | On by default |
|---|---|---|
| **Charity or association** | Community groups, clubs, charities, unions, churches | Everything: membership and ID cards, dues, birthdays, messages, jobs, radio, events, gallery, downloads, leaders, awards, branches, donations, campaigns, comments |
| **Business or service** | Shops, studios, clinics, trades, consultants | Team, gallery, downloads, campaigns. Membership, payments, birthdays, radio, jobs, awards, branches, donations and events are off |
| **Creator or publisher** | Writers, artists, magazines, podcasters | Portfolio, publishing, podcast, gallery, campaigns and newsletter, comments. Membership-type features are off |

You choose the kind when you install Gather, and you can change it here at
any time. The kind decides:

- **Which features are on**, if you tick **Also switch the features to this
  kind's defaults**. Untick it to keep your own switches.
- **Some public wording**. For example, a charity has **Leaders** and *Our
  leaders*; a business or creator has **Team** and *Our team*. The admin
  screens keep their usual names.
- **The header button**, unless you set [your own](header-footer-menus.md#the-header):
  - charity: **Join us** (when membership is on);
  - business: **Book**, which leads to your Contact page;
  - creator: **Subscribe**, which leads to the newsletter sign-up page (when campaigns and newsletter are on).
- **The three themes** suggested under [Design](design.md).
- **The demo content** the installer offers, with its menus and home page
  (see [Getting started](getting-started.md)).

Sites installed before site kinds existed are a **Charity or association**
with every feature on, so nothing changes for them.

## Features

Tick a feature to switch it on, untick it to switch it off, then click
**Save features**. **Reset to this kind's defaults** goes back to the
defaults for your kind of site.

When a feature is off, Gather hides it everywhere:

- its pages answer "not found", including addresses visitors bookmarked;
- its items leave the menus, the admin menu and the sitemap;
- section buttons that point to it are hidden;
- its page builder sections are hidden: visitors do not see them, and the
  builder marks them "switched off";
- its admin permissions are hidden. Admins keep them for when the feature
  comes back;
- its dashboard cards, quick actions and search results are hidden;
- its email templates are hidden and its emails are not sent;
- its scheduled jobs do not run.

**Nothing is deleted.** Members, events, photos, payments and all other
content stay in the database. Switch the feature back on and everything
returns as it was.

**AI assistant** is off for every kind of site. It needs an account with an AI
company: see [The AI assistant](assistant.md).

Some features need **Membership and ID cards**: payments and dues,
birthdays, messages and jobs. If membership is off, they stay hidden even
when ticked; the screen says so.

Always on: pages, posts, FAQs, testimonials, the media library, menus,
design and settings.

**Services and opening hours** and **Bookings and enquiries** are on by
default for a business, and off for a charity or association until you tick
them (see [Services and opening hours](services-hours.md) and
[Bookings and enquiries](bookings.md)).

**Portfolio**, **Publishing** and **Podcast** are on by default for a creator
or publisher, and off for the other kinds until you tick them (see
[Portfolio](portfolio.md), [Publishing](publishing.md) and
[Podcast](podcast.md)). The newsletter for people without an account is part
of **Campaigns and newsletter** (see [Newsletter subscribers](newsletter.md)).

**Volunteering** and **Membership type changes** are off for every kind
until you tick them; both need **Membership** (see
[Volunteering](volunteering.md) and
[Membership type requests](members.md#membership-type-requests)).

**Project proposals** and **Reports** are off for every kind too, and also
need **Membership** (see [Project proposals](proposals.md) and
[Reports](reports.md)).

**Certificates** is off for every kind too, and needs **Membership** (see
[Certificates](certificates.md)).

**Expense claims** is off for every kind too, and needs **Membership** (see
[Expense claims](expenses.md)). Bank details of paid claims are still
removed on time while it is off.

**Enquiry pipeline**, **Businesses and products** and **Case studies** are
off for every kind too. The first adds stages, a responsible person, reminders
and an export to the [Inbox](inbox.md#following-up-enquiries). The second adds
[businesses and products](businesses-products.md). The third adds fields to the
[Portfolio](portfolio.md#case-study-details) and needs it. A limit on how long
enquiries are kept still works while Enquiry pipeline is off.

**Partner tools** is off for every kind too, and needs **Membership** and
**Chapters (branches) and groups** (see [Partner tools](partner-tools.md)).
It adds products and services, openings, programmes and referral links for
group accounts. The group pages themselves (`/groups/<url-slug>`) belong to
groups and stay while it is off.

When **Comments** is on and **Membership** is off, readers comment with a
**reader account**: they give a name and an email and sign in with a link
(see [Comments](comments.md#reader-accounts)).

## Good to know

- Switching a feature off does not unsubscribe anyone or cancel anything.
  For example, dues reminders simply pause.
- A switched-off feature's menu items stay in the menu manager, so they
  reappear in the right place when you switch the feature back on.
- Every change is recorded in the [audit log](audit-log.md).
