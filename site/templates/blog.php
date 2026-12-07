<?= $this->layout('site') ?>
<?php if ($taxonomyTerm !== null) : ?>
    <aside class="container articles-filter">
        <h1 class="h2">Posts tagged “<?= $this->escape($taxonomyTerm) ?>”</h1>
        <a href="<?= $page->uri() ?>">&larr; All posts</a>
    </aside>
<?php elseif (!$page->content()->isEmpty()) : ?>
    <aside class="container">
        <?= $page->content() ?>
    </aside>
<?php endif ?>
<main class="container">
    <div class="articles">
        <?php foreach ($posts as $post) : ?>
            <article class="article">
                <?php if ($post->has('coverImage') && ($image = $post->coverImage())) : ?>
                    <img class="article-cover-image" src="<?= $image->resize(960, 540)->uri() ?>" width="960" height="540" alt="" loading="lazy">
                <?php endif ?>
                <div class="article-body">
                    <?= $this->insert('_time', ['post' => $post]) ?>
                    <h2 class="article-title h3"><a href="<?= $post->uri() ?>"><?= $this->escape($post->title()) ?></a></h2>
                    <?= $this->insert('_tags', ['post' => $post, 'blog' => $page]) ?>
                    <?php if (!$post->summary()->isEmpty()) : ?>
                        <?= $post->summary() ?>
                        <a class="read-more" href="<?= $post->uri() ?>" rel="bookmark">Read more &rarr;</a>
                    <?php else : ?>
                        <?= $post->content() ?>
                    <?php endif ?>
                </div>
            </article>
        <?php endforeach ?>
    </div>
    <?= $this->insert('_pagination') ?>
</main>
