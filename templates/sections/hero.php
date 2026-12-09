<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$layout = (string) $s['layout'];
$slides = $d['slides'];
$first = $h === 'h1';
$video = $d['video'] ?? null;
$avatars = $d['avatars'] ?? [];
$proofText = trim((string) ($s['proof_text'] ?? ''));
$proofCount = trim((string) ($s['proof_count'] ?? ''));
$proof = function () use ($avatars, $proofText, $proofCount): string {
    if ($proofText === '' && !$avatars) {
        return '';
    }
    $html = '<div class="proof" data-reveal>';
    if ($avatars || $proofCount !== '') {
        $html .= '<ul class="avatar-stack" aria-hidden="true">';
        foreach ($avatars as $m) {
            $html .= '<li>' . img_html($m, '3rem', '', '', true, 400) . '</li>';
        }
        $html .= $proofCount !== '' ? '<li class="avatar-more">' . e($proofCount) . '</li>' : '';
        $html .= '</ul>';
    }
    return $html . ($proofText !== '' ? '<p>' . e($proofText) . '</p>' : '') . '</div>';
};
$posture = (string) ($s['_variant'] ?? '');
?>
<?php if (in_array($posture, ['corridor', 'counter', 'index'], true)):
    $index = $d['index'] ?? null;
    $counter = $d['counter'] ?? null;
    $hasIndex = $posture === 'index' && $index !== null && $index['rows'] !== [];
    $hasCounter = $posture === 'counter' && $counter !== null && $counter['kind'] !== '';
    ?>
<div class="container hero-text<?= $hasIndex ? ' has-index' : '' ?><?= $hasCounter ? ' has-counter' : '' ?>">
  <div class="hero-copy" data-reveal-group>
    <<?= $h ?> class="hero-title <?= e(fit_cls((string) $s['heading'])) ?>" data-reveal><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
    <?= lead_in_html((string) $s['eyebrow'], (string) $s['text'], ' class="lede" data-reveal') ?>
    <?php if (!$hasCounter): ?><?= view('sections/_buttons', ['s' => $s, 'first' => 'highlight large', 'second' => 'on-dark large']) ?><?php endif ?>
  </div>
  <?php if ($hasIndex): ?>
    <div class="hero-index" data-reveal>
      <ol class="hero-index-list">
        <?php foreach ($index['rows'] as $row): ?>
          <li><a href="<?= e($row['href']) ?>"><span class="hi-title"><?= e($row['title']) ?></span><?php if ($row['meta'] !== ''): ?><span class="hi-meta tabular"><?php if ($row['time'] !== null): ?><time datetime="<?= e($row['time']) ?>"><?= e($row['meta']) ?></time><?php else: ?><?= e($row['meta']) ?><?php endif ?></span><?php endif ?></a></li>
        <?php endforeach ?>
      </ol>
      <?php if ($index['href'] !== ''): ?><p class="hero-index-more"><a class="link-arrow" href="<?= e($index['href']) ?>"><?= e($index['label']) ?></a></p><?php endif ?>
    </div>
  <?php elseif ($hasCounter): ?>
    <div class="hero-counter" data-reveal>
      <?php if ($counter['kind'] === 'subscribe'): ?>
        <?= view('partials/subscribe_form', ['idp' => 'hero-sub', 'source' => 'home page', 'topics' => [], 'show_name' => false, 'show_topics' => false]) ?>
      <?php elseif ($counter['kind'] === 'book'): ?>
        <p class="hc-title">Book with us</p>
        <?php if ($counter['services']): ?><ul class="hc-list"><?php foreach ($counter['services'] as $sv): $price = service_price_label($sv); ?><li><a href="/book?service=<?= e(rawurlencode((string) $sv['slug'])) ?>"><span><?= e($sv['name']) ?></span><?php if ($price !== ''): ?><span class="tabular"><?= e($price) ?></span><?php endif ?></a></li><?php endforeach ?></ul><?php endif ?>
        <p><a class="btn highlight large block" href="/book">Send a booking request</a></p>
      <?php elseif ($counter['kind'] === 'event'): $ev = $counter['events'][0]; $start = utc_to_local($ev['start_at']); ?>
        <p class="hc-title">Next up</p>
        <div class="hc-event"><div class="date-tile" aria-hidden="true"><span class="m"><?= e($start?->format('M')) ?></span><span class="d"><?= e($start?->format('j')) ?></span></div>
          <div><p class="hc-event-title"><a href="<?= e(event_url($ev)) ?>"><?= e($ev['title']) ?></a></p><p class="muted"><time datetime="<?= e(iso_date($ev['start_at'])) ?>"><?= e(fmt_datetime($ev['start_at'])) ?></time><?= !empty($ev['venue_name']) ? ', ' . e($ev['venue_name']) : '' ?></p></div></div>
        <?php if (count($counter['events']) > 1): ?><ul class="hc-list"><?php foreach (array_slice($counter['events'], 1) as $more): ?><li><a href="<?= e(event_url($more)) ?>"><span><?= e($more['title']) ?></span><span class="tabular"><?= e(fmt_date($more['start_at'])) ?></span></a></li><?php endforeach ?></ul><?php endif ?>
        <p><a class="btn highlight large block" href="<?= e(event_url($ev)) ?>">See the details</a></p>
      <?php else: ?>
        <p class="hc-title">Become a member</p>
        <p><a class="btn highlight large block" href="/join">Join us</a></p>
      <?php endif ?>
    </div>
  <?php endif ?>
