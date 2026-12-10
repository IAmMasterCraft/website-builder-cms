<?php
declare(strict_types=1);

namespace Site;

/**
 * Addendum G6: POST /country stores (or clears) the visitor's country in a
 * first-party cookie and goes back to the page they were on (PRG). The choice
 * only reorders news and events; nothing waits for it and nothing is hidden.
 */
final class Country
{
    public static function choose(array $p): void
    {
        csrf_check();
        if (!country_chooser_on()) {
            abort(404);
        }
        $back = safe_redirect_target(input('back'), '/');
        if (str_starts_with($back, '/country')) {
            $back = '/';
        }
        $options = chapter_countries();
        $code = strtoupper(input('country'));
        if (input('clear') === '1' || $code === '') {
            visitor_country_set(null);
            flash('Country cleared. News and events are in date order again.');
        } elseif (isset($options[$code])) {
            visitor_country_set($code);
            flash('News and events from ' . $options[$code] . ' now come first. Everything else is still shown.');
        } else {
            flash('Choose one of the countries in the list.', 'error');
        }
        redirect($back);
    }
}
