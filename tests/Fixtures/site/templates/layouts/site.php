<!DOCTYPE html>
<html lang="<?= $app->languages()->current() ?>">

<head>
    <title><?= $this->escape($page->title()) ?> | <?= $this->escape($site->title()) ?></title>
</head>

<body>
    <?= $this->content() ?>
</body>

</html>
