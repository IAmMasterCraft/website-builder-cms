# The AI assistant

Tell the assistant what you want changed, in your own words. It looks at the
site, prepares the change and shows it to you. **Nothing that visitors see
changes until a person approves it.**

It is off until a super admin sets it up. It needs an account with an AI
company, which charges you for what the assistant uses.

## Asking for a change

Open **Admin → Assistant**, write what should change, and click **Send**.
For example:

- *Add our open day on 14 March, 10am to 2pm, to the events.*
- *Our phone number is now 01632 960555. Change it everywhere.*
- *Make the text about volunteering on the home page shorter.*

The work starts within a minute and goes on in the background, so you can leave
the page. **Stop** ends it after the step it is on. If the assistant asks
something, answer below the conversation. Start a new conversation for a new
subject: long conversations cost more.

The assistant only states what you told it or what the site already says. It
asks when something is missing. In a draft it may write **[To confirm: …]**
where a detail is missing; such a text cannot go live.

Do not write passwords, or details about members, in your messages. The assistant
can also read pages and posts that only members see, so keep such details out of
those too. It leaves alone what looks like a password or a hidden list of people,
but it cannot recognise every kind.

## Files

If you may upload files, you can **attach up to five** to a message, of the same
types and sizes as in the [media library](media-library.md). For example:

- *Put this photo on the page about hall hire.* (with a photo)
- *Add this price list to Downloads, for everyone.* (with a PDF)
- *Which pictures have no description? Suggest some.*
- *Which files does the site not use?*

An attached file goes into the media library **at once**, as if you had uploaded
it there, and anyone who has its address can open it. Do not attach anything
private. Using the file on the site still waits for your approval.

The assistant can list the files of the media library, find exact copies, large
files, files the site does not use and pictures without a description. A report
changes nothing. It can suggest titles, descriptions and folders, for up to 20
files in one proposal.

It sees the name, type and size of a document, **not what is inside**. It looks
at a picture only when it has to, and never at pictures for members only.
Members' photos, receipts and files from messages are out of its reach.

*Unused* means unused on this site. Other websites, printed codes and emails you
have already sent may still link to a file.

It can also **delete** and **replace** files, always as a proposal:

- *Delete IMG_2042 and IMG_2043.* Up to 20 files at a time, and only files the
  site does not use. They wait 30 days in the
  [bin](media-library.md#the-bin).
- *Here is the new price list. Replace the old one.* (with the file) Everything
  that uses the old file then shows the new one. The approval page shows both
  files, the title and description, and where the file is used.

**Undo** under History puts everything back, as long as the files are still in
the bin. The assistant cannot empty the bin or erase a file for good.

## Proposed changes

New pages, posts, events and other items are saved as hidden drafts, and changes
to the words of a page as that page's draft. Everything else, and putting a
draft on the site, waits under **Assistant → Proposed changes**.

Open a change to compare before and after. When something new goes on the site,
you see all of it. Then:

- **Approve** carries it out exactly as shown.
- **Reject** changes nothing. If you say why, the assistant reads that when you
  go on with the conversation.

To word it yourself, reject it and change it by hand. If somebody has changed
the same thing in the meantime, the proposal is not applied; ask the assistant
to look again.

You can only approve what you may also change by hand.

## History and undo

**Assistant → History** lists everything the assistant changed, drafts
included, with the person it worked for and the model it used. **Undo** puts
back what was there before. It refuses if the same thing was changed again
since, so that newer work is not lost.

The same actions are in the [audit log](audit-log.md).

## What it cannot do

It cannot see or change members, bookings, messages from forms, payments,
users, email, backups or its own settings, and it cannot delete anything, files
included. It
never sends email. If somebody has an unpublished draft of a page open, it
leaves that page alone.

It can make mistakes. Read what you approve as you would read a colleague's
work.

## Setting it up

*(super admin)* Open **Admin → System → AI assistant**.

1. Choose the **company** and the **model**. Empty takes our suggestion.
2. Read **What is sent**, and tick the box if you agree. Your privacy notice may
   need to mention it.
3. Set the **spending limits**: the most for one request and for one month. Set
   a limit in your account with the company too, because its bill is what
   counts. The amounts here are our own estimate.
4. Tick **Assistant switched on** and save.
5. Create a key in your account with the company, for this site only, and save
   it under **Key**. It is stored encrypted and never shown again.
6. Click **Test the connection**. It sends one small question and checks that
   the model can work with the assistant.

**Who may use it** is super admins only, unless you choose all administrators.
Each then works within their own permissions. Administrators limited to a
chapter never see it.

If you change the company, you are asked to agree again, and the key and the
test start afresh.

## If nothing happens

- **Waiting to start** for more than two minutes: the background job of the
  site is not running. See [System health](system-health.md).
- **The server stopped the work several times**: your host limits how long a
  script may run. Ask for smaller changes, or ask your host.
- **The connection failed**: some hosts block connections to other services. Ask
  your host to allow it.
- **The spending limit is reached**: raise it in the settings, or wait for the
  next month.
