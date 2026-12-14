<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Auth\RegisterRequest;

class MobileRegisterRequest extends RegisterRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
