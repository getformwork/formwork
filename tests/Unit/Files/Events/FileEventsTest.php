<?php

namespace Formwork\Tests\Unit\Files\Events;

use Formwork\Files\Events\FileAfterDeleteEvent;
use Formwork\Files\Events\FileAfterRenameEvent;
use Formwork\Files\Events\FileAfterReplaceEvent;
use Formwork\Files\Events\FileAfterUploadEvent;
use Formwork\Files\File;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FileAfterDeleteEvent::class)]
#[CoversClass(FileAfterRenameEvent::class)]
#[CoversClass(FileAfterReplaceEvent::class)]
#[CoversClass(FileAfterUploadEvent::class)]
final class FileEventsTest extends TestCase
{
    public function testFileEventsExposeTheFile(): void
    {
        $file = new File('/path/to/file.txt');

        foreach ([
            'fileAfterUpload'  => new FileAfterUploadEvent($file),
            'fileAfterReplace' => new FileAfterReplaceEvent($file),
            'fileAfterDelete'  => new FileAfterDeleteEvent($file),
        ] as $name => $event) {
            $this->assertSame($name, $event->name());
            $this->assertSame($file, $event->file());
        }
    }

    public function testRenameEventExposesTheFileAndItsPreviousPath(): void
    {
        $file = new File('/path/to/second.txt');

        $event = new FileAfterRenameEvent($file, '/path/to/first.txt');

        $this->assertSame('fileAfterRename', $event->name());
        $this->assertSame($file, $event->file());
        $this->assertSame('/path/to/first.txt', $event->previousPath());
    }
}
