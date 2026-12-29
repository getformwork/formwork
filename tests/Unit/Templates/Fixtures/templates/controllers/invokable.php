<?php

use Formwork\Pages\Page;

return new class {
    /**
     * @return array<string, string>
     */
    public function __invoke(Page $page): array
    {
        return ['title' => $this->title($page)];
    }

    private function title(Page $page): string
    {
        return "invoked:{$page->title}";
    }
};
