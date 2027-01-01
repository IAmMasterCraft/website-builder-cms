# Inbox

Permission: **enquiries**.

Messages sent with the website's contact form (the **Contact** page section)
arrive in **Admin → Inbox**. They are also emailed to the contact address
in [Site settings](settings.md), but the inbox keeps them all in one place
with your replies.

![Inbox](../images/admin-inbox.webp)

## Confidential concerns

A Contact section can be set to **Confidential concerns (safeguarding,
whistleblowing)** under *What the form is for*. Its form lets people leave
their name and email out. Concerns are marked **Confidential** in the inbox
and **only super admins can see them**: other admins with the enquiries
permission never see them listed, counted or opened. The email that goes out
(to the safeguarding email in [Site settings](settings.md#contact)) only says
that a concern arrived. A concern sent without an email address cannot be
answered from the inbox.

## Reading messages

The list can show **all**, **unread** or **replied** messages, and has a
search box. Unread messages are counted in the bell at the top and on the
dashboard.

Click a message to read it. It is marked as read (**Mark as unread** puts it
back). **Delete** removes it.

## Replying

On the message page, under **Reply by email**:

1. The **Subject** is filled in for you.
2. Type **Your reply**.
3. **Send reply**.

The reply is emailed to the sender from the site's sender address, with your
organisation's contact address as the reply-to, so their answer reaches you.
Replies are kept under the message (marked **replied**). The wording around
your reply comes from the **Reply from the inbox** [email
template](email-templates.md).

![A message](../images/admin-inbox-message.webp)

## Following up enquiries

With the feature **Enquiry pipeline** on (a super admin ticks it under
[Site kind and features](site-kind-features.md)), every message also has a
place for the work that comes after it. Nothing changes for the people who
write to you. Confidential concerns are never part of it.

On the message page, under **Progress**:

- **Stage**: New, In review, Contacted, Qualified or Closed. Any stage can
  follow any other. Answering a new message from the inbox moves it to
  Contacted.
- **Responsible person**: one of the admins who can open it. They get an email
  when a colleague gives it to them.
- **Follow up on**: that morning, the responsible person gets one email with
  everything that is due. The dashboard shows it too.

If a colleague changed something while you had the message open, saving keeps
their change and adds yours. Only what you changed yourself is replaced.

**Notes and history** keeps internal notes and every change. The sender never
sees them, and they are not in the export.

**In the list** you can search by name, organisation, email or words, and narrow
it down by stage, responsible person, business or product, topic, dates, and
what is due.

**Sent twice?** The same message from the same address within a day is kept
once.

**Your emails**: the responsible person always gets an email about a new
enquiry. Tick **Email me about every new enquiry** under the list if you want
them all. The emails say where the enquiry is, not what it says.

### Export

**Export** downloads the list as you filtered it, for a spreadsheet. It needs
the extra permission **Export enquiries**, which only super admins have at
first. Every export is written to the [audit log](audit-log.md). A chapter
admin cannot export.

### Enquiry settings

*(super admin)* **Admin → Enquiry settings**:

- **Who gets new enquiries**: a person for everything, and a person for each
  topic (the answers of the first dropdown in your contact form). The person of
  the [business or product](businesses-products.md) it is about comes first.
- **How long enquiries are kept**: 6 to 84 months after the last activity, or 0
  to keep them until you delete them. What is past the limit is deleted every
  night, with its replies and notes. An enquiry with a follow-up date still to
  come stays, and confidential concerns are never deleted by this.
- **The page with your enquiry form**: where buttons of a business or product
  without a website lead.

## Spam

The contact form has protection built in (a hidden trap field, a time check,
and at most five messages an hour from the same network address), so very
little spam gets through. If some does, just delete it.
