<?php
declare(strict_types=1);

/*
 * Addendum G6: "Choose your country" (decision DG5: optional, off by default,
 * never a gate).
 *
 * A Design setting (header.country_chooser) adds a small chooser to the
 * header. The visitor's choice is one ISO country code in a first-party
 * cookie; it only changes the ORDER of news and events (that country's
 * chapter content first). Nothing is ever hidden and no page waits for a
 * choice.
 *
 * Why no consent banner: the cookie is set only when the visitor presses the
 * button to choose a country (a service they asked for), holds nothing but a
 * two-letter country code (no identifier, nothing about the person), is
 * first-party, HttpOnly, SameSite=Lax, read only by this site to order its
 * own lists, and is never sent to anyone else. That is the "strictly
 * necessary for a service the user requested" exemption of PECR reg. 6(4)
 * and ePrivacy art. 5(3), so no banner is needed. Clearing it deletes it.
 */

const VISITOR_COUNTRY_COOKIE = 'gather_country';
const VISITOR_COUNTRY_DAYS = 365;

/** The Design setting, and chapters must be on. */
function country_chooser_on(): bool
{
    return setting('header.country_chooser', false) === true && feature_on('branches');
}

/** Countries a visitor can choose: only those with published chapters. @return array<string,string> code => name */
function country_chooser_options(): array
{
    return country_chooser_on() ? chapter_countries() : [];
}

/** The visitor's chosen country, when the chooser is on and the country still has chapters. */
function visitor_country(): ?string
{
    if (!country_chooser_on()) {
        return null;
    }
    $c = $_COOKIE[VISITOR_COUNTRY_COOKIE] ?? null;
    if (!is_string($c) || !preg_match('/^[A-Z]{2}$/', $c)) {
        return null;
    }
    return isset(chapter_countries()[$c]) ? $c : null;
}

/** Store (or, with null, delete) the choice. Also updates $_COOKIE for the rest of the request. */
function visitor_country_set(?string $code): void
{
    $opts = ['path' => '/', 'secure' => request_is_https(), 'httponly' => true, 'samesite' => 'Lax'];
    if ($code === null) {
        unset($_COOKIE[VISITOR_COUNTRY_COOKIE]);
        if (!headers_sent()) {
            setcookie(VISITOR_COUNTRY_COOKIE, '', ['expires' => 1] + $opts);
        }
        return;
    }
    $_COOKIE[VISITOR_COUNTRY_COOKIE] = $code;
    if (!headers_sent()) {
        setcookie(VISITOR_COUNTRY_COOKIE, $code, ['expires' => time() + VISITOR_COUNTRY_DAYS * 86400] + $opts);
    }
}

/**
 * Published chapters in the chosen country (any level) and every published
 * chapter below them. [] when there is no choice.
 * @return list<int>
 */
function visitor_country_chapter_ids(?string $code = null): array
{
    $code ??= visitor_country();
    if ($code === null) {
        return [];
    }
    $ids = [];
    foreach (chapters_all() as $id => $c) {
        if (chapter_is_published($c) && (string) $c['country_code'] === $code) {
            foreach (chapter_descendant_ids((int) $id, true) as $d) {
                $ids[$d] = $d;
            }
        }
    }
    return array_values($ids);
}

/**
 * The leading ORDER BY term that puts the chosen country's content first:
 * ["CASE WHEN col IN (?,..) THEN 0 ELSE 1 END, ", ids] or ['', []]. Append
 * the params after the WHERE params. $column is a fixed column name, never input.
 * @return array{0:string,1:list<int>}
 */
function country_first_sql(string $column, ?array $ids = null): array
{
    $ids ??= visitor_country_chapter_ids();
    if ($ids === []) {
        return ['', []];
    }
    return ['CASE WHEN ' . $column . ' IN (' . db_placeholders(count($ids)) . ') THEN 0 ELSE 1 END, ', array_values($ids)];
}

/** What the header prints: null when the chooser is off or no country has chapters. */
function country_chooser_view(): ?array
{
    $options = country_chooser_options();
    if ($options === []) {
        return null;
    }
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $current = visitor_country();
    return [
        'options' => $options,
        'current' => $current,
        'current_name' => $current !== null ? $options[$current] : null,
        'back' => mb_strlen($uri) <= 500 ? safe_redirect_target($uri) : request_path(),
    ];
}
