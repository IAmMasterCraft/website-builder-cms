<?php
declare(strict_types=1);

namespace Sections;

/** E5: the newest published magazine issue: cover, editor's note and its first articles. */
final class LatestIssue extends Section
{
    public const KEY = 'latest_issue';
    public const LABEL = 'Latest issue';
    public const DESCRIPTION = 'The newest magazine issue with its cover, the start of the editor’s note and the first articles in it.';
    public const GROUP = 'Creator';

    public static function schema(): array
    {
        return array_merge(self::headerFields('The latest issue'), [
            ['key' => 'articles', 'type' => 'number', 'label' => 'Articles to list', 'min' => 1, 'max' => 8, 'default' => 3],
        ], self::linkFields('All issues', '/issues'));
    }

    public static function data(array $settings, array $ctx): array
    {
        $issue = issues_published(1)[0] ?? null;
        if ($issue === null) {
            return ['issue' => null, 'cover' => null, 'rows' => []];
        }
        $rows = posts_with_bylines(array_slice(issue_contents((int) $issue['id'], $ctx['viewer'] ?? null), 0, max(1, min(8, (int) $settings['articles']))));
        return ['issue' => $issue, 'cover' => media_find($issue['cover_media_id'] !== null ? (int) $issue['cover_media_id'] : null), 'rows' => $rows];
    }
}
