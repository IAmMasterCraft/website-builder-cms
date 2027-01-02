# Certificates

Permission: **members**. Feature: **Certificates** (off until a super admin
switches it on in [Site kind and features](site-kind-features.md); it needs
**Membership**).

Two kinds of certificate print on an A4 landscape page with your seal, a
border in your theme's colours, the signatures, a certificate number and a
**QR code**. Anyone who scans the code sees whether the certificate is
genuine and still valid. There is no PDF file on the server: the print page
has a **Print or save as PDF** button, and the browser's **Save as PDF**
makes the file.

## Membership certificates

Every active member with a member number has a membership certificate in
their account, next to their card (**Certificate** in the account menu).
It shows their name, member number, membership type, chapter and the date
they joined, the signatory title and signature image from
[Membership settings](members.md#membership-settings), and the QR code.

- The certificate gets its number the first time it is opened, by the
  member or by an admin.
- It always shows the member's current details: if they change their name
  or move to another chapter or type, the next print shows the change.
- To print a member's certificate yourself, open the member and click
  **Print certificate**.

When the QR code is scanned the check page says:

- **Valid certificate** while the membership is current (the card's
  "valid until" date has not passed);
- **Membership expired** once that date has passed;
- **Not a valid certificate** for a suspended or deleted account, a wrong
  code or an unknown number.

It shows the member's name, member number and "valid until" date: no more
than the card check shows. Deleting a member's account deletes their
certificate.

**Revoking a certificate's QR code.** On the member's page, **Regenerate
card code** gives the card and the membership certificate new codes at
once: the QR codes on the copies printed before then show **Not a valid
certificate**. The certificate keeps its number; print it again (and ask
the member to) so the new QR code is on it.

While the Certificates feature is off, every certificate QR code opens a
plain "page not found": switch the feature back on and the codes work
again.

## Inauguration certificates

**Admin → Members → Certificates** lists the inauguration certificates of
your chapters: **Current**, **Replaced** and **All**, with a search, a
chapter filter and **Export CSV**. Each chapter's admin page
(**Content → Chapters** → the chapter) also lists its certificates.

### Issuing an inauguration certificate

Only admins who work on the whole site (not limited to chapters) with the
members permission can issue and reissue certificates.

1. Click **Issue a certificate** (on the Certificates screen, or on the
   chapter's admin page).
2. Choose the **chapter**, the **level** (for example National, Zonal,
   State or province, Cell or local: the list is in Certificate settings)
   and the **date of inauguration**.
3. Give one or two **signatories**: a name and a title each. If Certificate
   settings has a signature image for that place, tick **Print the
   signature image**; otherwise a line is printed for a handwritten
   signature.
4. Click **Issue certificate**, then **Print or save as PDF**.

A chapter has one current certificate. The chapter's name is printed as it
was when the certificate was issued.

### Reissuing

Open the current certificate and click **Reissue** to change the level,
date or signatories, or to print the chapter's new name. The new
certificate gets a new number and QR code. The old one is marked
**Replaced**: when its QR code is scanned the check page says it was
replaced and is no longer valid. If a chapter is deleted, its certificate
stays in the list, and its check page says it is no longer valid.

Issuing and reissuing are in the [audit log](audit-log.md).

### Chapter admins

A chapter admin with the members permission sees, opens and prints the
certificates of their chapters, and prints their members' membership
certificates. They cannot issue or reissue certificates, or open another
chapter's certificate.

## Certificate settings

**Admin → Members → Certificate settings** *(super admin)*:

- **Title** and **Wording** of each kind. Write one paragraph per line. A
  line holding only a placeholder, such as `{name}`, prints large.
  Placeholders: for membership `{name}`, `{member_number}`,
  `{membership_type}`, `{chapter}`, `{join_date}`, `{date}` and `{site}`;
  for inauguration `{chapter}`, `{level}`, `{date}`, `{site}` and
  `{chapter_word}` (your word for a chapter). Anything else in curly
  brackets is refused. Names are always printed as plain text.
- **Levels**: the level wording offered on the issue form, one per line.
- **Signatory 1 and 2**: the names and titles suggested on the issue form,
  and a **signature image** for each (a PNG with a transparent background
  works best; only admins with the members permission can open these
  images).
- **Border**: Classic (double rule), Ribbon (bold frame with corner marks),
  Engraved (fine patterned band) or Simple (one thin line), drawn in your
  theme's colours.
- **Seal or logo**: printed at the top in a circle. Until you add one, the
  site logo is used.

Changes show on every certificate the next time it is opened or printed.
The seal and signature images show in the media library as used by
Certificate settings, so they cannot be deleted from there while in use.
The membership certificate's signatory and signature are the ID card's, in
[Membership settings](members.md#membership-settings).

## Your own artwork

If you already have a designed certificate (with your signatures, seal and
border on it), use it as it is: **Certificate settings → Use your own
artwork** *(super admin)*. The member card has the same screen, for its
front and its back: **Membership settings → ID card artwork**.

1. Upload the finished picture, without any names on it. For a certificate,
   3508 × 2480 pixels fills an A4 page.
2. List what Gather prints on top: text, placeholders such as `{name}`, or
   both. Write a placeholder in capitals (`{NAME}`) to print it in capitals.
   `{photo}` and `{qr}` go on a line of their own.
3. Set where each line goes. **Left**, **Width** and **Size** are percent of
   the picture's width, **Top** is percent of its height. A long name is
   printed smaller so that it stays inside the width.
4. Click **Save and see the example**, and adjust until it fits.

A line whose placeholder has no value, for example the chapter of a member
without one, is left out. On the inauguration certificate `{person_1}`,
`{person_2}` and `{person_3}` are names typed when the certificate is
issued, such as the chapter's coordinators. The issue form does not ask for
signatories, because your picture carries them.

Keep the `{qr}` code on the certificate so that it can still be checked:
at least 7 % of a certificate's width, or 13 % of a card's. Members can open
the pictures of the membership certificate and the card; only admins with
the members permission can open the inauguration picture. Remove the picture
to go back to Gather's own design.

## Printing tips

- Choose **A4**, **Landscape**, scale **100 %** and no margins (the page
  sets them). Tick **Background graphics** so the border and colours print.
- **Save as PDF** in the print dialog keeps a copy to email.
