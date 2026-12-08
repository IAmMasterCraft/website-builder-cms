<?php
declare(strict_types=1);

/*
 * Addendum E2: the Logos (partners and sponsors) section shows nothing until
 * "I have permission to show these logos and names" is ticked. On a site that
 * still carries the demo content (footer "(Demo content"), the demo's made-up
 * partners are ticked so the demo looks as before. Real sites are left alone:
 * their Logos sections stay hidden until an admin ticks the box.
 */
return static function (PDO $pdo): void {
    $footer = (string) $pdo->query("SELECT `value` FROM settings WHERE `key` = 'site.footer_about'")->fetchColumn();
    if (!str_contains($footer, '(Demo content')) {
        return;
    }
    $tick = static function (?string $json): ?string {
        $sections = json_decode((string) $json, true);
        if (!is_array($sections)) {
            return null;
        }
        $changed = false;
        foreach ($sections as &$sec) {
            if (is_array($sec) && ($sec['type'] ?? '') === 'logos' && is_array($sec['settings'] ?? null) && empty($sec['settings']['permission'])) {
                $sec['settings']['permission'] = true;
                $changed = true;
            }
        }
        unset($sec);
        return $changed ? json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : null;
    };
    foreach (['pages', 'page_revisions'] as $table) {
        $update = $pdo->prepare("UPDATE $table SET sections = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, sections FROM $table WHERE sections LIKE '%\"logos\"%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (($json = $tick($row['sections'])) !== null) {
                $update->execute([$json, (int) $row['id']]);
            }
        }
    }
};
