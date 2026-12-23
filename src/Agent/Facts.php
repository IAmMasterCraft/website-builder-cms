<?php
declare(strict_types=1);

namespace Agent;

/**
 * Truthfulness checks (spec section 7). The agent records facts with the words
 * of the brief they come from; every number, price, date, time, contact detail,
 * link, quotation and accreditation it then writes must be in those facts.
 * Vague claims cannot be caught here: the review pass and the person do that.
 */
final class Facts
{
    /** Words that claim a status somebody else grants. */
    private const STATUS_WORDS = 'accredited|accreditation|certified|certificated|registered|licensed|licenced|chartered|insured|approved|award[- ]winning|awards?|vetted|DBS|guaranteed?|warranty|qualified|recognised|regulated|endorsed|ISO';
    private const MAX_MARKER = 120;
    private const NUMBER_WORDS = 'ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty|sixty|seventy|eighty|ninety|hundreds?|thousands?|millions?|dozens?|decades?';

    /** @return list<array{name:string, value:string, source_file:string, quote:string}> */
    public static function all(): array
    {
        return q_all('SELECT name, value, source_file, quote FROM agent_facts ORDER BY id');
    }

    /** Everything the facts say, as one text. */
    public static function text(): string
    {
        return implode("\n", array_map(static fn (array $f): string => $f['value'] . "\n" . $f['quote'], self::all()));
    }

    /** Only the words copied from the brief: what names, quotations and consent are checked against. */
    public static function quotes(): string
    {
        return implode("\n", array_column(self::all(), 'quote'));
    }

