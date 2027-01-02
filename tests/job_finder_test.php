<?php
declare(strict_types=1);

// Job finder: reading employers' job lists, checking vacancies, approval by a person.

/** Answers for the web client by address; anything else is a 404. */
function jf_web(array $pages): void
{
    job_finder_client(static fn (string $url): array => array_key_exists($url, $pages) ? (is_int($pages[$url]) ? [$pages[$url], ''] : [200, is_array($pages[$url]) ? json_encode($pages[$url]) : $pages[$url]]) : [404, '']);
}

function jf_clean(): void
{
    q('DELETE FROM job_sources');
    q("DELETE FROM jobs WHERE source_name <> ''");
    job_finder_client(null, true);
}

function jf_source(array $d = []): array
{
    return job_source_find(db_insert('job_sources', $d + ['name' => 'Acme Bank', 'role' => 'employer', 'address' => 'https://boards.greenhouse.io/acme', 'employer_site' => 'https://acme.test/careers',
        'places' => 'Nigeria, Lagos', 'confirmed_how' => 'person', 'confirmed_at' => utc_now()]));
}

function jf_gh(int $id, string $title, array $more = []): array
{
    return $more + ['id' => $id, 'absolute_url' => "https://job-boards.greenhouse.io/acme/jobs/$id", 'title' => $title, 'location' => ['name' => 'Lagos, Nigeria'], 'first_published' => '2027-02-20T09:00:00-04:00',
        'content' => '&lt;p&gt;You will lead a team.&lt;/p&gt;&lt;p&gt;We never ask for a registration fee.&lt;/p&gt;'];
}

const JF_GH = 'https://boards-api.greenhouse.io/v1/boards/acme/jobs?content=true';

function jf_at(string $t = '2027-03-01 08:00:00'): DateTimeImmutable
{
    return new DateTimeImmutable($t, utc());
}

function jf_item(array $d = []): array
{
    return $d + ['id' => '1', 'url' => 'https://job-boards.greenhouse.io/acme/jobs/1', 'apply_url' => 'https://job-boards.greenhouse.io/acme/jobs/1', 'title' => 'Cook', 'organisation' => 'Acme Bank', 'location' => 'Lagos', 'job_type' => 'full_time',
        'is_remote' => 0, 'salary_text' => '', 'posted_on' => '2027-02-20', 'closing_date' => null, 'text' => 'You will cook for staff.'];
}

test('Job finder: pasted addresses are recognised', function (): void {
    foreach ([
        'https://boards.greenhouse.io/acme' => ['greenhouse', 'acme'], 'https://job-boards.eu.greenhouse.io/moniepoint/jobs/4087' => ['greenhouse', 'moniepoint'],
        'https://boards.greenhouse.io/embed/job_board?for=acme' => ['greenhouse', 'acme'], 'https://jobs.lever.co/acme/123' => ['lever', 'acme'], 'https://jobs.ashbyhq.com/M-KOPA' => ['ashby', 'M-KOPA'],
        'https://apply.workable.com/acme/' => ['workable', 'acme'], 'https://acme.workable.com' => ['workable', 'acme'], 'https://careers.smartrecruiters.com/Acme' => ['smartrecruiters', 'Acme'],
        'https://api.reliefweb.int/v2/jobs?appname=acme-app' => ['reliefweb', 'acme-app'], 'https://acme.test/careers' => ['page', ''], 'https://greenhouse.io.evil.test/acme' => ['page', ''],
        'https://jobs.ashbyhq.com/..%2f..' => ['page', ''], 'https://jobs.lever.co/' => ['page', ''],
    ] as $url => [$kind, $key]) {
        $k = job_source_kind($url);
        same([$kind, $key], [$k['kind'], $k['key']], $url);
    }
    ok(job_source_kind('https://jobs.eu.lever.co/acme')['eu']);
});

test('Job finder: sentences that ask applicants for money or bank details', function (): void {
    foreach (['Pay a registration fee of N5,000 before your interview.', 'Applicants must pay a non-refundable application fee.', 'The registration fee is not refundable to candidates.', 'Kindly send your BVN and account number to the HR desk.',
        'Transfer ₦10,000 to secure your employment slot.', 'Purchase the application form at our office.', 'Provide your ATM card number and PIN.'] as $s) {
        ok(job_scam_sentences("About us.\n$s\nThank you.") !== [], $s);
    }
    foreach (['We never ask candidates to pay a registration fee.', 'Acme does not charge an application fee at any stage.', 'Beware of fraudsters who ask you to pay an interview fee.', 'Reconcile processing fees charged to customers.',
        'Experience with BVN and KYC rules.', 'Salary is paid monthly to your bank.', 'You will manage training budgets.', 'Don’t pay anybody a recruitment fee.'] as $s) {
        same([], job_scam_sentences($s), $s);
    }
});

