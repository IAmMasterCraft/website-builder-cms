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
 * What waits for a decision: volunteers, project proposals, partners' offers,
 * membership levels, reports, the jobs board and reported comments. The
 * assistant sorts, points out what is missing and suggests; the same functions
 * as the admin screens decide, once a person approves.
 */
final class Decisions
{
    /** area => [feature, permission, record type, screen ({id} when each has its own), what it is called, decisions] */
    private const AREAS = [
        'volunteers' => ['volunteering', 'volunteers', 'volunteer_application', '/admin/volunteers/{id}', 'volunteer application', ['approved' => 'approve', 'declined' => 'decline']],
        'proposals' => ['proposals', 'proposals', 'proposal', '/admin/proposals/{id}', 'project proposal', ['under_review' => 'put under review', 'more_info' => 'ask for more on', 'approved' => 'approve', 'declined' => 'decline']],
        'partner_offers' => ['partner_tools', 'members', 'partner_offer', '/admin/partners/{id}', 'partner offer', ['approved' => 'approve', 'declined' => 'decline']],
        'membership_levels' => ['tier_changes', 'members', 'tier_request', '/admin/members/tier-requests', 'membership level request', ['approved' => 'approve', 'declined' => 'decline']],
        'reports' => ['reports', 'reports', 'report', '/admin/reports/{id}', 'activity report', ['acknowledged' => 'acknowledge', 'returned' => 'return']],
        'jobs' => ['jobs', 'jobs', 'job', '/admin/jobs', 'job post', ['approved' => 'approve', 'declined' => 'reject']],
        'comments' => ['comments', 'content', 'comment', '/admin/comments', 'reported comment', ['keep' => 'keep', 'hide' => 'hide']],
    ];

    /** @return list<Tool> */
    public static function tools(): array
    {
        $mine = self::mine();
        $area = ['area' => ['type' => 'string', 'enum' => $mine ?: array_keys(self::AREAS)]];
        $id = ['id' => ['type' => 'integer', 'minimum' => 1]];
        $when = static fn (): bool => self::mine() !== [];
        $can = implode('; ', array_map(static fn (string $a): string => $a . ': ' . implode(', ', array_keys(self::AREAS[$a][5])), $mine ?: array_keys(self::AREAS)));
        return [
            new Tool('request_list', 'What waits for a decision in one area, oldest first, with what is missing. People are named by a number.', $area, ['area'], '', false, self::list(...), when: $when),
            new Tool('request_read', 'One item that waits for a decision.', $area + $id, ['area', 'id'], '', false, self::read(...), when: $when),
            new Tool('request_decide', "Suggest a decision on one item. A person decides; only then is it carried out and any email sent. Never suggest several in one go without looking at each. The note goes to the person who asked, so write it for them. Decisions by area: $can.",
                $area + $id + ['decision' => ['type' => 'string', 'enum' => array_values(array_unique(array_merge(...array_map(static fn (array $a): array => array_keys($a[5]), array_values(self::AREAS)))))],
                    'note' => ['type' => 'string', 'maxLength' => WORKFLOW_NOTE_MAX, 'description' => 'Needed to decline, return or ask for more. Plain text. Not used for comments']], ['area', 'id', 'decision'], '', true, self::decide(...), when: $when, editable: ['note' => 'Note to the person who asked']),
        ];
    }

    /** The areas that are switched on and this person may decide in. @return list<string> */
    public static function mine(): array
    {
        $user = current_user();
        return array_keys(array_filter(self::AREAS, static fn (array $a): bool => feature_on($a[0]) && user_can($user, $a[1])));
    }

    public static function permission(string $item): string
    {
        return array_column(self::AREAS, 1, 2)[$item] ?? 'super_admin';
    }

    public static function screen(string $item, int $id): string
    {
        return str_replace('{id}', (string) $id, array_column(self::AREAS, 3, 2)[$item] ?? '/admin');
    }

