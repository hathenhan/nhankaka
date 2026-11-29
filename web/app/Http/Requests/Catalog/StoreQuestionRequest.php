<?php

namespace App\Http\Requests\Catalog;

use App\Support\Vn;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /san-pham/{product}/hoi-dap (docs/ARCHITECTURE.md §12).
 * `parent_id` must be an approved question of the same product; `website` is the honeypot.
 */
class StoreQuestionRequest extends FormRequest
{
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
            'parent_id' => $this->input('parent_id') === '' ? null : $this->input('parent_id'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = is_object($product) ? $product->getKey() : 0;

        return [
            'author_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! Vn::isValidPhone($value)) {
                    $fail('Số điện thoại không hợp lệ.');
                }
            }],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            'content' => ['required', 'string', 'min:10', 'max:2000'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('product_questions', 'id')
                    ->where('product_id', $productId)
                    ->where('is_approved', true)
                    ->whereNull('parent_id'),
            ],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.min' => 'Câu hỏi cần ít nhất :min ký tự.',
            'parent_id.exists' => 'Câu hỏi bạn trả lời không còn tồn tại.',
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
