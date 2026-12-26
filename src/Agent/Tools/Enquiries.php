<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Privacy;
use Agent\Proposals;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/**
 * Contact messages and booking requests. People are "Person 12" here; their
 * words follow the owner's switch. Every answer is a proposal: the email goes
 * out when a person approves it, one at a time. Confidential concerns and the
 * team's notes have no tool at all.
 */
final class Enquiries
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $id = ['id' => ['type' => 'integer', 'minimum' => 1]];
        $page = ['show' => ['type' => 'string', 'enum' => ['waiting', 'all'], 'description' => 'waiting: not answered or decided yet (the default)']];
        $inbox = static fn (): bool => user_can(current_user(), 'communications');
        $book = static fn (): bool => feature_on('bookings') && user_can(current_user(), 'bookings');
        $message = ['type' => 'string', 'maxLength' => 5000, 'description' => 'Plain text. Gather adds the greeting with their name before it and the signature after it'];
        $subject = ['type' => 'string', 'minLength' => 1, 'maxLength' => 200];
        $edit = ['subject' => 'Subject', 'message' => 'Your message'];
        return [
            new Tool('enquiry_list', 'Messages from the contact forms, oldest first, with how long they wait. People are named by a number.', $page, [], 'communications', false, self::enquiryList(...), when: $inbox),
            new Tool('enquiry_read', 'One message from a contact form.', $id, ['id'], 'communications', false, self::enquiryRead(...), when: $inbox),
            new Tool('enquiry_reply', 'Propose a reply by email to one message. It is sent only when a person approves it.', $id + ['subject' => $subject, 'message' => $message], ['id', 'subject', 'message'], 'communications', true, self::enquiryReply(...), when: $inbox, editable: $edit),
            new Tool('booking_list', 'Booking requests and questions, oldest first.', $page, [], 'bookings', false, self::bookingList(...), when: $book),
            new Tool('booking_read', 'One booking request: the service, the days that suit, whether the site is open then, and other confirmed bookings at that time. Give start and minutes to check an exact time.',
                $id + ['start' => ['type' => 'string', 'maxLength' => 16, 'description' => 'YYYY-MM-DDTHH:MM in the time of the site'], 'minutes' => ['type' => 'integer', 'minimum' => 5, 'maximum' => 1440]], ['id'], 'bookings', false, self::bookingRead(...), when: $book),
            new Tool('booking_reply', 'Propose a reply by email to one booking request: a question, or other times.', $id + ['subject' => $subject, 'message' => $message], ['id', 'subject', 'message'], 'bookings', true, self::bookingReply(...), when: $book, editable: $edit),
            new Tool('booking_confirm', 'Suggest confirming one booking request for an exact time. A person decides; only then is it confirmed and emailed with a calendar file. Look at booking_read with the time first.',
                $id + ['start' => ['type' => 'string', 'minLength' => 16, 'maxLength' => 16, 'description' => 'YYYY-MM-DDTHH:MM in the time of the site'], 'minutes' => ['type' => 'integer', 'minimum' => 5, 'maximum' => 1440], 'message' => ['description' => 'Optional note in the email'] + $message], ['id', 'start', 'minutes'], 'bookings', true, self::bookingConfirm(...), when: $book, editable: ['message' => 'Note in the email']),
            new Tool('booking_decline', 'Suggest declining one booking request. A person decides; only then is it declined and emailed.', $id + ['message' => ['description' => 'The reason, or another suggestion'] + $message], ['id', 'message'], 'bookings', true, self::bookingDecline(...), when: $book, editable: ['message' => 'Your message']),
        ];
    }

    /** "waits 4 days", from a UTC time. */
    public static function waits(string $since): int
    {
        return max(0, intdiv(time() - (int) strtotime($since . ' UTC'), 86400));
    }

    // ---- Contact messages --------------------------------------------------------

    /** Messages only: a confidential concern does not exist for the assistant. */
    private static function enquiry(int $id): array
    {
        return q_one("SELECT * FROM contact_messages WHERE id = ? AND kind = 'message'", [$id]) ?? throw new ToolError('There is no such message.');
    }

    private static function enquiryFacts(array $m): array
    {
        return ['id' => (int) $m['id'], 'from' => Privacy::person($m['email']), 'received' => fmt_datetime($m['created_at']), 'days_ago' => self::waits((string) $m['created_at']),
            'answered' => $m['replied_at'] !== null, 'can_be_answered_by_email' => $m['email'] !== '', 'answer_already_waits_for_approval' => Proposals::waits('contact_message', (int) $m['id']), 'screen' => '/admin/inbox/' . (int) $m['id']];
    }

    private static function enquiryList(array $in, Context $ctx): Result
    {
        $where = "kind = 'message'" . (($in['show'] ?? 'waiting') === 'waiting' ? ' AND replied_at IS NULL' : '');
        $rows = q_all("SELECT id, email, name, subject, created_at, replied_at, read_at FROM contact_messages WHERE $where ORDER BY " . (($in['show'] ?? 'waiting') === 'waiting' ? 'id' : 'id DESC') . ' LIMIT 40');
        $all = (int) q_val("SELECT COUNT(*) FROM contact_messages WHERE $where");
        return new Result(['messages' => array_map(static fn (array $m): array => self::enquiryFacts($m) + ['opened_by_a_person' => $m['read_at'] !== null]
            + (Privacy::reads() ? ['subject_they_wrote' => Privacy::masked((string) $m['subject'], [$m['name']], Privacy::person($m['email']))] : []), $rows), 'total' => $all] + (Privacy::reads() ? [] : ['subjects' => Privacy::OFF]));
    }

    private static function enquiryRead(array $in, Context $ctx): Result
    {
        $m = self::enquiry($in['id']);
        $from = Privacy::person($m['email']);
        return new Result(self::enquiryFacts($m) + ['page' => $m['page_id'] !== null ? (string) q_val('SELECT title FROM pages WHERE id = ?', [$m['page_id']]) : null,
            'replies_sent' => (int) q_val('SELECT COUNT(*) FROM contact_replies WHERE message_id = ?', [$m['id']]), 'gave_a_phone_number' => $m['phone'] !== '']
            + Privacy::words(['subject' => $m['subject'], 'message' => $m['body']], [$m['name']], $from));
    }

    private static function enquiryReply(array $in, Context $ctx): Result
    {
        $m = self::enquiry($in['id']);
        if ((string) $m['email'] === '') {
            throw new ToolError('This was sent without an email address, so nobody can answer it by email.');
        }
        $texts = self::letter($in);
        Privacy::outgoing($texts);
        $before = self::snapshot('contact_message', (int) $m['id']);
        $sent = contact_reply_send($m, $texts['subject'], $texts['message'], (array) current_user());
        Changes::record($ctx, 'enquiry_reply', 'reply', 'contact_message', (int) $m['id'], "reply to enquiry {$m['id']}", $before, self::snapshot('contact_message', (int) $m['id']) + $texts + ['delivery' => $sent ? 'sent' : 'queued']);
        return new Result(['sent' => true]);
    }

    /** Subject and message, checked as the reply forms check them. @return array{subject:string, message:string} */
    private static function letter(array $in): array
    {
        $t = ['subject' => trim($in['subject']), 'message' => trim(str_replace("\r\n", "\n", $in['message']))];
        if ($e = reply_errors($t['subject'], $t['message'])) {
            throw ToolError::fields($e);
        }
        return $t;
    }

    // ---- Bookings ------------------------------------------------------------------

    private static function booking(int $id, bool $open = false): array
    {
        $b = booking_find($id) ?? throw new ToolError('There is no such booking request.');
        if ($open && !in_array($b['status'], BOOKING_OPEN, true)) {
            throw new ToolError('This request is ' . strtolower(BOOKING_STATUSES[$b['status']]) . '. A person has to reopen it first.');
        }
        return $b;
    }

    private static function bookingFacts(array $b): array
    {
        return ['id' => (int) $b['id'], 'reference' => $b['ref'], 'from' => Privacy::person($b['email']), 'kind' => $b['kind'] === 'enquiry' ? 'a question' : 'a booking request', 'state' => BOOKING_STATUSES[$b['status']],
            'service' => $b['service_name'] !== '' ? $b['service_name'] : 'not chosen', 'days_that_suit' => booking_preferred_text($b['preferred']) ?: 'none given',
            'answer_already_waits_for_approval' => Proposals::waits('booking', (int) $b['id']), 'received' => fmt_datetime($b['created_at']), 'days_ago' => self::waits((string) $b['created_at']), 'screen' => '/admin/bookings/' . (int) $b['id']]
            + ($b['confirmed_start'] !== null && $b['status'] === 'confirmed' ? ['confirmed_for' => fmt_datetime($b['confirmed_start'])] : []);
    }

    private static function bookingList(array $in, Context $ctx): Result
    {
        $waiting = ($in['show'] ?? 'waiting') === 'waiting';
        $rows = q_all('SELECT * FROM bookings' . ($waiting ? " WHERE status = 'new'" : '') . ' ORDER BY id' . ($waiting ? '' : ' DESC') . ' LIMIT 40');
        return new Result(['requests' => array_map(self::bookingFacts(...), $rows), 'total' => (int) q_val('SELECT COUNT(*) FROM bookings' . ($waiting ? " WHERE status = 'new'" : ''))]);
    }

    private static function bookingRead(array $in, Context $ctx): Result
    {
        $b = self::booking($in['id']);
        $service = $b['service_id'] !== null ? q_one('SELECT * FROM services WHERE id = ?', [$b['service_id']]) : null;
        $days = [];
        foreach ((array) json_decode((string) $b['preferred'], true) as $p) {
            $d = is_string($p['date'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $p['date'], site_tz()) : false;
            if ($d !== false) {
                $days[$d->format('l j F Y')] = self::hours($d);
            }
        }
        $out = self::bookingFacts($b) + ['price' => $service !== null ? service_price_label($service) : null, 'usual_minutes' => $service !== null && $service['duration_minutes'] !== null ? (int) $service['duration_minutes'] : null,
            'opening_hours_on_those_days' => $days ?: 'no days given', 'gave_a_phone_number' => $b['phone'] !== '', 'replies_sent' => (int) q_val("SELECT COUNT(*) FROM booking_events WHERE booking_id = ? AND event_type = 'reply'", [$b['id']])];
        if (isset($in['start'])) {
            [$start, $errors] = booking_confirm_check($b, $in['start'], (string) ($in['minutes'] ?? $out['usual_minutes'] ?? 60));
            $out['the_time_you_asked_about'] = $start === null || $errors ? implode(' ', $errors) : self::fit((int) $b['id'], $start, (int) ($in['minutes'] ?? $out['usual_minutes'] ?? 60));
        }
        return new Result($out + Privacy::words(['message' => $b['message']], [$b['name']], Privacy::person($b['email'])));
    }

    /** Opening hours of one day, in words, by place. @return array<string,string>|string */
    private static function hours(\DateTimeImmutable $day): array|string
    {
        $out = [];
        foreach (business_locations() as $l) {
            $h = hours_on((int) $l['id'], $day);
            $out[$l['name']] = ($h['periods'] ? implode(' and ', array_map(static fn (array $p): string => substr($p[0], 0, 5) . ' to ' . substr($p[1], 0, 5), $h['periods'])) : 'closed') . ($h['label'] !== '' ? " ({$h['label']})" : '');
        }
        return $out ?: 'no opening hours are recorded';
    }

    /** Does a time fall inside the opening hours, and is anything else confirmed then? @return array{in_opening_hours:?bool, ...} */
    public static function fit(int $id, string $startUtc, int $minutes): array
    {
        $start = utc_to_local($startUtc);
        $end = $start->modify("+$minutes minutes");
        $inside = business_locations() === [] ? null : false;
        foreach (business_locations() as $l) {
            foreach ([$start->modify('-1 day'), $start] as $day) {
                foreach (hours_intervals((int) $l['id'], $day->setTime(0, 0)) as [$o, $c]) {
                    $inside = $inside || ($start >= $o && $end <= $c);
                }
            }
        }
        $others = q_all("SELECT confirmed_start, confirmed_minutes FROM bookings WHERE status = 'confirmed' AND id <> ? AND confirmed_start < ? AND confirmed_start + INTERVAL confirmed_minutes MINUTE > ? ORDER BY confirmed_start LIMIT 10",
            [$id, $end->setTimezone(utc())->format('Y-m-d H:i:s'), $startUtc]);
        return ['time' => $start->format('l j F Y, H:i') . ' to ' . $end->format('H:i'), 'in_opening_hours' => $inside, 'opening_hours_that_day' => self::hours($start->setTime(0, 0)),
            'other_confirmed_bookings_then' => array_map(static fn (array $o): string => fmt_datetime($o['confirmed_start']) . ', ' . (int) $o['confirmed_minutes'] . ' minutes', $others)];
    }

    /** What is known about a request besides the site's own texts: not what the person wrote in it. */
    private static function known(array $b, string $more = ''): string
    {
        $days = '';
        foreach ((array) json_decode((string) $b['preferred'], true) as $p) {
            $d = is_string($p['date'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $p['date']) : false;
            $days .= $d !== false ? $d->format("\nl j F Y jS") : '';
        }
        return $b['ref'] . "\n" . $b['service_name'] . $days . "\n" . $more;
    }

    private static function bookingReply(array $in, Context $ctx): Result
    {
        $b = self::booking($in['id'], true);
        $texts = self::letter($in);
        Privacy::outgoing($texts, self::known($b));
        return self::decided($ctx, 'booking_reply', $b, 'reply to booking request', $texts, static fn (array $user): string => booking_reply($b, $texts['subject'], $texts['message'], $user));
    }

    private static function bookingConfirm(array $in, Context $ctx): Result
    {
        $b = self::booking($in['id'], true);
        [$start, $errors] = booking_confirm_check($b, $in['start'], (string) $in['minutes']);
        if ($errors || $start === null) {
            throw ToolError::fields($errors);
        }
        $fit = self::fit((int) $b['id'], $start, $in['minutes']);
        $texts = ['message' => trim($in['message'] ?? '')];
        Privacy::outgoing(array_filter($texts), self::known($b, $fit['time'] . ' ' . $in['minutes'] . ' minutes'));
        $warn = ($fit['in_opening_hours'] === false ? ', outside opening hours' : '') . ($fit['other_confirmed_bookings_then'] ? ', at the same time as another booking' : '');
        return self::decided($ctx, 'booking_confirm', $b, ($b['status'] === 'confirmed' ? 'move booking' : 'confirm booking'), $texts,
            static fn (array $user): string => booking_confirm($b, $start, $in['minutes'], $texts['message'], $user), " for {$fit['time']}$warn");
    }

    private static function bookingDecline(array $in, Context $ctx): Result
    {
        $b = self::booking($in['id'], true);
        $texts = ['message' => trim($in['message'])];
        Privacy::outgoing(array_filter($texts), self::known($b));
        return self::decided($ctx, 'booking_decline', $b, 'decline booking', $texts, static fn (array $user): string => booking_decline($b, $texts['message'], $user));
    }

    /** @param \Closure(array):string $do */
    private static function decided(Context $ctx, string $tool, array $b, string $what, array $texts, \Closure $do, string $more = ''): Result
    {
        $id = (int) $b['id'];
        $before = self::snapshot('booking', $id);
        $sent = $do((array) current_user());
        Changes::record($ctx, $tool, 'reply', 'booking', $id, "$what $id ({$b['ref']})$more", $before, self::snapshot('booking', $id) + $texts + ['delivery' => $sent]);
        return new Result(['done' => true]);
    }

    /** Where a message or request stands. No names or words of theirs: this is kept in the log. */
    public static function snapshot(string $item, int $id): ?array
    {
        if ($item === 'contact_message') {
            $m = q_one("SELECT email, name, subject, body FROM contact_messages WHERE id = ? AND kind = 'message'", [$id]);
            return $m === null ? null : ['replies' => (int) q_val('SELECT COUNT(*) FROM contact_replies WHERE message_id = ?', [$id]), 'version' => self::version($m)];
        }
        $b = booking_find($id);
        return $b === null ? null : ['status' => $b['status'], 'start' => $b['status'] === 'confirmed' ? $b['confirmed_start'] : null, 'minutes' => $b['status'] === 'confirmed' ? (int) $b['confirmed_minutes'] : null,
            'replies' => (int) q_val("SELECT COUNT(*) FROM booking_events WHERE booking_id = ? AND event_type = 'reply'", [$id]), 'version' => self::version(array_intersect_key($b, array_flip(['email', 'name', 'service_name', 'preferred', 'message'])))];
    }

    /** Changes when what a person would read before deciding changes. */
    public static function version(array $row): string
    {
        return app_sign('agent-version:' . json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
