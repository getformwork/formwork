<?php

namespace Formwork\Tests\Unit\Forms;

use Formwork\App;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Files\File;
use Formwork\Files\FileUploader;
use Formwork\Forms\Form;
use Formwork\Http\Files\UploadedFile;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\ResponseStatus;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

#[CoversClass(Form::class)]
#[UsesApplication]
final class FormTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = App::instance();

        // `FieldFactory` is registered lazily by the schemes service loader,
        // so make sure it is available regardless of the test execution order
        $this->app->getService(Schemes::class);
    }

    public function testNameAndFieldsAreAvailable(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type' => 'text',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $this->assertSame('contact', $form->name());
        $this->assertSame($fields, $form->fields()->toArray());
    }

    public function testNewFormIsNotSubmittedAndIsInvalid(): void
    {
        $form = $this->createForm('contact');

        $this->assertFalse($form->isSubmitted());
        $this->assertFalse($form->isValid());
        $this->assertSame(ResponseStatus::OK, $form->getResponseStatus());
    }

    public function testDataCannotBeReadBeforeSubmission(): void
    {
        $form = $this->createForm('contact');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Form "contact" has not been submitted yet.');

        $form->data();
    }

    public function testUploadedFilesCannotBeReadBeforeSubmission(): void
    {
        $form = $this->createForm('contact');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Form "contact" has not been submitted yet.');

        $form->uploadedFiles();
    }

    public function testNonPostRequestDoesNotSubmitTheForm(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type'  => 'text',
                'value' => 'original',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $request = $this->createRequest(RequestMethod::GET, input: ['name' => 'changed']);

        $this->assertSame($form, $form->processRequest($request));

        $this->assertFalse($form->isSubmitted());
        $this->assertFalse($form->isValid());
        $this->assertSame(ResponseStatus::OK, $form->getResponseStatus());
        /** @var array<string, mixed> $values */
        $values = new FieldCollection($fields)->extract('value');
        $this->assertSame(['name' => 'original'], $values);
    }

    public function testPostRequestSubmitsTheForm(): void
    {
        $form = $this->createForm('contact');

        $form->processRequest($this->createRequest(RequestMethod::POST));

        $this->assertTrue($form->isSubmitted());
    }

    public function testProcessRequestCannotBeCalledTwice(): void
    {
        $form = $this->createForm('contact');

        $request = $this->createRequest(RequestMethod::POST);

        $form->processRequest($request);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Form "contact" has already been processed.');

        $form->processRequest($request);
    }

    public function testRequestInputOverridesQueryData(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type' => 'text',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest(
            $this->createRequest(
                RequestMethod::POST,
                input: ['name' => 'input'],
                query: ['name' => 'query'],
            ),
        );

        $this->assertSame(['name' => 'input'], $form->data()->toArray());
    }

    public function testMissingTextFieldSetsEmptyValue(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type'    => 'text',
                'default' => 'Default name',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST));

        $this->assertSame(['name' => ''], $form->data()->toArray());
    }

    public function testSubmittedValueOverridesFieldDefault(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type'    => 'text',
                'default' => 'Default name',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: ['name' => 'Submitted name']));

        $this->assertSame(['name' => 'Submitted name'], $form->data()->toArray());
    }

    public function testValidSubmissionHasOkResponseStatus(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type'     => 'text',
                'required' => true,
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: ['name' => 'Test User']));

        $this->assertTrue($form->isValid());
        $this->assertSame(ResponseStatus::OK, $form->getResponseStatus());
    }

    public function testInvalidSubmissionHasUnprocessableEntityResponseStatus(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type'     => 'text',
                'required' => true,
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST));

        $this->assertFalse($form->isValid());
        $this->assertSame(ResponseStatus::UnprocessableEntity, $form->getResponseStatus());
    }

    public function testInvalidSubmissionDoesNotInvokeTheUploader(): void
    {
        $uploader = $this->createMock(FileUploader::class);
        $uploader->expects($this->never())->method('upload');
        $form = $this->createForm('upload', [
            'name'  => $this->createField('name', ['type' => 'text', 'required' => true]),
            'photo' => $this->createField('photo', ['type' => 'upload', 'destination' => '/uploads']),
        ], $uploader);

        $form->processRequest($this->createRequest(
            RequestMethod::POST,
            files: ['photo' => $this->uploadData()],
        ));

        $this->assertFalse($form->isValid());
        $this->assertSame(ResponseStatus::UnprocessableEntity, $form->getResponseStatus());
        $this->assertSame([], $form->uploadedFiles());
    }

    public function testFormDataContainsNonUploadFields(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type' => 'text',
            ]),
            'email' => $this->createField('email', [
                'type' => 'email',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: [
            'name'  => 'Test User',
            'email' => 'user@example.test',
        ]));

        $this->assertSame([
            'name'  => 'Test User',
            'email' => 'user@example.test',
        ], $form->data()->toArray());
    }

    public function testUploadFieldsAreExcludedFromFormData(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type' => 'text',
            ]),
            'attachment' => $this->createField('attachment', [
                'type' => 'upload',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: [
            'name' => 'Test User',
        ], files: [
            'attachment' => $this->uploadData(),
        ]), uploadFiles: false);

        $this->assertSame(['name' => 'Test User'], $form->data()->toArray());
    }

    public function testUploadFailureDoesNotFabricateAnUploadedFile(): void
    {
        $uploader = $this->createStub(FileUploader::class);
        $uploader->method('upload')->willThrowException(new RuntimeException('upload failed'));
        $form = $this->createForm('upload', [
            'photo' => $this->createField('photo', ['type' => 'upload', 'destination' => '/uploads']),
        ], $uploader);

        $this->captureException(RuntimeException::class, fn() => $form->processRequest($this->createRequest(
            RequestMethod::POST,
            files: ['photo' => $this->uploadData()],
        )));

        $this->assertSame([], $form->uploadedFiles());
    }

    public function testDisabledFieldsMissingFromTheRequestKeepTheirValue(): void
    {
        $form = $this->createForm('contact', [
            'name'  => $this->createField('name', ['type' => 'text']),
            'email' => $this->createField('email', ['type' => 'email', 'required' => true, 'disabled' => true]),
            'role'  => $this->createField('role', ['type' => 'text', 'disabled' => true, 'value' => 'editor']),
        ]);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: ['name' => 'Test User']));

        $this->assertTrue($form->isValid());
        $this->assertSame(['name' => 'Test User'], $form->data()->toArray());
        $this->assertSame('editor', $form->fields()->get('role')?->value());
    }

    public function testDisabledFieldsInTheRequestAreNotIgnored(): void
    {
        $form = $this->createForm('contact', [
            'role' => $this->createField('role', ['type' => 'text', 'disabled' => true, 'value' => 'editor']),
        ]);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: ['role' => 'admin']));

        // Whoever handles the form can refuse the change
        $this->assertSame(['role' => 'admin'], $form->data()->toArray());
    }

    public function testPreserveEmptyPreservesEmptyFields(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type' => 'text',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST), preserveEmpty: true);

        $this->assertSame(['name' => ''], $form->data()->toArray());
    }

    public function testPreserveEmptyFalseRemovesEmptyFields(): void
    {
        $fields = [
            'name' => $this->createField('name', [
                'type' => 'text',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(RequestMethod::POST), preserveEmpty: false);

        $this->assertSame([], $form->data()->toArray());
    }

    public function testPreserveEmptyFalseChangesOnlyTheFormDataProjection(): void
    {
        $fields = [
            'name'    => $this->createField('name', ['type' => 'text']),
            'message' => $this->createField('message', ['type' => 'text']),
        ];
        $form = $this->createForm('contact', $fields);

        $form->processRequest($this->createRequest(
            RequestMethod::POST,
            input: ['name' => 'Another User'],
        ), preserveEmpty: false);

        $this->assertSame(['name' => 'Another User'], $form->data()->toArray());
        $this->assertSame('', $form->fields()->get('message')?->value());
    }

    public function testSetDefaultUploadsDestinationReturnsTheSameForm(): void
    {
        $form = $this->createForm('contact');

        $this->assertSame($form, $form->setDefaultUploadsDestination('/uploads'));
    }

    public function testUploadsAreNotProcessedWhenUploadProcessingIsDisabled(): void
    {
        $uploader = $this->createMock(FileUploader::class);

        $uploader
            ->expects($this->never())
            ->method('upload');

        $form = $this->createForm(
            'contact',
            [
                'attachment' => $this->createField('attachment', [
                    'type' => 'upload',
                ]),
            ],
            $uploader,
        );

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachment' => $this->uploadData(),
        ]), uploadFiles: false);

        $this->assertSame([], $form->uploadedFiles());
    }

    public function testUploadsAreNotProcessedWhenValidationFails(): void
    {
        $uploader = $this->createMock(FileUploader::class);

        $uploader
            ->expects($this->never())
            ->method('upload');

        $fields = [
            'name' => $this->createField('name', [
                'type'     => 'text',
                'required' => true,
            ]),
            'attachment' => $this->createField('attachment', [
                'type' => 'upload',
            ]),
        ];

        $form = $this->createForm('contact', $fields, $uploader);

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachment' => $this->uploadData(),
        ]));

        $this->assertFalse($form->isValid());
        $this->assertSame([], $form->uploadedFiles());
    }

    public function testEmptyUploadIsIgnored(): void
    {
        $uploader = $this->createMock(FileUploader::class);
        $uploader
            ->expects($this->never())
            ->method('upload');

        $fields = [
            'attachment' => $this->createField('attachment', [
                'type' => 'upload',
            ]),
        ];

        $form = $this->createForm('contact', $fields, $uploader);

        $form->processRequest($this->createRequest(RequestMethod::POST));

        $this->assertSame([], $form->uploadedFiles());
    }

    public function testSingleUploadIsProcessed(): void
    {
        $uploadedFile = new File('/uploads/photo.jpg');

        $uploader = $this->createMock(FileUploader::class);

        $uploader
            ->expects($this->once())
            ->method('upload')
            ->with(
                $this->isInstanceOf(UploadedFile::class),
                '/uploads',
                'photo',
                ['image/jpeg'],
                true,
            )
            ->willReturn($uploadedFile);

        $fields = [
            'attachment' => $this->createField('attachment', [
                'type'        => 'upload',
                'destination' => '/uploads',
                'filename'    => 'photo',
                'accept'      => ['jpg'],
                'overwrite'   => true,
            ]),
        ];

        $form = $this->createForm('contact', $fields, $uploader);

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachment' => $this->uploadData(),
        ]));

        $this->assertSame([$uploadedFile], $form->uploadedFiles());
    }

    public function testDefaultUploadDestinationIsUsedWhenFieldHasNoDestination(): void
    {
        $uploadedFile = new File('/uploads/photo.jpg');
        $uploader = $this->createMock(FileUploader::class);

        $uploader
            ->expects($this->once())
            ->method('upload')
            ->with(
                $this->isInstanceOf(UploadedFile::class),
                '/uploads',
                null,
                ['image/jpeg'],
                false,
            )
            ->willReturn($uploadedFile);

        $fields = [
            'attachment' => $this->createField('attachment', [
                'type'   => 'upload',
                'accept' => ['jpg'],
            ]),
        ];

        $form = $this->createForm('contact', $fields, $uploader);

        $form->setDefaultUploadsDestination('/uploads');

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachment' => $this->uploadData(),
        ]));

        $this->assertSame([$uploadedFile], $form->uploadedFiles());
    }

    public function testFieldUploadDestinationTakesPrecedenceOverDefaultDestination(): void
    {
        $uploadedFile = new File('/field-uploads/photo.jpg');
        $uploader = $this->createMock(FileUploader::class);

        $uploader
            ->expects($this->once())
            ->method('upload')
            ->with(
                $this->isInstanceOf(UploadedFile::class),
                '/field-uploads',
                null,
                ['image/jpeg'],
                false,
            )
            ->willReturn($uploadedFile);

        $fields = [
            'attachment' => $this->createField('attachment', [
                'type'        => 'upload',
                'destination' => '/field-uploads',
                'accept'      => ['jpg'],
            ]),
        ];

        $form = $this->createForm('contact', $fields, $uploader);

        $form->setDefaultUploadsDestination('/default-uploads');

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachment' => $this->uploadData(),
        ]));

        $this->assertSame([$uploadedFile], $form->uploadedFiles());
    }

    public function testMissingUploadDestinationsAreReported(): void
    {
        $fields = [
            'attachment' => $this->createField('attachment', [
                'type' => 'upload',
            ]),
        ];

        $form = $this->createForm('contact', $fields);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('No destination specified for file upload.');

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachment' => $this->uploadData(),
        ]));
    }

    public function testMultipleUploadsAreProcessed(): void
    {
        $firstResult = new File('/uploads/first.jpg');
        $secondResult = new File('/uploads/second.jpg');

        $uploader = $this->createMock(FileUploader::class);

        $uploader
            ->expects($this->exactly(2))
            ->method('upload')
            ->with(
                $this->isInstanceOf(UploadedFile::class),
                '/uploads',
                null,
                ['image/jpeg'],
                false,
            )
            ->willReturnCallback(static fn(UploadedFile $uploadedFile): File => match ($uploadedFile->clientName()) {
                'first.jpg'  => $firstResult,
                'second.jpg' => $secondResult,
                default      => throw new LogicException('Unexpected uploaded file.'),
            });

        $fields = [
            'attachments' => $this->createField('attachments', [
                'type'        => 'upload',
                'accept'      => ['jpg'],
                'multiple'    => true,
                'destination' => '/uploads',
            ]),
        ];

        $form = $this->createForm('contact', $fields, $uploader);

        $form->processRequest($this->createRequest(RequestMethod::POST, files: [
            'attachments' => [
                'name'      => ['first.jpg', 'second.jpg'],
                'full_path' => ['first.jpg', 'second.jpg'],
                'type'      => ['image/jpeg', 'image/jpeg'],
                'tmp_name'  => ['/tmp/first.jpg', '/tmp/second.jpg'],
                'error'     => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
                'size'      => ['123', '456'],
            ],
        ]));

        $this->assertSame([$firstResult, $secondResult], $form->uploadedFiles());
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('fieldTypesProvider')]
    public function testEachFieldTypeProcessesItsSubmittedValue(
        string $type,
        array $config,
        mixed $submittedValue,
        mixed $expectedSubmittedValue,
        mixed $expectedMissingValue,
    ): void {
        $fieldName = $type;

        $form = $this->createForm('test', [
            $fieldName => $this->createField($fieldName, [
                'type' => $type,
                ...$config,
            ]),
        ]);

        $form->processRequest($this->createRequest(RequestMethod::POST, input: [
            $fieldName => $submittedValue,
        ]));

        $this->assertSame(
            [$fieldName => $expectedSubmittedValue],
            $form->data()->toArray(),
        );

        $form = $this->createForm('test', [
            $fieldName => $this->createField($fieldName, [
                'type' => $type,
                ...$config,
            ]),
        ]);

        $form->processRequest($this->createRequest(RequestMethod::POST));

        $this->assertSame(
            [$fieldName => $expectedMissingValue],
            $form->data()->toArray(),
        );
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, mixed, mixed, mixed}>
     */
    public static function fieldTypesProvider(): iterable
    {
        yield 'array' => [
            'array',
            [],
            ['first', 'second'],
            ['first', 'second'],
            [],
        ];

        yield 'checkbox' => [
            'checkbox',
            [],
            true,
            true,
            false,
        ];

        yield 'color' => [
            'color',
            [],
            '#FF0000',
            '#ff0000',
            null,
        ];

        yield 'date' => [
            'date',
            [],
            '2026-01-15',
            '2026-01-15 00:00:00',
            null,
        ];

        yield 'duration' => [
            'duration',
            [],
            '3600',
            3600,
            null,
        ];

        yield 'email' => [
            'email',
            [],
            'user@example.test',
            'user@example.test',
            '',
        ];

        yield 'file' => [
            'file',
            [],
            'document.pdf',
            'document.pdf',
            null,
        ];

        yield 'files' => [
            'files',
            [],
            ['document.pdf', 'image.jpg'],
            ['document.pdf', 'image.jpg'],
            [],
        ];

        yield 'image' => [
            'image',
            [],
            'photo.jpg',
            'photo.jpg',
            null,
        ];

        yield 'images' => [
            'images',
            [],
            ['photo.jpg', 'another.jpg'],
            ['photo.jpg', 'another.jpg'],
            [],
        ];

        yield 'markdown' => [
            'markdown',
            [],
            '**Hello**',
            '**Hello**',
            '',
        ];

        yield 'number' => [
            'number',
            [],
            '42',
            42,
            null,
        ];

        yield 'page' => [
            'page',
            [],
            '/about',
            '/about',
            null,
        ];

        yield 'password' => [
            'password',
            [],
            'secret',
            'secret',
            '',
        ];

        yield 'range' => [
            'range',
            [],
            '50',
            50,
            null,
        ];

        yield 'select' => [
            'select',
            [
                'options' => [
                    'first'  => 'First',
                    'second' => 'Second',
                ],
            ],
            'second',
            'second',
            '',
        ];

        yield 'slug' => [
            'slug',
            [],
            'my-page',
            'my-page',
            '',
        ];

        yield 'tags' => [
            'tags',
            [],
            ['first', 'second'],
            ['first', 'second'],
            [],
        ];

        yield 'template' => [
            'template',
            [],
            'default',
            'default',
            null,
        ];

        yield 'text' => [
            'text',
            [],
            'Test User',
            'Test User',
            '',
        ];

        yield 'textarea' => [
            'textarea',
            [],
            'A description',
            'A description',
            '',
        ];

        yield 'togglegroup' => [
            'togglegroup',
            [
                'options' => [
                    'first'  => 'First',
                    'second' => 'Second',
                ],
            ],
            'first',
            'first',
            null,
        ];
    }

    /**
     * @param array<int|string, string> $options
     */
    #[DataProvider('validSelectValueProvider')]
    public function testSelectFieldAcceptsDeclaredOptions(array $options, mixed $submitted, mixed $expected): void
    {
        $form = $this->submitSelect($options, $submitted);

        $this->assertTrue($form->isValid());
        $this->assertSame(['role' => $expected], $form->data()->toArray());
    }

    /**
     * @return iterable<string, array{array<int|string, string>, mixed, mixed}>
     */
    public static function validSelectValueProvider(): iterable
    {
        $named = ['admin' => 'Administrator', 'editor' => 'Editor'];
        $numeric = [1 => 'One', 2 => 'Two'];

        yield 'first option' => [$named, 'admin', 'admin'];
        yield 'last option' => [$named, 'editor', 'editor'];
        yield 'empty value' => [$named, '', ''];
        yield 'missing value' => [$named, null, ''];
        yield 'numeric option' => [$numeric, '1', 1];
        yield 'other numeric option' => [$numeric, '2', 2];
    }

    /**
     * @param array<int|string, string> $options
     */
    #[DataProvider('invalidSelectValueProvider')]
    public function testSelectFieldRejectsValuesOutsideItsOptions(array $options, mixed $submitted): void
    {
        $form = $this->submitSelect($options, $submitted);

        $this->assertFalse($form->isValid());
        $this->assertSame(ResponseStatus::UnprocessableEntity, $form->getResponseStatus());
    }

    /**
     * @return iterable<string, array{array<int|string, string>, mixed}>
     */
    public static function invalidSelectValueProvider(): iterable
    {
        $named = ['admin' => 'Administrator', 'editor' => 'Editor'];
        $numeric = [1 => 'One', 2 => 'Two'];

        yield 'unknown option' => [$named, 'nobody'];
        yield 'different case' => [$named, 'Admin'];
        yield 'surrounding space' => [$named, ' admin'];
        yield 'option label' => [$named, 'Administrator'];
        yield 'number for named options' => [$named, '1'];
        yield 'zero for named options' => [$named, '0'];
        yield 'unknown number' => [$numeric, '3'];
        yield 'zero' => [$numeric, '0'];
        yield 'leading zero' => [$numeric, '01'];
        yield 'decimal number' => [$numeric, '1.9'];
        yield 'exponent' => [$numeric, '1e0'];
        yield 'text for numeric options' => [$numeric, 'admin'];
    }

    /**
     * Values that PHP would silently convert to an existing array key must not match it
     */
    #[DataProvider('jugglingSelectValueProvider')]
    public function testSelectFieldDoesNotAcceptValuesConvertedToAnOptionKey(mixed $submitted): void
    {
        $form = $this->submitSelect([1 => 'One', 2 => 'Two'], $submitted);

        $this->assertFalse($form->isValid());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function jugglingSelectValueProvider(): iterable
    {
        yield 'true' => [true];
        yield 'float with the same integer part' => [1.9];
        yield 'negative float' => [-1.5];
    }

    #[DataProvider('nonScalarSelectValueProvider')]
    public function testSelectFieldRejectsNonScalarValuesWithoutFailing(mixed $submitted): void
    {
        $form = $this->submitSelect(['admin' => 'Administrator', 'editor' => 'Editor'], $submitted);

        $this->assertFalse($form->isValid());
        $this->assertSame(ResponseStatus::UnprocessableEntity, $form->getResponseStatus());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonScalarSelectValueProvider(): iterable
    {
        yield 'list' => [['admin']];
        yield 'associative array' => [['admin' => 'admin']];
        yield 'nested array' => [[['admin']]];
    }

    /**
     * @param array<int|string, string> $options
     */
    private function submitSelect(array $options, mixed $submitted): Form
    {
        $form = $this->createForm('test', [
            'role' => $this->createField('role', ['type' => 'select', 'options' => $options]),
        ]);

        return $form->processRequest($this->createRequest(RequestMethod::POST, input: ['role' => $submitted]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createField(string $name, array $data): Field
    {
        return $this->app->getService(FieldFactory::class)->make($name, $data);
    }

    /**
     * @param array<string, Field> $fields
     */
    private function createForm(string $name, array $fields = [], ?FileUploader $fileUploader = null): Form
    {
        return new Form($name, new FieldCollection($fields), $fileUploader ?? $this->createStub(FileUploader::class));
    }

    /**
     * @param array<string, array<string, mixed>> $files
     * @param array<string, string>               $input
     * @param array<string, string>               $query
     */
    private function createRequest(RequestMethod $requestMethod, array $input = [], array $query = [], array $files = []): Request
    {
        return new Request($input, $query, files: $files, server: ['REQUEST_METHOD' => $requestMethod->value]);
    }

    /**
     * @return array<string, int|string>
     */
    private function uploadData(string $name = 'photo.jpg', int $error = UPLOAD_ERR_OK): array
    {
        return [
            'name'      => $name,
            'full_path' => $name,
            'type'      => 'image/jpeg',
            'tmp_name'  => '/tmp/' . $name,
            'error'     => $error,
            'size'      => '123',
        ];
    }
}
