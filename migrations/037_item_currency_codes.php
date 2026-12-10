<?php
declare(strict_types=1);

/*
 * Addendum G security review (2026-12-10), M1: migration 035 priced existing
 * payment items in the site currency with SQL, which cannot tell whether the
 * stored code is one Gather knows. Any item whose currency is not in
 * Gather's currency list gets site_currency() (what the app used for it all
 * along). Items with a known code are left alone, so this changes nothing on
 * sites where 035 already gave the right answer. Safe to run again.
 */
return static function (PDO $pdo): void {
    $codes = array_keys(currency_table());
    $in = implode(', ', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("UPDATE payment_items SET currency = ? WHERE currency NOT IN ($in)");
    $stmt->execute([site_currency(), ...$codes]);
};
