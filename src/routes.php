<?php
declare(strict_types=1);

use Core\Router;

/** All application routes (§3.4). Order matters: specific before catch-all. */
function app_routes(): Router
{
    $r = new Router();
    $slug = '{slug:[a-z0-9][a-z0-9-]*}';

    // Feeds and machine files
    $r->get('/feed.xml', [Site\Feeds::class, 'rss']);
    $r->get('/events.ics', [Site\Feeds::class, 'eventsIcs']);
    $r->get('/sitemap.xml', [Site\Feeds::class, 'sitemap']);
    $r->get('/robots.txt', [Site\Feeds::class, 'robots']);
    $r->get('/llms.txt', [Site\Feeds::class, 'llms']);
    $r->get('/indexnow-key.txt', [Site\Feeds::class, 'indexNowKey']);
    $r->get('/theme.css', [Site\Feeds::class, 'themeCss']);
    $r->get('/geo/custom.json', [Site\Geo::class, 'custom']);
    $r->get('/favicon.ico', [Site\Icons::class, 'root']);
    $r->get('/apple-touch-icon.png', [Site\Icons::class, 'root']);
    $r->get('/icons/{sig:[a-f0-9]{16}}/{file:[a-z0-9.-]+}', [Site\Icons::class, 'file']);
    $r->get('/site.webmanifest', [Site\Icons::class, 'manifest']);
    $r->get('/theme-preview/{key:[a-z0-9-]+}.webp', [Site\Feeds::class, 'themePreview']);

    // Media (protected originals and private variants)
    $r->get('/media/{id:\d+}/w/{w:\d+}', [Site\MediaFiles::class, 'variant']);
    $r->get('/media/{id:\d+}/{name:[A-Za-z0-9._-]+}', [Site\MediaFiles::class, 'original']);

    $r->get('/share-image/{id:\d+}-{v:[a-f0-9]{8}}.jpg', [Site\MediaFiles::class, 'share']);

    // Auth
    $r->get('/login', [Site\Auth::class, 'loginForm']);
    $r->post('/login', [Site\Auth::class, 'login']);
    $r->get('/login/code', [Site\TwoStep::class, 'codeForm']);
    $r->post('/login/code', [Site\TwoStep::class, 'code']);
    $r->get('/login/two-step', [Site\TwoStep::class, 'setupForm']);
    $r->post('/login/two-step', [Site\TwoStep::class, 'setup']);
    $r->post('/logout', [Site\Auth::class, 'logout']);
    $r->get('/logout', [Site\Auth::class, 'logoutConfirm']);
    $r->get('/forgot-password', [Site\Auth::class, 'forgotForm']);
    $r->post('/forgot-password', [Site\Auth::class, 'forgot']);
    $r->get('/reset/{token:[a-f0-9]{64}}', [Site\Auth::class, 'resetForm']);
    $r->post('/reset/{token:[a-f0-9]{64}}', [Site\Auth::class, 'reset']);

    // Membership (§4)
    $r->get('/join', [Site\Join::class, 'form']);
    $r->post('/join', [Site\Join::class, 'submit']);
    $r->get('/join/group', [Site\Join::class, 'groupForm']);
    $r->post('/join/group', [Site\Join::class, 'groupSubmit']);
    $r->get('/join/verify/{token:[a-f0-9]{64}}', [Site\Join::class, 'verifyForm']);
    $r->post('/join/verify/{token:[a-f0-9]{64}}', [Site\Join::class, 'verify']);
    $r->get('/verify', [Site\Verify::class, 'index']);
    $r->post('/verify', [Site\Verify::class, 'check']);
    // Addendum H4: certificate check (registered before the card check; feature certificates)
    $r->get('/verify/certificate/{number:[A-Za-z0-9-]{1,40}}/{code:[a-z0-9]{6,40}}', [Site\Verify::class, 'certificate']);
    $r->get('/verify/{number:[A-Za-z0-9._%-]{1,60}}/{code:[a-z0-9]{6,40}}', [Site\Verify::class, 'show']);
    $r->get('/verify/{number:[A-Za-z0-9._%-]{1,60}}/{code:[a-z0-9]{6,40}}/photo', [Site\Verify::class, 'photo']);
    $r->get('/account', [Account\Account::class, 'home']);
    $r->post('/account/verify/resend', [Site\Join::class, 'resend']);
    $r->get('/account/profile', [Account\Account::class, 'profile']);
    $r->post('/account/profile', [Account\Account::class, 'profileSave']);
    $r->post('/account/photo', [Account\Account::class, 'photo']);
    $r->get('/account/password', [Account\Account::class, 'password']);
    $r->post('/account/password', [Account\Account::class, 'passwordSave']);
    $r->post('/account/email', [Account\Account::class, 'emailRequest']);
    $r->post('/account/email/cancel', [Account\Account::class, 'emailCancel']);
    $r->get('/account/email/confirm/{token:[a-f0-9]{64}}', [Account\Account::class, 'emailConfirmForm']);
    $r->post('/account/email/confirm/{token:[a-f0-9]{64}}', [Account\Account::class, 'emailConfirm']);
    $r->get('/account/card', [Account\Account::class, 'card']);
    $r->get('/account/card/print', [Account\Account::class, 'cardPrint']);
    // Addendum H4: the member's membership certificate (A4 landscape print page)
    $r->get('/account/certificate', [Account\Account::class, 'certificate']);
    $r->get('/account/certificate/print', [Account\Account::class, 'certificatePrint']);
    $r->get('/account/events', [Account\Account::class, 'events']);
    $r->post('/account/events/{id:\d+}/cancel', [Account\Account::class, 'cancelEvent']);
    $r->get('/account/downloads', [Account\Account::class, 'downloads']);
    $r->get('/account/notices', [Account\Account::class, 'notices']);
    $r->get('/account/preferences', [Account\Account::class, 'preferences']);
    $r->post('/account/preferences', [Account\Account::class, 'preferencesSave']);
    $r->post('/account/newsletter/opt-in', [Account\Account::class, 'newsletterOptIn']);
    $r->post('/account/newsletter/dismiss', [Account\Account::class, 'newsletterDismiss']);
    $r->get('/account/privacy', [Account\Account::class, 'privacy']);
    $r->get('/account/privacy/export', [Account\Account::class, 'export']);
    $r->post('/account/privacy/delete', [Account\Account::class, 'deletionRequest']);

    $r->post('/contact', [Site\Contact::class, 'send']);
    $r->get('/go/{slug:[a-z0-9][a-z0-9-]*}', [Site\Go::class, 'show']); // K2
    $r->get('/forms/{slug:[a-z0-9][a-z0-9-]*}', [Site\Forms::class, 'show']);
    $r->post('/forms/{slug:[a-z0-9][a-z0-9-]*}', [Site\Forms::class, 'send']);

    // D2: payments, member side, and the public receipt check
    $r->get('/account/payments', [Account\Payments::class, 'index']);
    $r->get('/account/payments/new', [Account\Payments::class, 'create']);
    $r->post('/account/payments', [Account\Payments::class, 'store']);
    $r->get('/account/payments/{id:\d+}', [Account\Payments::class, 'show']);
    $r->get('/account/payments/{id:\d+}/edit', [Account\Payments::class, 'edit']);
    $r->post('/account/payments/{id:\d+}', [Account\Payments::class, 'update']);
    $r->post('/account/payments/{id:\d+}/withdraw', [Account\Payments::class, 'withdraw']);
    $r->get('/account/payments/{id:\d+}/receipt', [Account\Payments::class, 'receipt']);
    $r->get('/verify-receipt/{code:[a-f0-9]{24}}', [Account\Payments::class, 'verify']);

    // Addendum H1: volunteering, member side; H5: asking for another membership type
    $r->get('/account/volunteering', [Account\Volunteering::class, 'index']);
    $r->post('/account/volunteering', [Account\Volunteering::class, 'apply']);
    $r->post('/account/volunteering/{id:\d+}/withdraw', [Account\Volunteering::class, 'withdraw']);
    $r->get('/account/membership', [Account\Membership::class, 'index']);
    $r->post('/account/membership', [Account\Membership::class, 'request']);
    $r->post('/account/membership/{id:\d+}/withdraw', [Account\Membership::class, 'withdraw']);

    // Addendum H2: project proposals (members and group accounts); H3: reports (Officers, and reports members may read)
    $r->get('/account/proposals', [Account\Proposals::class, 'index']);
    $r->get('/account/proposals/new', [Account\Proposals::class, 'create']);
    $r->post('/account/proposals', [Account\Proposals::class, 'store']);
    $r->get('/account/proposals/{id:\d+}', [Account\Proposals::class, 'show']);
    $r->post('/account/proposals/{id:\d+}', [Account\Proposals::class, 'update']);
    $r->get('/account/reports', [Account\Reports::class, 'index']);
    $r->get('/account/reports/new', [Account\Reports::class, 'create']);
    $r->post('/account/reports', [Account\Reports::class, 'store']);
    $r->get('/account/reports/{id:\d+}', [Account\Reports::class, 'show']);
    $r->post('/account/reports/{id:\d+}', [Account\Reports::class, 'update']);
    // Addendum H6: expense claims (Officers, and group accounts when the owner allows it)
    $r->get('/account/expenses', [Account\Expenses::class, 'index']);
    $r->get('/account/expenses/new', [Account\Expenses::class, 'create']);
    $r->post('/account/expenses', [Account\Expenses::class, 'store']);
    $r->get('/account/expenses/{id:\d+}', [Account\Expenses::class, 'show']);
    $r->post('/account/expenses/{id:\d+}', [Account\Expenses::class, 'update']);
    $r->post('/account/expenses/{id:\d+}/withdraw', [Account\Expenses::class, 'withdraw']);
    // Addendum H7: partner tools (group side), the members' offers list and openings
    $pt = Account\Partner::class;
    $r->get('/account/partner', [$pt, 'index']);
    $r->get('/account/partner/offers', [$pt, 'offers']);
    $r->post('/account/partner/offers', [$pt, 'storeOffer']);
    $r->get('/account/partner/offers/{id:\d+}', [$pt, 'editOffer']);
    $r->post('/account/partner/offers/{id:\d+}', [$pt, 'updateOffer']);
    $r->post('/account/partner/offers/{id:\d+}/delete', [$pt, 'deleteOffer']);
    $r->get('/account/partner/openings', [$pt, 'openings']);
    $r->post('/account/partner/openings', [$pt, 'storeOpening']);
    $r->get('/account/partner/openings/{id:\d+}', [$pt, 'opening']);
    $r->post('/account/partner/openings/{id:\d+}', [$pt, 'updateOpening']);
    $r->post('/account/partner/openings/{id:\d+}/delete', [$pt, 'deleteOpening']);
    $r->get('/account/offers', [Account\PartnerOffers::class, 'offers']);
    $r->get('/account/openings', [Account\PartnerOffers::class, 'openings']);
    $r->post('/account/openings/{id:\d+}/interest', [Account\PartnerOffers::class, 'interest']);
    $r->post('/account/openings/{id:\d+}/withdraw', [Account\PartnerOffers::class, 'withdraw']);
    // H2/H3: private attachments, only after the record's access check (random token per file)
    $r->get('/attachments/{token:[a-f0-9]{32}}', [Site\Attachments::class, 'download']);

    // C3: direct messages, member side (the same handlers serve /admin/messages)
    message_routes($r, '/account/messages');

    // Communications (§5), jobs (§4.6), likes and comments (§4.7)
    $unsub = '{token:[A-Za-z0-9_-]{4,300}\.[a-f0-9]{32}}';
    $r->get('/unsubscribe/' . $unsub, [Site\Unsubscribe::class, 'show']);
    $r->post('/unsubscribe/' . $unsub, [Site\Unsubscribe::class, 'confirm']);
    $r->post('/unsubscribe/' . $unsub . '/manage-link', [Site\Unsubscribe::class, 'manageLink']);
    // A5: bounce/complaint webhooks from sending providers (signed; CSRF-exempt, see EmailWebhooks)
    $r->post('/webhooks/email/{provider:ses|mailgun|postmark|sendgrid|brevo}', [Site\EmailWebhooks::class, 'receive']);
    $r->post('/account/notices/read', [Account\Account::class, 'noticesRead']);
    $r->get('/jobs', [Site\Jobs::class, 'index']);
    $r->get('/jobs/{id:\d+}', [Site\Jobs::class, 'show']);
    $r->post('/jobs/{id:\d+}/report', [Site\Jobs::class, 'report']);
    $r->get('/account/jobs', [Account\Jobs::class, 'mine']);
    $r->get('/account/jobs/new', [Account\Jobs::class, 'create']);
    $r->post('/account/jobs', [Account\Jobs::class, 'store']);
    $r->get('/account/jobs/{id:\d+}/edit', [Account\Jobs::class, 'edit']);
    $r->post('/account/jobs/{id:\d+}', [Account\Jobs::class, 'update']);
    $r->post('/account/jobs/{id:\d+}/delete', [Account\Jobs::class, 'delete']);
    $r->post('/like', [Site\Engagement::class, 'like']);
    $r->post('/comments', [Site\Engagement::class, 'comment']);
    $r->post('/comments/{id:\d+}/edit', [Site\Engagement::class, 'edit']);
    $r->post('/comments/{id:\d+}/delete', [Site\Engagement::class, 'delete']);
    $r->post('/comments/{id:\d+}/report', [Site\Engagement::class, 'report']);

    // B2: "Return to admin" from the impersonation banner; B3: member guide
    $r->post('/impersonation/stop', [Site\Impersonation::class, 'stop']);
    $r->get('/help', [Site\Help::class, 'show']);
    $r->get('/help/images/{name:[a-z0-9][a-z0-9_-]*\.(?:webp|png|jpe?g|gif)}', [Site\Help::class, 'image']);

    // Radio (§6)
    $r->get('/radio', [Site\Radio::class, 'page']);
    $r->get('/api/radio/now-playing', [Site\Radio::class, 'nowPlaying']);

    // Public content
    $r->get('/', [Site\Home::class, 'show']);
    $r->get('/search', [Site\Search::class, 'show']);
    foreach (['news', 'blog', 'projects'] as $base) {
        $r->get('/' . $base, [Site\Posts::class, 'index_' . $base]);
        $r->get('/' . $base . '/' . $slug, [Site\Posts::class, 'show_' . $base]);
    }
    $r->get('/events', [Site\Events::class, 'index']);
    $r->get('/events/calendar', [Site\Events::class, 'calendar']);
    $r->get('/events/' . $slug . '.ics', [Site\Events::class, 'ics']);
    $r->get('/events/' . $slug, [Site\Events::class, 'show']);
    $r->post('/events/' . $slug . '/register', [Site\Events::class, 'register']);
    $r->get('/gallery', [Site\Gallery::class, 'index']);
    $r->get('/gallery/' . $slug, [Site\Gallery::class, 'album']);
    $r->get('/downloads', [Site\Downloads::class, 'index']);
    $r->get('/downloads/{id:\d+}/file', [Site\Downloads::class, 'file']);
    $r->get('/leaders', [Site\Leaders::class, 'index']);
    $r->get('/leaders/{group:[a-z0-9][a-z0-9-]*}', [Site\Leaders::class, 'group']);
    $r->get('/leaders/{group:[a-z0-9][a-z0-9-]*}/' . $slug, [Site\Leaders::class, 'show']);
    $r->get('/services', [Site\Services::class, 'index']);
    $r->get('/services/' . $slug, [Site\Services::class, 'show']);
    $r->get('/book', [Site\Bookings::class, 'form']);
    $r->post('/book', [Site\Bookings::class, 'send']);

    // E3: portfolio, publishing, newsletter, podcast, reader comment sign-in
    $r->get('/portfolio', [Site\Portfolio::class, 'index']);
    $r->get('/portfolio/' . $slug, [Site\Portfolio::class, 'show']);
    $r->get('/authors', [Site\Publishing::class, 'authors']);
    $r->get('/authors/' . $slug, [Site\Publishing::class, 'author']);
    $r->get('/authors/' . $slug . '/feed.xml', [Site\Publishing::class, 'authorFeed']);
    $r->get('/feed/category/' . $slug . '.xml', [Site\Publishing::class, 'categoryFeed']);
    $r->get('/series/' . $slug, [Site\Publishing::class, 'series']);
    $r->get('/issues', [Site\Publishing::class, 'issues']);
    $r->get('/issues/' . $slug, [Site\Publishing::class, 'issue']);
    $r->get('/newsletter', [Site\Newsletter::class, 'form']);
    $r->post('/newsletter', [Site\Newsletter::class, 'subscribe']);
    $r->get('/newsletter/confirm/{token:[a-f0-9]{64}}', [Site\Newsletter::class, 'confirmForm']);
    $r->post('/newsletter/confirm/{token:[a-f0-9]{64}}', [Site\Newsletter::class, 'confirm']);
    $prefs = '/newsletter/preferences/{token:[A-Za-z0-9_-]{4,300}\.[a-f0-9]{32}}';
    $r->get($prefs, [Site\Newsletter::class, 'preferences']);
    $r->post($prefs, [Site\Newsletter::class, 'savePreferences']);
    $r->post($prefs . '/unsubscribe', [Site\Newsletter::class, 'unsubscribe']);
    $r->post($prefs . '/export', [Site\Newsletter::class, 'export']); // M1: POST with CSRF, never a plain link
    $r->post($prefs . '/delete', [Site\Newsletter::class, 'delete']);
    $r->get('/podcast', [Site\Podcast::class, 'index']);
    $r->get('/podcast/{show:[a-z0-9][a-z0-9-]*}', [Site\Podcast::class, 'showPage']);
    $r->get('/podcast/{show:[a-z0-9][a-z0-9-]*}/feed.xml', [Site\Podcast::class, 'feed']);
    $r->get('/podcast/{show:[a-z0-9][a-z0-9-]*}/' . $slug, [Site\Podcast::class, 'episode']);
    $r->get('/comments/sign-in', [Site\Readers::class, 'form']);
    $r->post('/comments/sign-in', [Site\Readers::class, 'request']);
    $r->get('/comments/sign-in/{token:[a-f0-9]{64}}', [Site\Readers::class, 'linkForm']);
    $r->post('/comments/sign-in/{token:[a-f0-9]{64}}', [Site\Readers::class, 'link']);
    $r->get('/comments/account', [Site\Readers::class, 'account']);
    $r->post('/comments/account/name', [Site\Readers::class, 'rename']);
    $r->post('/comments/account/delete', [Site\Readers::class, 'delete']);
    $r->get('/awards', [Site\Directory::class, 'awards']);
    $r->get('/faq', [Site\Directory::class, 'faq']);
    // Addendum G2: chapters (branches became chapters; the old address redirects).
    $r->post('/country', [Site\Country::class, 'choose']); // G6: choose your country (cookie, PRG)
    $r->get('/branches', [Site\Chapters::class, 'legacy']);
    $r->get('/chapters', [Site\Chapters::class, 'index']);
    $r->get('/chapters/' . $slug, [Site\Chapters::class, 'show']);
    $r->get('/groups', [Site\Directory::class, 'groups']);
    $r->get('/groups/' . $slug, [Site\Directory::class, 'group']); // H7: a listed group's page
    $r->get('/programmes', [Site\Directory::class, 'programmes']);
    $r->get('/programmes/' . $slug, [Site\Directory::class, 'programme']);

    // Admin
    $r->get('/admin', [Admin\Dashboard::class, 'overview']);
    $r->get('/admin/search', [Admin\Dashboard::class, 'search']);
    $r->get('/admin/profile', [Admin\Profile::class, 'edit']);
    $r->post('/admin/profile', [Admin\Profile::class, 'update']);
    $r->post('/admin/profile/email', [Admin\Profile::class, 'email']);
    $r->post('/admin/profile/email/cancel', [Admin\Profile::class, 'emailCancel']);
    $r->post('/admin/profile/password', [Admin\Profile::class, 'password']);
    $r->get('/admin/two-step', [Admin\TwoStep::class, 'index']);
    $r->post('/admin/two-step/switch', [Admin\TwoStep::class, 'switch']);
    $r->post('/admin/two-step/replace', [Admin\TwoStep::class, 'replace']);
    $r->post('/admin/two-step/setup', [Admin\TwoStep::class, 'setup']);
    $r->post('/admin/two-step/recovery', [Admin\TwoStep::class, 'recovery']);
    $r->get('/admin/visibility', [Admin\Visibility::class, 'index']);
    $r->get('/admin/settings/visibility', [Admin\Visibility::class, 'settings']);
    $r->post('/admin/settings/visibility', [Admin\Visibility::class, 'save']);
    $r->get('/admin/redirects', [Admin\Redirects::class, 'index']);
    $r->post('/admin/redirects', [Admin\Redirects::class, 'store']);
    $r->post('/admin/redirects/import', [Admin\Redirects::class, 'import']);
    $r->post('/admin/redirects/{id:\d+}/delete', [Admin\Redirects::class, 'delete']);
    $r->get('/admin/settings', [Admin\Settings::class, 'edit']);
    $r->post('/admin/settings', [Admin\Settings::class, 'update']);
    // E1: site kind and switchable features (super admin)
    $r->get('/admin/settings/features', [Admin\Features::class, 'edit']);
    $r->post('/admin/settings/features', [Admin\Features::class, 'update']);
    $r->post('/admin/settings/kind', [Admin\Features::class, 'kind']);
    // The AI assistant (docs/agent.md). Who may use it: Agent\Setup::allowed(); each change also needs the permission of doing it by hand.
    $r->get('/admin/settings/assistant', [Admin\AssistantSettings::class, 'edit']);
    $r->post('/admin/settings/assistant', [Admin\AssistantSettings::class, 'save']);
    $r->post('/admin/settings/assistant/key', [Admin\AssistantSettings::class, 'key']);
    $r->post('/admin/settings/assistant/test', [Admin\AssistantSettings::class, 'test']);
    $r->get('/admin/assistant', [Admin\Assistant::class, 'index']);
    $r->post('/admin/assistant', [Admin\Assistant::class, 'start']);
    $r->get('/admin/assistant/changes', [Admin\Assistant::class, 'changes']);
    $r->get('/admin/assistant/changes/{id:\d+}', [Admin\Assistant::class, 'change']);
    $r->post('/admin/assistant/changes/{id:\d+}/approve', [Admin\Assistant::class, 'approve']);
    $r->post('/admin/assistant/changes/{id:\d+}/reject', [Admin\Assistant::class, 'reject']);
    $r->get('/admin/assistant/regular', [Admin\Assistant::class, 'regular']);
    $r->post('/admin/assistant/regular', [Admin\Assistant::class, 'addRegular']);
    $r->post('/admin/assistant/regular/{id:\d+}/turn', [Admin\Assistant::class, 'turnRegular']);
    $r->post('/admin/assistant/regular/{id:\d+}/remove', [Admin\Assistant::class, 'removeRegular']);
    $r->get('/admin/assistant/history', [Admin\Assistant::class, 'history']);
    $r->post('/admin/assistant/history/{id:\d+}/undo', [Admin\Assistant::class, 'undo']);
    $r->get('/admin/assistant/{id:\d+}', [Admin\Assistant::class, 'show']);
    $r->get('/admin/assistant/{id:\d+}/messages', [Admin\Assistant::class, 'messages']);
    $r->post('/admin/assistant/{id:\d+}', [Admin\Assistant::class, 'reply']);
    $r->post('/admin/assistant/{id:\d+}/stop', [Admin\Assistant::class, 'stop']);
    // Local draft sites only: from a brief to a finished draft.
    $r->post('/admin/assistant/brief', [Admin\Studio::class, 'brief']);
    $r->post('/admin/assistant/brief/remove', [Admin\Studio::class, 'removeFile']);
    $r->post('/admin/assistant/run/{kind:plan|build|review}', [Admin\Studio::class, 'run']);
    $r->post('/admin/assistant/plan/approve', [Admin\Studio::class, 'approve']);
    $r->post('/admin/assistant/check', [Admin\Studio::class, 'check']);
    // Addendum G: chapter wording, counts, global content and the members' chapter recalculation (super admin).
    $r->get('/admin/settings/chapters', [Admin\ChapterSettings::class, 'edit']);
    $r->post('/admin/settings/chapters', [Admin\ChapterSettings::class, 'update']);
    $r->post('/admin/settings/chapters/recalculate', [Admin\ChapterSettings::class, 'recalculate']);
    // E5: demo content and its removal.
    $r->get('/admin/settings/demo', [Admin\Demo::class, 'show']);
    $r->post('/admin/settings/demo/remove', [Admin\Demo::class, 'remove']);

    $r->get('/admin/media', [Admin\Media::class, 'index']);
    $r->get('/admin/media/picker', [Admin\Media::class, 'picker']);
    $r->post('/admin/media/upload', [Admin\Media::class, 'upload']);
    $r->get('/admin/media/bin', [Admin\Media::class, 'bin']);
    $r->get('/admin/media/bin/{id:\d+}/picture', [Admin\Media::class, 'binPicture']);
    $r->post('/admin/media/bin/{id:\d+}/restore', [Admin\Media::class, 'restore']);
    $r->post('/admin/media/bin/{id:\d+}/erase', [Admin\Media::class, 'erase']);
    $r->get('/admin/media/{id:\d+}', [Admin\Media::class, 'edit']);
    $r->post('/admin/media/{id:\d+}', [Admin\Media::class, 'update']);
    $r->post('/admin/media/{id:\d+}/replace', [Admin\Media::class, 'replace']);
    $r->post('/admin/media/{id:\d+}/delete', [Admin\Media::class, 'delete']);

    $r->get('/admin/menus', [Admin\Menus::class, 'index']);
    $r->post('/admin/menus', [Admin\Menus::class, 'createMenu']);
    $r->get('/admin/menus/{id:\d+}', [Admin\Menus::class, 'show']);
    $r->post('/admin/menus/{id:\d+}', [Admin\Menus::class, 'updateMenu']);
    $r->post('/admin/menus/{id:\d+}/delete', [Admin\Menus::class, 'deleteMenu']);
    $r->post('/admin/menus/{id:\d+}/items', [Admin\Menus::class, 'addItem']);
    $r->get('/admin/menus/{id:\d+}/items/{item:\d+}', [Admin\Menus::class, 'editItem']);
    $r->post('/admin/menus/{id:\d+}/items/{item:\d+}', [Admin\Menus::class, 'updateItem']);
    $r->post('/admin/menus/{id:\d+}/items/{item:\d+}/move', [Admin\Menus::class, 'moveItem']);
    $r->post('/admin/menus/{id:\d+}/items/{item:\d+}/toggle', [Admin\Menus::class, 'toggleItem']);
    $r->post('/admin/menus/{id:\d+}/items/{item:\d+}/delete', [Admin\Menus::class, 'deleteItem']);

    $r->get('/admin/events/{id:\d+}/registrations', [Admin\Registrations::class, 'index']);
    $r->get('/admin/events/{id:\d+}/registrations.csv', [Admin\Registrations::class, 'csv']);
    $r->post('/admin/events/{id:\d+}/registrations/{reg:\d+}', [Admin\Registrations::class, 'setStatus']);

    $r->get('/admin/albums/{id:\d+}/photos', [Admin\Albums::class, 'photos']);
    $r->post('/admin/albums/{id:\d+}/photos', [Admin\Albums::class, 'upload']);
    $r->post('/admin/albums/{id:\d+}/photos/save', [Admin\Albums::class, 'save']);
    $r->post('/admin/albums/{id:\d+}/photos/{photo:\d+}/move', [Admin\Albums::class, 'move']);
    $r->post('/admin/albums/{id:\d+}/photos/{photo:\d+}/delete', [Admin\Albums::class, 'remove']);

    // Page builder and design (before the generic content routes)
    $r->get('/admin/pages/{id:\d+}/builder', [Admin\Builder::class, 'editor']);
    $r->post('/admin/pages/{id:\d+}/builder', [Admin\Builder::class, 'save']);
    $r->post('/admin/pages/{id:\d+}/publish', [Admin\Builder::class, 'publish']);
    $r->get('/admin/pages/{id:\d+}/preview', [Admin\Builder::class, 'preview']);
    $r->post('/admin/pages/{id:\d+}/revisions/{rev:\d+}/restore', [Admin\Builder::class, 'restore']);
    $r->post('/admin/pages/{id:\d+}/templates', [Admin\Builder::class, 'saveTemplate']);
    $r->get('/admin/pages/structures', [Admin\Structures::class, 'index']);
    $r->post('/admin/pages/structures', [Admin\Structures::class, 'create']);
    $r->get('/admin/templates', [Admin\Builder::class, 'templates']);
    $r->post('/admin/templates/{id:\d+}/delete', [Admin\Builder::class, 'deleteTemplate']);
    $r->get('/admin/design', [Admin\Design::class, 'edit']);
    $r->post('/admin/design', [Admin\Design::class, 'update']);
    $r->post('/admin/design/apply', [Admin\Design::class, 'apply']);
    $r->post('/admin/design/revert', [Admin\Design::class, 'revert']);
    $r->post('/admin/design/layout', [Admin\Design::class, 'layout']);
    $r->post('/admin/design/country', [Admin\Design::class, 'country']);
    $r->get('/admin/layout', [Admin\Layout::class, 'edit']);
    $r->post('/admin/layout', [Admin\Layout::class, 'update']);

    $r->get('/admin/members', [Admin\Members::class, 'index']);
    $r->get('/admin/members.csv', [Admin\Members::class, 'csv']);
    $r->get('/admin/members/import', [Admin\Members::class, 'importForm']);
    $r->post('/admin/members/import', [Admin\Members::class, 'import']);
    $r->get('/admin/members/cards', [Admin\Members::class, 'cards']);
    // H5: membership type requests (permission members)
    $r->get('/admin/members/tier-requests', [Admin\TierRequests::class, 'index']);
    $r->get('/admin/members/tier-requests.csv', [Admin\TierRequests::class, 'csv']);
    $r->post('/admin/members/tier-requests/{id:\d+}/decide', [Admin\TierRequests::class, 'decide']);
    // D1: birthday list and the super admin's notice settings
    $r->get('/admin/members/birthdays', [Admin\Birthdays::class, 'index']);
    $r->get('/admin/members/birthdays.csv', [Admin\Birthdays::class, 'csv']);
    $r->get('/admin/settings/birthdays', [Admin\Birthdays::class, 'settings']);
    $r->post('/admin/settings/birthdays', [Admin\Birthdays::class, 'saveSettings']);
    $r->get('/admin/members/{id:\d+}', [Admin\Members::class, 'edit']);
    $r->post('/admin/members/{id:\d+}', [Admin\Members::class, 'update']);
    $r->post('/admin/members/{id:\d+}/status', [Admin\Members::class, 'status']);
    $r->post('/admin/members/{id:\d+}/delete', [Admin\Members::class, 'delete']);
    $r->post('/admin/members/{id:\d+}/reset', [Admin\Members::class, 'resetLink']);
    $r->post('/admin/members/{id:\d+}/card-code', [Admin\Members::class, 'regenerateCode']);
    $r->post('/admin/members/{id:\d+}/notes', [Admin\Members::class, 'addNote']);
    $r->get('/admin/members/{id:\d+}/card', [Admin\Members::class, 'card']);
    $r->get('/admin/members/{id:\d+}/certificate', [Admin\Certificates::class, 'member']); // H4
    $r->post('/admin/members/{id:\d+}/officer', [Admin\Members::class, 'officer']);
    $r->get('/admin/custom-fields', [Admin\CustomFields::class, 'index']);
    $r->get('/admin/custom-fields/new', [Admin\CustomFields::class, 'create']);
    $r->post('/admin/custom-fields', [Admin\CustomFields::class, 'store']);
    $r->get('/admin/custom-fields/{id:\d+}', [Admin\CustomFields::class, 'edit']);
    $r->post('/admin/custom-fields/{id:\d+}', [Admin\CustomFields::class, 'update']);
    $r->post('/admin/custom-fields/{id:\d+}/delete', [Admin\CustomFields::class, 'delete']);
    $r->get('/admin/locations', [Admin\Locations::class, 'index']);
    $r->post('/admin/locations/labels', [Admin\Locations::class, 'labels']);
    $r->post('/admin/locations/areas', [Admin\Locations::class, 'addArea']);
    $r->post('/admin/locations/areas/{id:\d+}/delete', [Admin\Locations::class, 'deleteArea']);
    $r->get('/admin/settings/membership', [Admin\MembershipSettings::class, 'edit']);
    $r->post('/admin/settings/membership', [Admin\MembershipSettings::class, 'update']);

    // Communications
    $r->get('/admin/settings/email', [Admin\EmailSettings::class, 'edit']);
    $r->post('/admin/settings/email', [Admin\EmailSettings::class, 'update']);
    $r->post('/admin/settings/email/test', [Admin\EmailSettings::class, 'test']);
    $r->post('/admin/settings/email/bounces', [Admin\EmailSettings::class, 'updateBounces']);
    $r->post('/admin/settings/email/bounces/poll', [Admin\EmailSettings::class, 'pollBounces']);
    $r->get('/admin/email-suppressions', [Admin\Suppressions::class, 'index']);
    $r->post('/admin/email-suppressions/clear', [Admin\Suppressions::class, 'clear']);
    $r->post('/admin/email-suppressions/review/{id:\d+}', [Admin\Suppressions::class, 'review']);
    $r->get('/admin/campaigns', [Admin\Campaigns::class, 'index']);
    $r->post('/admin/campaigns', [Admin\Campaigns::class, 'store']);
    $r->get('/admin/campaigns/{id:\d+}', [Admin\Campaigns::class, 'edit']);
    $r->post('/admin/campaigns/{id:\d+}', [Admin\Campaigns::class, 'save']);
    $r->get('/admin/campaigns/{id:\d+}/preview', [Admin\Campaigns::class, 'preview']);
    $r->post('/admin/campaigns/{id:\d+}/test', [Admin\Campaigns::class, 'test']);
    $r->post('/admin/campaigns/{id:\d+}/send', [Admin\Campaigns::class, 'send']);
    $r->post('/admin/campaigns/{id:\d+}/cancel', [Admin\Campaigns::class, 'cancel']);
    $r->post('/admin/campaigns/{id:\d+}/duplicate', [Admin\Campaigns::class, 'duplicate']);
    $r->post('/admin/campaigns/{id:\d+}/delete', [Admin\Campaigns::class, 'delete']);
    $r->get('/admin/campaigns/{id:\d+}/log', [Admin\Campaigns::class, 'log']);
    $r->post('/admin/campaigns/{id:\d+}/retry', [Admin\Campaigns::class, 'retry']);
    $r->post('/admin/campaigns/{id:\d+}/resume', [Admin\Campaigns::class, 'resume']);
    $r->get('/admin/email-templates', [Admin\EmailTemplates::class, 'index']);
    $r->get('/admin/email-templates/{key:[a-z_]+}', [Admin\EmailTemplates::class, 'edit']);
    $r->post('/admin/email-templates/{key:[a-z_]+}', [Admin\EmailTemplates::class, 'update']);
    $r->get('/admin/email-templates/{key:[a-z_]+}/preview', [Admin\EmailTemplates::class, 'preview']);
    $r->post('/admin/email-templates/{key:[a-z_]+}/reset', [Admin\EmailTemplates::class, 'reset']);
    $r->post('/admin/email-templates/{key:[a-z_]+}/test', [Admin\EmailTemplates::class, 'test']);
    $r->get('/admin/email-log', [Admin\EmailLog::class, 'index']);
    $r->get('/admin/notices', [Admin\Notices::class, 'index']);
    $r->get('/admin/notices/new', [Admin\Notices::class, 'create']);
    $r->post('/admin/notices', [Admin\Notices::class, 'store']);
    $r->get('/admin/notices/{id:\d+}', [Admin\Notices::class, 'edit']);
    $r->post('/admin/notices/{id:\d+}', [Admin\Notices::class, 'update']);
    $r->post('/admin/notices/{id:\d+}/delete', [Admin\Notices::class, 'delete']);
    // E2: bookings inbox, opening hours
    $r->get('/admin/bookings', [Admin\Bookings::class, 'index']);
    $r->get('/admin/bookings.csv', [Admin\Bookings::class, 'csv']);
    $r->post('/admin/bookings/preferences', [Admin\Bookings::class, 'preferences']);
    $r->get('/admin/bookings/{id:\d+}', [Admin\Bookings::class, 'show']);
    foreach (['reply', 'confirm', 'decline', 'complete', 'reopen', 'notes', 'delete'] as $action) {
        $r->post('/admin/bookings/{id:\d+}/' . $action, [Admin\Bookings::class, $action]);
    }
    $r->get('/admin/settings/bookings', [Admin\Bookings::class, 'settings']);
    $r->post('/admin/settings/bookings', [Admin\Bookings::class, 'saveSettings']);
    $r->get('/admin/hours', [Admin\Hours::class, 'index']);
    $r->get('/admin/hours/new', [Admin\Hours::class, 'create']);
    $r->post('/admin/hours', [Admin\Hours::class, 'store']);
    $r->get('/admin/hours/{id:\d+}', [Admin\Hours::class, 'edit']);
    $r->post('/admin/hours/{id:\d+}', [Admin\Hours::class, 'update']);
    $r->post('/admin/hours/{id:\d+}/delete', [Admin\Hours::class, 'delete']);
    $r->post('/admin/hours/{id:\d+}/exceptions', [Admin\Hours::class, 'addException']);
    $r->post('/admin/hours/{id:\d+}/exceptions/{eid:\d+}/delete', [Admin\Hours::class, 'deleteException']);
    // E3: portfolio galleries, newsletter subscribers
    $r->get('/admin/portfolio/{id:\d+}/gallery', [Admin\Portfolio::class, 'gallery']);
    $r->post('/admin/portfolio/{id:\d+}/gallery', [Admin\Portfolio::class, 'upload']);
    $r->post('/admin/portfolio/{id:\d+}/gallery/video', [Admin\Portfolio::class, 'video']);
    $r->post('/admin/portfolio/{id:\d+}/gallery/save', [Admin\Portfolio::class, 'save']);
    $r->post('/admin/portfolio/{id:\d+}/gallery/{item:\d+}/move', [Admin\Portfolio::class, 'move']);
    $r->post('/admin/portfolio/{id:\d+}/gallery/{item:\d+}/delete', [Admin\Portfolio::class, 'remove']);
    $r->get('/admin/subscribers', [Admin\Subscribers::class, 'index']);
    $r->get('/admin/subscribers.csv', [Admin\Subscribers::class, 'csv']);
    $r->get('/admin/subscribers/{id:\d+}/export', [Admin\Subscribers::class, 'export']);
    $r->post('/admin/subscribers/{id:\d+}/unsubscribe', [Admin\Subscribers::class, 'unsubscribe']);
    $r->post('/admin/subscribers/{id:\d+}/delete', [Admin\Subscribers::class, 'delete']);
    $r->get('/admin/inbox', [Admin\Inbox::class, 'index']);
    // K2: a business's or product's website
    $r->post('/admin/listings/{id:\d+}/approve', [Admin\Listings::class, 'approve']);
    $r->post('/admin/listings/{id:\d+}/withdraw', [Admin\Listings::class, 'withdraw']);
    $r->get('/admin/inbox.csv', [Admin\Inbox::class, 'csv']);
    $r->post('/admin/inbox/preferences', [Admin\Inbox::class, 'preferences']);
    $r->get('/admin/inbox/{id:\d+}', [Admin\Inbox::class, 'show']);
    $r->post('/admin/inbox/{id:\d+}/work', [Admin\Inbox::class, 'work']);
    $r->post('/admin/inbox/{id:\d+}/note', [Admin\Inbox::class, 'note']);
    $r->get('/admin/settings/enquiries', [Admin\Enquiries::class, 'settings']);
    $r->post('/admin/settings/enquiries', [Admin\Enquiries::class, 'saveSettings']);
    $r->post('/admin/inbox/{id:\d+}/read', [Admin\Inbox::class, 'read']);
    $r->post('/admin/inbox/{id:\d+}/reply', [Admin\Inbox::class, 'reply']);
    $r->post('/admin/inbox/{id:\d+}/delete', [Admin\Inbox::class, 'delete']);
    // J1: forms and their answers
    $r->get('/admin/forms', [Admin\Forms::class, 'index']);
    $r->get('/admin/forms/new', [Admin\Forms::class, 'create']);
    $r->post('/admin/forms', [Admin\Forms::class, 'store']);
    $r->get('/admin/forms/{id:\d+}', [Admin\Forms::class, 'edit']);
    $r->post('/admin/forms/{id:\d+}', [Admin\Forms::class, 'update']);
    $r->post('/admin/forms/{id:\d+}/delete', [Admin\Forms::class, 'delete']);
    $r->get('/admin/forms/{id:\d+}/answers', [Admin\Forms::class, 'answers']);
    $r->get('/admin/forms/{id:\d+}/answers.csv', [Admin\Forms::class, 'csv']);
    $r->get('/admin/forms/{id:\d+}/answers/{item:\d+}', [Admin\Forms::class, 'answer']);
    $r->post('/admin/forms/{id:\d+}/answers/{item:\d+}/read', [Admin\Forms::class, 'read']);
    $r->post('/admin/forms/{id:\d+}/answers/{item:\d+}/delete', [Admin\Forms::class, 'deleteAnswer']);

    // Jobs moderation and comment reports
    $r->get('/admin/jobs', [Admin\Jobs::class, 'index']);
    $r->get('/admin/jobs/new', [Admin\Jobs::class, 'create']);
    $r->post('/admin/jobs', [Admin\Jobs::class, 'store']);
    $r->post('/admin/jobs/settings', [Admin\Jobs::class, 'settings']);
    $r->get('/admin/jobs/finder', [Admin\JobFinder::class, 'index']);
    $r->post('/admin/jobs/finder', [Admin\JobFinder::class, 'decide']);
    $r->get('/admin/jobs/sources', [Admin\JobFinder::class, 'sources']);
    $r->get('/admin/jobs/sources/new', [Admin\JobFinder::class, 'create']);
    $r->post('/admin/jobs/sources', [Admin\JobFinder::class, 'store']);
    $r->get('/admin/jobs/sources/{id:\d+}', [Admin\JobFinder::class, 'edit']);
    $r->post('/admin/jobs/sources/{id:\d+}', [Admin\JobFinder::class, 'update']);
    $r->post('/admin/jobs/sources/{id:\d+}/read', [Admin\JobFinder::class, 'read']);
    $r->post('/admin/jobs/sources/{id:\d+}/delete', [Admin\JobFinder::class, 'delete']);
    $r->post('/admin/jobs/{id:\d+}/approve', [Admin\Jobs::class, 'approve']);
    $r->post('/admin/jobs/{id:\d+}/reject', [Admin\Jobs::class, 'reject']);
    $r->post('/admin/jobs/{id:\d+}/resolve', [Admin\Jobs::class, 'resolve']);
    $r->post('/admin/jobs/{id:\d+}/delete', [Admin\Jobs::class, 'delete']);
    $r->get('/admin/comments', [Admin\Comments::class, 'index']);
    $r->post('/admin/comments/{id:\d+}', [Admin\Comments::class, 'moderate']);

    // Radio
    $r->get('/admin/radio', [Admin\Radio::class, 'library']);
    $r->post('/admin/radio', [Admin\Radio::class, 'upload']);
    $r->post('/admin/radio/station', [Admin\Radio::class, 'station']);
    $r->post('/admin/radio/categories', [Admin\Radio::class, 'addCategory']);
    $r->post('/admin/radio/categories/{id:\d+}/delete', [Admin\Radio::class, 'deleteCategory']);
    $r->get('/admin/radio/media/{id:\d+}', [Admin\Radio::class, 'editMedia']);
    $r->post('/admin/radio/media/{id:\d+}', [Admin\Radio::class, 'updateMedia']);
    $r->post('/admin/radio/media/{id:\d+}/delete', [Admin\Radio::class, 'deleteMedia']);
    $r->get('/admin/radio/playlists', [Admin\Radio::class, 'playlists']);
    $r->post('/admin/radio/playlists', [Admin\Radio::class, 'createPlaylist']);
    $r->get('/admin/radio/playlists/{id:\d+}', [Admin\Radio::class, 'playlist']);
    $r->post('/admin/radio/playlists/{id:\d+}', [Admin\Radio::class, 'updatePlaylist']);
    $r->post('/admin/radio/playlists/{id:\d+}/delete', [Admin\Radio::class, 'deletePlaylist']);
    $r->get('/admin/radio/schedule', [Admin\Radio::class, 'schedule']);
    $r->post('/admin/radio/schedule', [Admin\Radio::class, 'createSlot']);
    $r->get('/admin/radio/schedule/{id:\d+}', [Admin\Radio::class, 'editSlot']);
    $r->post('/admin/radio/schedule/{id:\d+}', [Admin\Radio::class, 'updateSlot']);
    $r->post('/admin/radio/schedule/{id:\d+}/delete', [Admin\Radio::class, 'deleteSlot']);

    // Super admin: users & roles, audit log, backups, system health (§7)
    $r->get('/admin/users', [Admin\Users::class, 'index']);
    $r->get('/admin/users/new', [Admin\Users::class, 'create']);
    $r->post('/admin/users', [Admin\Users::class, 'store']);
    $r->get('/admin/users/{id:\d+}', [Admin\Users::class, 'edit']);
    $r->post('/admin/users/{id:\d+}', [Admin\Users::class, 'update']);
    $r->post('/admin/users/{id:\d+}/status', [Admin\Users::class, 'status']);
    $r->post('/admin/users/{id:\d+}/reset', [Admin\Users::class, 'resetLink']);
    $r->post('/admin/users/{id:\d+}/two-step', [Admin\Users::class, 'twoStepReset']);
    $r->get('/admin/audit', [Admin\Audit::class, 'index']);
    $r->get('/admin/audit.csv', [Admin\Audit::class, 'csv']);
    $r->post('/admin/audit/retention', [Admin\Audit::class, 'retention']);
    $backup = '{name:gather-\d{8}-\d{6}-(?:manual-)?(?:db\.sql\.gz|db\.sql|uploads\.zip)}';
    $r->get('/admin/backups', [Admin\Backups::class, 'index']);
    $r->post('/admin/backups/database', [Admin\Backups::class, 'downloadDb']);
    $r->post('/admin/backups/uploads', [Admin\Backups::class, 'downloadUploads']);
    $r->post('/admin/backups/settings', [Admin\Backups::class, 'settings']);
    $r->post('/admin/backups/run', [Admin\Backups::class, 'runNow']);
    $r->get('/admin/backups/files/' . $backup, [Admin\Backups::class, 'file']);
    $r->post('/admin/backups/files/' . $backup . '/delete', [Admin\Backups::class, 'delete']);
    $r->post('/admin/backups/offsite', [Admin\Backups::class, 'offsite']);
    $r->get('/admin/health', [Admin\Health::class, 'index']);
    $r->get('/admin/updates', [Admin\Updates::class, 'index']);
    $r->post('/admin/updates/check', [Admin\Updates::class, 'check']);
    $r->post('/admin/updates/download', [Admin\Updates::class, 'download']);
    $r->post('/admin/updates/upload', [Admin\Updates::class, 'upload']);
    $r->post('/admin/updates/discard', [Admin\Updates::class, 'discard']);
    $r->post('/admin/updates/install', [Admin\Updates::class, 'install']);
    $r->post('/admin/health/alerts', [Admin\Health::class, 'alerts']);

    // Addendum B2: log in as a member (impersonation)
    $r->get('/admin/impersonate/{id:\d+}', [Admin\Impersonation::class, 'confirm']);
    $r->post('/admin/impersonate/{id:\d+}', [Admin\Impersonation::class, 'start']);

    // Addendum C3: direct messages for staff, the Team inbox, reported messages, settings
    $r->get('/admin/messages/team', [Admin\Messages::class, 'team']);
    $r->get('/admin/messages/team/{id:\d+}', [Admin\Messages::class, 'teamShow']);
    $r->post('/admin/messages/team/{id:\d+}', [Admin\Messages::class, 'teamReply']);
    $r->get('/admin/messages/team/{id:\d+}/poll', [Admin\Messages::class, 'teamPoll']);
    $r->post('/admin/messages/team/{id:\d+}/read', [Admin\Messages::class, 'teamRead']);
    $r->get('/admin/messages/reports', [Admin\Messages::class, 'reports']);
    $r->get('/admin/messages/reports/{id:\d+}', [Admin\Messages::class, 'report']);
    $r->post('/admin/messages/reports/{id:\d+}', [Admin\Messages::class, 'resolve']);
    $r->get('/admin/settings/messages', [Admin\Messages::class, 'settings']);
    $r->post('/admin/settings/messages', [Admin\Messages::class, 'saveSettings']);
    $r->post('/admin/messages/preferences', [Site\Messages::class, 'preferences']);
    message_routes($r, '/admin/messages');

    // Addendum D2: payments (permission `payments`; settings: super admin)
    $pay = Admin\Payments::class;
    $r->get('/admin/payments', [$pay, 'index']);
    $r->post('/admin/payments/bulk-approve', [$pay, 'bulkApprove']);
    $r->post('/admin/payments/preferences', [$pay, 'preferences']);
    $r->get('/admin/payments/all', [$pay, 'all']);
    $r->get('/admin/payments/all.csv', [$pay, 'allCsv']);
    $r->get('/admin/payments/record', [$pay, 'recordForm']);
    $r->post('/admin/payments/record', [$pay, 'record']);
    $r->get('/admin/payments/reports', [$pay, 'reports']);
    $r->get('/admin/payments/reports.csv', [$pay, 'reportsCsv']);
    $r->get('/admin/payments/items', [$pay, 'items']);
    $r->get('/admin/payments/items/new', [$pay, 'createItem']);
    $r->post('/admin/payments/items', [$pay, 'storeItem']);
    $r->get('/admin/payments/items/{id:\d+}', [$pay, 'item']);
    $r->get('/admin/payments/items/{id:\d+}.csv', [$pay, 'itemCsv']);
    $r->get('/admin/payments/items/{id:\d+}/edit', [$pay, 'editItem']);
    $r->post('/admin/payments/items/{id:\d+}', [$pay, 'updateItem']);
    $r->post('/admin/payments/items/{id:\d+}/status', [$pay, 'itemStatus']);
    $r->post('/admin/payments/items/{id:\d+}/duplicate', [$pay, 'duplicateItem']);
    $r->post('/admin/payments/items/{id:\d+}/delete', [$pay, 'deleteItem']);
    $r->post('/admin/payments/items/{id:\d+}/remind', [$pay, 'remind']);
    $r->post('/admin/payments/items/{id:\d+}/message', [$pay, 'message']);
    $r->post('/admin/payments/items/{id:\d+}/members', [$pay, 'addMembers']);
    $r->get('/admin/payments/member/{id:\d+}', [$pay, 'member']);
    $r->post('/admin/payments/member/{id:\d+}/charges', [$pay, 'addCharge']);
    $r->post('/admin/payments/charges/{id:\d+}', [$pay, 'charge']);
    $r->get('/admin/payments/{id:\d+}', [$pay, 'show']);
    $r->post('/admin/payments/{id:\d+}/approve', [$pay, 'approve']);
    $r->post('/admin/payments/{id:\d+}/reject', [$pay, 'reject']);
    $r->post('/admin/payments/{id:\d+}/info', [$pay, 'info']);
    $r->post('/admin/payments/{id:\d+}/reverse', [$pay, 'reverse']);
    $r->get('/admin/payments/{id:\d+}/receipt', [$pay, 'receipt']);
    $r->get('/admin/settings/payments', [$pay, 'settings']);
    $r->post('/admin/settings/payments', [$pay, 'saveSettings']);

    // Addendum H1: volunteering (permission volunteers; the areas are global)
    $vol = Admin\Volunteers::class;
    $r->get('/admin/volunteers', [$vol, 'index']);
    $r->get('/admin/volunteers.csv', [$vol, 'csv']);
    $r->get('/admin/volunteers/areas', [$vol, 'areas']);
    $r->post('/admin/volunteers/areas', [$vol, 'storeArea']);
    $r->get('/admin/volunteers/areas/{id:\d+}', [$vol, 'editArea']);
    $r->post('/admin/volunteers/areas/{id:\d+}', [$vol, 'updateArea']);
    $r->post('/admin/volunteers/areas/{id:\d+}/delete', [$vol, 'deleteArea']);
    $r->get('/admin/volunteers/{id:\d+}', [$vol, 'show']);
    $r->post('/admin/volunteers/{id:\d+}/decide', [$vol, 'decide']);

    // Addendum H2: project proposals (permission proposals)
    $prop = Admin\Proposals::class;
    $r->get('/admin/proposals', [$prop, 'index']);
    $r->get('/admin/proposals.csv', [$prop, 'csv']);
    $r->get('/admin/proposals/{id:\d+}', [$prop, 'show']);
    $r->post('/admin/proposals/{id:\d+}/decide', [$prop, 'decide']);
    $r->post('/admin/proposals/{id:\d+}/note', [$prop, 'note']);
    $r->post('/admin/proposals/{id:\d+}/project', [$prop, 'project']);
    $r->post('/admin/proposals/{id:\d+}/delete', [$prop, 'delete']);

    // Addendum H3: reports (reviewing needs the reports permission; any admin writes their own)
    $rep = Admin\Reports::class;
    $r->get('/admin/reports', [$rep, 'index']);
    $r->get('/admin/reports.csv', [$rep, 'csv']);
    $r->get('/admin/reports/new', [$rep, 'create']);
    $r->post('/admin/reports/new', [$rep, 'store']);
    $r->get('/admin/reports/mine', [$rep, 'mine']);
    $r->get('/admin/reports/mine/{id:\d+}', [$rep, 'mineShow']);
    $r->post('/admin/reports/mine/{id:\d+}', [$rep, 'mineUpdate']);
    $r->get('/admin/reports/types', [$rep, 'types']);
    $r->post('/admin/reports/types', [$rep, 'storeType']);
    $r->get('/admin/reports/types/{id:\d+}', [$rep, 'editType']);
    $r->post('/admin/reports/types/{id:\d+}', [$rep, 'updateType']);
    $r->post('/admin/reports/types/{id:\d+}/delete', [$rep, 'deleteType']);
    $r->get('/admin/reports/{id:\d+}', [$rep, 'show']);
    $r->post('/admin/reports/{id:\d+}/decide', [$rep, 'decide']);
    $r->post('/admin/reports/{id:\d+}/delete', [$rep, 'delete']);
    $r->get('/admin/settings/reports', [$rep, 'settings']);
    $r->post('/admin/settings/reports', [$rep, 'saveSettings']);

    // Addendum H4: certificates (permission members; issuing and reissuing only for admins limited to no chapter)
    $cert = Admin\Certificates::class;
    $r->get('/admin/certificates', [$cert, 'index']);
    $r->get('/admin/certificates.csv', [$cert, 'csv']);
    $r->get('/admin/certificates/new', [$cert, 'create']);
    $r->post('/admin/certificates/new', [$cert, 'store']);
    $r->get('/admin/certificates/{id:\d+}', [$cert, 'show']);
    $r->get('/admin/certificates/{id:\d+}/print', [$cert, 'printPage']);
    $r->get('/admin/certificates/{id:\d+}/reissue', [$cert, 'reissueForm']);
    $r->post('/admin/certificates/{id:\d+}/reissue', [$cert, 'reissue']);
    $r->get('/admin/settings/certificates', [$cert, 'settings']);
    $r->post('/admin/settings/certificates', [$cert, 'saveSettings']);
    // Your own artwork for certificates and member cards
    $r->get('/admin/settings/certificates/artwork/{design}', [Admin\Artwork::class, 'edit']);
    $r->post('/admin/settings/certificates/artwork/{design}', [Admin\Artwork::class, 'update']);
    $r->get('/admin/settings/membership/artwork/{design}', [Admin\Artwork::class, 'edit']);
    $r->post('/admin/settings/membership/artwork/{design}', [Admin\Artwork::class, 'update']);

    // Addendum H6: expense claims (handling needs the expenses permission; any admin claims their own)
    $exp = Admin\Expenses::class;
    $r->get('/admin/expenses', [$exp, 'index']);
    $r->get('/admin/expenses.csv', [$exp, 'csv']);
    $r->get('/admin/expenses/new', [$exp, 'create']);
    $r->post('/admin/expenses/new', [$exp, 'store']);
    $r->get('/admin/expenses/mine', [$exp, 'mine']);
    $r->get('/admin/expenses/mine/{id:\d+}', [$exp, 'mineShow']);
    $r->post('/admin/expenses/mine/{id:\d+}', [$exp, 'mineUpdate']);
    $r->post('/admin/expenses/mine/{id:\d+}/withdraw', [$exp, 'mineWithdraw']);
    $r->get('/admin/expenses/{id:\d+}', [$exp, 'show']);
    $r->post('/admin/expenses/{id:\d+}/decide', [$exp, 'decide']);
    $r->post('/admin/expenses/{id:\d+}/delete', [$exp, 'delete']);
    $r->get('/admin/settings/expenses', [$exp, 'settings']);
    $r->post('/admin/settings/expenses', [$exp, 'saveSettings']);

    // Addendum H7: partner offers, openings and programmes (members permission, admins of the whole site)
    $par = Admin\Partners::class;
    $r->get('/admin/partners', [$par, 'index']);
    $r->get('/admin/partners.csv', [$par, 'csv']);
    $r->get('/admin/partners/openings', [$par, 'openings']);
    $r->get('/admin/partners/openings.csv', [$par, 'openingsCsv']);
    $r->get('/admin/partners/openings/{id:\d+}', [$par, 'opening']);
    $r->post('/admin/partners/openings/{id:\d+}/delete', [$par, 'deleteOpening']);
    $r->get('/admin/partners/{id:\d+}', [$par, 'show']);
    $r->post('/admin/partners/{id:\d+}/decide', [$par, 'decide']);
    $r->post('/admin/partners/{id:\d+}/delete', [$par, 'delete']);
    $prg = Admin\Programmes::class;
    $r->get('/admin/programmes', [$prg, 'index']);
    $r->post('/admin/programmes', [$prg, 'store']);
    $r->get('/admin/programmes/{id:\d+}', [$prg, 'edit']);
    $r->post('/admin/programmes/{id:\d+}', [$prg, 'update']);
    $r->post('/admin/programmes/{id:\d+}/delete', [$prg, 'delete']);

    // Addendum B3: help centre (docs/ rendered in the admin)
    $docImage = '{name:[a-z0-9][a-z0-9_-]*\.(?:webp|png|jpe?g|gif)}';
    $r->get('/admin/help', [Admin\Help::class, 'index']);
    $r->get('/admin/help/search', [Admin\Help::class, 'search']);
    $r->get('/admin/help/images/' . $docImage, [Admin\Help::class, 'image']);
    $r->get('/admin/help/{slug:[a-z0-9-]+(?:/[a-z0-9-]+)?}', [Admin\Help::class, 'page']);

    // Generic content CRUD (type key validated against the registry)
    $type = '{type:[a-z-]+}';
    $r->get('/admin/' . $type, [Admin\Content::class, 'index']);
    $r->get('/admin/' . $type . '/new', [Admin\Content::class, 'create']);
    $r->post('/admin/' . $type, [Admin\Content::class, 'store']);
    $r->post('/admin/' . $type . '/introduction', [Admin\Content::class, 'saveIntro']);
    $r->get('/admin/' . $type . '/{id:\d+}/edit', [Admin\Content::class, 'edit']);
    $r->post('/admin/' . $type . '/{id:\d+}', [Admin\Content::class, 'update']);
    $r->post('/admin/' . $type . '/{id:\d+}/delete', [Admin\Content::class, 'delete']);

    // Pages last: /{page-slug}
    $r->get('/' . $slug, [Site\Pages::class, 'show']);
    return $r;
}

