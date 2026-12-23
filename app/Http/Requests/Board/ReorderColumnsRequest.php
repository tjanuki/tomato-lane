<?php

namespace App\Http\Requests\Board;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderColumnsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ordered_ids' => ['required', 'array'],
            'ordered_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * The order must hold exactly the user's columns. It does not when another
     * tab has just added or deleted one.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var User $user */
                $user = $this->user();
                $columns = $user->columns()->pluck('id')->all();
                $ids = $this->orderedIds();

                if (count($ids) !== count($columns) || array_diff($columns, $ids) !== []) {
                    $validator->errors()->add('ordered_ids', 'The columns have changed. Reload the page.');
                }
            },
        ];
    }

    /** @return list<int> */
    public function orderedIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('ordered_ids', [])));
    }
}
