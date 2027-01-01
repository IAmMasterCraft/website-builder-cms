# Redirects

A redirect sends visitors from an old address to the right page, so that old
links, bookmarks and search results keep working.

**Admin → Redirects** (needs the *pages and menus* permission).

## Automatic redirects

When you change the address of something published (a page, a post, an
event…), Gather adds a redirect from the old address to the new one. These are
marked **automatic**. Drafts get none, because nobody has seen them.
Feeds and calendar files move along. Something you unpublish, rename and then
publish again gets none either: add that one yourself.

## Adding one

- **Old address**: the part after your domain, such as `/about.html` or
  `/news.php?id=3`.
- **Goes to**: a page on this site, such as `/about`, or a full `https://`
  address.
- **Kind**: **Permanent** for something that has moved, **Temporary** when the
  old address will be used again.

A redirect works only when nothing else answers at the old address, so it can
never hide a page that exists. The home page, the admin area, and the login
and account pages cannot be redirected.

## Adding many

Moving from an older website? Paste one pair per line, the old address, a
space, then the new one:

```
/about.html /about
/singlenews.php?id=3 /news/harvest-festival
```

Up to 1,000 lines at a time. Lines that cannot be used are listed, and the
others are saved.

With a question mark in the old address, only that exact address is matched.
Without one, the redirect also answers when something follows the address.

**Used** shows how often each redirect was followed and when last. One that
has not been used for a year can usually go.
