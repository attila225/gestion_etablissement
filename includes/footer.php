        </main>

        <footer class="app-footer">
            <p>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?> — Tous droits réservés.</p>
        </footer>
    </div>
</div>

<script>window.APP_URL_JS = "<?= APP_URL ?>";</script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<?php if (!empty($extraJs)) foreach ($extraJs as $js): ?>
    <script src="<?= APP_URL ?>/assets/js/<?= e($js) ?>"></script>
<?php endforeach; ?>
</body>
</html>
