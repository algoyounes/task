<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use FansApi\Common\Models\Profile;
use FansApi\Common\Validators\Profile\ProfileValidator;
use Illuminate\Foundation\Http\FormRequest;

class ShowProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [Profile::USERNAME_COLUMN => ['required', ...ProfileValidator::USERNAME_RULES]];
    }

    public function validationData(): array
    {
        return [Profile::USERNAME_COLUMN => $this->route('username')];
    }

    public function getUsername(): string
    {
        return $this->validated(Profile::USERNAME_COLUMN);
    }
}
