<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Updates\UpdateManager;
use Illuminate\Contracts\Validation\Validator;

trait RecordsRejectedUpdateRequest
{
    abstract protected function updateAction(): string;

    protected function failedValidation(Validator $validator): void
    {
        $user = $this->user();

        app(UpdateManager::class)->recordRejected(
            $this->updateAction(),
            $user === null ? null : (int) $user->getAuthIdentifier(),
            $this->ip(),
            $validator->errors()->has('password') ? 'password' : 'input',
        );

        parent::failedValidation($validator);
    }
}
