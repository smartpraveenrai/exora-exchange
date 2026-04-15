<?php
namespace App\Actions\Fortify;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class LoginValidation
{
    public function __invoke(Request $request, $next)
    {
        Validator::make($request->all(), [
            'email' => ['required_without:phone', 'nullable', 'string', 'email'],
            'phone' => ['required_without:email', 'nullable', 'string', 'regex:/^\+[1-9]\d{1,14}$/'],
            'password' => ['required', 'string'],
        ], [
            'email.required_without' => 'Either email or phone number is required.',
            'phone.required_without' => 'Either email or phone number is required.',
            'phone.regex' => 'Please enter a valid phone number with country code (e.g., +1234567890).',
            'password.required' => 'The password field is required.',
        ])->validate();

        return $next($request);
    }
}
