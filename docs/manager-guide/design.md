# Design and themes *(super admin)*

**Admin → Design** controls how the whole public site looks. Visitors see
nothing new until you apply a theme, save a layout or click **Save design**.

![The Design screen](../images/admin-design.webp)

The screen has four parts, from top to bottom:

1. **Suggested for this site**: three themes picked for you.
2. **Theme gallery**: every theme, with a search box and a genre filter.
3. **Layout**: the header, footer, opening hero, section compositions,
   motion and spacing (see [Layout](#layout) below).
4. **Customise**: the colour, font and shape controls, with a live preview
   of your own pages beside them.

## Themes

A theme is a complete look, sometimes called its *material*: the paper
colour, the inks, the fonts, the rules and shadows, and how buttons and
photographs are treated. Changing the theme never changes your content.

There are 55 themes:

- **Gather originals** (5): Bold, Civic, Harvest, Heritage and Monochrome.
- **50 Hallmark themes**, in four genres:
  - **Editorial**: newspapers, journals, print studios, quiet specimen pages.
  - **Modern minimal**: clean grids, one accent, lots of white space.
  - **Atmospheric**: dark grounds, glows, darkroom and night-time materials.
  - **Playful**: bright colours, stickers, cards that press down.

Each card shows:

- a picture of the theme on demo content;
- its colours;
- its name and one line about its material;
- its genre.

### Finding a theme

- **Genre**: show only one genre, or **All**. **Gather originals** shows the
  five original themes.
- **Search themes**: type any word and press **Show themes**. You can search
  for a material (*paper*, *newsprint*, *neon*), a feeling (*calm*, *bold*),
  a kind of organisation (*studio*, *clinic*, *festival*), a font name, or
  *dark*. With JavaScript on, the cards narrow as you type.

### Suggested for this site

Gather suggests three themes, the way Hallmark's own "deal" picks a theme for
a brief. It scores each theme on:

- your **kind of site** (see [Site kind and features](site-kind-features.md));
- the words in your site's name, tagline and footer text.

The three suggestions differ from each other: at least one has a different
paper (light, mid-tone or dark). Your current theme is never suggested. The
suggestions change when your site's kind or its wording changes.

### Trying a theme on your own pages

Click **Preview** on any card. The **Customise** part then shows that theme.
Beside it is a live preview of your own website in that theme. Visitors still
see your current theme.

- **Preview page** (above the preview): choose the home page or any page from
  your main menu.
- **Desktop / Mobile**: check both widths.

### Apply look only, or look and layout

Each card has two ways to preview and two ways to apply:

- **Preview look** shows your pages in the theme's colours and fonts with
  your current layout. **Preview look and layout** also shows the theme's
  own header, footer, hero posture, section compositions and motion.
- **Apply look only** makes the theme live with its own colours and fonts;
  your layout stays as it is.
- **Apply look and layout** also takes the theme's layout. On the card of
  the theme you already use, **Use its layout** takes its layout and keeps
  your colour and font changes.

Gather keeps what you had before: the theme, your colour and font changes
and the layout. A **Revert to the previous …** button appears at the top of
the screen and puts them all back exactly as they were. Clicking **Revert**
again swaps back. Only the latest change is kept.

## Layout

The layout is how the page is arranged, separately from its colours and
fonts. A site that existed before layouts came in keeps **Gather classic**
for every choice, so it looks exactly as it always did until you change
something. A new site starts with the layout of the theme chosen in the
installer.

Choose each setting in the **Layout** panel. With JavaScript on, the preview
below shows the change at once; **Save layout** makes it live. **Use …'s own
layout** takes the current theme's layout; **Back to Gather classic** puts
the original one back. Revert works for layout changes too.

- **Header**:
  - *Edge-aligned*: the name on the left, the menu on the right (classic).
  - *Floating pill*: the bar sits in a rounded strip with space around it.
  - *Masthead*: a large centred name over a rule, the menu below.
  - *Slab*: a heavy full-width bar in the brand colour.
  - *Search-led*: a visible search field instead of the search icon.
  - *Banner*: a tall name and tagline above the bar; the bar stays when
    you scroll.
  - *Side rail*: the menu in a column down the left on wide screens. It
    needs **Sticky header** (Header and footer screen); without it the
    header stays edge-aligned.
- **Footer**: *Index columns* (classic), *Mast* (the name very large over the
  columns), *Statement* (one large line, your call-to-action buttons and the
  links), *Colophon* (one paragraph with your details), *Newsletter first*
  (only while the newsletter is on) or *Letter close* (your about text,
  signed, with the date the site was last updated).
- **Hero posture**: how the opening hero sits, for every hero set to
  “Theme's choice” in the page builder. *Settled* and *Stage* put the
  picture beside the words; *Banner*, *Ledge* and *Poster* put the words on a
  full-width photograph; *Corridor* is words only, centred; *Counter* makes
  the action the visual (subscribe, book, the next event or join, whichever
  your site has); *Index* makes a list the hero: the next events, the latest
  posts, services, projects or episodes.
- **Section compositions**: *Gather classic* keeps each section as you set
  it. A theme's name uses that theme's preferred compositions for every
  section set to “Theme's choice”; neighbouring sections never get the same
  one.
- **Motion**: *Still* (nothing moves), *Subtle* (the header and headline
  arrive, sections fade in as you scroll, buttons answer the pointer) or
  *Lively* (also headlines that rise word by word and up to two pinned or
  sideways-scrolling moments a page, never on prices, booking or forms).
  Visitors who ask their device for less motion, and browsers without
  JavaScript, always get the still page with everything showing.
- **Density**: *Airy*, *Standard* or *Compact* spacing between and inside
  sections. Wider screens get wider margins; the text width and the grids
  stay the same.

![The Layout panel](../images/admin-design-layout.webp)

## Customise: colours

- **Brand colour**: header bands, buttons and the footer.
- **Accent colour**: links, highlights and secondary buttons.

Type a colour code (like `#1f6f8b`) or click the swatch to pick one.

**Contrast check**: underneath, Gather tests whether text stays readable on
your colours. Each line shows a ratio and **Pass** or **Too low**. The
accessibility standard (WCAG AA) needs at least 4.5 : 1.

Every theme's own colours pass. Some themes keep a bright colour, such as a
fluorescent pink or a safety yellow, for button fills only. Their links use a
deeper shade of it, so text stays readable.

You can still save colours that fail, but you get a warning: some visitors,
especially those with poor eyesight, will struggle to read the text. Try a
darker brand colour or a different accent.

## Customise: type and shape

- **Heading font** and **Body font**:
  - The fonts are grouped as sans serif, serif, display and monospace.
  - Every font is stored on your own site, so no visitor data goes to font
    services.
  - Visitors download only the fonts your design uses.
  - The "No download" options use fonts already on visitors' devices
    (fastest).
  - Every downloaded font includes the accented letters of many languages:
    for example Yoruba ẹ, ọ and ṣ, Polish ł, or Vietnamese tone marks.
    A few display fonts do not draw every letter. Those letters then appear
    in the next font on the list, so nothing goes missing.
- **Corner radius**: **Square**, **Sharp**, **Soft**, **Rounded** or **Extra
  round** corners on cards, images and buttons.
- **Button style**: **Pill**, **Rounded corners** or **Square** buttons.
- **Logo size**: **Standard**, **Large** or **Extra large**. Choose a larger
  size when your logo is wide or has small lettering that is hard to read in
  the header.

Very wide display fonts set the site name and the large headings a step
smaller, so they still fit a phone screen.

## Saving

- **Save design**: makes your changes live.
- If you are customising a theme you were only previewing, the button reads
  **Apply … with these settings**. It applies that theme with your changes.
  The theme you had before is kept for Revert.
- **Reset to theme defaults**: removes your colour, font and shape changes
  and goes back to the theme's own settings.

Gather stores only what differs from the theme.

## Credits

The fifty Hallmark themes are adapted from
[Hallmark](https://github.com/nutlope/hallmark) (MIT licence). A few Hallmark
fonts are not in the Google Fonts collection, so their themes use a close
Google Fonts equivalent. All fonts are from the Google Fonts repository
(SIL Open Font Licence or Apache licence). See `CREDITS.md` in the Gather
folder.

## Choose your country

On a site with [chapters](chapters.md) in more than one country, **Add
"Choose your country" to the header** lets visitors put their country's
news and events first. Nothing is hidden and nobody has to choose. Off by
default. See [Chapters](chapters.md#choose-your-country).

## What else changes the look

- The logo and organisation name: [Site settings](settings.md).
- The header and footer: [Header, footer and menus](header-footer-menus.md).
- Each page's sections and their backgrounds:
  [Pages and the page builder](page-builder.md).
- Which part of a photo stays visible when it is cropped:
  [focal points](media-library.md#focal-points).
