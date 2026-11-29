<?php

namespace App\Http\Requests\Catalog;

use App\Support\Vn;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /san-pham/{product}/danh-gia (docs/ARCHITECTURE.md §12).
 * `website` is the honeypot: the controller drops a submission that fills it.
 */
class StoreReviewRequest extends FormRequest
{
    public const MAX_IMAGES = 3;

    /** Kilobytes. */
    public const MAX_IMAGE_SIZE = 3072;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'author_name' => is_string($this->input('author_name')) ? trim($this->input('author_name')) : $this->input('author_name'),
            'content' => is_string($this->input('content')) ? trim($this->input('content')) : $this->input('content'),
            'email' => is_string($this->input('email')) && trim($this->input('email')) === '' ? null : $this->input('email'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'author_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! Vn::isValidPhone($value)) {
                    $fail('Số điện thoại không hợp lệ.');
                }
            }],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            'content' => ['required', 'string', 'min:15', 'max:3000'],
            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_IMAGE_SIZE, 'dimensions:max_width=8000,max_height=8000'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Vui lòng chọn số sao đánh giá.',
            'content.min' => 'Nội dung đánh giá cần ít nhất :min ký tự.',
            'images.max' => 'Chỉ được gửi tối đa :max hình ảnh.',
            'images.*.max' => 'Mỗi hình ảnh tối đa 3 MB.',
            'images.*.image' => 'Tệp tải lên phải là hình ảnh (JPG, PNG, WebP).',
            'images.*.mimes' => 'Tệp tải lên phải là hình ảnh (JPG, PNG, WebP).',
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
