<?php

namespace Formwork\Tests\Unit\Parsers\Exceptions;

use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Parsers\Json;
use Formwork\Parsers\Yaml;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ParseException::class)]
#[CoversClass(Json::class)]
#[CoversClass(Yaml::class)]
#[UsesTempDirectory]
final class ParseExceptionTest extends TestCase
{
    public function testTheMessageHasThePositionOfTheError(): void
    {
        $this->assertSame('Wrong value', new ParseException('Wrong value.')->getMessage());
        $this->assertSame('Wrong value at line 2', new ParseException('Wrong value.', 2)->getMessage());
        $this->assertSame('Wrong value in "/a.yaml" at line 2', new ParseException('Wrong value.', 2, '/a.yaml')->getMessage());
    }

    public function testThePositionCanBeChanged(): void
    {
        $jsonException = new JsonException();
        $parseException = new ParseException('Wrong value', 2, previous: $jsonException)->withPosition('/a.yaml', 5);

        $this->assertSame('Wrong value in "/a.yaml" at line 5', $parseException->getMessage());
        $this->assertSame(5, $parseException->parsedLine());
        $this->assertSame($jsonException, $parseException->getPrevious());
    }

    public function testYamlErrorsHaveTheLineOnlyOnce(): void
    {
        $parseException = $this->captureException(ParseException::class, fn() => Yaml::parse("title: Test\ntags: [unclosed\n"));

        $this->assertSame(1, substr_count($parseException->getMessage(), 'at line'));
        $this->assertStringEndsWith("at line {$parseException->parsedLine()}", $parseException->getMessage());
        $this->assertStringContainsString("at line {$parseException->parsedLine()}", (string) $parseException->getPrevious()?->getMessage());
    }

    public function testJsonErrorsHaveTheFile(): void
    {
        $file = TESTS_TMP_PATH . '/invalid.json';
        FileSystem::write($file, '{"title": ');

        $parseException = $this->captureException(ParseException::class, fn() => Json::parseFile($file));

        $this->assertSame("Invalid JSON: Syntax error in \"{$file}\"", $parseException->getMessage());
        $this->assertNull($parseException->parsedLine());
    }
}