test('Job finder: a vacancy on a confirmed list is confirmed; each doubt holds it back', function (): void {
    jf_clean();
    $s = jf_source();
    $now = jf_at();
    $v = static fn (array $item, array $src = []): string => job_find_check(jf_item($item), $src + $s, $now)[0];
    same('confirmed', $v([]));
    same('confirmed', $v(['apply_url' => 'https://www.acme.test/jobs/1']), 'the employer’s own site');
    same('unconfirmed', $v([], ['confirmed_how' => '']));
    same('unconfirmed', $v([], ['role' => 'service']));
    same('unconfirmed', $v(['apply_url' => 'https://acme-test.example/jobs']), 'another site');
    same('unconfirmed', $v(['apply_url' => 'https://notgreenhouse.io/acme']), 'a look-alike domain');
    same('unconfirmed', $v(['text' => '']), 'the advert could not be read');
    same('unconfirmed', $v(['text' => 'Send your CV to acmejobs@gmail.com']));
    same('unconfirmed', $v(['posted_on' => '2022-10-10']), 'a standing advert');
    same('confirmed', $v(['posted_on' => '2026-10-01']));
    same('suspicious', $v(['text' => 'Pay a registration fee of N2,000 to apply.']), 'even on a confirmed list');
    same('suspicious', $v(['apply_url' => 'https://wa.me/2348000000000']));
    same('suspicious', $v(['text' => 'Write to jobs@nowhere.invalid']));
});

test('Job finder: reads Greenhouse, keeps the chosen places and stores facts only', function (): void {
    jf_clean();
    $s = jf_source(['confirmed_how' => '', 'confirmed_at' => null]);
    jf_web(['https://acme.test/careers' => '<a href="https:\/\/job-boards.greenhouse.io\/acme">Jobs</a>', JF_GH => ['jobs' => [jf_gh(1, 'Team Lead &amp; Coach'), jf_gh(2, 'Engineer', ['location' => ['name' => 'Remote, Poland'], 'offices' => [['location' => 'Lagos, Nigeria']]]), jf_gh(3, 'Agent', ['content' => 'Pay a registration fee of N500 to apply.'])]]]);
    contains('2 new', job_source_run($s, jf_at()));
    same('link', job_source_find((int) $s['id'])['confirmed_how'], 'the employer’s page leads to the list');
    $f = q_all('SELECT * FROM job_finds ORDER BY id');
    same(['Team Lead & Coach', 'Agent'], array_column($f, 'title'));
    same(['confirmed', 'suspicious'], array_column($f, 'verdict'));
    same('2027-02-20', $f[0]['posted_on']);
    not_contains('lead a team', json_encode($f), 'the text of the advert is not kept');
    same(0, (int) q_val("SELECT COUNT(*) FROM jobs WHERE source_name <> ''"), 'nothing goes on the board by itself');
    same(['confirmed' => 1, 'unconfirmed' => 0, 'suspicious' => 1], job_finds_counts());
    contains('0 new', job_source_run(job_source_find((int) $s['id']), jf_at('2027-03-01 14:00:00')));
});

test('Job finder: approval puts it on the board with what was checked; others need the admin’s own check', function (): void {
    jf_clean();
    $admin = create_user('jf-' . bin2hex(random_bytes(4)) . '@example.test', 'a-long-password', 'super_admin', 'Ada', 'active');
    $s = jf_source();
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook'), jf_gh(2, 'Driver', ['first_published' => '2022-01-01T00:00:00Z'])]]]);
    job_source_run($s, jf_at());
    [$cook, $driver] = array_map('intval', array_column(q_all('SELECT id FROM job_finds ORDER BY id'), 'id'));
    $job = job_find_approve($cook, $admin, false, jf_at());
    ok($job !== null);
    same(null, job_find_approve($cook, $admin, false, jf_at()), 'only once');
    $j = q_one('SELECT * FROM jobs WHERE id = ?', [$job]);
    same(['published', 'employer', 'Acme Bank'], [$j['status'], $j['confirmed_how'], $j['source_name']]);
    contains('own job list when we last looked, on 1 March 2027', job_confirmed_text($j));
    contains('Acme Bank is looking for: Cook (Lagos, Nigeria).', $j['description']);
    same('https://job-boards.greenhouse.io/acme/jobs/1', job_apply_href($j));
    same(null, job_find_approve($driver, $admin, false, jf_at()), 'not confirmed');
    $j = q_one('SELECT * FROM jobs WHERE id = ?', [job_find_approve($driver, $admin, true, jf_at())]);
    same('Our team checked this vacancy on 1 March 2027.', job_confirmed_text($j));
    // Member posts carry no such claim.
    same('', job_confirmed_text(['confirmed_how' => '', 'confirmed_at' => null, 'organisation' => 'X']));
});

