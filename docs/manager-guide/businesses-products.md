# Businesses and products

Permission: **content**. Part of the **Businesses and products** feature, which
is off until a super admin ticks it (see
[Site kind and features](site-kind-features.md)).

Use it when your organisation runs several businesses, sells products that
have a website of their own, or works with partners. You describe each one
once. Its card, menu items and buttons all follow that one record, so a
changed website address is changed everywhere at once.

## Adding one

**Admin → Businesses and products → New business or product**:

- **Name** and **Short description**: shown on its card.
- **Short name for links**: made from the name. Its permanent link is `/go/`
  followed by this, for example `/go/harbour-care`. It cannot be changed
  later, because links use it.
- **Official website**: see [The website address](#the-website-address).
- **Button text**: for the button to the website. Blank means "Visit
  website". While there is no approved website, the button opens your enquiry
  form and always says "Make an enquiry".
- **While it has no approved website**: show a button to your enquiry form,
  or no button.
- **How far it is**: Available, Pilot, In development or Coming soon, or not
  shown.
- **Category**: type one, or choose one you used before.
- **Logo** and **Image**, from the [media library](media-library.md).
- **Who answers enquiries about it**: that person becomes responsible for new
  enquiries about it (while **Enquiry pipeline** is on; see
  [Inbox](inbox.md)).
- **Status**: **Draft** and **Archived** ones are not shown anywhere.
- **Order**: lower numbers come first.

## The website address

An address that is wrong, or not ready, must not reach visitors. So the one you
type is only a proposal until a **super admin** approves it:

1. Save the record with the **Official website** filled in. It must start with
   `https://`.
2. The list shows **waiting for approval**, and super admins see it on their
   dashboard.
3. A super admin opens the record, checks the address under **Website visitors
   get**, and clicks **Approve this address**.

If you change an approved address, visitors keep getting the old one until the
new one is approved. **Withdraw the approval** stops sending visitors there at
once. Both are written to the [audit log](audit-log.md).

## Showing them

- **Cards**: add the section **Business → Businesses and products** in the
  [page builder](page-builder.md). Choose a category or all of them.
- **Menus**: **Add an item → Content item** and choose it. The item leads
  straight to the approved website. It is hidden while there is nowhere to go.
- **Buttons**: in the page builder, click a link field and choose it from the
  list, or type its permanent link (`/go/its-name`). The button is hidden while
  there is nowhere to go. The same works for the header button.
- **Texts**: link words to `/go/its-name`.
- **Your contact form**: tick **Ask which business or product it is about** in
  the Contact section. Buttons that lead to the form choose it already.

They have no page of their own on your site. Make an ordinary
[page](page-builder.md) if one needs more than a card.
