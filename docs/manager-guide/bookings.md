# Bookings and enquiries

Permission: **bookings** (super admins always have it). Part of the
**Bookings and enquiries** feature (on by default for a business site).

Customers ask for a booking, or ask a question, with the form at **/book**.
They do not need an account. A request is not a reservation: it arrives in
**Bookings and services → Bookings**, and you confirm a time by email. The
header's **Book** button and the **Book** buttons on services open the form.

![Bookings](../images/admin-bookings.webp)

## What the customer sends

A booking or a question, the service (optional), up to three days that suit
them with a time of day, their name, email, phone (optional) and a message.
They must tick that you may use their details to answer the request. If they
tick **Email me a copy**, they get the **Booking request copy** email with
their reference (for example `BK-7Q4M9C`); it says nothing is booked yet.

The form is protected like the contact form: a hidden trap field, a time
check and at most five requests an hour from the same network address.

## The inbox

The list shows new requests first, then the rest by date. Filter by status
(**New**, **Replied**, **Confirmed**, **Declined**, **Completed**) or search
by reference, name, email or text. **Coming up** lists the next confirmed
bookings. New requests are counted in the bell and on the menu.

Open a request to see the details, the history (every email and change), and
the actions:

- **Confirm a time**: the date and time (site time) and the duration (the
  service's duration is suggested), with an optional note. The customer gets
  the **Booking confirmed** email with a calendar file (`.ics`) attached, so
  they can add it to their calendar. To move a confirmed booking, use
  **Change the time**: they get a new confirmation and calendar file.
- **Reply by email**: to ask a question or offer other times. The request
  becomes **Replied**.
- **Decline the request**: with an optional reason or another suggestion
  (the **Booking declined** email).
- **Mark completed** when it has happened, and **Reopen** a declined or
  completed request (no email is sent).
- **Notes**: for the team only.
- **Delete**: removes the request and its history.

Replies go out from the site's sender address with your contact address as
the reply-to, so the customer's answer reaches you. The wording is in
[Email templates](email-templates.md) (group **Bookings**).

![A request](../images/admin-booking.webp)

## Emails about new requests

Admins with the bookings permission get one email listing new requests, at
most every 15 minutes. Untick **Email me about new requests** at the bottom
of the Bookings page to stop them for yourself.

## Export

**Export CSV** downloads the requests (the current status filter applies),
for a spreadsheet. Cells that a spreadsheet would treat as a formula are
written as text. Exports are recorded in the [audit log](audit-log.md).

## Booking settings

*(super admin)* **Bookings and services → Booking settings**: how many months
requests are kept after they end (24 by default; 0 keeps them until you
delete them). Declined and completed requests count from when they were
closed, confirmed ones from the appointment, unanswered ones from their last
change. Old requests are removed every night.