test('Job finder: a job the employer takes down leaves the board; a failed reading changes nothing', function (): void {
    jf_clean();
    $admin = create_user('jf-' . bin2hex(random_bytes(4)) . '@example.test', 'a-long-password', 'super_admin', 'Ada', 'active');
    $s = jf_source();
    $run = static fn (string $t): string => job_source_run(job_source_find((int) $s['id']), jf_at($t));
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook'), jf_gh(2, 'Driver')]]]);
    $run('2027-03-01 08:00:00');
    $cook = (int) q_val("SELECT id FROM job_finds WHERE title = 'Cook'");
    $job = job_find_approve($cook, $admin, false, jf_at());
    $status = static fn (): string => (string) q_val('SELECT status FROM jobs WHERE id = ?', [$job]);
    jf_web([JF_GH => 503]);
    foreach (['10', '11', '12'] as $h) {
        contains('error (503)', $run("2027-03-01 $h:00:00"));
    }
    same('published', $status());
    contains('503', job_source_find((int) $s['id'])['last_error']);
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook', ['application_deadline' => '2027-03-10']), jf_gh(2, 'Driver')]]]);
    $run('2027-03-01 14:00:00');
    same(['2027-03-10', '2027-03-01 14:00:00'], array_values(q_one('SELECT closing_date, confirmed_at FROM jobs WHERE id = ?', [$job])), 'the employer’s date and a fresh check');
    jf_web([JF_GH => ['jobs' => [jf_gh(2, 'Driver')]]]);
    $run('2027-03-01 20:00:00');
    same('published', $status(), 'missing once may be a hiccup');
    contains('1 closed', $run('2027-03-02 02:00:00'));
    same('expired', $status());
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook'), jf_gh(2, 'Driver')]]]);
    $run('2027-03-02 08:00:00');
    same('new', q_val('SELECT status FROM job_finds WHERE id = ?', [$cook]), 'back again: waits for a person');
    same('expired', $status());
});

test('Job finder: a live job whose advert starts asking for money is taken down', function (): void {
    jf_clean();
    $admin = create_user('jf-' . bin2hex(random_bytes(4)) . '@example.test', 'a-long-password', 'super_admin', 'Ada', 'active');
    $s = jf_source();
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook')]]]);
    job_source_run($s, jf_at());
    $job = job_find_approve((int) q_val('SELECT id FROM job_finds'), $admin, false, jf_at());
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook', ['content' => 'Pay an interview fee of N3,000 first.'])]]]);
    job_source_run($s, jf_at('2027-03-01 14:00:00'));
    same('expired', q_val('SELECT status FROM jobs WHERE id = ?', [$job]));
    same(['new', 'suspicious'], array_values(q_one('SELECT status, verdict FROM job_finds')));
});

test('Job finder: a source nobody could read for a week, or that is deleted, leaves no jobs on the board', function (): void {
    jf_clean();
    $admin = create_user('jf-' . bin2hex(random_bytes(4)) . '@example.test', 'a-long-password', 'super_admin', 'Ada', 'active');
    foreach (['stale', 'deleted'] as $how) {
        $s = jf_source(['address' => 'https://boards.greenhouse.io/acme']);
        jf_web([JF_GH => ['jobs' => [jf_gh(1, "Cook $how")]]]);
        job_source_run($s, jf_at());
        $job = job_find_approve((int) q_val('SELECT id FROM job_finds WHERE source_id = ?', [$s['id']]), $admin, false, jf_at());
        jf_web([JF_GH => 503]);
        if ($how === 'stale') {
            job_finder_run(jf_at('2027-03-07 08:00:00'));
            same('published', q_val('SELECT status FROM jobs WHERE id = ?', [$job]));
            job_finder_run(jf_at('2027-03-09 08:00:00'));
        } else {
            job_source_delete((int) $s['id']);
        }
        same('expired', q_val('SELECT status FROM jobs WHERE id = ?', [$job]), $how);
        jf_clean();
    }
});

