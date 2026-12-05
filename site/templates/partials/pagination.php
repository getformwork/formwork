<?php if ($pagination->hasPages()) : ?>
    <nav class="pagination">
        <?php if ($pagination->hasPreviousPage()) : ?>
            <a class="pagination-previous" href="<?= $pagination->previousPageUri() ?>" rel="prev">&larr; Previous</a>
        <?php else : ?>
            <a class="pagination-previous disabled" aria-disabled="true">&larr; Previous</a>
        <?php endif ?>
        <?php if ($pagination->hasNextPage()) : ?>
            <a class="pagination-next" href="<?= $pagination->nextPageUri() ?>" rel="next">Next &rarr;</a>
        <?php else : ?>
            <a class="pagination-next disabled" aria-disabled="true">Next &rarr;</a>
        <?php endif ?>
    </nav>
<?php endif ?>