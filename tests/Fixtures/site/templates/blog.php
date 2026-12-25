<?= $this->layout('site') ?>
<h1><?= $this->escape($page->title()) ?></h1>
<?php foreach ($posts as $post) : ?>
    <a href="<?= $post->uri() ?>"><?= $this->escape($post->title()) ?></a>
<?php endforeach ?>
