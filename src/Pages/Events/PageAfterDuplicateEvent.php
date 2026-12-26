<?php

namespace Formwork\Pages\Events;

use Formwork\Events\Event;
use Formwork\Pages\Page;

/**
 * Dispatched after a page has been duplicated, with the original page and its copy
 *
 * @since 2.3.0
 */
class PageAfterDuplicateEvent extends Event
{
    public function __construct(Page $page, Page $duplicatePage)
    {
        parent::__construct('pageAfterDuplicate', ['page' => $page, 'duplicatePage' => $duplicatePage]);
    }

    /**
     * Get the original page
     */
    public function page(): Page
    {
        return $this->data['page'];
    }

    /**
     * Get the duplicated page
     */
    public function duplicatePage(): Page
    {
        return $this->data['duplicatePage'];
    }
}
