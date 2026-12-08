<?php /** @var list<array> $projects @var array<string,string> $disciplines @var string $discipline */ ?>
<?= view('partials/page_hero', ['heading' => 'Portfolio', 'intro' => 'Selected work, with the story behind each project.', 'crumbs' => $discipline !== '' ? ['Portfolio' => '/portfolio', $disciplines[$discipline] => null] : ['Portfolio' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if (count($disciplines) > 1): ?><?= view('partials/filters', ['label' => 'Discipline', 'param' => 'discipline', 'options' => $disciplines, 'current' => $discipline, 'path' => '/portfolio', 'query' => $discipline !== '' ? ['discipline' => $discipline] : []]) ?><?php endif ?>
    <?php if ($projects): ?>
      <div class="grid cols-3" data-reveal-group><?php foreach ($projects as $pr): ?><?= view('partials/project_card', ['project' => $pr, 'headingTag' => 'h2']) ?><?php endforeach ?></div>
    <?php else: ?>
      <?= view('partials/empty', ['message' => $discipline !== '' ? 'No projects in this discipline yet.' : 'No projects are published yet.']) ?>
    <?php endif ?>
  </div>
</section>
