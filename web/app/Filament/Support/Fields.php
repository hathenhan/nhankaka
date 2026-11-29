<?php

namespace App\Filament\Support;

use App\Support\Html\Sanitizer;
use App\Support\Media\ImageUrl;
use App\Support\Vn;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\RawJs;
use Illuminate\Support\Arr;

/**
 * Form fields shared by the admin resources (part 1 and part 2), so money, slugs
 * and rich text behave the same everywhere.
 */
final class Fields
{
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const IMAGE_MAX_KB = 5120;

    public const MONEY_MAX = 100_000_000_000;

    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /**
     * Whole VND amount: typed with thousand separators ("27.990.000"), stored as int.
     */
    public static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->integer()
            ->type('text')
            ->inputMode('numeric')
            ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
            ->stripCharacters('.')
            ->minValue(0)
            ->maxValue(self::MONEY_MAX)
            ->suffix('đ');
    }

    /**
     * Name / title input that proposes the slug while a record is being created.
     * An existing slug is never changed behind the editor's back (it is a public URL).
     */
    public static function name(string $name = 'name', string $label = 'Tên', string $slugField = 'slug'): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->required()
            ->maxLength(255)
            ->live(onBlur: true)
            ->afterStateUpdated(static function (Get $get, Set $set, ?string $state, ?string $old, string $operation) use ($slugField): void {
                if (! in_array($operation, ['create', 'createOption'], true)) {
                    return;
                }

                if ((string) $get($slugField) === Vn::slug((string) $old)) {
                    $set($slugField, Vn::slug((string) $state));
                }
            });
    }

    /**
     * Slug input: lower-case words joined by hyphens. Uniqueness rules are added by
     * the caller (they differ per model, see App\Support\Routing\SlugResolver).
     */
    public static function slug(string $name = 'slug', string $label = 'Đường dẫn (slug)'): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->maxLength(255)
            ->regex(self::SLUG_PATTERN)
            ->validationMessages(['regex' => 'Đường dẫn chỉ gồm chữ thường không dấu, số và dấu gạch ngang (ví dụ: ghe-massage-t90).'])
            ->helperText('Để trống để tự tạo từ tên.');
    }

    /**
     * Rich text stored as sanitised HTML (App\Support\Html\Sanitizer): only what the
     * storefront `.prose-content` styles. Uploaded images go to the public disk.
     */
    public static function richText(string $name, string $label): RichEditor
    {
        return RichEditor::make($name)
            ->label($label)
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
                ['h2', 'h3'],
                ['blockquote', 'bulletList', 'orderedList'],
                ['table', 'attachFiles'],
                ['undo', 'redo'],
            ])
            ->fileAttachmentsDisk('public')
            ->fileAttachmentsDirectory('editor')
            ->fileAttachmentsVisibility('public')
            ->fileAttachmentsAcceptedFileTypes(self::IMAGE_TYPES)
            ->fileAttachmentsMaxSize(self::IMAGE_MAX_KB)
            ->dehydrateStateUsing(static fn (mixed $state): ?string => is_string($state) ? Sanitizer::clean($state) : null)
            // Long imported descriptions scroll inside the editor instead of stretching the page.
            ->extraInputAttributes(['style' => 'max-height: 40rem; overflow-y: auto;'])
            ->columnSpanFull();
    }

    /**
     * Image upload to the public disk (raster formats only, 5 MB). A new file is
     * stored as a disk path such as "products/abc.jpg". A value that is already an
     * external reference — an absolute URL or a static file under public/, the other
     * two forms App\Support\Media\ImageUrl knows, typical for imported and demo data —
     * is shown and kept as it is instead of being dropped as "missing on the disk".
     * A submitted path that is neither the stored value nor a file of the field's
     * directory is rejected.
     */
    public static function image(string $name, string $label, string $directory): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->disk('public')
            ->directory($directory)
            ->visibility('public')
            ->acceptedFileTypes(self::IMAGE_TYPES)
            ->maxSize(self::IMAGE_MAX_KB)
            // A submitted path must be the stored value or a file of this field's directory.
            ->preventFilePathTampering(allowFilePathUsing: static fn (BaseFileUpload $component, string $file): bool => str_starts_with($file, $directory.'/')
                && ! str_contains($file, '..')
                && $component->getDisk()->exists($file))
            ->afterStateHydrated(static function (BaseFileUpload $component): void {
                $component->rawState(array_filter(
                    Arr::wrap($component->getRawState()),
                    static fn (mixed $file): bool => is_string($file) && $file !== ''
                        && (self::isExternalPath($file) || $component->getDisk()->exists($file)),
                ));
            })
            ->getUploadedFileUsing(static function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                if (! self::isExternalPath($file)) {
                    return $component->getUploadedFile($file, $storedFileNames);
                }

                return [
                    'name' => basename((string) parse_url($file, PHP_URL_PATH)),
                    'size' => 0,
                    'type' => 'image/'.(strtolower(pathinfo((string) parse_url($file, PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'jpeg'),
                    'url' => url(ImageUrl::original($file)),
                ];
            });
    }

    /**
     * Absolute URL or static file under public/ (not a path on the public disk).
     */
    public static function isExternalPath(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('~^https?://~i', $path) === 1;
    }

    /**
     * Validation rule built from a callback that returns an error message or null.
     *
     * @param  Closure(string): ?string  $check
     */
    public static function rule(Closure $check): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($check): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $message = $check($value);

            if ($message !== null) {
                $fail($message);
            }
        };
    }
}
