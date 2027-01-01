# Users and roles *(super admin)*

**Admin → Users and roles** manages the people who can use the admin area.
Members and group accounts are managed under [Members](members.md) and
[Groups](branches-groups.md).
Reader accounts (people who sign in with an email link to comment on a site
without memberships) and newsletter subscribers are not users of the admin
area: see [Comments](comments.md#reader-accounts) and
[Newsletter subscribers](newsletter.md).

![Users and roles](../images/admin-users.webp)

The list shows each admin's role, the areas they may manage, their status
and last login. Search and filter by status (**Active** / **Suspended**).

## Roles and permissions

- **Super admin**: can do everything. There must always be at least one
  active super admin. Gather refuses any change that would leave none.
- **Admin**: sees only the areas ticked under **Admins may manage**:

| Permission | Lets them manage |
|---|---|
| **Content (posts, downloads, leaders, awards, FAQ, branches)** | Posts, categories, downloads, leaders, leader groups, awards, FAQs, branches (chapters), [businesses and products](businesses-products.md) (not approving their website), comments |
| **Pages and menus** | Pages, the page builder, templates, menus, header and footer |
| **Members and groups** | Members, groups, member card printing, import/export; with Certificates on, the certificates list and printing (issuing and reissuing inauguration certificates only for admins not limited to chapters). With Partner tools on, partner offers, openings and programmes (admins not limited to chapters only). See [Certificates](certificates.md) and [Partner tools](partner-tools.md) |
| **Communications** | Campaigns, notices, forms, email templates, delivery log, suppression list |
| **Enquiries** | The [inbox](inbox.md): read and answer messages from the contact form, and follow them up. Confidential concerns stay with super admins |
| **Export enquiries** | Nothing on its own. Together with Enquiries: download the enquiries. Not for admins limited to chapters. Shown while Enquiry pipeline is switched on |
| **Radio** | The radio library, playlists and schedule |
| **Events** | Events and registrations |
| **Jobs** | The job board queue and settings |
| **Gallery and media** | Albums and the media library |
| **Essential membership notices** | Nothing on its own. Together with Communications: mark a campaign as an essential notice (sent even to members who switched news emails off) and send or schedule it |
| **Messages** | Answer the Team inbox (messages members send to "the team") and review reported messages. Every admin has their own messages without it. See [Messages](messages.md) |
| **Payments** | Review payment reports, record payments, dues and other payment items, members' charges, payment reports and exports. They also receive the "new payment reports" emails. See [Payments](payments.md) |
| **Bookings** | The bookings inbox: reply to, confirm, decline and export booking requests and questions. They also receive the "new booking requests" emails. See [Bookings and enquiries](bookings.md) |
| **Volunteers** | Volunteer applications (approve or decline with a note, export) and the list of volunteering areas. Shown while Volunteering is switched on. See [Volunteering](volunteering.md) |
| **Proposals** | Project proposals from members and groups: change their status with a note, internal notes, make a draft project (with Content as well), export, delete. They also receive the "new project proposal" emails. Shown while Project proposals is switched on. See [Project proposals](proposals.md) |
| **Reports** | Acknowledge or return reports, export and delete them, and the list of report types. Every admin can write reports without it. Shown while Reports is switched on. See [Reports](reports.md) |
| **Expense claims** | Check, question, approve, mark paid or decline expense claims, open their receipts and bank details, export. They also receive the "new expense claim" emails. Every admin can make their own claims without it, and nobody handles their own. Shown while Expense claims is switched on. See [Expense claims](expenses.md) |
| **Log in as a member** | View the site as a member or group account to help them (**Log in as this member** on a member's page). Nothing else on its own: give it together with **Members and groups** so the admin can find the member. See [Log in as a member](members.md#log-in-as-a-member) |

Only super admins can reach Design, Site settings, Membership settings,
Custom fields, Email settings, Users and roles, the Audit log, Backups and
System health, Message settings, Birthday notices, Payment settings, Booking settings, Enquiry settings, Report settings and Expense settings. Every admin can open the [help
centre](help-centre.md), their own **My profile** and their own **Messages**.

The menu on the left only shows what an admin may open: a group (such as
*Radio*) disappears completely when they have none of its screens.

Existing admins do not get the extra permissions (**Essential
membership notices**, **Log in as a member**, **Messages**, **Payments**, **Bookings**,
**Volunteers**, **Proposals**, **Reports**, **Expense claims**) automatically when the site is updated: tick them for the people who need
them. Until then only super admins see the Team inbox, reported messages,
payments, bookings, volunteer applications, project proposals, reports and expense claims.

The inbox was part of **Communications** until Gather 1.3. Admins who had
Communications then were given **Enquiries** by the update, so they still have
it; untick it for those who should not read messages. Nobody was given **Export
enquiries**.

## Adding an admin

**New admin**:

![New admin](../images/admin-user-new.webp)

1. **Name** and **Email (used to log in)**.
2. **Role**: **Admin** or **Super admin**.
3. **Admins may manage**: tick the areas (ignored for super admins).
   While chapters are on, **Limit to chapters** keeps an admin to the
   chapters you tick (see [Chapter admins](chapters.md#chapter-admins)).
4. **Password**:
   - **Email an invitation to choose a password**: they get a link that
     works for 72 hours (recommended), or
   - **Set a password now and tell them yourself** (at least 10
     characters).
5. **Your own password** (and a code, with two-step login on), to show that it
   is really you.
6. **Create admin**.

## Changing or removing an admin

Click **Edit** next to an admin:

- Change their name, email, role, status and permissions.
- **Status: Suspended**: they cannot log in, and are logged out straight away.
  Use this when someone leaves. Their name stays in the audit log.
  Changing the email, or making someone a super admin, asks for your own
  password.
- **Send password link**: emails them a link (valid for one hour) to choose a
  new password.
- **Recent actions** shows their latest changes (**Full history** opens the
  audit log filtered to them).

You cannot change your own role or status: ask another super admin. That is
why it is wise to have **at least two super admins**. Your own name, login
email and password are changed on **My profile** (your name at the top
right → **My profile**); see [First login](first-login.md#your-own-profile).

Make sure every admin uses a strong, unique password. A super admin can also
switch on [two-step login](two-step-login.md), which asks admins for a code from
their phone as well. It is off until you do.
