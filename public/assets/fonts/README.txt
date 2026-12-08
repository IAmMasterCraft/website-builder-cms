Self-hosted web fonts (Addendum E4). Every family comes from the official
Google Fonts repository (https://github.com/google/fonts; commit and folder per
family in themes/fonts.json) and keeps its licence file beside it as
LICENSE-<family>.txt (SIL Open Font License 1.1, or Apache License 2.0 for Ultra).

Built by dev-tools/build-fonts.mjs: the variable font where the family has one
(otherwise only the static weights the themes use), subset with HarfBuzz to
Latin, Latin Extended A/B, combining marks and Latin Extended Additional
(Yoruba ẹ ọ ṣ, Vietnamese), and wrapped as WOFF2. Only the active theme's
faces are declared and preloaded. No font is ever loaded from a third-party server.
