<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Biodata\BiodataRequest as WebBiodataRequest;

class BiodataRequest extends WebBiodataRequest
{
    protected function prepareForValidation(): void
    {
        // The web form posts "1"/"0"; a JSON false would otherwise be read as "not answered".
        if (is_bool($this->input('manglik'))) {
            $this->merge(['manglik' => $this->input('manglik') ? '1' : '0']);
        }

        parent::prepareForValidation();
    }
}
