<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Context;
use Agent\Facts;
use Agent\Result;
use Agent\Sections;
use Agent\Tool;
use Agent\ToolError;

/** Looking at the finished site: an automatic check of every page, and previews. */
final class Check
{
    private const MAX_PAGES = 150;

    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool('site_check', 'Check the whole site as a visitor sees it: every page and link opens, one main heading per page, picture descriptions, search titles and descriptions, leftover sample wording, statements that are not in the facts, and design warnings. Run it before saying you are done and fix what it finds.',
                [], [], 'pages_menus', false, static fn (array $in, Context $c): Result => new Result(self::run())),
            new Tool('search_checkup', 'How well search engines and AI assistants can find and understand the site: what keeps pages from being found, missing or repeated titles and descriptions, thin pages, pages nothing links to, pictures without descriptions, missing facts about the organisation. Changes nothing. Never invent a fact to fix a finding: ask the person.',
                [], [], 'pages_menus', false, self::searchCheckup(...)),
            new Tool('page_preview', 'See one page as visitors do: its text and, where this computer can take them, a screenshot of the first screens.',
                ['address' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300, 'description' => 'For example / or /about'], 'width' => ['type' => 'string', 'enum' => ['desktop', 'phone']]], ['address'], 'pages_menus', false, self::preview(...)),
        ];
    }

    private static function searchCheckup(array $in, Context $ctx): Result
    {
        $c = seo_checkup();
        $problems = array_map(static fn (array $p): array => ['problem' => $p['title'], 'why' => $p['why'], 'first' => $p['level'] === 'stop', 'count' => count($p['items']),
            'items' => array_map(static fn (array $i): string => $i['label'] . ' (' . $i['href'] . ')', array_slice($p['items'], 0, 30))], $c['problems']);
        return new Result(['pages' => $c['checked'], 'problems' => $problems, 'passed' => $c['passed']]);
    }

    /** Everything visitors read that the site stores, by place. @return array<string,string> */
    public static function siteTexts(): array
    {
        $out = [];
        foreach (['site.tagline' => 'tagline', 'site.footer_about' => 'footer text', 'contact.address' => 'address', 'contact.phone' => 'phone', 'contact.email' => 'email', 'header.cta_label' => 'header button', 'footer.cta_heading' => 'footer heading', 'footer.cta_text' => 'footer call to action'] as $k => $where) {
            $out['Settings: ' . $where] = (string) setting($k, '');
        }
        foreach (q_all('SELECT * FROM pages ORDER BY id') as $p) {
            $out['Page: ' . $p['title']] = implode("\n", array_merge([$p['title'], (string) $p['seo_title'], (string) $p['seo_description']], array_map(Sections::text(...), builder_draft_sections($p))));
        }
        foreach (Content::TYPES as $key) {
            $type = content_types()[$key];
            $fields = array_column(array_filter($type['fields'], static fn (array $f): bool => in_array($f['type'], ['text', 'textarea', 'richtext'], true) && empty($f['virtual'])), 'name');
            foreach (q_all('SELECT * FROM ' . db_ident($type['table']) . ' ORDER BY id DESC LIMIT 2000') as $r) {
                $out[$type['label'] . ': ' . $r[$type['title']]] = implode("\n", array_map(static fn (string $f): string => (string) ($r[$f] ?? ''), $fields));
            }
        }
        return array_filter($out, static fn (string $t): bool => trim($t) !== '');
    }

    /** One page of this site. Only this site: never a fetched or model-given host. @return array{status:int, type:string, body:string, location:string} */
    public static function get(string $path): array
    {
        if (Context::mode() !== 'workspace') {
            throw new ToolError('Previews work on a local draft site only.');
        }
        if (safe_url($path) === '' || $path[0] !== '/') {
            throw new ToolError('Give an address on this site, such as /about.');
        }
        $ch = curl_init(base_url($path));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'Gather site check'] + \Core\Outbound::protocols());
        $body = curl_exec($ch);
        if (!is_string($body)) {
            throw new ToolError('The local site does not answer at ' . base_url() . '. The person has to start it.');
        }
        return ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'type' => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE), 'body' => $body, 'location' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
    }

    /** The path of a link when it stays on this site, or null. */
    private static function local(string $href): ?string
    {
        $base = base_url();
        if (str_starts_with($href, $base . '/') || $href === $base) {
            $href = substr($href, strlen($base)) ?: '/';
        }
        $path = (string) strtok($href, '#');
        return str_starts_with($href, '/') && !str_starts_with($href, '//') ? $path : null;
    }

    /** @return array{pages:int, links:int, problems:list<array{where:string, problem:string}>, to_confirm:array, outside_links:list<string>} */
    public static function run(): array
    {
        $problems = [];
        $add = static function (string $where, string $what) use (&$problems): void {
            $problems[$where . '|' . $what] = ['where' => $where, 'problem' => $what];
        };
        $queue = array_fill_keys(array_column(sitemap_urls(), 'loc'), 'the sitemap');
        $seen = [];
        $anchors = [];
        $ids = [];
        $outside = [];
        $links = 0;
        $variants = [];
        while ($queue && count($seen) < self::MAX_PAGES) {
            $path = (string) array_key_first($queue);
            $from = $queue[$path];
            unset($queue[$path]);
            $seen[$path] = true;
            $r = self::get($path);
            if ($r['status'] >= 300 && $r['status'] < 400) {
                $to = self::local($r['location']);
                if ($to !== null && !isset($seen[$to])) {
                    $queue[$to] = $from;
                }
                continue;
            }
            if ($r['status'] !== 200) {
                $add($path, "answers {$r['status']} (linked from $from)");
                continue;
            }
            if (!str_contains($r['type'], 'text/html')) {
                continue;
            }
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $r['body'], LIBXML_NONET);
            $x = new \DOMXPath($dom);
            foreach ($x->query('//*[@id]') as $n) {
                $ids[$path][$n->getAttribute('id')] = true;
            }
            // The sign-in and account pages are Gather's own; the content checks are for the client's pages.
            $own = !preg_match('#^/(login|register|forgot|reset|account|admin|help)\b#', $path);
            if ($own) {
                $h1 = $x->query('//h1')->length;
                $h1 === 1 || $add($path, "has $h1 main headings (h1), it needs one");
                trim((string) $x->evaluate('string(//title)')) !== '' || $add($path, 'has no title');
                trim((string) $x->evaluate('string(//meta[@name="description"]/@content)')) !== '' || $add($path, 'has no search description');
                foreach ($x->query('//main//img[not(@alt)]') as $img) {
                    $add($path, 'a picture has no description: ' . basename($img->getAttribute('src')));
                }
                foreach ($x->query('//a[not(normalize-space()) and not(@aria-label) and not(.//img[@alt!=""]) and not(.//*[local-name()="title"])]') as $a) {
                    $add($path, 'a link has no words: ' . $a->getAttribute('href'));
                }
            }
            foreach ($x->query('//a[@href]') as $a) {
                $href = trim($a->getAttribute('href'));
                $links++;
                if ($href === '' || $href === '#') {
                    $add($path, 'a link goes nowhere: “' . mb_substr(trim($a->textContent), 0, 60) . '”');
                    continue;
                }
                if (str_contains($href, '#') && !str_starts_with($href, 'http')) {
                    $anchors[] = [$path, $href];
                }
                $to = self::local($href);
                if ($to === null) {
                    if (preg_match('#^https?://#i', $href)) {
                        $outside[$href] = true;
                    }
                } elseif ($to !== '' && !isset($seen[$to]) && !isset($queue[$to]) && !preg_match('#^/(logout|admin)\b#', $to)) {
                    // Calendars, filters and page numbers go on for ever: two of each are enough.
                    $family = str_contains($to, '?') ? strtok($to, '?') . '?' : (string) preg_replace('/\d+/', '#', $to);
                    if (($family === $to) || ($variants[$family] = ($variants[$family] ?? 0) + 1) <= (str_contains($to, '?') ? 2 : 40)) {
                        $queue[$to] = $path;
                    }
                }
            }
        }
        foreach ($anchors as [$page, $href]) {
            $target = str_starts_with($href, '#') ? $page : (string) strtok($href, '#');
            $id = rawurldecode((string) substr((string) strpbrk($href, '#'), 1));
            if ($id !== '' && isset($ids[$target]) && !isset($ids[$target][$id])) {
                $add($page, "the link $href points to a place that is not on that page");
            }
        }
        if ($queue) {
            $add('the site', 'has more than ' . self::MAX_PAGES . ' pages; the rest was not checked');
        }
        self::stored($add);
        return ['pages' => count($seen), 'links' => $links, 'problems' => array_values($problems), 'to_confirm' => Notes::missing(), 'outside_links' => array_keys($outside)];
    }

    /** Checks on what is stored rather than how it looks. */
    private static function stored(callable $add): void
    {
        $known = Facts::text();
        foreach (self::siteTexts() as $where => $text) {
            foreach (Facts::problems($text, $known) as $p) {
                $add($where, $p);
            }
        }
        $defaults = settings_defaults();
        foreach (['site.tagline', 'site.footer_about'] as $k) {
            if (trim((string) ($defaults[$k] ?? '')) !== '' && setting($k) === $defaults[$k]) {
                $add('Settings', 'still has Gather\'s sample wording: “' . mb_substr((string) $defaults[$k], 0, 80) . '”');
            }
        }
        foreach (q_all('SELECT * FROM pages ORDER BY id') as $p) {
            $sections = builder_draft_sections($p);
            foreach ($sections as $s) {
                if (($w = Sections::sample($s)) !== null) {
                    $add('Page: ' . $p['title'], 'still has Gather\'s sample wording: “' . mb_substr($w, 0, 80) . '”');
                }
            }
            foreach (layout_warnings($sections) as $w) {
                $add('Page: ' . $p['title'], 'design: ' . $w['message']);
            }
        }
    }

    private static function preview(array $in, Context $ctx): Result
    {
        $r = self::get($in['address']);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $r['body'], LIBXML_NONET);
        $x = new \DOMXPath($dom);
        foreach (iterator_to_array($x->query('//script|//style|//noscript')) as $n) {
            $n->parentNode->removeChild($n);
        }
        $main = $x->query('//main')->item(0) ?? $dom->documentElement;
        $text = trim((string) preg_replace('/\s*\n\s*/', "\n", (string) preg_replace('/[ \t]+/', ' ', $main->textContent ?? '')));
        $data = ['address' => $in['address'], 'answer' => $r['status'], 'title' => trim((string) $x->evaluate('string(//title)')), 'text' => mb_substr($text, 0, 8000)];
        $shot = $r['status'] === 200 ? self::screenshot($in['address'], $in['width'] ?? 'desktop') : null;
        return new Result($data + ($shot === null ? ['screenshot' => 'not available'] : []), $shot === null ? [] : [['mime' => 'image/jpeg', 'data' => $shot]]);
    }

    /** A picture of the page from the browser script named in config.php, or null. */
    private static function screenshot(string $path, string $width): ?string
    {
        $script = config('agent.browser_script');
        $node = config('agent.node');
        if (!is_string($script) || !is_string($node) || !is_file($script) || !is_executable($node)) {
            return null;
        }
        $out = (string) tempnam(sys_get_temp_dir(), 'shot');
        try {
            // An argument list, not a shell line. The address was checked by get().
            $p = proc_open([$node, $script, base_url($path), $out, $width], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
            $ok = is_resource($p) && proc_close($p) === 0;
            $data = $ok ? (string) file_get_contents($out) : '';
            return $data !== '' ? $data : null;
        } finally {
            unlink($out);
        }
    }
}
