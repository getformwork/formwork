<?php

namespace Formwork\Images\Exif;

use Closure;
use RuntimeException;
use UnexpectedValueException;

/**
 * Reads EXIF tags from binary data and parses their values
 */
class ExifReader
{
    /**
     * Header for little-endian EXIF data
     */
    protected const string EXIF_LITTLE_ENDIAN = 'II';

    /**
     * Header for big-endian EXIF data
     */
    protected const string EXIF_BIG_ENDIAN = 'MM';

    /**
     * Header for ASCII-encoded EXIF strings
     */
    protected const string EXIF_ENCODING_ASCII = "ASCII\x00\x00\x00";

    /**
     * Header for JIS-encoded EXIF strings
     */
    protected const string EXIF_ENCODING_JIS = "JIS\x00\x00\x00\x00\x00";

    /**
     * Header for Unicode-encoded EXIF strings
     */
    protected const string EXIF_ENCODING_UNICODE = "UNICODE\x00";

    /**
     * Header for undefined-encoded EXIF strings
     */
    protected const string EXIF_ENCODING_UNDEFINED = "\x00\x00\x00\x00\x00\x00\x00\x00";

    /**
     * Ignored EXIF sections
     *
     * @var list<string>
     */
    protected const array IGNORED_SECTIONS = [
        'FileName',
        'FileDateTime',
        'FileSize',
        'FileType',
        'MimeType',
        'SectionsFound',
        'COMPUTED',
        'THUMBNAIL',
        'Exif_IFD_Pointer',
        'GPS_IFD_Pointer',
        'InteroperabilityOffset',
    ];

    /**
     * Mapping of undefined EXIF tags to known EXIF tags
     *
     * @var array<string, string>
     */
    protected const array UNDEFINED_TAGS_TO_EXIF_TAGS = [
        'UndefinedTag:0x001F' => 'GPSHPositioningError',
        'UndefinedTag:0x9010' => 'OffsetTime',
        'UndefinedTag:0x9011' => 'OffsetTimeOriginal',
        'UndefinedTag:0x9012' => 'OffsetTimeDigitized',
        'UndefinedTag:0x8830' => 'SensitivityType',
        'UndefinedTag:0x8831' => 'StandardOutputSensitivity',
        'UndefinedTag:0x8832' => 'RecommendedExposureIndex',
        'UndefinedTag:0x8833' => 'ISOSpeed',
        'UndefinedTag:0x8834' => 'ISOSpeedLatitudeyyy',
        'UndefinedTag:0x8835' => 'ISOSpeedLatitudezzz',
        'UndefinedTag:0x9400' => 'Temperature',
        'UndefinedTag:0x9401' => 'Humidity',
        'UndefinedTag:0x9402' => 'Pressure',
        'UndefinedTag:0x9403' => 'WaterDepth',
        'UndefinedTag:0x9404' => 'Acceleration',
        'UndefinedTag:0x9405' => 'CameraElevationAngle',
        'UndefinedTag:0xA430' => 'CameraOwnerName',
        'UndefinedTag:0xA431' => 'BodySerialNumber',
        'UndefinedTag:0xA432' => 'LensSpecification',
        'UndefinedTag:0xA433' => 'LensMake',
        'UndefinedTag:0x0095' => 'LensModel', // Canon LensModel
        'UndefinedTag:0xA434' => 'LensModel',
        'UndefinedTag:0xA435' => 'LensSerialNumber',
    ];

    /**
     * Mapping of EXIF tags to aliases
     *
     * @var array<string, string>
     */
    protected const array TAG_ALIASES = [
        'SpectralSensity'   => 'SpectralSensitivity',
        'ISOSpeedRatings'   => 'PhotographicSensitivity',
        'SubjectLocation'   => 'SubjectArea',
        'GPSVersion'        => 'GPSVersionID',
        'GPSProcessingMode' => 'GPSProcessingMethod',
    ];

    /**
     * EXIF data table
     *
     * @var array<string, array{
     *     type: 'coords',
     *     ref: string
     * }|array{
     *     type: 'datetime',
     *     timeoffset: string,
     *     subseconds: string
     * }|array{
     *     type?: 'binary'|'rational'|'text'|'version',
     *     description?: array<int|string, string>|Closure
     * }>
     */
    protected static array $exifTable;

    /**
     * @throws RuntimeException If the `exif` extension is not loaded
     */
    public function __construct()
    {
        if (!extension_loaded('exif')) {
            throw new RuntimeException(sprintf('Class %s requires the extension "exif" to be enabled', static::class));
        }

        static::$exifTable ??= require __DIR__ . '/tables/Exif.php';
    }

