<?php

namespace App\Http\Requests;

/**
 * The class page when editing: the same JSON as StoreClassRequest, plus the
 * ids of what already exists. No id = new. A category, day or fee left out
 * is removed (a category with students is hidden, its history stays).
 */
class UpdateClassRequest extends StoreClassRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'categories.*.id' => ['nullable', 'integer'],
            'categories.*.schedules.*.id' => ['nullable', 'integer'],
            'categories.*.fee_options.*.id' => ['nullable', 'integer'],
        ];
    }
}
