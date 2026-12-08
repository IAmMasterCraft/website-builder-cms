# Podcast

Permission: **content**. Part of the **Podcast** feature (on by default for a
creator or publisher; see [Site kind and features](site-kind-features.md)).

Publish one or more podcast shows. Each has a page on your site with every
episode, a page per episode with a player, show notes and a transcript, and a
**podcast feed** that you submit once to Apple Podcasts, Spotify and other
podcast apps. New episodes then appear in those apps by themselves.

## Setting up a show

**Portfolio and publishing → Podcast shows → New show**:

- **Title**, **Summary** (shown under the title in podcast apps) and **About
  the show**.
- **Host or author** (leave empty to use the site name) and **Owner email**:
  podcast directories send verification emails here. It is visible in the
  public feed.
- **Category** (the Apple Podcasts list), **Language code** (such as `en`,
  `en-gb` or `yo`) and **Episode order**: *Episodic (newest first)* for most
  shows, or *Serial (listen in order)* for a story heard from the start.
- **Cover art**: a square image, ideally 3000 × 3000 pixels (at least 1400).
- **Explicit content**: tick if the show contains explicit language.

![Podcast shows](../images/admin-podcast-shows.webp)

## Adding an episode

On the show, click **Add episode** (or **Episodes → New episode**):

- **Title**, **Summary** and **Show notes** (links and timestamps welcome).
- **Audio file**: upload an MP3 or M4A (up to 100 MB) to the media library.
  Or paste **a link to the audio** if it is hosted elsewhere, with its **file
  size in bytes** and **file type** (podcast apps need both). The link must
  start with `https://`; podcast apps refuse plain `http`.
- **Length**: for example `42:10` or `1:02:03`. Filled in from the upload
  when Gather can read it.
- **Transcript**: plain text, shown on the episode page under **Read the
  transcript**.
- **Season**, **Episode number**, **Type** (full episode, trailer or bonus),
  **Episode art** (otherwise the show's cover) and **Explicit content**.
- **Status** and **Publish date**: schedule an episode to go out later.

An episode needs audio before it can be published.

![An episode](../images/site-episode.webp)

## The feed

The show's page has a **Follow the show** box with the feed address, for
example `https://example.org/podcast/the-show/feed.xml`. Submit that address
once to each podcast directory. The feed is RSS 2.0 with the Apple Podcasts
tags; each episode keeps the same ID for ever, so editing an episode never
makes it appear twice in people's apps.

## On the site

- **/podcast**: every show (or straight to the show when there is only one)
  and the latest episodes.
- **/podcast/the-show**: the show, its episodes and the feed address.
- **/podcast/the-show/episode-name**: the player, a download link, the show
  notes and the transcript.
- The **Latest episodes** page section (**Creator → Latest episodes**) shows
  the newest episodes of one show or all.
- Episodes are included in the site search and the sitemap.