    private static function area(string $area): array
    {
        if (!in_array($area, self::mine(), true)) {
            throw new ToolError('This area is switched off, or the person you work for may not decide in it.');
        }
        return self::AREAS[$area];
    }

    /** @return list<array{0:string, 1:int, 2:?string, 3:string}> for the summary: what, how many, since when, where */
    public static function waiting(): array
    {
        $out = [];
        foreach (self::mine() as $area) {
            [, , $item, $screen, $name] = self::AREAS[$area];
            $rows = self::rows($item, null, 'COUNT(*) AS n, MIN(x.created_at) AS oldest')[0];
            $out[] = [$name . 's to decide on', (int) $rows['n'], $rows['oldest'], str_replace('/{id}', '', $screen)];
        }
        return $out;
    }

    /** @return list<array> rows with the person's address and names, for this class only */
    private static function rows(string $item, ?int $id, ?string $only = null): array
    {
        [$sql, $waiting] = match ($item) {
            'volunteer_application' => ["SELECT x.*, u.email, m.first_name, m.last_name, a.name AS area_name, b.name AS chapter FROM volunteer_applications x JOIN members m ON m.id = x.member_id JOIN users u ON u.id = m.user_id LEFT JOIN volunteer_areas a ON a.id = x.area_id LEFT JOIN branches b ON b.id = m.chapter_id", "x.status = 'pending'"],
            'proposal' => ['SELECT x.*, u.email, u.display_name FROM proposals x JOIN users u ON u.id = x.user_id', "x.status IN ('submitted', 'under_review')"],
            'partner_offer' => ['SELECT x.*, COALESCE(u.email, g.email) AS email, g.name AS display_name, g.contact_person FROM partner_offers x JOIN groups_orgs g ON g.id = x.group_id LEFT JOIN users u ON u.id = g.user_id', "x.status = 'pending'"],
            'tier_request' => ['SELECT x.*, u.email, m.first_name, m.last_name, m.membership_type FROM tier_requests x JOIN members m ON m.id = x.member_id JOIN users u ON u.id = m.user_id', "x.status = 'pending'"],
            'report' => ['SELECT x.*, u.email, x.author_name AS display_name, t.name AS type_name, b.name AS chapter FROM reports x LEFT JOIN users u ON u.id = x.user_id LEFT JOIN report_types t ON t.id = x.type_id LEFT JOIN branches b ON b.id = x.chapter_id', "x.status = 'submitted'"],
            'job' => ['SELECT x.*, u.email, u.display_name FROM jobs x LEFT JOIN users u ON u.id = x.user_id', "(x.status = 'pending' OR (x.status = 'published' AND EXISTS (SELECT 1 FROM job_reports r WHERE r.job_id = x.id AND r.resolved_at IS NULL)))"],
            'comment' => ['SELECT x.*, u.email, u.display_name FROM comments x LEFT JOIN users u ON u.id = x.user_id', "x.deleted_at IS NULL AND ((x.status = 'hidden' AND x.hidden_reason = 'first') OR EXISTS (SELECT 1 FROM comment_reports r WHERE r.comment_id = x.id AND r.resolved_at IS NULL))"],
        };
        if ($only !== null) {
            return q_all("SELECT $only " . strstr($sql, 'FROM ') . " WHERE $waiting");
        }
        return $id !== null ? q_all("$sql WHERE x.id = ?" . ($item === 'comment' ? ' AND x.deleted_at IS NULL' : ''), [$id]) : q_all("$sql WHERE $waiting ORDER BY x.id LIMIT 50");
    }

