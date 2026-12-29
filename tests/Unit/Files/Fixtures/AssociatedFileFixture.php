<?php

namespace Formwork\Tests\Unit\Files\Fixtures;

use Formwork\Files\File;

final class AssociatedFileFixture extends File
{
    public string $origin = 'constructed';

    /**
     * @param array<string, mixed> $data
     */
    public function fromPath(string $path, array $data = []): static
    {
        $file = new self($path, $data);
        $file->origin = 'created';

        return $file;
    }
}
