# Branches and groups

Two directories that look alike but are different things:

| | Branches | Groups |
|---|---|---|
| What | Your own national, state and local chapters (for example the London branch) | Separate organisations affiliated with you (for example a youth association or a partner club) |
| Who adds them | Admins | The organisations sign up themselves; admins can add them too |
| Can log in | No | Yes, with a group account |
| Permission | **content** | **members and groups** |
| On the site | `/chapters` (the old `/branches` address still works) | `/groups` |

## Branches

Branches are chapters: they can be national, state or local, have a place,
a coordinator's desk and their own admins. You can call them Branches,
Chapters or Groups on the public site. Everything about them is in
[Chapters](chapters.md).

![Branches](../images/admin-branches.webp)

## Groups

An organisation registers itself with **Register a group** under the
joining form (`/join/group`): organisation name, contact person, phone,
address, country, email, password and an optional logo. After it confirms
its email address it gets a **group ID** (with your group prefix; see
[Membership settings](members.md#membership-settings)) and a group account
where it can edit its profile.

**Admin → Groups** lists them:

- **Name**, **URL slug**, **Group ID** (assigned automatically; can be set
  by hand), **Contact person**, **Email**, **Phone**, **Address**,
  **Country**, **Website**, **Description**, **Logo**.
- **Status**:
  - **Active (listed)**: shown in the public directory; the group can log in.
  - **Hidden**: not listed, but can still log in.
  - **Suspended**: not listed, and the group's login is blocked.
- **Order** (lower first).

![Groups](../images/admin-groups.webp)

Every listed group has its own public page at `/groups/<url-slug>`, linked
from the directory. With **Partner tools** on, a group also lists its
products and services (once approved), posts openings for members, shares a
sign-up link and sees its programmes; **Admin → Groups** then shows a
**Referrals** column. See [Partner tools](partner-tools.md).

You can email all group accounts with a [campaign](campaigns.md) (audience
**Group accounts**). Custom fields can be asked of group accounts too (see
[Custom fields](members.md#custom-fields)).

## On the site

`/chapters` and `/groups` list them with their details; each listed group
also has its own page (`/groups/<url-slug>`). The **Branches or
groups** page section shows either directory on any page, and the
**Chapters** and **Chapter news and events** sections show chapters and
their content (see [Page builder](page-builder.md#community)).
