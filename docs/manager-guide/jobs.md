# Job board

Permission: **jobs**.

The job board (`/jobs`) lets members share jobs, volunteering roles and
internships with each other. Members post them from their account; admins
approve them here.

## The jobs screen

**Admin → Jobs** has tabs: **awaiting approval**, **reported**, **live**,
**expired** and **rejected**.

![Jobs](../images/admin-jobs.webp)

For a job awaiting approval you see who posted it, the description and how
to apply. Then:

- **Approve**: it goes on the board. The member gets an email.
- **Reject**: type a **Reason for rejecting** (it is emailed to the member)
  and click **Reject**.

For a **reported** job (members can report a job once each, with a reason):

- **Keep and close reports**: the job stays; the reports are closed.
- **Delete**: removes the job.

Admins with the jobs permission get an email when a job is waiting for
approval.

## Posting a job yourself

**Post a job** (top of the screen). Fill in the **Job title**,
**Organisation**, **Location**, **Type** (**Full-time**, **Part-time**,
**Contract**, **Volunteer** or **Internship**), **Salary or pay**, **Remote
working possible**, **Description**, **How to apply** (an **Application
link** or an email address) and the **Closing date**. Jobs posted by admins
go live straight away.

## Finding jobs automatically

Gather can read vacancies from employers' own job lists, check them and hold
them for you. Nothing goes on the board until you approve it.

### Add a source

**Admin → Jobs → Found jobs → Job sources → Add a source**:

1. On the employer's own website, open the careers page and go to the list
   of open jobs.
2. **Link to the job list**: paste the address of that list. Lists on
   Greenhouse, Lever, Ashby, Workable and SmartRecruiters are read in full.
   Other pages work if they describe their jobs in the format search engines
   use (JobPosting).
3. **Careers page on the employer's own website**: paste that address too. If
   the page links to the list, the source is confirmed automatically. If not,
   tick **I went from the employer's own website to this job list myself**,
   and only if you did: this is what protects people from a fake list.
4. **Only jobs in these places**: for example *Nigeria, Lagos, Abuja*.

For **Another website that lists jobs**, get its permission first and write
down who gave it. Its jobs always wait under **Needs checking**. ReliefWeb
(jobs at charities and the UN) needs a free app name from ReliefWeb; the link
is then `https://api.reliefweb.int/v2/jobs?appname=` followed by the name.

Sources are read every six hours. **Read now** does it at once.

### Approve what was found

**Found jobs** has three lists:

- **Confirmed**: on the employer's own list, the application page belongs to
  the employer or its job system, and the advert asks for no money or bank
  details.
- **Needs checking**: something could not be confirmed, for example a free
  email address, or an advert more than six months old. Ask the employer,
  using a phone number or address from its own website, before you approve.
- **Suspicious**: the advert asks for money or bank details, people would
  apply through WhatsApp, Telegram or a shortened link, or its email address
  cannot receive mail.

**What was checked** shows the reasons. Tick jobs, then **Approve ticked
jobs** or **Dismiss ticked jobs**.

The board shows the title, employer, place, dates and a link to the original
advert, never its text, and says what was checked and when. These checks catch
common tricks, but no check can promise that a job is real.

### What happens afterwards

Each reading checks the jobs on the board again. A job leaves the board when
the employer takes it down (after two readings in a row without it), when its
closing date passes, when the advert starts to ask for money, or when the
source could not be read for seven days.

## Settings

At the bottom of the jobs screen:

- **Publish posts from trusted members straight away**: a *trusted* member
  has had at least one job approved before and none rejected. Their posts
  then skip the queue. (If they edit a live job, it goes back for approval
  unless they are trusted.)
- **Show the job board to everyone (not only members)**: off by default, so
  only logged-in members see jobs.

Click **Save settings**.

## Expiry

A job leaves the board at the end of its **closing date**, or **60 days**
after it was published, whichever comes first. Members can post up to five
jobs a day.

![The job board](../images/public-jobs.webp)
