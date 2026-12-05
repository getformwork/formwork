<?= $this->layout('site') ?>
<main class="container">
    <h1><?= $this->escape($page->title()) ?></h1>
    <?= $page->content() ?>
</main>
