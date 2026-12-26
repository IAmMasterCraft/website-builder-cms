<?php /** The file field of a message to the assistant. */ ?>
<div class="field"><label for="as-files">Attach files (optional)</label>
  <input type="file" id="as-files" name="files[]" multiple accept="<?= e(media_accept()) ?>" data-assist-files data-most="<?= Admin\Assistant::MAX_FILES ?>" data-bytes="<?= ini_bytes((string) ini_get('post_max_size')) ?>" aria-describedby="as-files-hint as-files-problem">
  <p class="hint" id="as-files-hint">Up to <?= Admin\Assistant::MAX_FILES ?> files. They go into the media library at once, where anyone with the address can open them. The assistant is sent their names, and a small copy of a picture when it has to look at it. It cannot read inside documents.</p>
  <p class="error" id="as-files-problem" role="alert" hidden></p>
</div>
