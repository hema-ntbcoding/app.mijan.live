<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AiChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $limits = (array) config('ai.chat', []);
        $maxMessage = max(1, (int) ($limits['max_prompt_chars'] ?? 2000));
        $maxImages = max(1, (int) ($limits['max_images'] ?? 4));
        $maxCandles = max(1, (int) ($limits['max_input_candles'] ?? 200));

        return [
            'message' => ['nullable', 'string', 'max:'.$maxMessage],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
            'context' => ['nullable', 'array'],
            'candles' => ['nullable', 'array', 'max:'.$maxCandles],
            'candles.*.time' => ['required', 'numeric'],
            'candles.*.open' => ['required', 'numeric'],
            'candles.*.high' => ['required', 'numeric'],
            'candles.*.low' => ['required', 'numeric'],
            'candles.*.close' => ['required', 'numeric'],
            'candles.*.volume' => ['nullable', 'numeric'],
            'images' => ['nullable', 'array', 'max:'.$maxImages],
            'images.*' => ['string', 'max:8000000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $message = trim((string) $this->input('message', ''));
            $images = (array) $this->input('images', []);

            if ($message === '' && $images === []) {
                $validator->errors()->add('message', 'Kuch likho ya reference image attach karo.');
            }
        });
    }
}
