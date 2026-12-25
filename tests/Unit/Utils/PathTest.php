<?php

namespace Formwork\Tests\Unit\Utils;

use Formwork\Tests\TestCase;
use Formwork\Utils\Path;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Path::class)]
final class PathTest extends TestCase
{
    public function testIsAbsoluteRecognizesAbsolutePaths(): void
    {
        // POSIX-style
        $this->assertTrue(Path::isAbsolute('/foo/bar'));
        $this->assertFalse(Path::isAbsolute('./foo/bar'));
        $this->assertFalse(Path::isAbsolute('../foo/bar'));

        // Windows-style
        $this->assertTrue(Path::isAbsolute('C:\foo\bar'));
        $this->assertFalse(Path::isAbsolute('.\foo\bar'));
        $this->assertFalse(Path::isAbsolute('..\foo\bar'));
    }

    public function testIsSeparatorRecognizesBothSlashes(): void
    {
        $this->assertTrue(Path::isSeparator('/'));
        $this->assertTrue(Path::isSeparator('\\'));
        $this->assertFalse(Path::isSeparator('invalid_separator'));
    }

    public function testIsRelativeToChecksThatThePathIsInsideTheBase(): void
    {
        // POSIX-style
        $this->assertTrue(Path::isRelativeTo('/foo/bar/baz', '/foo/bar'));
        $this->assertFalse(Path::isRelativeTo('/foo/bar/baz', '/bar/foo'));

        // Windows-style
        $this->assertTrue(Path::isRelativeTo('C:\foo\bar\baz', 'C:\foo\bar'));
        $this->assertFalse(Path::isRelativeTo('D:\foo\bar\baz', 'D:\bar\foo'));
    }

