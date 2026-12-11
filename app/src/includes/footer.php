<?php
declare(strict_types=1);

$queuedFlashes = flash();
?>
</div><!-- /.eh-shell -->

<div id="eh-toast-container" class="eh-toast-container" aria-live="polite"></div>

<?php if (!empty($queuedFlashes)): ?>
<script id="eh-server-flashes" type="application/json"><?= json_encode($queuedFlashes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>

<script src="<?= e(base_url('assets/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(base_url('assets/js/theme.js')) ?>"></script>
<?php if (!empty($extraFooterHtml)) { echo $extraFooterHtml; } ?>
</body>
</html>
