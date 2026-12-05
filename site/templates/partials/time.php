<?php if (!$post->publishDate()->isEmpty()) : ?>
    <time class="article-time" datetime="<?= date(DATE_ATOM, $post->publishDate()->toTimestamp()) ?>"><?= $post->publishDate()->toTimeDistance() ?></time>
<?php endif ?>
