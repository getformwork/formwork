<!DOCTYPE html>
<html lang="<?= $site->languages()->current() ?>">

<head>
    <title><?= $this->escape($page->title()) ?> | <?= $this->escape($site->title()) ?></title>
</head>

<body>
    <?= $this->content() ?>
</body>

</html>
