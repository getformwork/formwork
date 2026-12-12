<div class="file-preview-container">
    <?php if ($file->type() === 'image') : ?>
        <a class="file-preview-link" href="<?= $file->uri() ?>"><img class="<?= $this->classes(['file-preview-image', 'has-no-width' => $file->mimeType() === 'image/svg+xml' && $file->info()->width() === 0]) ?>" src="<?= $file->uri() ?>"></a>
    <?php elseif ($file->type() === 'video') : ?>
        <video class="file-preview-video" controls playsinline>
            <source src="<?= $file->uri() ?>" type="<?= $file->mimeType() ?>" />
        </video>
    <?php elseif ($file->type() === 'audio') : ?>
        <audio class="file-preview-audio" controls>
            <source src="<?= $file->uri() ?>" type="<?= $file->mimeType() ?>" />
        </audio>
    <?php elseif ($file->type() === 'pdf') : ?>
        <embed class="file-preview-pdf" src="<?= $file->uri() ?>" type="<?= $file->mimeType() ?>" />
    <?php endif ?>
</div>