    /** Lower case, one space, straight quotes: for finding a quote in a text. */
    public static function squash(string $s): string
    {
        $s = strtr($s, ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', "\u{00A0}" => ' ', '**' => '', '*' => '', '`' => '']);
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
    }

    public static function hasPhrase(string $needle, string $haystack): bool
    {
        $n = self::squash($needle);
        return $n !== '' && str_contains(self::squash($haystack), $n);
    }

    /** Plain words of a text or HTML. What stands inside a [To confirm: …] marker is checked like the rest. */
    private static function plain(string $text): string
    {
        $text = (string) preg_replace('#</(p|li|h[1-6]|td|th|div)>|<br\s*/?>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return (string) preg_replace('/\[To confirm:([^\]]*)\]/iu', "\n$1\n", $text);
    }

    /**
     * The checkable parts of a text: token => how it was written.
     * @return array<string,string>
     */
    public static function tokens(string $text): array
    {
        $t = self::plain($text);
        $out = [];
        $take = static function (string $re, callable $key) use (&$t, &$out): void {
            $t = (string) preg_replace_callback($re, static function (array $m) use ($key, &$out): string {
                $k = $key($m);
                if ($k !== null) {
                    $out[$k] = trim($m[0]);
                    return ' ; ';
                }
                return $m[0];
            }, $t);
        };
        $num = static function (string $n, string $suffix = ''): string {
            $v = (float) str_replace([',', ' '], '', $n);
            $v *= match (strtolower(trim($suffix))) { 'k', 'thousand' => 1000, 'm', 'million' => 1000000, 'bn', 'billion' => 1000000000, default => 1 };
            return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        };
        $take('#https?://[^\s<>"\')\]]+#i', static fn (array $m): string => 'url:' . self::url($m[0]));
        $take('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', static fn (array $m): string => 'email:' . strtolower($m[0]));
        $take('#\bwww\.[a-z0-9.-]+\.[a-z]{2,}(/[^\s<>"]*)?#i', static fn (array $m): string => 'url:' . self::url($m[0]));
        $take('/(?<![\w.])(\+\d|0)[\d ()\-]{7,18}\d(?!\w)/', static fn (array $m): ?string => strlen((string) preg_replace('/\D/', '', $m[0])) >= 9 ? 'phone:' . self::phone($m[0]) : null);
        $take('/\b(\d{1,2})[:.](\d{2})\s*(am|pm)\b/i', static fn (array $m): string => 'time:' . self::time((int) $m[1], (int) $m[2], $m[3]));
        $take('/\b([01]?\d|2[0-3]):([0-5]\d)\b/', static fn (array $m): string => 'time:' . self::time((int) $m[1], (int) $m[2], ''));
        $take('/\b(1[0-2]|[1-9])\s*(am|pm)\b/i', static fn (array $m): string => 'time:' . self::time((int) $m[1], 0, $m[2]));
        $take('/\b(12 )?(noon|midday|midnight)\b/i', static fn (array $m): string => 'time:' . (strtolower($m[2]) === 'midnight' ? '00:00' : '12:00'));
        $take('/([£$€₦])\s?(\d[\d,]*(?:\.\d+)?)\s?(k|m|bn|thousand|million|billion)?\b/iu', static fn (array $m): string => 'money:' . $m[1] . $num($m[2], $m[3] ?? ''));
        $take('/\b(\d[\d,]*(?:\.\d+)?)\s?(%|per ?cent\b)/i', static fn (array $m): string => 'percent:' . $num($m[1]));
        // 24/7, BS7671, SW1A, 2AB: numbers joined to letters or a slash are one code. Ordinals are numbers.
        $take('/\b(\d+)(st|nd|rd|th)\b/i', static fn (array $m): string => 'number:' . $num($m[1]));
        $take('#\b(?=[A-Z0-9/]*\d)(?=[A-Z0-9/]*[A-Z/])[A-Z0-9]+(?:/[A-Z0-9]+)*\b#i', static fn (array $m): ?string => preg_match('/^\d+(k|m)$/i', $m[0]) ? null : 'code:' . strtoupper($m[0]));
        $take('/(?<![\w])(\d[\d,]*(?:\.\d+)?)\s?(k|m|thousand|million|billion)?\b/i', static fn (array $m): string => 'number:' . $num(rtrim($m[1], ','), $m[2] ?? ''));
        $take('/\b(' . self::NUMBER_WORDS . ')\b/i', static fn (array $m): string => 'word:' . rtrim(strtolower($m[1]), 's'));
        return $out;
    }

    private static function url(string $u): string
    {
        return rtrim((string) preg_replace('#^(https?://)?(www\.)?#', '', strtolower(rtrim($u, '.,;:'))), '/');
    }

    private static function phone(string $p): string
    {
        $d = (string) preg_replace('/\(0\)|[^\d+]/', '', $p);
        return ltrim((string) preg_replace('/^(\+44|0044)/', '', $d), '+0');
    }

    private static function time(int $h, int $m, string $half): string
    {
        $half = strtolower($half);
        $h = $half === 'pm' && $h < 12 ? $h + 12 : ($half === 'am' && $h === 12 ? 0 : $h);
        return sprintf('%02d:%02d', $h, $m);
    }

    /**
     * What a text says that the facts do not.
     * @return list<string> plain-language problems
     */
    public static function problems(string $text, ?string $known = null): array
    {
        $known ??= self::text();
        $have = self::tokens($known);
        $knownPlain = self::squash($known);
        $out = [];
        foreach (self::tokens($text) as $k => $as) {
            if (!isset($have[$k])) {
                $out[] = "“{$as}” is not in the recorded facts";
            }
        }
        if (array_filter(self::placeholders($text), static fn (string $p): bool => mb_strlen($p) > self::MAX_MARKER)) {
            $out[] = 'A [To confirm: …] marker only names what is missing, in at most ' . self::MAX_MARKER . ' characters';
        }
        $plain = self::plain($text);
        preg_match_all('/\b(' . self::STATUS_WORDS . ')\b/iu', $plain, $m);
        foreach (array_unique(array_map('mb_strtolower', $m[1])) as $w) {
            $stem = mb_substr($w, 0, max(4, mb_strlen($w) - 2));
            if (!preg_match('/\b' . preg_quote($stem, '/') . '/iu', $knownPlain)) {
                $out[] = "“{$w}” claims a status the recorded facts do not mention";
            }
        }
        preg_match_all('/“([^”]{12,})”|"([^"]{12,})"/u', $plain, $m, PREG_SET_ORDER);
        foreach ($m as $q) {
            $words = $q[1] !== '' ? $q[1] : ($q[2] ?? '');
            if (count(preg_split('/\s+/u', trim($words)) ?: []) >= 4 && !str_contains($knownPlain, self::squash($words))) {
                $out[] = 'The quotation “' . mb_substr($words, 0, 60) . '…” is not in the recorded facts';
            }
        }
        return $out;
    }

    /** Refuse texts that say things the facts do not. @param array<string,string> $texts by place */
    public static function require(array $texts): void
    {
        $known = self::text();
        $errors = [];
        foreach ($texts as $place => $text) {
            $p = trim($text) === '' ? [] : self::problems($text, $known);
            if ($p) {
                $errors[$place] = implode('; ', $p);
            }
        }
        if ($errors) {
            throw new ToolError(ToolError::fields($errors)->getMessage()
                . "\nEither record the fact from the brief (facts_record), reword without it, or write [To confirm: what is missing].");
        }
    }

    /** A named person, client or partner must be in the facts. */
    public static function requireName(string $place, string $name): void
    {
        // A marker may stand in for the name, not cover for one.
        $rest = trim((string) preg_replace('/\[To confirm:[^\]]*\]/iu', ' ', $name));
        if ($rest !== '' && !self::hasPhrase($rest, self::quotes())) {
            throw ToolError::fields([$place => "“{$name}” is not in the words recorded from the brief. People, clients, partners and awards must be written as the brief writes them."]);
        }
    }

    /** @return list<string> the placeholder markers in a text */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\[To confirm:\s*([^\]]+)\]/iu', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m);
        return array_values(array_unique(array_map('trim', $m[1])));
    }
}
