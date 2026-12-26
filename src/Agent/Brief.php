<?php
declare(strict_types=1);

namespace Agent;

/**
 * The client's brief: one folder of text files and pictures, and nothing else.
 * Files that look like they hold secrets, or lists of people, are never read out.
 */
final class Brief
{
    public const SECRET = 'a password or key';
    private const TEXT = ['md', 'txt', 'csv', 'html', 'htm'];
    private const PICTURES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    private const MAX_BYTES = 400000;
    /** More distinct email addresses, or telephone numbers, than this in one file reads as a list of people. */
    private const MAX_EMAILS = 5;

    private readonly string $dir;
    private ?string $corpus = null;

    public function __construct(string $dir)
    {
        $real = realpath($dir);
        if ($real === false || !is_dir($real)) {
            throw new \InvalidArgumentException('The brief folder does not exist: ' . $dir);
        }
        $this->dir = $real;
    }

    /** @return list<array{file:string, kind:string, bytes:int}> */
    public function files(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS));
        $it->setMaxDepth(4);
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($this->dir) + 1);
            if (!$f->isFile() || $f->isLink() || preg_match('#(^|/)\.#', $rel) || count($out) >= 300) {
                continue;
            }
            $ext = strtolower($f->getExtension());
            $kind = in_array($ext, self::TEXT, true) ? 'text' : (in_array($ext, self::PICTURES, true) ? 'picture' : 'other');
            $out[] = ['file' => $rel, 'kind' => $kind, 'bytes' => (int) $f->getSize()];
        }
        usort($out, static fn (array $a, array $b): int => $a['file'] <=> $b['file']);
        return $out;
    }

    /** Absolute path of a file inside the folder; refuses anything that leads elsewhere. */
    public function path(string $rel, string $kind): string
    {
        foreach ($this->files() as $f) {
            if ($f['file'] === $rel) {
                if ($f['kind'] !== $kind) {
                    throw new ToolError($kind === 'text' ? 'Only .md, .txt, .csv and .html files can be read. Ask the user to save it as text.' : 'That is not a picture (jpg, png, webp, gif).');
                }
                $real = realpath($this->dir . '/' . $rel);
                if ($real !== false && str_starts_with($real, $this->dir . '/')) {
                    return $real;
                }
            }
        }
        throw new ToolError('There is no such file in the brief folder. Call brief_read without a file to list them.');
    }

    public function read(string $rel): string
    {
        $path = $this->path($rel, 'text');
        if (filesize($path) > self::MAX_BYTES) {
            throw new ToolError('This file is too large to read. Ask the user to split it.');
        }
        $text = (string) file_get_contents($path);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        if (preg_match('/\.html?$/i', $rel)) {
            $text = html_entity_decode(strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (($why = self::unsafe($text)) !== null) {
            throw new ToolError("This file was not opened: it looks like it holds $why. Tell the user, and ask them to take that out of the brief.");
        }
        return $text;
    }

    /** Why a text must not reach the model, or null. */
    public static function unsafe(string $text): ?string
    {
        $header = array_map(static fn (string $h): string => strtolower(trim($h, " \t\"'")), preg_split('/[,;\t|]/', strtok(ltrim($text, "\u{FEFF}\r\n "), "\r\n") ?: '') ?: []);
        $columns = static fn (string $re): bool => count($header) > 1 && preg_grep($re, $header) !== [];
        if (preg_match('/(?<![a-z])(pass(word|code|phrase)?|pwd|secret|api[ _-]?key|access[ _-]?(token|key)|private[ _-]?key|token|pin)(?![a-z])(_[a-z_]+)?["\'`*_ \t]*((is|=|:)["\'`*_ \t]*)+[^\s"\'`*]{4,}/i', $text)
            || $columns('/^(user )?(pass(word|code)?|pwd|secret|token|pin)$/')
            || preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----|\b(sk|pk|rk)[-_](live|test|ant|proj)[-_A-Za-z0-9]{10,}|\bsk-[A-Za-z0-9]{20,}|\bgh[pousr]_[A-Za-z0-9]{20,}|\bgithub_pat_\w{20,}|\bxox[abeoprs]-[\w-]{10,}|\bAKIA[0-9A-Z]{16}\b|\bAIza[0-9A-Za-z_-]{30,}/', $text)) {
            return self::SECRET;
        }
        preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m);
        if (count(array_unique(array_map('strtolower', $m[0]))) > self::MAX_EMAILS) {
            return 'a list of people and their email addresses';
        }
        preg_match_all('/(?<![\w.])(?:\+\d|0)[\d ()\-]{7,18}\d(?!\w)/', $text, $m);
        $phones = array_unique(array_map(static fn (string $p): string => (string) preg_replace('/\D/', '', $p), $m[0]));
        if (count($phones) > self::MAX_EMAILS || $columns('/^((e-?mail|phone|mobile|telephone|tel)( address| number| no\.?)?|date of birth|dob|home address|postcode)$/')) {
            return 'a list of people and their contact details';
        }
        return null;
    }

    /** Every readable word of the brief, for checking what the agent writes against it. */
    public function corpus(): string
    {
        if ($this->corpus === null) {
            $parts = [];
            foreach ($this->files() as $f) {
                if ($f['kind'] === 'text') {
                    try {
                        $parts[] = $this->read($f['file']);
                    } catch (ToolError) {
                        continue;
                    }
                }
            }
            $this->corpus = implode("\n", $parts);
        }
        return $this->corpus;
    }
}
