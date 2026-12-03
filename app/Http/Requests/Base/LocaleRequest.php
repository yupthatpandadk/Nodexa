<?php

namespace Pterodactyl\Http\Requests\Base;

use Illuminate\Foundation\Http\FormRequest;

class LocaleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // The front-end loads several languages/namespaces in one request ("da en").
            'locale' => ['required', 'string', 'regex:/^[a-z]{2}([ +][a-z]{2}){0,4}$/'],
            'namespace' => ['required', 'string', 'regex:/^[a-z]{1,64}([ +][a-z]{1,64}){0,9}$/'],
        ];
    }
}
