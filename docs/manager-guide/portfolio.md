# Portfolio

Permission: **content**. Part of the **Portfolio** feature (on by default for
a creator or publisher; see [Site kind and features](site-kind-features.md)).

Your work appears at **/portfolio**: a grid of projects with cover images,
which visitors can narrow down by discipline, and one page per project with
the case study and a gallery of images and videos. The **Portfolio** page
section shows a selection anywhere in the [page builder](page-builder.md).

![Portfolio](../images/admin-portfolio.webp)

## Adding a project

**Portfolio and publishing → Portfolio → New project**:

- **Title**, **Summary** (one or two sentences for the grid) and **Case
  study**: the story of the project, with headings, images and links.
- **Client**, **Year** and **Your role**: shown as facts at the top of the
  project page and under the title in the grid.
- **Disciplines**: tick one or more. Visitors can filter the grid by them.
  Manage the list under **Portfolio and publishing → Disciplines**.
- **Link to the live work**: an optional `https://` link (opens in a new tab).
- **Cover image**: used in the grid, at the top of the project page and when
  the page is shared.
- **Featured**: featured projects come first, and the Portfolio section can
  show featured projects only.
- **Order**: lower numbers come first; projects with the same number are
  shown by year, newest first.
- **Status**: drafts are not shown anywhere. While you are logged in as an
  admin you can preview a draft at its address.

## Case study details

With the feature **Case studies** on (see
[Site kind and features](site-kind-features.md)), a project has more fields.
Only the ones you fill in are shown.

- **Type of case study**: client delivery, product capability or programme
  model. Visitors see it, so that a product is never taken for work you did for
  a client.
- **Sector**, **Place**, **Delivered**, **Baseline**, **Measurement period** and
  **Written by**: shown as facts.
- **Challenge**, **Scope**, **Intervention** and **Outcome**: shown in this
  order, before the free text.
- **Related service or product**, with a button. The link can be a page on your
  site or a [business or product](businesses-products.md) (`/go/its-name`).

Under **Never shown on the website** you keep what only admins need: the
client's permission, who approved it, when it was last reviewed, where the
evidence is, and consent for the images. They are not on the page, in the
search, or given to the AI assistant.

New projects start as drafts. To publish one, it needs its type, a permission
of **Given** or **Not needed: anonymised**, an approver and a review date.
Projects that were published before you switched this on stay published.

## The gallery

Open **Gallery** on the project (in the list or on the edit screen):

- **Add images**: up to 30 at a time. The first image you upload becomes the
  cover if the project has none.
- **Add a video**: paste a YouTube or Vimeo link and an optional caption. It
  plays on the project page; YouTube videos use the privacy-enhanced player
  and Vimeo videos ask the player not to track visitors.
- Give each image a **caption** and **alt text** (a short description for
  people who cannot see it), then **Save captions and alt text**.
- Use the arrows to change the order, and the bin to remove an item.

![Project gallery](../images/admin-portfolio-gallery.webp)

## On the site

- **/portfolio**: every published project. The discipline links above the
  grid are ordinary links, so they work without JavaScript and can be shared
  (for example `/portfolio?discipline=branding`). Only disciplines that have
  published projects are listed.
- **/portfolio/project-name**: the case study, the facts, the gallery and
  links to the previous and next projects.
- Projects are included in the site search and the sitemap.

![A project page](../images/site-portfolio-project.webp)

## The Portfolio section

In the [page builder](page-builder.md), add **Creator → Portfolio**. Choose a
**discipline** (or all), whether to show **featured projects only** (if
none are featured yet, the newest projects are shown) and how many.
