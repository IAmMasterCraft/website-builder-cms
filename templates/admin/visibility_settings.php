<?php /** @var array $values @var array $errors @var array $last @var ?string $paused */
$f = static fn (string $k, string $label, string $type = 'text', array $o = []): string => field_html($k, $label, $type, $values[$k] ?? '', $errors[$k] ?? null, $o + ['prefix' => 'v']); ?>
<div class="page-head"><div><h1>Search and AI settings</h1><p>What search engines and AI assistants are told about this site, and what they may do with it.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/visibility"><?= icon('search') ?> Check-up</a></div></div>
<?= form_errors_html($errors) ?>
<form method="post" action="/admin/settings/visibility" novalidate class="stack">
  <?= csrf_field() ?>
  <section class="panel" id="facts"><div class="panel-head"><h2>About the organisation</h2></div><div class="panel-body fields">
    <p class="hint">Public facts that tell you apart from others. They go into the page code search engines read and into the summary for AI tools. Name, logo, contact details, registration number and social links come from <a href="/admin/settings">Site settings</a>. Leave blank what does not apply.</p>
    <?= $f('about', 'What you do, for whom and where', 'textarea', ['max' => 300, 'rows' => 3, 'hint' => 'One or two plain sentences. For example: “A food bank in Leeds that gives three days of food to families in crisis.”']) ?>
    <?= $f('org_type', 'Kind of organisation', 'select', ['options' => ['' => 'Not chosen'] + ORG_TYPES]) ?>
    <?= $f('legal_name', 'Legal name, if different from the site’s name', 'text', ['max' => 160]) ?>
    <?= $f('other_name', 'Short name or abbreviation', 'text', ['max' => 120]) ?>
    <?= $f('founded', 'Founded', 'text', ['max' => 10, 'hint' => 'A year, such as 1998, or a date, such as 1998-04-21.']) ?>
    <?= $f('areas', 'Places you serve', 'textarea', ['rows' => 3, 'hint' => 'One per line, for example Leeds or West Yorkshire.']) ?>
    <?= $f('topics', 'What you know about', 'textarea', ['rows' => 3, 'hint' => 'One per line: subjects people could ask you about.']) ?>
    <?= $f('profiles', 'Other pages about you', 'textarea', ['rows' => 3, 'hint' => 'One https:// link per line: a charity or company register, Wikipedia, a professional body. These help confirm who you are.']) ?>
  </div></section>
  <section class="panel" id="ai"><div class="panel-head"><h2>AI assistants</h2></div><div class="panel-body fields">
    <?= $f('ai_answers', 'They may read the site to answer people', 'checkbox', ['hint' => 'For ChatGPT, Claude and Perplexity, which name their sources and link to them. Switched off, they are asked to stay away and you lose those visitors.']) ?>
    <?= $f('ai_training', 'They may use the site to train AI models', 'checkbox', ['hint' => 'A separate choice. Switched off, OpenAI, Anthropic, Google (Gemini), Apple, Meta and Common Crawl are asked not to. It does not change your place in Google Search.']) ?>
    <?= $f('llms_txt', 'Offer a plain summary at /llms.txt', 'checkbox', ['hint' => 'A list of your public pages in plain text, for tools that look for it. Google says it ignores the file, and it is no reason to expect more visits.']) ?>
    <p class="hint">These are requests in <a href="/robots.txt" target="_blank" rel="noopener">robots.txt<span class="sr-only"> (opens in a new tab)</span></a>. The companies named say they follow them, except that a page somebody asks an assistant to open may still be read. It is not a lock. Google’s AI answers in Search follow Google Search itself and have their own switch in Search Console.</p>
  </div></section>
  <section class="panel" id="indexnow"><div class="panel-head"><h2>Tell search engines about changes</h2></div><div class="panel-body fields">
    <?= $f('indexnow', 'Send new, changed and removed addresses to IndexNow', 'checkbox', ['hint' => 'Every 10 minutes, if something public changed. Bing, Yandex and others take part, and Bing is one of the sources assistants search. Google does not: it reads the sitemap. Only public addresses of this site are sent.']) ?>
    <?php if ($paused !== null): ?><p class="notice-box">Nothing is sent now: <?= e($paused) ?>.</p>
    <?php if (indexnow_elsewhere()): ?><?= $f('indexnow_here', 'Use it on this address, ' . site_host(), 'checkbox', ['hint' => 'Tick this after the site has moved here. Leave it on a test copy.']) ?><?php endif ?>
    <?php elseif (isset($last['at'])): ?><p class="hint">Last time: <?= e(fmt_datetime(gmdate('Y-m-d H:i:s', (int) $last['at']))) ?>, <?= e(pluralise((int) $last['count'], 'address', 'addresses')) ?>, <?= e(indexnow_status_text((int) $last['status'])) ?>.</p><?php endif ?>
  </div></section>
  <section class="panel" id="ownership"><div class="panel-head"><h2>Prove that the site is yours</h2></div><div class="panel-body fields">
    <p class="hint">These services ask for a “meta tag” or “HTML tag”. Paste it here, whole. It is added to the home page.</p>
    <?php foreach (SITE_VERIFICATIONS as $k => [$label, , $where]): ?><?= $f('verify_' . $k, $label, 'text', ['hint' => 'From ' . $where, 'autocomplete' => 'off']) ?><?php endforeach ?>
  </div></section>
  <section class="panel" id="counting"><div class="panel-head"><h2>Counting visits</h2></div><div class="panel-body fields">
    <?= $f('count_visits', 'Count visits from search engines and AI assistants', 'checkbox', ['hint' => 'Daily totals per source and page, kept for ' . VISIT_MONTHS . ' months. No cookies, no IP addresses, nothing about the visitor.']) ?>
  </div></section>
  <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
</form>
