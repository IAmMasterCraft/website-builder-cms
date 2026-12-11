// H3: the report editor in the member account (the same small editor as the admin area).
// Without JavaScript the plain textarea is used; the server sanitises what is sent.
import { initRichText } from './rt.js';

document.querySelectorAll('[data-rt]').forEach((wrap) => initRichText(wrap));