    /**
     * Read EXIF data from a string
     *
     * @return array<string, mixed>
     */
    public function read(string &$data): array
    {
        $rawTags = $this->readTagsFromString($data);

        $byteOrder = $rawTags['COMPUTED']['ByteOrderMotorola']
            ? self::EXIF_BIG_ENDIAN
            : self::EXIF_LITTLE_ENDIAN;

        foreach (self::IGNORED_SECTIONS as $key) {
            unset($rawTags[$key]);
        }

        foreach (self::UNDEFINED_TAGS_TO_EXIF_TAGS as $source => $dest) {
            if (isset($rawTags[$source])) {
                $rawTags[$dest] = $rawTags[$source];
                unset($rawTags[$source]);
            }
        }

        $tags = [];

        foreach ($rawTags as $key => $value) {
            if (str_starts_with($key, 'UndefinedTag:')) {
                continue;
            }

            $parsedValue = $value;

            switch (static::$exifTable[$key]['type'] ?? null) {
                case 'binary':
                    try {
                        $parsedValue = $this->parseBinary($value);
                    } catch (UnexpectedValueException) {
                        // Invalid binary values are skipped, so that the other tags can still be read
                        continue 2;
                    }
                    break;

                case 'coords':
                    $refKey = static::$exifTable[$key]['ref'];
                    $parsedValue = $this->parseCoordinates($value, $rawTags[$refKey] ?? null);
                    break;

                case 'datetime':
                    $subsecondsKey = static::$exifTable[$key]['subseconds'];
                    $timeoffsetKey = static::$exifTable[$key]['timeoffset'];
                    $parsedValue = $this->parseDateTime(
                        $value,
                        $rawTags[$subsecondsKey] ?? null,
                        $rawTags[$timeoffsetKey] ?? null,
                    );
                    break;

                case 'rational':
                    $parsedValue = is_array($value)
                        ? array_map($this->parseRational(...), $value)
                        : $this->parseRational($value);
                    break;

                case 'text':
                    $parsedValue = $this->parseText($value, $byteOrder);
                    break;

                case 'version':
                    $parsedValue = $this->parseVersion($value);
                    break;
            }

            if (isset(static::$exifTable[$key]['description'])) {
                $description = static::$exifTable[$key]['description'];
                if (is_array($description)) {
                    $parsedValue = $description[$parsedValue] ?? $parsedValue;
                }
                if ($description instanceof Closure) {
                    $parsedValue = $description($parsedValue);
                }
            }

            if (is_string($parsedValue) && mb_check_encoding($parsedValue, 'UTF-8') === false) {
                continue;
            }

            $tags[$key] = $value !== $parsedValue ? [$value, $parsedValue] : [$value];

            if (isset(self::TAG_ALIASES[$key])) {
                $alias = self::TAG_ALIASES[$key];
                $tags[$alias] = &$tags[$key];
            }
        }

        return $tags;
    }

    /**
     * Read EXIF tags from a string
     *
     * @throws RuntimeException         If the temporary stream cannot be opened
     * @throws UnexpectedValueException If the EXIF data cannot be read
     *
     * @return array<string, mixed>
     */
    protected function readTagsFromString(string $data): array
    {
        if (($stream = fopen('php://temp', 'r+')) === false) {
            throw new RuntimeException('Cannot open temporary stream');
        }
        fwrite($stream, $data);
        rewind($stream);
        set_error_handler(function ($type, $message) use (&$error) {
            $error = $message;
            return true;
        });
        try {
            $exif = exif_read_data($stream);
        } finally {
            restore_error_handler();
        }
        fclose($stream);
        if ($exif === false) {
            throw new UnexpectedValueException(sprintf('Cannot read EXIF data: %s', $error));
        }
        return $exif;
    }

    /**
     * Parse an EXIF binary value
     *
     * @throws UnexpectedValueException If a character of the value is not a single decimal digit
     */
    protected function parseBinary(string $value): string
    {
        for ($i = 0; $i < strlen($value); $i++) {
            $code = ord($value[$i]);
            if ($code > 9) {
                throw new UnexpectedValueException(sprintf('Character \x%x cannot be represented by a single decimal digit', $code));
            }
            $value[$i] = $code;
        }
        return $value;
    }

    /**
     * Parse an EXIF coordinates value
     *
     * @param array{string, string, string} $value
     */
    protected function parseCoordinates(array $value, ?string $cardinalRef): float
    {
        [$degrees, $minutes, $seconds] = array_map(
            $this->parseRational(...),
            array_replace(['0', '0', '0'], $value),
        );
        $direction = ($cardinalRef === 'S' || $cardinalRef === 'W') ? -1 : 1;
        return $direction * ($degrees + $minutes / 60 + $seconds / 3600);
    }

    /**
     * Parse an EXIF date and time value
     */
    protected function parseDateTime(string $value, ?string $subseconds, ?string $timeoffset): ?ExifDateTime
    {
        return ExifDateTime::createFromExifData($value, $subseconds, $timeoffset) ?: null;
    }

    /**
     * Parse an EXIF rational value
     */
    protected function parseRational(string $value): float
    {
        [$num, $den] = explode('/', $value . '/1');
        if ($den === '0') {
            return $num === '0' ? NAN : INF;
        }
        return (int) $num / (int) $den;
    }

    /**
     * Parse an EXIF text value
     */
    protected function parseText(string &$value, string $byteOrder): ?string
    {
        $encoding = $this->getTextEncoding($value, $byteOrder);
        /**
         * @var false|string $text
         */
        $text = mb_convert_encoding(substr($value, 8), 'UTF-8', $encoding);
        return $text === false ? null : rtrim($text, "\x00");
    }

    /**
     * Get the text encoding of an EXIF string
     */
    protected function getTextEncoding(string &$value, string $byteOrder): string
    {
        return match (substr($value, 0, 8)) {
            self::EXIF_ENCODING_ASCII     => 'ASCII',
            self::EXIF_ENCODING_JIS       => 'JIS',
            self::EXIF_ENCODING_UNICODE   => $byteOrder === self::EXIF_BIG_ENDIAN ? 'UCS-2BE' : 'UCS-2LE',
            self::EXIF_ENCODING_UNDEFINED => 'auto',
            default                       => 'auto',
        };
    }

    /**
     * Parse an EXIF version value
     */
    protected function parseVersion(string $value): string
    {
        return sprintf('%d.%d', substr($value, 0, 2), substr($value, 2, 2));
    }
}
