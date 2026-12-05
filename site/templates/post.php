<?= $this->layout('site') ?>
<main class="container">
    <article>
        <?= $this->insert('_time', ['post' => $page]) ?>
        <h1 class="article-title"><?= $this->escape($page->title()) ?></h1>
        <?= $this->insert('_tags', ['post' => $page, 'blog' => $page->parent()]) ?>
        <?= $page->summary() ?><?= $page->content() ?>
    </article>
</main>