test('Job finder: the same vacancy from two sources waits once; dismissed ones stay away', function (): void {
    jf_clean();
    $a = jf_source();
    $b = jf_source(['address' => 'https://jobs.lever.co/acme']);
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook')]], 'https://api.lever.co/v0/postings/acme?mode=json' => [['id' => 'x1', 'text' => 'Cook', 'hostedUrl' => 'https://jobs.lever.co/acme/x1', 'applyUrl' => 'https://jobs.lever.co/acme/x1/apply',
        'categories' => ['location' => 'Lagos, Nigeria', 'commitment' => 'Part-time'], 'createdAt' => 1771977600000, 'descriptionPlain' => 'Cook.']]]);
    job_source_run($a, jf_at());
    job_source_run($b, jf_at());
    same(['new', 'duplicate'], array_column(q_all('SELECT status FROM job_finds ORDER BY id'), 'status'));
    same(['part_time', '2026-02-25'], array_values(q_one('SELECT job_type, posted_on FROM job_finds WHERE source_id = ?', [$b['id']])));
    ok(job_find_dismiss((int) q_val('SELECT id FROM job_finds WHERE source_id = ?', [$a['id']])));
    job_source_run($a, jf_at('2027-03-01 14:00:00'));
    same('dismissed', q_val('SELECT status FROM job_finds WHERE source_id = ?', [$a['id']]));
});

test('Job finder: Ashby, Workable, SmartRecruiters and ReliefWeb lists', function (): void {
    jf_clean();
    $read = static function (string $address, array $pages): array {
        jf_web($pages);
        return job_source_read(jf_source(['address' => $address]))['items'];
    };
    $i = $read('https://jobs.ashbyhq.com/acme', ['https://api.ashbyhq.com/posting-api/job-board/acme' => ['jobs' => [
        ['id' => 'a', 'title' => 'Rep', 'employmentType' => 'FullTime', 'location' => 'Ondo State', 'address' => ['postalAddress' => ['addressCountry' => 'Nigeria']], 'jobUrl' => 'https://jobs.ashbyhq.com/acme/a', 'publishedAt' => '2027-02-01T00:00:00Z', 'descriptionPlain' => 'Sell.'],
        ['id' => 'b', 'title' => 'Hidden', 'isListed' => false, 'location' => 'Lagos', 'jobUrl' => 'https://jobs.ashbyhq.com/acme/b']]]]);
    same([['Rep', 'Ondo State, Nigeria']], array_map(static fn (array $x): array => [$x['title'], $x['location']], $i));
    $i = $read('https://apply.workable.com/acme', ['https://apply.workable.com/api/v1/widget/accounts/acme?details=true' => ['jobs' => [['shortcode' => 'D4', 'title' => 'Lead', 'url' => 'https://apply.workable.com/j/D4', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'Nigeria', 'employment_type' => 'Contract', 'published_on' => '2027-02-02', 'description' => '<p>Lead &amp; learn</p>'],
        ['shortcode' => 'D4', 'title' => 'Lead', 'url' => 'https://apply.workable.com/j/D4', 'city' => 'Kano', 'country' => 'Nigeria']]]]);
    same(1, count($i), 'one job, listed once for every place');
    same(['Lagos, Nigeria; Kano, Nigeria', 'contract', "Lead & learn"], [$i[0]['location'], $i[0]['job_type'], trim($i[0]['text'])]);
    $i = $read('https://careers.smartrecruiters.com/Acme', ['https://api.smartrecruiters.com/v1/companies/Acme/postings?limit=100' => ['content' => [['id' => '77', 'name' => 'Officer', 'location' => ['fullLocation' => 'Lagos, LA, Nigeria'], 'releasedDate' => '2027-02-03T00:00:00Z']]],
        'https://api.smartrecruiters.com/v1/companies/Acme/postings/77' => ['jobAd' => ['sections' => ['jobDescription' => ['text' => '<p>Lend.</p>']]]]]);
    same(['https://jobs.smartrecruiters.com/Acme/77', 'Lend.'], [$i[0]['url'], trim($i[0]['text'])]);
    job_finder_client(static fn (string $u): array => str_starts_with($u, 'https://api.reliefweb.int/v2/jobs?appname=app1&') && str_contains($u, 'filter[value]=Nigeria')
        ? [200, json_encode(['data' => [['id' => 9, 'fields' => ['title' => 'Nurse', 'url' => 'https://reliefweb.int/job/9', 'source' => [['name' => 'Care Org']], 'city' => [['name' => 'Maiduguri']], 'country' => [['name' => 'Nigeria']], 'date' => ['created' => '2027-02-04T00:00:00+00:00', 'closing' => '2027-03-20T00:00:00+00:00'], 'body' => 'Care.']]]])] : [404, '']);
    $i = job_source_read(jf_source(['address' => 'https://api.reliefweb.int/v2/jobs?appname=app1', 'role' => 'service', 'name' => 'ReliefWeb']))['items'];
    same(['Care Org', 'Maiduguri, Nigeria', '2027-03-20'], [$i[0]['organisation'], $i[0]['location'], $i[0]['closing_date']]);
});

