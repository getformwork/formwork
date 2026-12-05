<?php if ($page->has('coverImage') && ($image = $page->coverImage())) : ?>
    <div class="container">
        <img class="cover-image" src="<?= $image->resize(1200, 400)->uri() ?>" width="1200" height="400" alt="">
    </div>
<?php endif ?>
