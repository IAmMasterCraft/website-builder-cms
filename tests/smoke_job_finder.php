<?php
declare(strict_types=1);

// Job finder through php -S (uses $admin, Browser, check(), status_is(), meta_csrf(), $base of smoke.php).

$jfFeatures = setting_fresh('features');
$jfJobs = setting_fresh('jobs');
setting_set('features', ['membership' => true, 'jobs' => true] + (is_array($jfFeatures) ? $jfFeatures : []));
setting_set('jobs', ['public' => true, 'auto_approve_trusted' => false]);
q('DELETE FROM job_sources');

$r = $admin->get('/admin/jobs/finder');
check('Job finder: the queue explains how to start', $r['status'] === 200 && str_contains($r['body'], 'No job sources yet'));
$token = meta_csrf($admin);
$jfIn = ['_csrf' => $token, 'name' => 'Acme <b>Bank</b>', 'role' => 'employer', 'address' => 'https://boards.greenhouse.io/acme', 'employer_site' => 'not a link', 'places' => 'Nigeria', 'is_active' => '1', 'confirmed' => '1'];
$admin->post('/admin/jobs/sources', $jfIn);
$r = $admin->get('/admin/jobs/sources/new');
check('Job finder: a wrong link is explained and the rest is kept', str_contains($r['body'], 'Use a full link starting with https://') && str_contains($r['body'], 'value="Acme &lt;b&gt;Bank&lt;/b&gt;"') && q_val('SELECT COUNT(*) FROM job_sources') == 0);
$admin->post('/admin/jobs/sources', ['employer_site' => 'https://acme.test/careers'] + $jfIn);
$jfSid = (int) q_val('SELECT id FROM job_sources');
$r = $admin->get('/admin/jobs/sources');
check('Job finder: the source is listed, escaped and confirmed by the administrator', $jfSid > 0 && str_contains($r['body'], 'Acme &lt;b&gt;Bank&lt;/b&gt;') && str_contains($r['body'], 'By an administrator'));
status_is($admin, '/admin/jobs/sources/' . $jfSid, 200);
status_is($admin, '/admin/jobs/sources/999999', 404);

$jfAdd = static fn (string $title, string $verdict, array $checks): int => db_insert('job_finds', ['source_id' => $jfSid, 'ref' => sha1($title), 'url' => 'https://job-boards.greenhouse.io/acme/jobs/1', 'apply_url' => 'https://job-boards.greenhouse.io/acme/jobs/1',
    'title' => $title, 'organisation' => 'Acme Bank', 'location' => 'Lagos, Nigeria', 'posted_on' => gmdate('Y-m-d'), 'checks' => json_encode($checks), 'verdict' => $verdict, 'first_seen_at' => utc_now(), 'last_seen_at' => utc_now(), 'read_at' => utc_now()]);
$jfGood = $jfAdd('Cook <script>alert(1)</script>', 'confirmed', [['ok', 'On the list.']]);
$jfDoubt = $jfAdd('Driver', 'unconfirmed', [['note', 'Old advert.']]);
$r = $admin->get('/admin/jobs/finder');
check('Job finder: a confirmed vacancy waits with its checks, escaped', str_contains($r['body'], 'Cook &lt;script&gt;') && !str_contains($r['body'], '<script>alert(1)') && str_contains($r['body'], 'On the list.') && !str_contains($r['body'], '>Driver<'));
$visitorJf = new Browser($base);
check('Job finder: … and is not on the board yet', !str_contains($visitorJf->get('/jobs')['body'], 'Cook'));
$admin->post('/admin/jobs/finder', http_build_query(['_csrf' => $token, 'tab' => 'confirmed', 'do' => 'approve', 'ids' => [(string) $jfGood]]));
$jfJob = (int) q_val('SELECT job_id FROM job_finds WHERE id = ?', [$jfGood]);
$r = $visitorJf->get('/jobs/' . $jfJob);
check('Job finder: approved, it is public with what was checked and the warning', $r['status'] === 200 && str_contains($r['body'], 'own job list when we last looked') && str_contains($r['body'], 'Never pay for a job.') && str_contains($r['body'], 'href="https://job-boards.greenhouse.io/acme/jobs/1"') && !str_contains($r['body'], '<script>alert(1)'));
check('Job finder: … the board shows the label', str_contains($visitorJf->get('/jobs')['body'], 'own list'));
$admin->post('/admin/jobs/finder', http_build_query(['_csrf' => $token, 'tab' => 'unconfirmed', 'do' => 'approve', 'ids' => [(string) $jfDoubt]]));
check('Job finder: an unconfirmed one is refused without the admin’s own check', q_val('SELECT status FROM job_finds WHERE id = ?', [$jfDoubt]) === 'new' && str_contains($admin->get('/admin/jobs/finder?tab=unconfirmed')['body'], 'I asked the employer myself'));
$admin->post('/admin/jobs/finder', http_build_query(['_csrf' => $token, 'tab' => 'unconfirmed', 'do' => 'dismiss', 'ids' => [(string) $jfDoubt]]));
check('Job finder: … and can be dismissed', q_val('SELECT status FROM job_finds WHERE id = ?', [$jfDoubt]) === 'dismissed');
check('Job finder: the jobs screen names the source', str_contains($admin->get('/admin/jobs?tab=published')['body'], 'the job finder, from Acme'));
$admin->post('/admin/jobs/sources/' . $jfSid . '/delete', ['_csrf' => $token]);
check('Job finder: deleting the source takes its jobs off the board', $visitorJf->get('/jobs/' . $jfJob)['status'] === 404 && q_val('SELECT COUNT(*) FROM job_sources') == 0);
q('DELETE FROM jobs WHERE id = ?', [$jfJob]);
setting_set('features', $jfFeatures);
setting_set('jobs', $jfJobs);