test('Job finder: web pages in the JobPosting format, robots.txt respected, other sites never opened', function (): void {
    jf_clean();
    $post = static fn (string $t, string $place): string => '<script type="application/ld+json">' . json_encode(['@graph' => [['@type' => 'JobPosting', 'title' => $t, 'hiringOrganization' => ['name' => 'Acme'], 'datePosted' => '2027-02-10', 'validThrough' => '2027-04-01T23:59:59+01:00',
        'jobLocation' => ['address' => ['addressLocality' => $place, 'addressCountry' => 'NG']], 'description' => '<p>Work.</p>']]]) . '</script>';
    $opened = [];
    $pages = ['https://acme.test/robots.txt' => "User-agent: *\nDisallow: /jobs/private\n", 'https://acme.test/careers' => '<a href="/jobs/1">a</a><a href="/jobs/private-2">b</a><a href="https://other.test/jobs/3">c</a><a href="/about">d</a>',
        'https://acme.test/jobs/1' => $post('Cook', 'Lagos')];
    job_finder_client(static function (string $u) use (&$opened, $pages): array { $opened[] = $u; return isset($pages[$u]) ? [200, $pages[$u]] : [404, '']; });
    $s = jf_source(['address' => 'https://acme.test/careers', 'confirmed_how' => '', 'confirmed_at' => null]);
    job_source_run($s, jf_at());
    same(['https://acme.test/robots.txt', 'https://acme.test/careers', 'https://acme.test/jobs/1'], $opened);
    $f = q_one('SELECT * FROM job_finds');
    same(['Cook', 'confirmed', '2027-04-01'], [$f['title'], $f['verdict'], $f['closing_date']], 'a list on the employer’s own site needs no link');
    $opened = [];
    job_source_run($s, jf_at('2027-03-01 14:00:00'));
    ok(!in_array('https://acme.test/jobs/1', $opened, true), 'not opened again within three days');
    same('new', q_val('SELECT status FROM job_finds'));
    ok(!job_finder_robots_allow("User-agent: Gather\nDisallow: /\n\nUser-agent: *\nAllow: /", '/jobs'));
    ok(job_finder_robots_allow("User-agent: *\nDisallow: /a\nAllow: /a/jobs", '/a/jobs/1'));
    ok(job_finder_robots_allow('', '/'));
    jf_web(['https://acme.test/robots.txt' => "User-agent: *\nDisallow: /", 'https://acme.test/careers' => 'x']);
    contains('robots.txt', job_source_run($s, jf_at('2027-03-01 20:00:00')));
});

test('Job finder: a feed without its list is a failure, not an empty list', function (): void {
    jf_clean();
    $s = jf_source();
    jf_web([JF_GH => ['jobs' => [jf_gh(1, 'Cook')]]]);
    job_source_run($s, jf_at());
    foreach ([['error' => 'busy'], ['jobs' => null], '<html>'] as $n => $answer) {
        jf_web([JF_GH => $answer]);
        contains('could not be read', job_source_run($s, jf_at('2027-03-01 1' . $n . ':00:00')));
    }
    same(['new', 0], array_values(q_one('SELECT status, missed FROM job_finds')));
});

