<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Auth\LoginRequest;

class MobileLoginRequest extends LoginRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
