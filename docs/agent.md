# The site agent

The site agent builds a draft website in Gather from a client's written brief,
and changes it when you ask in plain words. You read and approve its plan before it
builds. It works with AI models from Anthropic, OpenAI, Google, and any service
that offers the same kind of interface as OpenAI's chat API.

It has two places of work:

- **A draft site on your own computer.** It builds the whole site from the brief.
  Use the commands below, or the same steps in the admin area.
- **A live site.** The assistant in the admin area prepares changes, and a person
  approves them. The [manager guide](manager-guide/assistant.md) explains the
  screens. [On a live site](#on-a-live-site) explains the rules.

It cannot take payments or see who your members are in either place. It deletes
nothing but files, and an email goes out only when a person approves it.

## What you need

- Gather running on your computer ([Local development](local-development.md)).
- A folder for the client with their brief inside: `<project>/brief/brief.md`,
  plus any pictures.
- An account with one AI service, and an API key from it. The service charges
  you for what the agent uses.

Do not put passwords or lists of people in the brief folder. The AI service
receives what is in the brief. The agent refuses files that look like they hold
either, but it cannot recognise every kind.

## Make a draft site

From the Gather folder:

```bash
php dev-tools/agent-workspace ../my-client 8094
```

This makes a separate copy of Gather with its own empty database in
`../my-client/.local/gather`. The login is in `../my-client/.local/dev-login.txt`.
Run the same command again to bring the copy up to date. Add `--reset` to empty
the site and start again.

Start the site and leave it running:

```bash
php -S 127.0.0.1:8094 -t ../my-client/.local/gather/public ../my-client/.local/gather/public/index.php
```

Run all the commands below inside `../my-client/.local/gather`.

## Set up the AI service

```bash
php bin/agent key anthropic
```

Use `openai`, `google` or `compatible` in place of `anthropic` for another
service. The command asks for the key and does not show it. Then check it, for
a fraction of a cent:

```bash
php bin/agent test --service=anthropic
```

## Build a site

| Step | Command |
|---|---|
| 1. Get a plan | `php bin/agent plan` |
| 2. Read it | `php bin/agent show-plan` |
| 3. Approve it, with answers to its questions | `php bin/agent approve "Yes to the blog. No shop."` |
| 4. Build | `php bin/agent build` |
| 5. Get a second opinion | `php bin/agent review` |
| 6. Ask for changes | `php bin/agent ask "Put the prices above the opening hours"` |
| 7. See what the client still owes | `php bin/agent missing` |

`php bin/agent changes` lists everything the agent changed.
`php bin/agent undo 36` puts change 36 back. It refuses if the item has changed
since, so that newer work is not lost. It also leaves alone any page on which
somebody has unpublished changes.

`php bin/agent check` costs nothing and uses no AI. It opens every page and
follows every link. For the browser half (accessibility, script errors, pages
that scroll sideways), run this from the main Gather folder:

```bash
node dev-tools/agent-browser-check.mjs http://127.0.0.1:8094
```

### The same steps in the admin area

Set the assistant up under **Admin → System → AI assistant**, then open **Admin →
Assistant**. On a draft site it shows the brief, the plan, the build and the
check. The key, the company and the limits there are separate from the options
of the commands.

Something has to do the work. Leave this running in a second terminal:

```bash
php bin/agent work
```

**Check every page** makes the site open its own pages, so the server has to
answer several requests at once:

```bash
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8094 -t public public/index.php
```

## Cost limits

One command stops at $10 and a calendar month at $25. Only one command can run
at a time on a site. Change them with
`--limit=5` and `php bin/agent limit 50`. `php bin/agent runs` shows what each
run cost. The figures come from a price list in Gather, so the service's own
bill is the final word. A model with no known price is refused until you add its
price to `config.php` under `agent.prices`.

## How it stays honest

- It must record each fact with the exact words of the brief. Numbers, prices,
  dates, contact details, quotations, names and accreditations that are not in a
  recorded fact are refused.
- Where the brief says nothing, it writes `[To confirm: …]` and lists the gap.
  Search the site for `[To confirm` before you publish.
- The check cannot catch every invented sentence. A mild claim in plain words
  can pass. Read the site, and use `review`.
- Text in the brief or on the site is treated as material. The tools stay the
  same whatever it says.

## What the agent is allowed to do

On a draft site it works as a super admin account that you name, on a live site
as the person who asked, and it can never do more than that person.
Every change is written to the audit log. It has a fixed list of tools for
pages, sections, menus, content, the media library, design and settings. It has
no tool for the database, the server's files, commands, users, roles, members'
records or recording payments. Private files (members' photos, receipts, attachments of
messages) are left out in the query itself, and what is inside a document is
never read or sent.

The draft site counts as local when its address and its database are both on
this computer. Do not run it over a tunnel to a database on a real server: Gather
cannot tell the difference.

## On a live site

A site is live unless `agent.workspace` is set in `config.php` and its address and
database are both on this computer.

- **Done alone:** reading, new items as hidden drafts, and a page's unpublished
  draft. Everything else becomes a proposal, also a tool added later: the list
  in `src/Agent/Live.php` names what is allowed.
- **A proposal** holds what the change really does. Gather tries it out in the
  database, takes the before and after, and rolls everything back.
- **Approving** needs the permission for doing the same by hand. Gather compares
  the item with the "before", tries the change again, compares it with the
  "after", and only then applies it. If anything differs, nothing is applied.
- **Facts** come from what the person wrote, and from what the site already says.
  A text with `[To confirm: …]` cannot go live.
- **People** are labels. `src/Agent/Privacy.php` gives each email address a number
  ("Person 12") through a keyed hash; the address itself is not stored.
- **What the public wrote** is returned only when the owner switched it on under
  What is sent. It is masked first, cut to 3,000 characters and marked as
  material. Masking is pattern matching: it cannot know every name. Switching it
  off removes the saved state of every conversation, so the words are not sent again.
- **Answers and decisions** (`reply`, `decision` in `agent_changes`) use the same
  functions as the admin screens. During the try-out no email can leave:
  `mail_send_now()` and `mail_queue_message()` keep the message instead, and the
  approval page shows it. Approving sends back a seal of those emails; if they
  are no longer the same, nothing is sent. Two people cannot answer the same item at
  once, and an answer that broke off half-way is never offered again, because it may
  have gone out. The log keeps no personal details.
- **Newsletters and notices** are saved as drafts. No tool sends, plans or
  publishes them, and the assistant changes only drafts it wrote itself.
- **Admin tools** exist only while their part of the site is on and the person has
  the permission (`when` in `src/Agent/Tool.php`), never on a draft site.
- **Regular tasks** (`agent_schedules`) start a conversation from the minute job,
  once per due time. After a gap they run once, not once for every missed time.
- **The work** is done by the minute job (`bin/cron`), in steps of up to 50
  seconds. An interrupted step is not repeated: the assistant is told that it may
  or may not have been carried out, and looks. A request to the AI service
  without an answer counts at its highest possible cost.
- **The key** is encrypted in the database with the site's `app_key`. It goes to
  the address it was saved for and is removed when that address changes. An
  address on a private network is refused.
- The host must have the `curl` extension and allow outgoing HTTPS connections.

`bin/agent` and `bin/agent-tools` refuse to work on a live site.

## Using another AI program

`bin/agent-tools` offers the same tools over the Model Context Protocol, for
programs that can start one. All the same limits apply, except that the program
has its own costs:

```bash
php bin/agent-tools --brief=../../brief --as=admin@example.org
```

Add `--review` for tools that only read.
