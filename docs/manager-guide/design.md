# Design and themes *(super admin)*

**Admin → Design** controls how the whole public site looks. Visitors see
nothing new until you click **Apply** on a theme or **Save design**.

![The Design screen](../images/admin-design.webp)

The screen has three parts, from top to bottom:

1. **Suggested for this site**: three themes picked for you.
2. **Theme gallery**: every theme, with a search box and a genre filter.
3. **Customise**: the colour, font and shape controls, with a live preview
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

### Apply and Revert

- **Apply** on a card makes that theme live at once, with its own colours and
  fonts.
- Gather keeps the theme you had before, together with your colour and font
  changes. A **Revert to …** button appears at the top of the screen. It
  puts the previous theme back exactly as it was.
- Clicking **Revert** again swaps back. Only the latest switch is kept.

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

## What else changes the look

- The logo and organisation name: [Site settings](settings.md).
- The header and footer: [Header, footer and menus](header-footer-menus.md).
- Each page's sections and their backgrounds:
  [Pages and the page builder](page-builder.md).
- Which part of a photo stays visible when it is cropped:
  [focal points](media-library.md#focal-points).