    #[DataProvider('containmentProvider')]
    public function testIsRelativeToChecksContainmentOnSegmentBoundaries(string $path, string $base, bool $expected): void
    {
        $this->assertSame($expected, Path::isRelativeTo($path, $base));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function containmentProvider(): iterable
    {
        yield 'file inside' => ['/base/file', '/base', true];
        yield 'nested file inside' => ['/base/a/b/file', '/base', true];
        yield 'same path' => ['/base', '/base', true];
        yield 'base with trailing separator' => ['/base/file', '/base/', true];
        yield 'path with trailing separator' => ['/base/', '/base', true];
        yield 'redundant separators' => ['/base//file', '/base', true];
        yield 'dot segments staying inside' => ['/base/./a/../b', '/base', true];
        yield 'everything is inside the root' => ['/base/file', '/', true];
        yield 'root inside root' => ['/', '/', true];
        yield 'sibling sharing the prefix' => ['/base-evil/file', '/base', false];
        yield 'sibling sharing the prefix, same path' => ['/basement', '/base', false];
        yield 'sibling sharing the prefix, base with trailing separator' => ['/baseX/file', '/base/', false];
        yield 'parent' => ['/foo/bar', '/foo/bar/baz', false];
        yield 'unrelated' => ['/other/file', '/base', false];
        yield 'traversal leaving the base' => ['/base/../nonexistent/secret', '/base', false];
        yield 'traversal to the parent' => ['/base/..', '/base', false];
        yield 'traversal to a sibling sharing the prefix' => ['/base/../base-evil', '/base', false];
        yield 'traversal that comes back' => ['/base/a/../../base/x', '/base', true];
        yield 'different case' => ['/BASE/file', '/base', false];
    }

    public function testIsRelativeToRejectsRelativePaths(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$path must be an absolute path');
        Path::isRelativeTo('../foo/bar/baz', '/foo/bar');
    }

    public function testIsRelativeToRejectsRelativeBases(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$base must be an absolute path');
        Path::isRelativeTo('C:\foo\bar\baz', 'foo\bar');
    }

    #[DataProvider('basenameProvider')]
    public function testBasenameCanRemoveASuffix(string $path, string $suffix, string $expected): void
    {
        $this->assertSame($expected, Path::basename($path, $suffix));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function basenameProvider(): iterable
    {
        yield 'POSIX path' => ['/a/b/c.txt', '', 'c.txt'];
        yield 'file name only' => ['c.txt', '', 'c.txt'];
        yield 'Windows path' => ['a\b\c.txt', '', 'c.txt'];
        yield 'Windows path with a drive' => ['C:\dir\file.php', '', 'file.php'];
        yield 'mixed separators' => ['a/b\c.txt', '', 'c.txt'];
        yield 'trailing POSIX separator' => ['a/b/', '', 'b'];
        yield 'trailing Windows separator' => ['a\b\\', '', 'b'];
        yield 'Windows traversal' => ['..\..\secret.txt', '', 'secret.txt'];
        yield 'POSIX traversal' => ['../../secret.txt', '', 'secret.txt'];
        yield 'traversal only' => ['..', '', '..'];
        yield 'empty path' => ['', '', ''];
        yield 'root' => ['/', '', ''];
        yield 'suffix is removed' => ['C:\dir\file.php', '.php', 'file'];
        yield 'suffix is not removed when it does not match' => ['/a/file.php', '.txt', 'file.php'];
        yield 'suffix equal to the whole name is kept' => ['/a/.php', '.php', '.php'];
    }

    public function testNormalizeResolvesDotSegmentsAndSlashes(): void
    {
        // POSIX-style
        $this->assertSame('fixtures/b/c.js', Path::normalize('./fixtures///b/../b/c.js'));
        $this->assertSame('/bar', Path::normalize('/foo/../../../bar'));
        $this->assertSame('a/b', Path::normalize('a//b//../b'));
        $this->assertSame('a/b/c', Path::normalize('a//b//./c'));
        $this->assertSame('a/b', Path::normalize('a//b//.'));
        $this->assertSame('/x/y/z', Path::normalize('/a/b/c/../../../x/y/z'));
        $this->assertSame('/foo/bar', Path::normalize('///..//./foo/.//bar'));
        $this->assertSame('bar/', Path::normalize('bar/foo../../'));
        $this->assertSame('bar', Path::normalize('bar/foo../..'));
        $this->assertSame('bar/baz', Path::normalize('bar/foo../../baz'));
        $this->assertSame('bar/foo../', Path::normalize('bar/foo../'));
        $this->assertSame('bar/foo..', Path::normalize('bar/foo..'));
        $this->assertSame('../../bar', Path::normalize('../foo../../../bar'));
        $this->assertSame('../../bar', Path::normalize('../.../.././.../../../bar'));
        $this->assertSame('../../../../../bar', Path::normalize('../../../foo/../../../bar'));
        $this->assertSame('../../../../../../', Path::normalize('../../../foo/../../../bar/../../'));
        $this->assertSame('../../', Path::normalize('../foobar/barfoo/foo/../../../bar/../../'));
        $this->assertSame('../../../../baz', Path::normalize('../.../../foobar/../../../bar/../../baz'));
        $this->assertSame('foo/bar/baz', Path::normalize('foo/bar\baz'));

        // Windows-style
        $this->assertSame('fixtures\b\c.js', Path::normalize('./fixtures///b/../b/c.js', '\\'));
        $this->assertSame('\bar', Path::normalize('/foo/../../../bar', '\\'));
        $this->assertSame('a\b', Path::normalize('a//b//../b', '\\'));
        $this->assertSame('a\b\c', Path::normalize('a//b//./c', '\\'));
        $this->assertSame('a\b', Path::normalize('a//b//.', '\\'));
        $this->assertSame('\x\y\z', Path::normalize('/a/b/c/../../../x/y/z', '\\'));
        $this->assertSame('C:', Path::normalize('C:', '\\'));
        $this->assertSame('C:..\abc', Path::normalize('C:..\abc', '\\'));
        $this->assertSame('C:..\..\def', Path::normalize('C:..\..\abc\..\def', '\\'));
        $this->assertSame('C:', Path::normalize('C:\.', '\\'));
        $this->assertSame('file:stream', Path::normalize('file:stream', '\\'));
        $this->assertSame('bar\\', Path::normalize('bar\foo..\..\\', '\\'));
        $this->assertSame('bar', Path::normalize('bar\foo..\..', '\\'));
        $this->assertSame('bar\baz', Path::normalize('bar\foo..\..\baz', '\\'));
        $this->assertSame('bar\foo..\\', Path::normalize('bar\foo..\\', '\\'));
        $this->assertSame('bar\foo..', Path::normalize('bar\foo..', '\\'));
        $this->assertSame('..\..\bar', Path::normalize('..\foo..\..\..\bar', '\\'));
        $this->assertSame('..\..\bar', Path::normalize('..\...\..\.\...\..\..\bar', '\\'));
        $this->assertSame('..\..\..\..\..\bar', Path::normalize('../../../foo/../../../bar', '\\'));
        $this->assertSame('..\..\..\..\..\..\\', Path::normalize('../../../foo/../../../bar/../../', '\\'));
        $this->assertSame('..\..\\', Path::normalize('../foobar/barfoo/foo/../../../bar/../../', '\\'));
        $this->assertSame('..\..\..\..\baz', Path::normalize('../.../../foobar/../../../bar/../../baz', '\\'));
        $this->assertSame('foo\bar\baz', Path::normalize('foo/bar\baz', '\\'));
    }

    public function testNormalizeRejectsInvalidSeparators(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$separator must be a valid directory separator');
        Path::normalize('some/path', 'invalid_separator');
    }

    public function testSplitReturnsTheSegments(): void
    {
        // POSIX-style
        $this->assertSame(['', 'var', 'www', 'html', 'index.php'], Path::split('/var/www/html/index.php'));
        $this->assertSame(['home', 'user', 'documents', 'file.txt'], Path::split('home/user/documents/file.txt'));

        // Windows-style
        $this->assertSame(['C:', 'Program Files', 'App', 'app.exe'], Path::split('C:\Program Files\App\app.exe'));
        $this->assertSame(['D:', 'Data', 'Projects', 'project.docx'], Path::split('D:\Data\Projects\project.docx'));
    }

    public function testJoinBuildsAPathFromSegments(): void
    {
        // POSIX-style
        $this->assertSame('/var/www/html/index.php', Path::join(['/var', 'www', 'html', 'index.php']));
        $this->assertSame('home/user/documents/file.txt', Path::join(['home', 'user', 'documents', 'file.txt']));

        // Windows-style
        $this->assertSame('C:\Program Files\App\app.exe', Path::join(['C:', 'Program Files', 'App', 'app.exe'], '\\'));
        $this->assertSame('D:\Data\Projects\project.docx', Path::join(['D:', 'Data', 'Projects', 'project.docx'], '\\'));
    }

    public function testJoinRejectsInvalidSeparators(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$separator must be a valid directory separator');
        Path::join(['some', 'path'], 'invalid_separator');
    }

    public function testResolveCombinesARelativePathWithTheBase(): void
    {
        // POSIX-style
        $this->assertSame('/var/file/', Path::resolve('../file/', '/var/lib'));
        $this->assertSame('/file/', Path::resolve('/../file/', '/var/lib'));
        $this->assertSame('', Path::resolve('../../..', 'a/b/c'));
        $this->assertSame('/absolute/', Path::resolve('/absolute/', './some/dir'));
        $this->assertSame('/foo/tmp.3/cycles/root.js', Path::resolve('../tmp.3/cycles/root.js', '/foo/tmp.3/'));

        // Windows-style
        $this->assertSame('c:\blah\a', Path::resolve('c:../a', 'c:/blah\blah', '\\'));
        $this->assertSame('d:\e.exe', Path::resolve('\e.exe', 'd:\a/b\c/d', '\\'));
        $this->assertSame('c:\some\file', Path::resolve('c:/some/file', 'c:/ignore', '\\'));
        $this->assertSame('d:\ignore\some\dir\\', Path::resolve('d:some/dir//', 'd:/ignore', '\\'));
        $this->assertSame('c:\\', Path::resolve('//', 'c:/', '\\'));
        $this->assertSame('c:\dir', Path::resolve('//dir', 'c:/', '\\'));
        $this->assertSame('c:\some\dir', Path::resolve('///some//dir', 'c:/', '\\'));
        $this->assertSame('C:\foo\tmp.3\cycles\root.js', Path::resolve('..\tmp.3\cycles\root.js', 'C:\foo\tmp.3\\', '\\'));
    }

    public function testResolveRejectsInvalidSeparators(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$separator must be a valid directory separator');
        Path::resolve('some/path', 'some/base', 'invalid_separator');
    }

    public function testMakeRelativeReturnsThePathFromTheBase(): void
    {
        // POSIX-style
        $this->assertSame('html/index.php', Path::makeRelative('/var/www/html/index.php', '/var/www'));
        $this->assertSame('../documents/file.txt', Path::makeRelative('/home/user/documents/file.txt', '/home/user/downloads'));
        $this->assertSame('../../../etc/config.yaml', Path::makeRelative('/etc/config.yaml', '/var/www/html/'));

        // Windows-style
        $this->assertSame('App\app.exe', Path::makeRelative('C:\Program Files\App\app.exe', 'C:\Program Files', '\\'));
        $this->assertSame('..\Projects\project.docx', Path::makeRelative('D:\Data\Projects\project.docx', 'D:\Data\Downloads', '\\'));
    }

    public function testMakeRelativeRejectsRelativePaths(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$path must be an absolute path');
        Path::makeRelative('relative/path', '/absolute/base');
    }

    public function testMakeRelativeRejectsRelativeBases(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$base must be an absolute path');
        Path::makeRelative('/absolute/path', 'relative/base');
    }

    public function testMakeRelativeRejectsInvalidSeparators(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$separator must be a valid directory separator');
        Path::makeRelative('/some/path', '/some/base', 'invalid_separator');
    }

    public function testMakeRelativeRejectsIncompatibleDrives(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$path and $base must have a compatible drive letter');
        Path::makeRelative('C:\folder\file.txt', 'D:\folder', '\\');
    }

    #[DataProvider('dirnameProvider')]
    public function testDirnameWorksRegardlessOfTheSeparatorUsedInThePath(string $path, string $separator, string $expected): void
    {
        $this->assertSame($expected, Path::dirname($path, $separator));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dirnameProvider(): iterable
    {
        yield 'absolute path' => ['/a/b/c.txt', '/', '/a/b'];
        yield 'relative path' => ['a/b/c.txt', '/', 'a/b'];
        yield 'file in the root' => ['/c.txt', '/', '/'];
        yield 'file without a directory' => ['c.txt', '/', '.'];
        yield 'trailing separator' => ['a/b/', '/', 'a'];
        yield 'root' => ['/', '/', '/'];
        yield 'backslash path with backslash separator' => ['a\b\c.txt', '\\', 'a\b'];
        yield 'mixed separators converted to backslashes' => ['a/b\c.txt', '\\', 'a\b'];
        yield 'slash path converted to backslashes' => ['a/b/c.txt', '\\', 'a\b'];
        yield 'drive letter' => ['C:\a\b.txt', '\\', 'C:\a'];
    }

    public function testDirnameRejectsInvalidSeparators(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('$separator must be a valid directory separator');
        Path::dirname('some/path', 'invalid_separator');
    }

    public function testDriveLettersAreAbsolutePaths(): void
    {
        $this->assertTrue(Path::isAbsolute('C:'));
        $this->assertTrue(Path::isAbsolute('c:\\'));
        $this->assertTrue(Path::isAbsolute('C:/folder'));
        $this->assertFalse(Path::isAbsolute('1:/folder'));
        $this->assertFalse(Path::isAbsolute('C'));
        $this->assertFalse(Path::isAbsolute(''));
    }
}
