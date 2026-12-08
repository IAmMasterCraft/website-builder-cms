# Publishing: authors, series and issues

Permission: **content**. Part of the **Publishing** feature (on by default for
a creator or publisher; see [Site kind and features](site-kind-features.md)).

Publishing adds what a magazine or a group blog needs on top of
[posts](posts.md): bylines with author pages, series of posts read in order,
numbered magazine issues, reading times, related posts and more feeds.

## Authors

**Portfolio and publishing → Authors → New author**: name, role (for example
*Contributing editor*), biography, photo and links (website, LinkedIn, X,
Facebook, Instagram). Authors do not need an account. Link an author to a
**staff account** if they write in the admin: new posts they create get
their byline automatically.

![Authors](../images/admin-authors.webp)

On a post, tick one or more **Authors** in the side panel. Several authors
are shown as "By Ada Obi, Ben Lee and Chi Eze", in the order of the list.

Each published author has a page at **/authors/name** with the biography,
links and all their public posts, and a feed at **/authors/name/feed.xml**.
**/authors** lists every author.

## Series

A series is a set of posts meant to be read in order, such as a five-part
guide. Create it under **Portfolio and publishing → Series**, then on each
post choose the **Series** and its **Part number in the series** (1, 2,
3…). Leave the number empty to order the parts by date.

The post page then shows a box with every part, marks the one being read and
says "Part 2 of 5". **/series/name** lists the parts in order.

## Magazine issues

**Portfolio and publishing → Magazine issues → New issue**: the **issue
number**, a **title** (for example *The water issue*), the **issue date**, a
**cover** and the **editor's note**. Keep it as a draft while you put it
together; admins can preview it at its address.

To put a post in an issue, open the post and choose the **Issue** and its
**Position in the issue**. The issue's edit screen lists its contents in
order. Publish the issue when it is ready.

![An issue](../images/site-issue.webp)

**/issues** shows every published issue, newest first, and
**/issues/name** shows the cover, the editor's note and the contents in
order, with links to the previous and next issues. Only published, public
posts are listed to visitors.

## Reading time, related posts and feeds

- Every post shows its **reading time** ("4 min read"), at 220 words a
  minute.
- Under a post, **Related reading** shows three posts: from the same series
  first, then those sharing tags, then the same category.
- Feeds for news readers:

| Feed | Address |
|---|---|
| All public posts | `/feed.xml` |
| One author | `/authors/name/feed.xml` |
| One category | `/feed/category/category-name.xml` |

  The category feed is also announced on the category's list page, so feed
  readers find it.

When **Campaigns and newsletter** is on, every post ends with a small
**Get new posts by email** box. See [Newsletter subscribers](newsletter.md).
