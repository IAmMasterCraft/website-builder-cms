# Updating the site

New versions of Gather fix problems and add features. An update replaces the
program files and then brings the database up to date. Your content, members,
settings, uploads and design are kept.

## From the admin area *(super admin)*

**Admin → Updates** shows the installed version.

1. Get the new version, either way:
   - **From GitHub**: **Check for updates**, then **Download it**.
   - **Upload a package**: the release's `.zip` file, named `gather-….zip`.
     Use the one attached to the release, not "Source code".
2. Gather checks it: the package must carry the publisher's signature, every
   file must be exactly as it was published, it must be newer than what you
   have, and your server must be able to run it. If something is not right,
   nothing is touched and the screen says why.
3. Read what will change. Program files that somebody changed on your server
   are listed, because they will be replaced.
4. Type your password (and a code, with [two-step login](two-step-login.md)
   on), then **Install it**.

Gather then backs up the database, keeps a copy of the old files, replaces the
files and updates the database. Visitors see a short "Back in a minute" page,
usually for less than a minute or two. Pick a quiet time, and check first that
no campaign is being sent.

You can close the page: the update carries on with the next visit to the site.

**If anything fails**, the old files and the database are put back, and the
Updates screen says what went wrong.

These are never replaced: `config.php`, the `storage/` folder,
`public/uploads/`, `.user.ini` and `php.ini`. An `.htaccess` file that was
changed on your server is kept too, and the screen names it.

Uploaded files are not part of the automatic backup, because an update does
not touch them. [Back them up](backups.md) now and then all the same.

### "Finish the update"

If somebody put new files in place by hand, the database may still need
updating. The **Overview** says so, and **Admin → Updates** offers **Finish
the update**. It backs up the database and runs the changes, so no terminal is
needed.

### When the screen cannot install updates

- **The site came from Git**: update with `git pull`, or your control panel's
  Git screen, then **Finish the update** here.
- **PHP may not write to the folders**: the files belong to another user on
  the server. Ask your host to fix that, or update by hand.
- **The upload is too large for the server**: download from GitHub instead.

## By hand

The exact steps depend on the hosting and are in
[Getting the code → Updating later](../getting-the-code.md#updating-later)
and in each install guide's "Updating" section.

1. **Make a backup**: **Admin → Backups**, tick **Include uploaded files**,
   then **Back up to the server now**. Download it too.
2. Extract the new package over the old files.
3. **Admin → Updates → Finish the update** (or run `php bin/migrate`).

Never delete the whole site folder and upload a fresh copy: that would remove
`config.php`, `storage/` and `public/uploads/`.

## After

1. **Admin → System health**: **Migrations** must say *none pending*, and
   nothing new should be marked **Problem**.
2. Open the public site on a computer and a phone: home page, an event, the
   join page.
3. Send a test email (**Email settings → Send a test email**).

If something is wrong, look at [Troubleshooting](troubleshooting.md).