test('Job finder: on a long page list, jobs not opened this time stay on the board', function (): void {
    jf_clean();
    $admin = create_user('jf-' . bin2hex(random_bytes(4)) . '@example.test', 'a-long-password', 'super_admin', 'Ada', 'active');
    $s = jf_source(['address' => 'https://acme.test/careers']);
    $opened = [];
    $n = 1;
    job_finder_client(static function (string $u) use (&$opened, &$n): array {
        if ($u === 'https://acme.test/careers') {
            return [200, implode('', array_map(static fn (int $i): string => '<a href="/jobs/' . $i . '">x</a>', range(1, $n)))];
        }
        $opened[] = $u;
        return preg_match('#/jobs/(\d+)$#', $u, $m) ? [200, '<script type="application/ld+json">' . json_encode(['@type' => 'JobPosting', 'title' => "Cook $m[1]", 'jobLocation' => ['address' => 'Lagos'], 'description' => 'Cook.']) . '</script>'] : [404, ''];
    });
    job_source_run($s, jf_at('2027-03-01 08:00:00'));
    $job = job_find_approve((int) q_val('SELECT id FROM job_finds'), $admin, false, jf_at());
    $n = JOB_FINDER_PAGES * 3 + 1;
    foreach (['2027-03-02 08:00:00', '2027-03-02 14:00:00'] as $t) {
        $opened = [];
        job_source_run($s, jf_at($t));
        ok(!in_array('https://acme.test/jobs/1', $opened, true), 'new pages come first');
        same(JOB_FINDER_PAGES + 1, count($opened), 'robots.txt and the limit');
    }
    same('published', q_val('SELECT status FROM jobs WHERE id = ?', [$job]));
    job_source_run($s, jf_at('2027-03-02 20:00:00'));
    $opened = [];
    job_source_run($s, jf_at('2027-03-03 02:00:00'));
    ok(in_array('https://acme.test/jobs/1', $opened, true), 'then the job on the board is read again');
    // Its time on the board is over while the employer still lists it: a person decides again.
    q("UPDATE jobs SET status = 'expired' WHERE id = ?", [$job]);
    job_source_run($s, jf_at('2027-03-04 08:00:00'));
    same('new', q_val('SELECT status FROM job_finds WHERE job_id = ?', [$job]));
});

test('Job finder: the employer’s page may send us on within its own domain, never to another', function (): void {
    jf_clean();
    $link = '<a href="https://boards.greenhouse.io/acme">Jobs</a>';
    $go = static function (string $to) use ($link): bool {
        job_finder_client(static fn (string $u): array => match ($u) { 'https://acme.test/careers' => [301, '', $to], 'https://loop.acme.test/' => [302, '', 'https://loop.acme.test/'], default => [200, $link, ''] });
        return job_source_confirm_by_link(jf_source(['confirmed_how' => '', 'confirmed_at' => null]));
    };
    ok($go('https://www.acme.test/en/careers'));
    ok(!$go('https://evil.test/careers'));
    ok(!$go('https://notacme.test/careers'));
    ok(!$go('https://loop.acme.test/'), 'an endless loop stops');
    jf_clean();
});

test('Job finder: the real client refuses private addresses', function (): void {
    job_finder_client(null, true);
    throws(DomainException::class, fn () => job_finder_get('https://127.0.0.1/jobs'));
    throws(DomainException::class, fn () => job_finder_get('http://example.com/jobs'));
});

test('Job finder: source form rules and when a source must be confirmed again', function (): void {
    jf_clean();
    $in = ['name' => 'Acme', 'role' => 'employer', 'address' => 'https://jobs.lever.co/acme', 'employer_site' => 'https://acme.test/careers', 'is_active' => '1'];
    same([], job_source_validate($in)[1]);
    same(['address', 'employer_site'], array_keys(job_source_validate(['address' => 'http://x.test', 'employer_site' => ''] + $in)[1]));
    same(['employer_site'], array_keys(job_source_validate(['employer_site' => 'https://jobs.lever.co/acme'] + $in)[1]), 'the job system is not the employer’s website');
    same(['permission_note'], array_keys(job_source_validate(['role' => 'service', 'address' => 'https://board.test/jobs'] + $in)[1]));
    $admin = create_user('jf-' . bin2hex(random_bytes(4)) . '@example.test', 'a-long-password', 'super_admin', 'Ada', 'active');
    $id = job_source_save(job_source_validate($in)[0], null, true, $admin);
    same('person', job_source_find($id)['confirmed_how']);
    job_source_save(job_source_validate(['address' => 'https://jobs.lever.co/other'] + $in)[0], job_source_find($id), false, $admin);
    same('', job_source_find($id)['confirmed_how'], 'another list needs confirming again');
    ok(job_source_linked('<iframe src="https://boards.greenhouse.io/embed/job_board?for=acme">', 'https://boards.greenhouse.io/acme'));
    ok(!job_source_linked('<a href="https://boards.greenhouse.io/acme-two">', 'https://boards.greenhouse.io/acme'));
    jf_clean();
});
