<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Privacy;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/**
 * Newsletters and notices. The assistant writes drafts and shows how many
 * people an audience has. It has no tool to send, schedule or publish them: a
 * person does that on the Campaigns and Notices screens.
 */
final class Letters
{
    /** Audiences that need no typing of personal details. */
    private const AUDIENCES = ['all_members', 'membership_type', 'chapter', 'birthday_month', 'event', 'groups', 'admins', 'coordinators', 'volunteers', 'officers', 'subscribers'];
    private const NEXT = 'Saved as a draft. Nobody received it. A person reads it, chooses who gets it and sends it on the screen given here.';

    /** @return list<Tool> */
    public static function tools(): array
    {
        $news = static fn (): bool => feature_on('campaigns') && user_can(current_user(), 'communications');
        $notice = static fn (): bool => feature_on('membership') && user_can(current_user(), 'communications');
        $audience = ['audience' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['type'], 'description' => 'From audience_list', 'properties' => ['type' => ['type' => 'string', 'enum' => self::AUDIENCES], 'value' => ['type' => 'string', 'maxLength' => 120]]]];
        $id = ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only to change a draft you wrote yourself']];
        $html = ['type' => 'string', 'maxLength' => 20000, 'description' => 'Simple HTML: p, h2, h3, ul, ol, li, strong, em, a'];
        return [
            new Tool('audience_list', 'Who a newsletter or notice can go to, and how many people that is. Numbers only.', [], [], 'communications', false, self::audiences(...), when: static fn (): bool => $news() || $notice()),
            new Tool('newsletter_list', 'The latest newsletters: subject, state and numbers.', [], [], 'communications', false, self::newsletters(...), when: $news),
            new Tool('newsletter_read', 'The content of one newsletter.', ['id' => ['type' => 'integer', 'minimum' => 1]], ['id'], 'communications', false, self::newsletterRead(...), when: $news),
            new Tool('newsletter_save', 'Write a newsletter as a draft, or change a draft you wrote. Say only what the site or the person says. A greeting with a name is not possible. latest_posts and upcoming_events fill themselves from the site when it is sent.',
                $id + ['subject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'preheader' => ['type' => 'string', 'maxLength' => 200, 'description' => 'The line shown after the subject in an inbox']] + $audience
                + ['blocks' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['type'], 'properties' => [
                    'type' => ['type' => 'string', 'enum' => array_keys(campaign_block_types())], 'text' => ['type' => 'string', 'maxLength' => 200, 'description' => 'heading'], 'html' => $html, 'media_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'image'],
                    'alt' => ['type' => 'string', 'maxLength' => 300, 'description' => 'image: what it shows'], 'label' => ['type' => 'string', 'maxLength' => 60, 'description' => 'button'], 'url' => ['type' => 'string', 'maxLength' => 500, 'description' => 'button: a page such as /events, or a full link'],
                    'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 6, 'description' => 'latest_posts, upcoming_events']]]]], ['subject', 'audience', 'blocks'], 'communications', true, self::newsletterSave(...), when: $news),
            new Tool('notice_save', 'Write a notice for people\'s accounts as a draft, or change a draft you wrote: a reminder that dues are open, a change of venue.',
                $id + ['title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'html' => $html] + $audience, ['title', 'html', 'audience'], 'communications', true, self::noticeSave(...), when: $notice),
        ];
    }

    private static function audiences(array $in, Context $ctx): Result
    {
        $c = audience_choices();
        $values = ['membership_type' => array_combine($c['membership_types'], $c['membership_types']), 'chapter' => array_map('strval', (array) $c['chapters']), 'subscribers' => $c['topics'],
            'event' => array_column(array_slice($c['events'], 0, 15), 'title', 'id'), 'volunteers' => ['' => 'All areas']];
        $out = [];
        foreach (array_intersect(self::AUDIENCES, array_keys($c['types'])) as $type) {
            $list = [];
            foreach (array_slice($values[$type] ?? ['' => ''], 0, 30, true) as $v => $label) {
                $list[] = ['value' => (string) $v] + ($label !== '' ? ['name' => $label] : []) + ['people' => Office::few(count(audience_resolve(['type' => $type, 'value' => (string) $v, 'field_id' => 0])['recipients']))];
            }
            $out[] = ['type' => $type, 'who' => $c['types'][$type], 'choices' => $list];
        }
        return new Result(['audiences' => $out, 'note' => 'People who unsubscribed or cannot receive email are left out of these numbers. Notices cannot go to subscribers: they have no account.']);
    }

    private static function newsletters(array $in, Context $ctx): Result
    {
        return new Result(['newsletters' => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'subject' => $c['subject'], 'state' => $c['status'], 'to' => audience_label(audience_decode($c['audience'])), 'changed' => fmt_datetime($c['updated_at']), 'screen' => '/admin/campaigns/' . (int) $c['id']]
            + ($c['send_at'] !== null ? ['planned_for' => fmt_datetime($c['send_at'])] : []) + ($c['completed_at'] !== null ? ['sent_on' => fmt_datetime($c['completed_at']), 'people' => (int) $c['recipient_count']] : []),
            q_all('SELECT id, subject, status, audience, send_at, completed_at, recipient_count, updated_at FROM campaigns ORDER BY id DESC LIMIT 20'))]);
    }

    private static function newsletterRead(array $in, Context $ctx): Result
    {
        $c = q_one('SELECT * FROM campaigns WHERE id = ?', [$in['id']]) ?? throw new ToolError('There is no such newsletter.');
        return new Result(['id' => (int) $c['id'], 'subject' => $c['subject'], 'preheader' => $c['preheader'], 'state' => $c['status'], 'to' => audience_label(audience_decode($c['audience'])), 'blocks' => campaign_blocks_decode($c['blocks']), 'visibility' => 'private']);
    }

    /** @return array the audience, checked */
    private static function audience(array $a, bool $notice = false): array
    {
        [$aud, $errors] = audience_validate(['type' => $a['type'], 'value' => $a['value'] ?? '']);
        if (!isset(audience_choices(!$notice)['types'][$a['type']])) {
            $errors = ['audience' => 'This audience is not available here. See audience_list.'];
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        return $aud;
    }

    /** A draft the assistant wrote for this person and nobody touched since; anything else belongs to a person. */
    private static function own(string $item, int $id, Context $ctx): void
    {
        $c = q_one("SELECT user_id, after_json FROM agent_changes WHERE kind = 'letter' AND item_type = ? AND item_id = ? AND undone_at IS NULL ORDER BY id DESC LIMIT 1", [$item, $id]);
        $now = self::snapshot($item, $id);
        if ($now === null) {
            throw new ToolError('There is no such draft.');
        }
        if ($c === null || (int) $c['user_id'] !== $ctx->userId || $now['status'] !== 'draft' || json_encode(json_decode((string) $c['after_json'], true)) !== json_encode($now)) {
            throw new ToolError('A person wrote or changed this one, or it was sent. Leave it alone and write a new draft instead.');
        }
    }

    private static function newsletterSave(array $in, Context $ctx): Result
    {
        if (isset($in['id'])) {
            self::own('campaign', $in['id'], $ctx);
        }
        $aud = self::audience($in['audience']);
        [$blocks, $errors] = campaign_blocks_validate($in['blocks']);
        if ($errors) {
            throw ToolError::fields($errors);
        }
        $texts = ['subject' => $in['subject'], 'preheader' => $in['preheader'] ?? ''];
        foreach ($blocks as $n => $b) {
            $texts["block $n"] = match ($b['type']) {
                'heading' => $b['text'], 'text' => $b['html'] . "\n" . Site::links($b['html']), 'button' => $b['label'] . "\n" . Site::external($b['url']), 'image' => $b['alt'] . "\n" . Site::external($b['link']), default => '',
            };
        }
        Privacy::outgoing(array_filter($texts, static fn (string $t): bool => trim($t) !== ''));
        $row = ['subject' => trim($in['subject']), 'preheader' => trim($in['preheader'] ?? ''), 'blocks' => json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'audience' => json_encode($aud, JSON_THROW_ON_ERROR), 'chapter_id' => audience_chapter_id($aud), 'essential' => 0];
        if (preg_match('/[\r\n]/', $row['subject'])) {
            throw ToolError::fields(['subject' => 'must be one line']);
        }
        return self::store($ctx, 'newsletter_save', 'campaign', 'campaigns', $in['id'] ?? null, $row, 'newsletter: ' . $row['subject'], '/admin/campaigns/', $aud);
    }

    private static function noticeSave(array $in, Context $ctx): Result
    {
        if (isset($in['id'])) {
            self::own('notice', $in['id'], $ctx);
        }
        $aud = self::audience($in['audience'], true);
        $html = \Core\Sanitizer::clean($in['html']);
        if (trim(strip_tags($html)) === '') {
            throw ToolError::fields(['html' => 'must not be empty']);
        }
        Privacy::outgoing(['title' => $in['title'], 'html' => $html . "\n" . Site::links($html)]);
        return self::store($ctx, 'notice_save', 'notice', 'notices', $in['id'] ?? null, ['title' => trim($in['title']), 'body' => $html, 'audience' => json_encode($aud, JSON_THROW_ON_ERROR), 'email_copy' => 0], 'notice: ' . trim($in['title']), '/admin/notices/', $aud);
    }

    private static function store(Context $ctx, string $tool, string $item, string $table, ?int $id, array $row, string $what, string $screen, array $aud): Result
    {
        $id = db_tx(static function () use ($ctx, $tool, $item, $table, $id, $row, $what): int {
            $before = null;
            if ($id === null) {
                $id = db_insert($table, $row + ['created_by' => $ctx->userId]);
            } else {
                $before = self::snapshot($item, $id);
                if (q_val('SELECT status FROM ' . db_ident($table) . ' WHERE id = ? FOR UPDATE', [$id]) !== 'draft') {
                    throw new ToolError('This is no longer a draft.');
                }
                db_update($table, $id, $row);
            }
            Changes::record($ctx, $tool, 'letter', $item, $id, $what, $before, self::snapshot($item, $id));
            return $id;
        });
        return new Result(['id' => $id, 'to' => audience_label($aud), 'people' => Office::few(count(audience_resolve($aud)['recipients'])), 'screen' => $screen . $id, 'next' => self::NEXT]);
    }

    public static function snapshot(string $item, int $id): ?array
    {
        return $item === 'campaign'
            ? q_one('SELECT subject, preheader, blocks, audience, essential, status FROM campaigns WHERE id = ?', [$id])
            : q_one('SELECT title, body, audience, email_copy, status, published_at, emailed_at FROM notices WHERE id = ?', [$id]);
    }

    /** Changes::undo() has seen that it is still as the assistant left it. */
    public static function restore(string $item, int $id, ?array $before): void
    {
        $table = db_ident($item === 'campaign' ? 'campaigns' : 'notices');
        if ($before === null) {
            q("DELETE FROM $table WHERE id = ? AND status = 'draft'", [$id]);
            return;
        }
        unset($before['status'], $before['published_at'], $before['emailed_at']);
        if ($item === 'campaign') {
            $before['chapter_id'] = audience_chapter_id(audience_decode($before['audience']));
        }
        db_update($item === 'campaign' ? 'campaigns' : 'notices', $id, $before);
    }
}
