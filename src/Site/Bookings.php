<?php
declare(strict_types=1);

namespace Site;

/**
 * E2 (DE1): the public booking and enquiry request form. A request is not a
 * reservation: it lands in the admin bookings inbox, and the business
 * confirms a time by email. No account needed. Honeypot, time check and a
 * per-IP rate limit guard it; the customer's copy is opt-in and limited per address.
 */
final class Bookings
{
    public static function form(array $p): void
    {
        $sent = null;
        if (isset($_SESSION['booking_sent']) && is_array($_SESSION['booking_sent']) && (int) ($_SESSION['booking_sent']['at'] ?? 0) > time() - 900 && query_param('sent') === '1') {
            $sent = (string) $_SESSION['booking_sent']['ref'];
        }
        $errors = is_array($_SESSION['booking_errors'] ?? null) ? $_SESSION['booking_errors'] : [];
        $old = is_array($_SESSION['booking_old'] ?? null) ? $_SESSION['booking_old'] : [];
        unset($_SESSION['booking_errors'], $_SESSION['booking_old']);
        $services = array_values(array_filter(services_published(), static fn (array $s): bool => (int) $s['bookable'] === 1));
        if ($old === []) {
            $old = ['service' => query_param('service'), 'kind' => query_param('kind') === 'enquiry' ? 'enquiry' : 'booking'];
        }
        $loc = business_locations()[0] ?? null;
        render('site/book', [
            'title' => 'Book or ask a question', 'meta_description' => 'Ask for a booking or send a question. We reply by email to confirm a time.',
            'services' => $services, 'errors' => $errors, 'old' => $old, 'sent' => $sent, 'canonical' => '/book',
            'status' => $loc !== null ? location_status((int) $loc['id']) : null, 'location' => $loc,
            'privacy' => q_val("SELECT id FROM pages WHERE slug = 'privacy-policy' AND status = 'published'") !== null ? '/privacy-policy' : '',
            'today' => (new \DateTimeImmutable('now', site_tz()))->format('Y-m-d'),
        ]);
    }

    public static function send(array $p): void
    {
        csrf_check();
        $keep = ['kind', 'service', 'name', 'email', 'phone', 'message', 'consent', 'send_copy', 'date_1', 'time_1', 'date_2', 'time_2', 'date_3', 'time_3'];
        $old = [];
        foreach ($keep as $k) {
            $old[$k] = mb_substr(input($k), 0, 6000); // strings only: arrays posted by hand become empty
        }
        $back = static function (array $errors) use ($old): never {
            $_SESSION['booking_errors'] = $errors;
            $_SESSION['booking_old'] = $old;
            redirect('/book#book-form');
        };
        $problem = form_guard_problem('booking', $_POST);
        if ($problem !== null) {
            error_log('Booking form rejected: ' . $problem . ' from ' . client_ip());
            $back(['form' => $problem === 'too-fast' ? 'That was quick! Please check your request and send it again.' : 'Your request could not be sent. Please reload the page and try again.']);
        }
        [$v, $errors] = booking_validate($old);
        if ($errors) {
            $back($errors);
        }
        if (form_rate_limited('booking', 5, 3600)) {
            $back(['form' => 'You have sent several requests in a short time. Please try again later or contact us directly.']);
        }
        $b = booking_create($v);
        if ($v['send_copy'] && unsolicited_mail_allowed('booking_received', $v['email'])) {
            send_template_mail($v['email'], $v['name'], 'booking_received', booking_mail_vars($b));
        }
        $_SESSION['booking_sent'] = ['ref' => $b['ref'], 'at' => time()];
        redirect('/book?sent=1');
    }
}
