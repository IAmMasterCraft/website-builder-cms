<?php
declare(strict_types=1);

namespace Admin;

use Agent\Http;
use Agent\Models;
use Agent\ProviderError;
use Agent\Setup;

/** Settings → AI assistant: the company, the key, who may use it, and what it may cost. */
final class AssistantSettings
{
    public static function edit(array $p): void
    {
        require_permission('super_admin');
        self::page(self::values(), []);
    }

    private static function values(): array
    {
        $s = Setup::get();
        $price = Models::price($s['model']);
        return $s + ['on' => (feature_switches()['agent'] ?? false) ? '1' : '', 'agreed' => $s['consent'] === Setup::destination($s) ? '1' : '', 'month_limit' => (string) Models::monthlyLimit(),
            'price_in' => $price ? (string) $price[0] : '', 'price_cached' => $price ? (string) $price[1] : '', 'price_out' => $price ? (string) $price[2] : ''];
    }

    private static function page(array $values, array $errors): void
    {
        $s = Setup::get();
        render('admin/assistant_settings', [
            'title' => 'AI assistant', 'values' => $values, 'errors' => $errors, 'saved' => $s, 'company' => Setup::company($s), 'problem' => Setup::problem(), 'tested' => Setup::isTested(),
            'has_key' => Models::key($s['service']) !== '', 'env' => is_string(getenv(Models::envName($s['service']))) && getenv(Models::envName($s['service'])) !== '',
            'spent' => Models::spentThisMonth(), 'limit' => Models::monthlyLimit(),
            'runs' => q_all('SELECT r.kind, r.provider, r.model, r.status, r.steps, r.cost_microusd, r.note, r.created_at, u.display_name AS person FROM agent_runs r LEFT JOIN users u ON u.id = r.user_id ORDER BY r.id DESC LIMIT 25'),
        ], 'admin', $errors ? 422 : 200);
    }

