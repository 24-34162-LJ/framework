<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Requests/Admin/SaveUserRequest.php
 * Feature: Validation
 * Purpose: Validation rules for adding / editing a user account.
 */

namespace App\Http\Requests\Admin;

use App\Rules\RealMailDomain;
use App\Rules\StrongPassword;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $action = $this->input('action');
        $userId = $this->integer('user_id');
        $isSave = in_array($action, ['add', 'edit'], true);

        return [
            'action' => ['required', Rule::in(['add', 'edit', 'toggle', 'delete'])],
            'user_id' => [$action === 'add' ? 'nullable' : 'required', 'integer', Rule::exists('users', 'user_id')],
            'full_name' => [$isSave ? 'required' : 'nullable', 'string', 'min:2', 'max:100'],
            'email' => [$isSave ? 'required' : 'nullable', 'email', 'max:120', Rule::unique('users', 'email')->ignore($userId, 'user_id'), new RealMailDomain],
            'password' => [$action === 'add' ? 'required' : 'nullable', 'string', new StrongPassword],
            'role' => [$isSave ? 'required' : 'nullable', Rule::in(['admin', 'staff', 'client', 'driver'])],
            'status' => [$isSave ? 'required' : 'nullable', Rule::in(['active', 'inactive'])],
            'client_id' => [$isSave && $this->input('role') === 'client' ? 'required' : 'nullable', 'integer', Rule::exists('clients', 'client_id')],
            'confirm_text' => [$action === 'delete' ? 'required' : 'nullable', Rule::in(['ARCHIVE'])],
            'phone' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! PhoneNumber::isValid((string) $value)) {
                    $fail(__('Enter a valid mobile number, e.g. 09171234567 or +1 202 555 0123.'));
                }
            }, new \App\Rules\UniquePhone($userId ?: null, null, $this->input('role') === 'client' ? ($this->integer('client_id') ?: null) : null)],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.min' => __('Enter a full name with at least 2 characters.'),
            'email.email' => __('Enter a valid email address.'),
            'email.unique' => __('That email address is already in use.'),
            'client_id.required' => __('Choose the client company for this account.'),
            'confirm_text.in' => __('Type ARCHIVE to confirm archiving the account.'),
        ];
    }
}