    /** What the site itself knows, without the person's own words, and what is missing. @return array{0:array, 1:array<string,?string>, 2:list<string>} facts, their words, missing */
    private static function describe(string $item, array $r): array
    {
        $empty = static fn (array $names): array => array_values(array_filter(array_map(static fn (string $k, string $label): ?string => trim(strip_tags((string) $r[$k])) === '' ? $label : null, array_keys($names), $names)));
        return match ($item) {
            'volunteer_application' => [['for' => $r['area_name'], 'chapter' => $r['chapter']], ['skills' => $r['skills'], 'availability' => $r['availability']], $empty(['skills' => 'skills', 'availability' => 'when they are available'])],
            'proposal' => [['country' => $r['country_name'], 'region' => $r['admin1_name'], 'cost' => $r['cost_minor'] !== null ? $r['currency'] . ' ' . money_input((int) $r['cost_minor'], $r['currency']) : null],
                ['title' => $r['title'], 'problem' => $r['problem'], 'people_affected' => $r['people_affected'], 'outcomes' => $r['outcomes']], $empty(['problem' => 'the problem', 'people_affected' => 'who it helps', 'outcomes' => 'the outcomes', 'cost_minor' => 'the cost'])],
            'partner_offer' => [['has_a_link' => $r['link'] !== '', 'has_a_picture' => $r['image_media_id'] !== null], ['name' => $r['name'], 'description' => $r['description']], $empty(['description' => 'a description'])],
            'tier_request' => [['from_level' => $r['from_type'], 'to_level' => $r['to_type'], 'level_still_exists' => in_array($r['to_type'], member_settings()['types'], true), 'level_changed_since_they_asked' => $r['membership_type'] !== $r['from_type']], ['reason' => $r['reason']], $empty(['reason' => 'a reason'])],
            'report' => [['type' => $r['type_name'], 'chapter' => $r['chapter'], 'activity_on' => $r['activity_date'], 'written_by_the_person_you_work_for' => $r['user_id'] !== null && (int) $r['user_id'] === (int) (current_user()['id'] ?? 0)], ['title' => $r['title'], 'report' => $r['body']], $empty(['activity_date' => 'the date of the activity', 'body' => 'the report itself'])],
            'job' => [['type' => JOB_TYPES[$r['job_type']] ?? $r['job_type'], 'remote' => (bool) $r['is_remote'], 'closes_on' => $r['closing_date'], 'closing_date_has_passed' => $r['closing_date'] !== null && $r['closing_date'] < gmdate('Y-m-d'), 'open_complaints' => (int) q_val('SELECT COUNT(*) FROM job_reports WHERE job_id = ? AND resolved_at IS NULL', [$r['id']])],
                ['title' => $r['title'], 'organisation' => $r['organisation'], 'location' => $r['location'], 'salary' => $r['salary_text'], 'description' => $r['description']],
                array_merge($empty(['organisation' => 'the organisation', 'location' => 'the location', 'salary_text' => 'the pay', 'closing_date' => 'a closing date', 'description' => 'a description']), (string) $r['apply_url'] === '' && (string) $r['apply_email'] === '' ? ['how to apply'] : [])],
            'comment' => [['on' => $r['item_type'], 'visible_now' => $r['status'] === 'approved', 'why_it_waits' => $r['status'] === 'hidden' ? 'hidden until somebody looks' : 'reported', 'open_reports' => (int) q_val('SELECT COUNT(*) FROM comment_reports WHERE comment_id = ? AND resolved_at IS NULL', [$r['id']])],
                ['comment' => $r['body'], 'why_it_was_reported' => implode("\n", array_column(q_all('SELECT reason FROM comment_reports WHERE comment_id = ? AND resolved_at IS NULL ORDER BY id LIMIT 10', [$r['id']]), 'reason'))], []],
        };
    }