/** C3: one set of message routes under /account/messages (members) and /admin/messages (staff). */
function message_routes(Router $r, string $base): void
{
    $c = Site\Messages::class;
    $r->get($base, [$c, 'index']);
    $r->get($base . '/new', [$c, 'create']);
    $r->post($base, [$c, 'store']);
    $r->get($base . '/unread', [$c, 'unread']);
    $r->get($base . '/recipients', [$c, 'recipients']);
    $r->get($base . '/blocked', [$c, 'blocked']);
    $r->post($base . '/block/{item:\d+}', [$c, 'block']);
    $r->post($base . '/unblock/{item:\d+}', [$c, 'unblock']);
    $r->get($base . '/{id:\d+}', [$c, 'show']);
    $r->post($base . '/{id:\d+}', [$c, 'send']);
    $r->get($base . '/{id:\d+}/poll', [$c, 'poll']);
    $r->post($base . '/{id:\d+}/read', [$c, 'read']);
    $r->post($base . '/{id:\d+}/mute', [$c, 'mute']);
    $r->post($base . '/{id:\d+}/leave', [$c, 'leave']);
    $r->post($base . '/{id:\d+}/people', [$c, 'addPeople']);
    $r->post($base . '/{id:\d+}/people/{item:\d+}/remove', [$c, 'removePerson']);
    $r->post($base . '/{id:\d+}/m/{item:\d+}/edit', [$c, 'edit']);
    $r->post($base . '/{id:\d+}/m/{item:\d+}/delete', [$c, 'delete']);
    $r->post($base . '/{id:\d+}/m/{item:\d+}/report', [$c, 'report']);
}

/** Routes while the app is not installed yet. */
function install_routes(): Router
{
    $r = new Router();
    $r->get('/install', [Install\Wizard::class, 'start']);
    $r->get('/theme-preview/{key:[a-z0-9-]+}.webp', [Site\Feeds::class, 'themePreview']);
    $r->post('/install/database', [Install\Wizard::class, 'database']);
    $r->get('/install/admin', [Install\Wizard::class, 'adminForm']);
    $r->post('/install/admin', [Install\Wizard::class, 'admin']);
    $r->get('/install/kind', [Install\Wizard::class, 'kindForm']);
    $r->post('/install/kind', [Install\Wizard::class, 'kind']);
    $r->get('/install/theme', [Install\Wizard::class, 'themeForm']);
    $r->post('/install/theme', [Install\Wizard::class, 'theme']);
    $r->get('/install/content', [Install\Wizard::class, 'contentForm']);
    $r->post('/install/content', [Install\Wizard::class, 'content']);
    return $r;
}
