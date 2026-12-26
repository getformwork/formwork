<?php

namespace Formwork\Fields;

use Formwork\Fields\Types\ArrayField;
use Formwork\Fields\Types\CheckboxField;
use Formwork\Fields\Types\ColorField;
use Formwork\Fields\Types\DateField;
use Formwork\Fields\Types\DurationField;
use Formwork\Fields\Types\EmailField;
use Formwork\Fields\Types\FileField;
use Formwork\Fields\Types\FilesField;
use Formwork\Fields\Types\ImageField;
use Formwork\Fields\Types\ImagePickerField;
use Formwork\Fields\Types\ImagesField;
use Formwork\Fields\Types\MarkdownField;
use Formwork\Fields\Types\NumberField;
use Formwork\Fields\Types\PageField;
use Formwork\Fields\Types\PasswordField;
use Formwork\Fields\Types\RangeField;
use Formwork\Fields\Types\SelectField;
use Formwork\Fields\Types\SlugField;
use Formwork\Fields\Types\TagsField;
use Formwork\Fields\Types\TemplateField;
use Formwork\Fields\Types\TextareaField;
use Formwork\Fields\Types\TextField;
use Formwork\Fields\Types\TogglegroupField;
use Formwork\Fields\Types\UploadField;
use InvalidArgumentException;

/**
 * Holds the types of fields available in schemes, with the classes implementing them
 *
 * @since 3.0.0
 */
final class FieldTypes
{
    /**
     * @var array<string, class-string<Field>>
     */
    private array $types = [
        'array'            => ArrayField::class,
        'checkbox'         => CheckboxField::class,
        'color'            => ColorField::class,
        'date'             => DateField::class,
        'duration'         => DurationField::class,
        'email'            => EmailField::class,
        'file'             => FileField::class,
        'files'            => FilesField::class,
        'image'            => ImageField::class,
        'images'           => ImagesField::class,
        'markdown'         => MarkdownField::class,
        'number'           => NumberField::class,
        'page'             => PageField::class,
        'page.imagepicker' => ImagePickerField::class,
        'password'         => PasswordField::class,
        'range'            => RangeField::class,
        'select'           => SelectField::class,
        'slug'             => SlugField::class,
        'tags'             => TagsField::class,
        'template'         => TemplateField::class,
        'text'             => TextField::class,
        'textarea'         => TextareaField::class,
        'togglegroup'      => TogglegroupField::class,
        'upload'           => UploadField::class,
    ];

    /**
     * Add a field type, replacing the one with the same name if already defined
     *
     * @param class-string<Field> $class
     *
     * @throws InvalidArgumentException If the class does not extend `Field`
     */
    public function add(string $type, string $class): void
    {
        if (!is_subclass_of($class, Field::class)) {
            throw new InvalidArgumentException(sprintf('Cannot add field type "%s": class "%s" must extend %s', $type, $class, Field::class));
        }

        $this->types[$type] = $class;
    }

    /**
     * Return whether a field type is defined
     */
    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    /**
     * Get the class implementing a field type
     *
     * @throws InvalidArgumentException If the type is not defined
     *
     * @return class-string<Field>
     */
    public function get(string $type): string
    {
        return $this->types[$type] ?? throw new InvalidArgumentException(sprintf('Field type "%s" does not exist', $type));
    }
}