    /** @return list<?string> every name the site has for this person */
    private static function names(array $r): array
    {
        return [trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')), $r['display_name'] ?? null, $r['contact_person'] ?? null];
    }

    private static function facts(array $a, array $r): array
    {
        return ['id' => (int) $r['id'], 'from' => Privacy::person($r['email']), 'state' => str_replace('_', ' ', (string) $r['status']), 'sent' => fmt_datetime($r['created_at']), 'days_ago' => Enquiries::waits((string) $r['created_at']), 'decision_already_waits_for_approval' => Proposals::waits($a[2], (int) $r['id']), 'screen' => self::screen($a[2], (int) $r['id'])];
    }

    private static function list(array $in, Context $ctx): Result
    {
        $a = self::area($in['area']);
        $rows = self::rows($a[2], null);
        return new Result(['area' => $in['area'], 'waiting' => array_map(static function (array $r) use ($a): array {
            [$facts, , $missing] = self::describe($a[2], $r);
            return self::facts($a, $r) + $facts + ['missing' => $missing];
        }, $rows)] + (count($rows) === 50 ? ['note' => 'The oldest 50.'] : []));
    }

    private static function read(array $in, Context $ctx): Result
    {
        $a = self::area($in['area']);
        $r = self::rows($a[2], $in['id'])[0] ?? throw new ToolError('There is no such item.');
        [$facts, $words, $missing] = self::describe($a[2], $r);
        return new Result(self::facts($a, $r) + $facts + ['missing' => $missing] + Privacy::words($words, self::names($r), Privacy::person($r['email'])));
    }

    private static function decide(array $in, Context $ctx): Result
    {
        $a = self::area($in['area']);
        $id = $in['id'];
        $what = $a[5][$in['decision']] ?? throw new ToolError('Choose one of these for ' . $in['area'] . ': ' . implode(', ', array_keys($a[5])) . '.');
        $r = self::rows($a[2], $id)[0] ?? throw new ToolError('There is no such item.');
        $note = trim($in['note'] ?? '');
        if ($note !== '' && ($a[2] === 'comment' || ($a[2] === 'job' && $in['decision'] === 'approved'))) {
            throw new ToolError('This decision has no note: nobody would receive it.');
        }
        [$facts] = self::describe($a[2], $r);
        Privacy::outgoing(array_filter(['note' => $note]), implode("\n", array_filter($facts, 'is_string')));
        $before = self::snapshot($a[2], $id);
        $admin = (array) current_user();
        $by = (int) $admin['id'];
        $d = $in['decision'];
        $wrong = match ($a[2]) {
            'volunteer_application' => volunteer_decide($id, $d, $note, $admin),
            'proposal' => proposal_decide($id, $d, $note, $admin),
            'partner_offer' => partner_offer_decide($id, $d, $note, $admin),
            'tier_request' => tier_request_decide($id, $d, $note, $admin),
            'report' => report_decide($id, $d, $note, $admin),
            'job' => $d === 'declined' && $note === '' ? 'Give the reason as the note.'
                : (($d === 'approved' ? job_approve($id, $by) : job_reject($id, $by, $note)) ? null : 'This job post cannot be ' . ($d === 'approved' ? 'approved: it is not waiting, or its closing date has passed.' : 'rejected again.')),
            'comment' => comment_moderate($id, $d, $by) ? null : 'This comment is no longer there.',
        };
        if ($wrong !== null) {
            throw new ToolError($wrong);
        }
        Changes::record($ctx, 'request_decide', 'decision', $a[2], $id, "$what {$a[4]} $id", $before, self::snapshot($a[2], $id) + ['note' => $note]);
        return new Result(['done' => true]);
    }

    /** Where an item stands, without anybody's name or words: this is kept in the log. */
    public static function snapshot(string $item, int $id): ?array
    {
        $r = self::rows($item, $id)[0] ?? null;
        if ($r === null) {
            return null;
        }
        [$facts, $words] = self::describe($item, $r);
        unset($facts['written_by_the_person_you_work_for'], $facts['closing_date_has_passed']); // they depend on who looks, and when
        return ['status' => $r['status']] + ($item === 'comment' ? ['reports' => $facts['open_reports']] : [])
            + ['version' => Enquiries::version([$facts, $words, self::names($r), $r['email'], $r['link'] ?? '', $r['image_media_id'] ?? null, $r['apply_url'] ?? '', $r['apply_email'] ?? '', $r['locality'] ?? '', $r['admin2_name'] ?? ''])];
    }
}