    public static function save(array $p): void
    {
        csrf_check();
        $user = require_permission('super_admin');
        $old = Setup::get();
        $in = ['on' => input('on'), 'agreed' => input('agreed'), 'service' => input('service'), 'model' => trim(input('model')), 'base' => rtrim(trim(input('base')), '/'), 'effort' => input('effort'), 'task_limit' => input('task_limit'),
            'who' => input('who'), 'free_text' => input('free_text') === '1', 'month_limit' => input('month_limit'), 'price_in' => input('price_in'), 'price_cached' => input('price_cached'), 'price_out' => input('price_out')];
        $errors = [];
        if (!isset(Models::SERVICES[$in['service']])) {
            $errors['service'] = 'Choose a company.';
            $in['service'] = $old['service'];
        }
        if ($in['service'] !== 'compatible') {
            $in['base'] = '';
        } else {
            try {
                Http::target($in['base'] . '/chat/completions');
            } catch (ProviderError $e) {
                $errors['base'] = $e->getMessage();
            }
        }
        $in['model'] = $in['model'] !== '' ? $in['model'] : Models::DEFAULT_MODEL[$in['service']];
        if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/@-]{0,119}$#', $in['model'])) {
            $errors['model'] = 'Give the model\'s name as the company writes it, such as claude-opus-5-6.';
        }
        if (!in_array($in['effort'], ['low', 'medium', 'high'], true)) {
            $in['effort'] = 'medium';
        }
        if (!in_array($in['who'], ['super_admin', 'staff'], true)) {
            $in['who'] = 'super_admin';
        }
        $money = static function (string $k, float $min, float $max) use ($in, &$errors): float {
            if (!preg_match('/^\d{1,5}(\.\d{1,4})?$/', $in[$k]) || (float) $in[$k] < $min || (float) $in[$k] > $max) {
                $errors[$k] = "Give an amount from $min to $max.";
            }
            return (float) $in[$k];
        };
        $task = $money('task_limit', 0.1, 100);
        $month = $money('month_limit', 0.1, 10000);
        // Prices of a model from the list are kept as they are; another model needs its own.
        $prices = (array) setting('agent.prices', []);
        $given = $in['price_in'] !== '' || $in['price_out'] !== '';
        $known = Models::price($in['model']);
        if ($in['model'] !== $old['model']) {
            // The fields still show the prices of the model before.
            $before = Models::price($old['model']);
            if ($known !== null) {
                $given = false;
            } elseif (!$given || ($before !== null && [(float) $in['price_in'], (float) $in['price_out']] === [$before[0], $before[2]])) {
                $given = false;
                $errors['price_in'] = 'Enter the prices of ' . $in['model'] . ', so the spending limits can work.';
            }
        }
        if ($given) {
            $typed = [$money('price_in', 0, 1000), $in['price_cached'] === '' ? (float) $in['price_in'] : $money('price_cached', 0, 1000), $money('price_out', 0, 1000)];
            if ($typed[2] <= 0 && !isset($errors['price_out'])) {
                $errors['price_out'] = 'Without a price the spending limits cannot work.';
            }
            if ($typed !== $known) {
                $prices[$in['model']] = $typed;
            }
        }
        $next = array_intersect_key($in, Setup::DEFAULTS) + $old;
        $next['task_limit'] = $task;
        $to = Setup::destination($next);
        if ($in['agreed'] === '1') {
            if ($old['consent'] !== $to) {
                $next = ['consent' => $to, 'consent_at' => utc_now(), 'consent_by' => (int) $user['id']] + $next;
            }
        } else {
            $next['consent'] = '';
            if ($in['on'] === '1') {
                $errors['agreed'] = 'Tick this first: the assistant cannot work without sending this.';
            }
        }
        if ($errors) {
            self::page($in + $old, $errors);
            return;
        }
        if ($to !== Setup::destination($old)) {
            Models::saveKey('compatible', ''); // a key belongs to the address it was given for
        }
        if ($old['free_text'] && !$next['free_text']) { // earlier conversations hold such words: they are not sent again
            setting_set('agent.words_off_at', utc_now());
            q('UPDATE agent_tasks SET state = NULL, progress = NULL');
        }
        setting_set('agent.setup', $next);
        setting_set('agent.prices', $prices);
        setting_set('agent.monthly_limit_usd', $month);
        setting_set('features', ['agent' => $in['on'] === '1'] + feature_switches());
        audit('update', 'settings', null, 'AI assistant: ' . ($in['on'] === '1' ? 'on' : 'off') . ', ' . $to . ', ' . $next['model'] . ', used by ' . ($next['who'] === 'staff' ? 'all administrators' : 'super admins') . ", $$task per task, $$month per month" . ($next['consent'] !== $old['consent'] ? ($next['consent'] !== '' ? ', sending agreed' : ', sending no longer agreed') : '')
            . ($next['free_text'] !== $old['free_text'] ? ($next['free_text'] ? ', may read what people write' : ', may no longer read what people write') : ''));
        $problem = Setup::problem();
        flash('Saved.' . ($problem !== null ? ' Next: ' . $problem : ''));
        redirect('/admin/settings/assistant');
    }

    public static function key(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $s = Setup::get();
        if (input('remove') === '1') {
            Models::saveKey($s['service'], '');
            setting_set('agent.tested', null);
            flash('The key was removed from this site. Cancel it at ' . Setup::company($s) . ' too if you no longer need it.');
            redirect('/admin/settings/assistant');
        }
        $key = trim(input('api_key'));
        if (!preg_match('/^[\x21-\x7e]{8,400}$/', $key)) {
            flash('That does not look like a key. Copy it again, without spaces.', 'error');
        } else {
            Models::saveKey($s['service'], $key);
            setting_set('agent.tested', null);
            flash('Key saved. Now run the connection test.');
        }
        redirect('/admin/settings/assistant');
    }

    public static function test(array $p): void
    {
        csrf_check();
        $user = require_permission('super_admin');
        $why = Setup::problem();
        if ($why !== null && Setup::isTested()) {
            flash($why, 'error');
        } elseif ($why !== null && $why !== 'Run the connection test.') {
            flash($why, 'error');
        } elseif (rate_limited('agent-test:' . $user['id'], 10, 3600)) {
            flash('Too many tests in one hour. Wait a little.', 'error');
        } else {
            rate_hit('agent-test:' . $user['id']);
            set_time_limit(400);
            $id = (int) $user['id'];
            session_write_close();
            $why = Setup::test($id);
            session_open();
            audit('test', 'settings', null, 'AI assistant: ' . ($why === null ? 'passed' : 'failed'));
            flash($why ?? 'It works. The assistant is ready.', $why === null ? 'success' : 'error');
        }
        redirect('/admin/settings/assistant');
    }
}
