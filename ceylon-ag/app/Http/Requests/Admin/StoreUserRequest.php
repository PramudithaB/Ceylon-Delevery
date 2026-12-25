<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\Users\UserRoleService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** An Admin creating an account: the registration rules, plus the role. */
class StoreUserRequest extends RegisterRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        return parent::rules() + [
            'role' => ['required', 'string', Rule::in(array_keys(UserRoleService::ROLES))],
            'approve' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'role.*' => 'Choose Admin or Delivery Man.',
            'phone.regex' => 'Enter a valid phone number.',
            'email.unique' => 'An account with this email already exists.',
        ];
    }
}
