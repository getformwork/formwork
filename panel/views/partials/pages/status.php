<?php $label = $this->translate(array_key_exists($page->status(), $app->pages()->availableStatuses()) ? "page.status.{$page->status()}" : 'page.status.unknown') ?>
<?php $dates = $page->status() === 'scheduled' ? array_filter([$this->translate('page.publishDate') => $page->get('publishDate'), $this->translate('page.unpublishDate') => $page->get('unpublishDate')], fn($date) => $date instanceof Formwork\Fields\Values\DateValue && !$date->isEmpty()) : [] ?>
<span class="<?= $this->classes([
                    'mr-2',
                    'page-status-published'     => $page->isPublished(),
                    'page-status-scheduled'     => !$page->isPublished() && $page->status() === 'scheduled',
                    'page-status-not-published' => !$page->isPublished() && $page->status() !== 'scheduled',
                ]) ?>" title="<?= $this->escapeAttr(implode(', ', [$label, ...array_values(Formwork\Utils\Arr::map($dates, fn($date, $name) => "{$name}: {$this->datetime($date->toTimestamp())}"))])) ?>"><?= $this->icon('circle-small-fill') ?></span>
<?php if ($showLabel ?? false) : ?>
    <span class="page-status-label"><?= $this->escape($label) ?></span>
<?php endif ?>