</div>
<?php elseif ($layout === 'fullscreen'):
    if ($first) {
        page_flag('overlay_header', true);
        if ($slides && !$video) {
            preload_image($slides[0]['media'], '100vw');
        }
    }
    $multi = count($slides) > 1 && !$video;
    $floatTitle = trim((string) ($s['float_title'] ?? ''));
    $floatUrl = safe_url((string) ($s['float_url'] ?? '')); $floatUrl = link_available($floatUrl) ? $floatUrl : '';
    $floatIcon = array_key_exists((string) ($s['float_icon'] ?? ''), icon_options()) ? (string) $s['float_icon'] : 'calendar';
    ?>
  <div class="hero-stage<?= !empty($s['kenburns']) ? ' kenburns' : '' ?>" data-hero-stage<?= !empty($s['autoplay']) ? ' data-autoplay' : '' ?> aria-hidden="true">
    <div class="hero-parallax">
      <?php if ($video): ?>
        <video class="hero-video" muted loop playsinline preload="none"<?= $slides ? ' poster="' . e(media_url($slides[0]['media'], 1600)) . '"' : '' ?>><source src="<?= e(media_original_url($video)) ?>" type="<?= e($video['mime']) ?>"></video>
      <?php else: ?>
        <div class="hero-slides">
          <?php foreach ($slides as $i => $sl): ?>
            <?php if ($i === 0): ?><figure class="hero-slide is-current"><?= img_html($sl['media'], '100vw', '', '', !$first, 1600) ?></figure>
            <?php else: /* later photos load after the page, so they never compete with the first one */ ?><figure class="hero-slide"><template data-slide><?= img_html($sl['media'], '100vw', '', '', true, 1600) ?></template></figure><?php endif ?>
          <?php endforeach ?>
        </div>
      <?php endif ?>
    </div>
  </div>
  <div class="container hero-inner">
    <div class="hero-copy" data-reveal-group>
      <<?= $h ?> class="hero-title <?= e(fit_cls((string) $s['heading'])) ?>" data-reveal><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
      <?= lead_in_html((string) $s['eyebrow'], (string) $s['text'], ' class="lede" data-reveal') ?>
      <?= view('sections/_buttons', ['s' => $s, 'first' => 'highlight large', 'second' => 'on-dark large']) ?>
      <?= $proof() ?>
    </div>
    <?php if (($floatTitle !== '' && $floatUrl !== '') || $multi): ?>
    <div class="hero-aside">
      <?php if ($floatTitle !== '' && $floatUrl !== ''): ?>
        <a class="hero-float" href="<?= e($floatUrl) ?>" data-reveal><span class="icon-tile" aria-hidden="true"><?= icon($floatIcon) ?></span><span><strong><?= e($floatTitle) ?></strong><?= meta_html(array_map('e', preg_split('/\s+·\s+/u', trim((string) $s['float_text'])) ?: []), 'small-text meta-lines') ?></span></a>
      <?php endif ?>
      <?php if ($multi): ?>
      <div class="hero-ui" hidden>
        <button type="button" class="round-btn" data-prev><?= icon('chevron-left') ?><span class="sr-only">Previous photo</span></button>
        <ul class="hero-dots"><?php foreach ($slides as $i => $sl): ?><li><button type="button" data-go="<?= (int) $i ?>" aria-current="<?= $i === 0 ? 'true' : 'false' ?>"><span class="sr-only">Show photo <?= $i + 1 ?><?= $sl['caption'] !== '' ? ': ' . e($sl['caption']) : '' ?></span></button></li><?php endforeach ?></ul>
        <button type="button" class="round-btn" data-next><?= icon('chevron-right') ?><span class="sr-only">Next photo</span></button>
        <button type="button" class="round-btn" data-pause aria-pressed="false"><?= icon('pause', 'icon when-playing') ?><?= icon('play', 'icon when-paused') ?><span class="sr-only">Pause slideshow</span></button>
        <span class="sr-only" aria-live="polite" data-live></span>
      </div>
      <?php endif ?>
    </div>
    <?php endif ?>
  </div>
  <?php if ($s['height'] === 'full'): ?><span class="scroll-cue" aria-hidden="true"></span><?php endif ?>
<?php else:
    $centered = $layout === 'centered';
    if ($first && $slides) {
        preload_image($slides[0]['media'], $centered ? '100vw' : '(min-width: 56rem) 40rem, 100vw');
    }
    ?>
<?php if ($centered && $slides): ?>
  <div class="blk-bg hero-backdrop" aria-hidden="<?= count($slides) > 1 ? 'false' : 'true' ?>"><?= view('sections/_slider', ['slides' => $slides, 'autoplay' => (bool) $s['autoplay'], 'sizes' => '100vw', 'eager' => $first]) ?></div>
<?php endif ?>
<div class="container hero-grid<?= $centered ? ' hero-centered' : '' ?><?= !$centered && $slides ? ' has-media' : '' ?>">
  <div class="hero-copy" data-reveal-group>
    <<?= $h ?> class="hero-title <?= e(fit_cls((string) $s['heading'])) ?>" data-reveal><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
    <?= lead_in_html((string) $s['eyebrow'], (string) $s['text'], ' class="lede" data-reveal') ?>
    <?= view('sections/_buttons', ['s' => $s, 'first' => 'highlight large', 'second' => 'on-dark large']) ?>
    <?= $proof() ?>
  </div>
  <?php if (!$centered && $slides): ?>
    <div class="hero-media" data-reveal="zoom"><?= view('sections/_slider', ['slides' => $slides, 'autoplay' => (bool) $s['autoplay'], 'sizes' => '(min-width: 56rem) 40rem, 100vw', 'eager' => $first]) ?></div>
  <?php endif ?>
</div>
<?php endif ?>
