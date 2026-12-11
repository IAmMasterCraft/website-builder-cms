# Expense claims

Permission: **expenses**. Feature: **Expense claims** (off until a super
admin switches it on in [Site kind and features](site-kind-features.md); it
needs **Membership**).

People who spend their own money on work for the organisation claim it
back: they list what they paid for, attach the receipts and give the bank
details to pay into. An admin checks the claim, may ask a question,
approves it and marks it paid with the date and the payment reference.

## Who can claim

- **Any admin**, from **Admin → Payments → My expense claims → Make a
  claim**, whatever their permissions. Chapter admins choose one of their
  chapters; admins of the whole site can choose any chapter or none (the
  whole organisation).
- **Officers** (members marked as [Officers](members.md#officers)), from
  **Expense claims** in their account. Their claim is always for their own
  chapter.
- **Partner groups** (group accounts), only when a super admin ticks
  **Partners can claim expenses** in [Expense settings](#expense-settings).
  They choose the chapter the work was for, or none.

A former Officer, or a group after the switch goes off, still sees their
earlier claims and can answer a question, but cannot make new ones.

## What a claim holds

- **What was the work?** (one line) and optional **Details**;
- the **chapter** the work was for: its admins handle the claim;
- **lines**: a description, the cost of one and how many (up to two
  decimals with a full stop, for example 2.5 hours; a comma is read only
  as a thousands separator, as in 1,500, so "2,5" is refused). Up to 30
  lines;
- up to three **receipts** (PDF or photos, 5 MB each), private files like
  [proposal files](proposals.md#what-a-proposal-holds): only the claimant
  and the admins who handle the claim can open them;
- the **bank details**: the name on the account, and either the bank and
  account number or **other payment details** (sort code, IBAN and BIC,
  mobile money).

**Totals are worked out by Gather**: each line is the cost times the
quantity (rounded to the nearest penny, kobo or cent), and the claim total
is the sum of the lines. Nothing typed as a total is used.

**Currency.** A claim is in its chapter's currency (see
[Currencies](chapters.md#currencies)); local and state chapters use their
national chapter's. A claim for no chapter is in the site's currency
([Payment settings](payments.md#payment-settings)). The currency is kept
with the claim, so a later change of the chapter's currency does not alter
it.

## Statuses

- **Submitted**: waiting for an admin to check it. The claimant can still
  change it or withdraw it.
- **Question asked**: an admin asked something. The claimant answers in
  their claim (and may change it at the same time); the answer sends it
  back as **Submitted**, and the handlers get an email.
- **Approved**: agreed, waiting to be paid. It can no longer be changed or
  withdrawn.
- **Paid**: paid, with the **date** and the **payment reference** (for
  example the bank transfer reference).
- **Declined**: not paid. A **note is required** to say why.
- **Withdrawn**: the claimant withdrew it before it was approved.

The claimant gets an email at every status change, with your note or
question. **Nobody handles their own claim**: an admin who made a claim
cannot ask about, approve, pay or decline it; another admin does.

## Handling claims

**Admin → Payments → Expense claims** opens on **Open** claims (submitted,
asked about or approved). Tabs: **To check**, **Question asked**, **To
pay**, **Paid**, **Declined**, **Withdrawn** and **All**. Filter by
**claimant**, chapter, the date the claim was sent (from and to), or search
by the work, the claimant or the payment reference. The bell and the
**Expense claims** link count the claims waiting for you: new ones and
approved ones waiting to be paid (your own claims are not counted).

At the top, **Paid** and **Outstanding** (submitted, asked about or
approved, not yet paid) show **one total per currency**, for the filters
you chose. Amounts in different currencies are never added together.

Open a claim to see its lines, receipts, bank details and history. Under
**Decision** choose what next:

- **Ask the claimant a question** (write the question in the note);
- **Approve**;
- **Mark as paid** (enter the **date paid** and the **payment reference**);
- **Decline** (write the reason in the note).

If the claimant changes the claim while you have it open (new lines, a new
total or receipts), saving the decision is refused with "The claim changed
while you were looking at it: check it again". Reload the claim, check
what changed and decide again.

**Export CSV** downloads the claims shown (with the same filters): one row
per claim, with its currency, total, lines, status, dates and payment
reference. It never contains bank details.

**Chapter admins** with the expenses permission see and handle only claims
of their chapters (and the chapters below them), and open only those
claims' receipts. Claims for no chapter are for admins of the whole site.

## Bank details

Bank details are stored only on the claim, encrypted, and shown only to
the claimant and the admins who handle that claim. They are never put in
emails, the history, the CSV export or the audit log, and a note or answer
that repeats the account number is refused: keep them in the bank details
fields.

That check is **best effort**: it looks for the account number and
IBAN-like codes, so short numbers (a sort code, a short account number)
can slip through. Never type bank details into a note, the claim's title,
its details or its lines. A note refused for holding bank details is not
kept on the form either: type it again without them.

While an admin [views the site as a member](members.md), the member's
expense claims and receipts are closed: open them in **Admin → Expense
claims** (with the expenses permission) instead.

They are **removed automatically**:

- at once when a claim is **declined** or **withdrawn**;
- a set number of days after the payment date of a **paid** claim (90 by
  default; see [Expense settings](#expense-settings)), by the nightly
  scheduled job (cron, see [System health](system-health.md)). This runs
  even while the feature is off.

Removing them clears them from the live database only. The sealed
(encrypted) bank details stay in the database **backups** made before they
were removed, until those backups expire (see [Backups](backups.md)).

## Records and deleted accounts

**Paid claims are accounting records.** They cannot be deleted until the
accounting-records period in [Payment settings](payments.md#payment-settings)
(**Keep receipts of deleted members for**, 7 years by default) has passed
since the payment date. Declined and withdrawn claims can be deleted at
any time (**Delete claim** on the claim).

When a claimant's account is deleted:

- their **paid** claims stay, with the claimant's name as it was, the
  lines, totals, payment date and reference, and the decision history. The
  bank details are removed, the claimant's own answers are removed from
  the history, and their name in admins' notes becomes "the claimant".
  The same happens to the last note shown on the claim. The receipts are
  deleted once the accounting-records period has passed;
- every other claim of theirs (waiting, asked about, approved but not yet
  paid, declined or withdrawn) is deleted with its receipts and history.

A claimant's data download includes their claims, their bank details while
they are kept, and the history with their own answers (not admins' notes).

## Expense settings

**Admin → Payments → Expense settings** *(super admin)*:

- **Partners can claim expenses**: group accounts can make claims (off by
  default).
- **Days before bank details are removed from a paid claim**: 0 to 365,
  default 90, counted from the payment date.
