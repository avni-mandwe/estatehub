<?php
declare(strict_types=1);

$queuedFlashes = flash();
?>

<footer class="eh-footer">
    <div>
        <strong>EstateHub</strong> &middot; Real Estate Management System
    </div>
    <nav class="eh-footer-links" aria-label="Footer links">
        <a href="<?= e(base_url('search.php')) ?>">Search</a>
        <a href="<?= e(base_url('how-it-works.php')) ?>">How it works</a>
        <a href="<?= e(base_url('contact.php')) ?>">Contact</a>
        <?php if (current_user() === null): ?>
            <a href="<?= e(base_url('auth/login.php')) ?>">Login</a>
        <?php endif; ?>
    </nav>
    <div class="small">
        Minor Project &middot; Avni Mandwe and Bhavya Rathore
    </div>
</footer>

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
