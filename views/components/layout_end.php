<?php
/** Closes every signed-in page. Optional $extraJs (paths under public/js). */
$extraJs = $extraJs ?? [];
?>
</div><!-- /.page -->
</main>
</div><!-- /.app -->
<div class="toast" id="toast" role="status" aria-live="polite" hidden></div>
<script src="<?= e(url('public/js/app.js')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../../public/js/app.js') ?>"></script>
<?php foreach ($extraJs as $js): ?>
<script src="<?= e(str_starts_with($js, 'http') ? $js : url('public/js/' . $js) . '?v=' . (int)@filemtime(__DIR__ . '/../../public/js/' . $js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
