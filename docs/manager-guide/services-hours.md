# Services and opening hours

Permission: **content**. Part of the **Services and opening hours** feature
(on by default for a business site; see [Site kind and features](site-kind-features.md)).

Your services, with prices and durations, appear at **/services** (one page
each) and in the **Services** and **Price list** page sections. Your opening
hours appear in the **Hours and location** section, on the booking form and,
for search engines, in the background of the home page.

![Services](../images/admin-services.webp)

## Adding a service

**Bookings and services → Services → New service**:

- **Name**, **Summary** (one or two sentences for lists) and **Description**.
- **Price shown as**: a fixed price (£45), **From** a price, a **range**
  (£45 to £90), **Price on request**, or **No price**. Type prices in the site
  currency, for example `45` or `12.50`. The currency is set in
  [Site settings](settings.md).
- **Duration in minutes**: leave it empty when it varies. It shows as "1 hr 30 min".
- **Category**: groups services on the services page and in the price list.
- **Image**, **Featured** (featured services come first in the Services
  section) and **Can be booked or asked about** (shows a **Book** button
  while [bookings](bookings.md) are on).
- **Status**: drafts are not shown anywhere.

## The services page

**Introduction on the public page**, below the list of services, is the
sentence under the heading of `/services`. Change it, or empty the box to show
none.

A service that can be booked has an **Ask to book** button. Any other service
shows your own [header button](header-footer-menus.md#the-header) when you have
set one, otherwise **Contact us**.

## Who offers a service

On a team member's page under **Content → Team** (called Leaders on a
charity site), tick the services they offer. The service page then lists them
with links to their profiles, and their profile lists their services.

## Opening hours

**Bookings and services → Opening hours → Add a location**. Give it a name,
the address, a phone number, an email address and a map link (a `https://`
link to the place on a map service). Then set the **weekly hours**: tick
**Closed** for closed days, or give up to two periods a day (for example 9:00
to 12:30 and 13:30 to 17:00). A period that closes after midnight, such as
22:00 to 02:00, runs into the next day. Times are in the site time zone.

![Opening hours](../images/admin-hours.webp)

### Holidays and special hours

Under **Holidays and special hours** on a location, add a day or a range of
days (leave **Last day** empty for one day), a label such as "Bank holiday",
and either **Closed** or **Open at special times**. These replace the weekly
hours on those days. They show on the site for the next 60 days and drop off
by themselves when they are over.

### "Open now"

The Hours and location section and the booking form show a status line, such
as "Open now, closes at 17:00" or "Closed, opens Monday at 9:00". It is worked
out from the weekly hours and the exceptions each time the page is shown.

### Search engines

While the feature is on, the home page, the services pages and any page with
an Hours and location section carry your opening hours, address and phone
number in the schema.org *LocalBusiness* format, which search engines use for
maps and opening times. Nothing is shown on the page itself.

## The sections

See [Pages and the page builder](page-builder.md#business):
**Services** (cards or a list, one category or all), **Price list** (rows
with the price at the right, grouped by category) and **Hours and location**.
