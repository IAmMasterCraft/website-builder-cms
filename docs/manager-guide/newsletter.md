# Newsletter subscribers

Permission: **communications**. Part of **Campaigns and newsletter** (see
[Site kind and features](site-kind-features.md)).

Anyone can get your newsletter with just an email address: no account and no
membership. Subscribers are kept apart from members. You send to them with an
ordinary [campaign](campaigns.md).

## How people sign up

- The **/newsletter** page (the **Subscribe** button in the header of a
  creator or publisher site leads there).
- The **Subscribe** page section (**Creator → Subscribe** in the
  [page builder](page-builder.md)): a heading, a short text and the form, with
  or without a first-name field and topic choices.
- The **Get new posts by email** box at the end of every post.

Sign-up is **double opt-in**: Gather emails a confirmation link and sends
nothing else until it is opened. The link works for 7 days; sign-ups that are
never confirmed are removed after 8. The screen says "Check your inbox"
whatever the address, so the form never reveals who is on the list. An
address that is already subscribed gets a link to its preferences instead.
Both emails (**Confirm your subscription** and **Already subscribed**) can
be edited in the Newsletter group of [Email templates](email-templates.md).

The forms are protected like the contact form: a hidden trap field, a time
check, a limit per connection and a limit of emails per address per day.

## Topics

**Communications → Newsletter topics**: for example *New writing*,
*Exhibitions* and *Podcast*. Topics ticked **Ticked on the sign-up form** are
pre-selected, and are given to people who sign up where no choice is shown
(such as the end-of-post box). With no topics at all, the form simply asks
for an email address.

## The preference centre

Every confirmation and "already subscribed" email links to the subscriber's
**preference centre**, where they can change their first name and topics,
**unsubscribe from everything**, **download their data** (a JSON file) or
**delete their data**. The unsubscribe page reached from a campaign email
does not show that link (emails get forwarded); it offers **Email me a link
to manage my preferences** instead, which sends the link to the address.

The links are personal: they are signed with a secret kept for each
address. When a subscriber is deleted, or signs up again and confirms, a new
secret is made and every preference and unsubscribe link sent before stops
working. Signing up again changes nothing on the record (name, topics,
status) until the new confirmation link is opened.

## The subscribers screen

**Communications → Subscribers** lists subscribers with tabs for
**Subscribed**, **Waiting for confirmation** and **Unsubscribed**, a search
and a topic filter.

![Subscribers](../images/admin-subscribers.webp)

- **Export CSV**: the current tab and topic as a spreadsheet.
- **Data**: everything stored about one subscriber (for a data request).
- **Unsubscribe**: stops all newsletters to the address.
- **Delete**: erases the subscriber. If they had unsubscribed or complained,
  the address stays on the [suppression list](email-settings.md) so it is
  never mailed again by mistake.

Addresses that bounce or complain are suppressed automatically, as for
members, and are marked in the list.

## Sending a newsletter

Create a [campaign](campaigns.md) and choose the audience **Newsletter
subscribers**, with **All subscribers** or one topic. Only confirmed
subscribers receive it. Every email carries a one-click unsubscribe link and
the `List-Unsubscribe` and `List-Unsubscribe-Post` headers, so mail apps can
show their own **Unsubscribe** button. If someone unsubscribes after the
campaign was queued, they are skipped when it is sent.
