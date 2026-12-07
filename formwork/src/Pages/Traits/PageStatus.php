<?php

namespace Formwork\Pages\Traits;

use Formwork\Cms\App;
use Formwork\Data\Attributes\Getter;
use Formwork\Pages\Page;
use Formwork\Utils\Constraint;
use Formwork\Utils\Date;
use InvalidArgumentException;
use UnexpectedValueException;

trait PageStatus
{
    /**
     * Page status
     */
    protected string $status;

    /**
     * Get page status
     */
    #[Getter]
    public function status(): string
    {
        if (isset($this->status)) {
            return $this->status;
        }

        $published = Constraint::isTruthy($this->data['published'] ?? true);

        $now = time();

        $formats = [
            $this->app()->config()->getString('system.date.dateFormat'),
            $this->app()->config()->getString('system.date.datetimeFormat'),
        ];

        // Integers are accepted as timestamps, since YAML parses unquoted dates as such
        if ($publishDate = ($this->data['publishDate'] ?? null)) {
            if (!is_int($publishDate) && !is_string($publishDate)) {
                throw new UnexpectedValueException('Invalid publish date');
            }

            try {
                $published = $published && (is_int($publishDate) ? $publishDate : Date::toTimestamp($publishDate, $formats)) < $now;
            } catch (InvalidArgumentException) {
                // Pages with unparsable dates are not published to avoid exposing them unintentionally
                $published = false;
            }
        }

        if ($unpublishDate = ($this->data['unpublishDate'] ?? null)) {
            if (!is_int($unpublishDate) && !is_string($unpublishDate)) {
                throw new UnexpectedValueException('Invalid unpublish date');
            }

            try {
                $published = $published && (is_int($unpublishDate) ? $unpublishDate : Date::toTimestamp($unpublishDate, $formats)) > $now;
            } catch (InvalidArgumentException) {
                $published = false;
            }
        }

        $this->status = match (true) {
            $published  => Page::PAGE_STATUS_PUBLISHED,
            !$published => Page::PAGE_STATUS_NOT_PUBLISHED,
        };

        return $this->status;
    }

    /**
     * Get the application instance
     */
    abstract protected function app(): App;
}
