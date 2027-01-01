<?php
declare(strict_types=1);

namespace Admin;

/** System health (§7 super admin, §12): read-only checks, and where alerts go (I4). */
final class Health
{
    public static function index(array $p): void
    {
        require_permission('super_admin');
        $old = take_old_input();
        $groups = health_checks();
        header('Cache-Control: no-store');
        render('admin/health', ['title' => 'System health', 'groups' => $groups, 'summary' => health_summary($groups),
            'alerts' => $old['values'] + alert_settings(), 'errors' => $old['errors'], 'recipients' => array_column(alert_recipients(), 'display_name')], 'admin');
    }

    /** POST /admin/health/alerts (I4) */
    public static function alerts(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $v = ['enabled' => input('enabled') === '1', 'ping' => input('ping')];
        if ($v['ping'] !== '') {
            try {
                if (strlen($v['ping']) > 300) {
                    throw new \DomainException('That address is too long.');
                }
                \Core\Outbound::target($v['ping'], 'the monitor', 'alerts.allow_private_hosts');
            } catch (\DomainException $e) {
                remember_input($v, ['ping' => $e->getMessage()]);
                redirect('/admin/health#alerts');
            }
        }
        setting_set('alerts', $v);
        audit('update', 'settings', null, 'problem alerts: ' . ($v['enabled'] ? 'on' : 'off') . ($v['ping'] !== '' ? ', with a monitor' : ''));
        flash('Alerts saved.');
        redirect('/admin/health#alerts');
    }
}
