# Getting started: your kind of site and the demo content

Gather builds three kinds of site. The installer asks which one you are
making, suggests three themes that suit it, and offers demo content for that
kind so you can see how everything fits together before you add your own.

| Kind | For | Leads the home page | Demo |
|---|---|---|---|
| **Charity or association** | Community groups, clubs, charities, societies | Events and news | Harbourside Community Association |
| **Business or service** | Salons, clinics, studios, trades, cafés, consultants | Services and opening hours | Quayside Kitchen, a cookery school and caterer |
| **Creator or publisher** | Photographers, writers, magazines, podcasters | Your work, the latest issue and episodes | Tidewater Studio, a photography and publishing studio |

The kind only sets starting points: which features are on, the menus and
home page of the demo, the wording ("Join us", "Book" or "Subscribe") and
the suggested themes. You can change the kind and any feature later under
[Site kind and features](site-kind-features.md); nothing is deleted when you
do.

## Installing

1. **Database** and **Administrator**: see the install guide for your
   hosting ([cPanel](../install-cpanel.md), [aaPanel](../install-aaPanel.md),
   [a VPS](../install-vps.md)).
2. **Kind of site**: choose one of the three.
3. **Theme**: the first three are suggested for your kind. Any theme can be
   changed later under [Design](design.md).
4. **Content**: load the demo for your kind, or start with an empty site.

## What each demo contains

All demo content is fictional and written for Gather. The photos are the
credited demo photos that ship with Gather (see `CREDITS.md`). The demo
states no made-up figures: where a page shows numbers, they are counted from
the site itself (events, branches, groups, photos).

### Charity or association

News, blog and project posts, events with registration, photo albums,
downloads, leaders, awards, questions, branches and groups, three demo
members, a radio station, messages, payments, a home page, About, Get
involved, Contact and Membership pages, and the menus.

![The charity demo home page](../images/site-home-charity.webp)

### Business or service

- **Services** with each kind of price: fixed, "from", a range and "on
  request". See [Services and opening hours](services-hours.md).
- **Opening hours** for one location, with a closed day coming up.
- **The team**, and the services each person offers.
- **Booking requests**: one new, one replied to and one confirmed. See
  [Bookings](bookings.md).
- **Testimonials**, marked as samples: visitors never see them, only you in
  the page preview. See [Testimonials](testimonials.md).
- Questions, a photo album, a home page led by services and opening hours,
  About, Prices and Contact pages, and the menus.

![The business demo home page](../images/site-home-business.webp)

### Creator or publisher

- **Portfolio projects** in three disciplines, some with a gallery. See
  [Portfolio](portfolio.md).
- **Two authors** and their articles, a short series and **one magazine
  issue** with its contents in order. See [Publishing](publishing.md).
- **A podcast** with two short episodes. Their audio is a few seconds of
  tones made for Gather, not a recording. See [Podcast](podcast.md).
- **Newsletter topics and three subscribers** (not members). See
  [Newsletter subscribers](newsletter.md).
- A home page led by your work, the latest issue and the latest episodes,
  About and Contact pages, and the menus.

![The creator demo home page](../images/site-home-creator.webp)

## Samples in the admin

Everything the demo added carries a **Sample** label in the admin lists and
at the top of its edit page, so you can tell it apart from your own work.
Quotes from the demo are sample testimonials (hidden from visitors), and the
partners in a demo Partners and sponsors section are marked *These are
sample logos* in the page builder.

## Removing all demo content *(super admin)*

When you are ready, go to **System → Demo content** (`/admin/settings/demo`).

![The Demo content screen](../images/admin-demo-content.webp)

The screen lists what the demo added. Tick **I understand that the demo
content is deleted for good** and click **Remove all demo content**. It
removes:

- every record the demo created (pages, posts, services, projects, menus,
  members, bookings, subscribers and so on) and every photo and audio file
  it added;
- the settings it changed, such as the site name and contact details, which
  go back to what they were before. A setting you have changed since stays
  as you set it.

Your own content is never touched. If something of yours still uses a demo
record (a demo photo on one of your pages, a comment on a demo post, your
own link inside a demo menu), that demo record is kept, stays marked as a
sample, and the screen tells you how many were kept. Change or delete those
yourself, then remove the demo again to clear what is left.

The removal is written to the [audit log](audit-log.md). Take a
[backup](backups.md) first if you might want the demo back.

## Loading a demo from the command line

For a site with no content yet, a technical person can load any kind's demo:

```bash
php bin/demo you@example.org                     # the demo for the site's kind
php bin/demo you@example.org --kind=business     # or charity, creator
```

With a different kind, the site is switched to that kind and its default
features first. Removing the demo puts the kind and features back too,
unless you have changed them since.

## Starting from an empty site

The home page then shows your latest events, news and photos automatically
until you build one. In the page builder, **Start from** offers a
**Business home** and a **Creator home** starter (when their features are
on) with the same sections as the demos, without the demo's words and
pictures. See [Pages and the page builder](page-builder.md).
