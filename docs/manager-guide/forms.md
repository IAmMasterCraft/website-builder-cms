# Forms

Permission: **communications**. Chapter admins cannot open this screen.

**Admin → Communications → Forms** is where you make your own forms: event
feedback, volunteer sign-ups, surveys, applications with a CV. Answers are kept
on your site, where you can read them, export them and delete them.

For simple messages you already have the contact form, which is part of the
**Contact** page section and arrives in the [Inbox](inbox.md). Use Forms when you
need your own questions.

## Making a form

1. Click **New form** and give it a **Title**.
2. Change the three questions it starts with, or add your own with **Add a
   question**. The arrows move a question, the bin removes it.
3. Click **Save form**.

Each question has a **Kind of answer**:

| Kind | What people see |
|---|---|
| Short text, Long text | A line, or a larger box |
| Email, Phone, Number, Date | A box that only accepts that kind of answer |
| Dropdown, One choice | A list of choices, of which they pick one |
| Several choices | A list of choices, of which they tick any |
| Tick box | One box to tick, for example “I agree to be contacted” |
| File upload | One file: a PDF or a photo (JPG, PNG, WebP or GIF) up to 5 MB |
| Heading and text | No question: a heading to divide a long form |

For the three kinds with choices, write one choice per line. Tick **An answer is
required** for questions people may not skip. A form can have up to 40 questions,
three of them files.

You can change a form that already has answers. Older answers keep the wording
the question had when they were sent.

## Showing it

- **On a page**: open the page in the [page builder](page-builder.md), add the
  **Form** section and choose the form.
- **By its own address**: each form has a page such as
  `/forms/summer-fair-feedback` that you can share by email or WhatsApp. It is
  not listed by search engines. If you change the address later, the old one
  leads to the new one.

## Opening and closing

- **State**: closed forms show your **Message when closed**.
- **Last day for answers**: the form closes by itself at the end of that day.
- **Who may answer**: everyone, or only members who are logged in. Answers of
  logged-in members show their name.

## Reading the answers

New answers are counted in the menu, in the bell and on the overview. With
**Email us when an answer arrives** ticked, an email goes to the address you set,
or to the contact email in [Site settings](settings.md#contact). The email links
to the answer and does not repeat it, so personal details stay in one place. At
most 30 of these emails are sent per form each hour.

On the **Answers** screen, click an answer to read it and open its files.
**Write an email** starts a message to the address the person gave. **Export
CSV** downloads all answers as a spreadsheet, without the files; the download is
noted in the [audit log](audit-log.md).

## Personal data

- **Keep answers for** decides when answers and their files are deleted
  automatically. It is two years unless you change it. Choose the shortest time
  that works.
- **Note under the button** is the place to say what you use the answers for, in
  line with your privacy policy.
- Files can only be opened by admins who may read the answers.
- When a member deletes their account, the answers they sent while logged in go
  too. They are also part of the data a member can download.
- Deleting a form deletes its answers and files for good.

## Spam

Forms have the same protection as the contact form (a hidden trap field and a
time check). One network address can answer a form ten times an hour and send 30
files a day, and the whole site accepts 200 files a day.
