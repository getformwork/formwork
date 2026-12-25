<?php

namespace Formwork\Pages\Traits;

use Formwork\App;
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
     *
     * @final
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

        $published = Constraint::isTruthy($this->rawValue('published'));

        $now = time();

        $formats = [
            $this->app()->config()->getString('system.date.dateFormat'),
            $this->app()->config()->getString('system.date.datetimeFormat'),
        ];

        // Integers are accepted as timestamps, since YAML parses unquoted dates as such
        if ($publishDate = $this->rawValue('publishDate')) {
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

        if ($unpublishDate = $this->rawValue('unpublishDate')) {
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

    /**
     * Get a value as it would be written in the data, without using getters and fields
     */
    abstract protected function rawValue(string $key): mixed;
}
