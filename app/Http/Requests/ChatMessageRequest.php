<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:'.(int) config('agent.max_message_length')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['message' => 'mensaje'];
    }
}
