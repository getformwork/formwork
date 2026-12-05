<!DOCTYPE html>
<html lang="<?= $site->languages()->current() ?>">

<head>
    <title><?= $this->escape($page->title()) ?> | <?= $this->escape($site->title()) ?></title>
    <?= $this->insert('_meta') ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="<?= $this->assets()->get('images/icon.svg')->uri(includeVersion: true) ?>">
    <link rel="stylesheet" href="<?= $this->assets()->get('css/style.css')->uri(includeVersion: true) ?>">
    <script src="<?= $this->assets()->get('js/script.js')->uri(includeVersion: true) ?>" defer></script>
</head>

<body>
    <header class="header container">
        <?= $this->insert('_menu') ?>
    </header>
    <?= $this->insert('_cover-image') ?>
    <?= $this->content() ?>
    <footer class="footer container">
        <div class="footer-content">
            &copy; <?= date('Y') ?> <?= $this->escape($site->title()) ?> &mdash; Made with <a href="https://getformwork.org">Formwork</a>
        </div>
    </footer>
</body>

</html>