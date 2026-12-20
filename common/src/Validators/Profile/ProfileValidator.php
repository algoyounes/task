<?php

declare(strict_types=1);

namespace FansApi\Common\Validators\Profile;

use FansApi\Common\Models\Profile;
use FansApi\Common\Validators\Validator;

class ProfileValidator extends Validator
{
    public const ACTION_FETCH = 'fetch';
    public const USERNAME_RULES = ['string', 'max:64', 'regex:/^[A-Za-z0-9_][A-Za-z0-9._-]*$/'];

    public function rules(string $action): array
    {
        return match ($action) {
            self::ACTION_CREATE => [
                Profile::ACCOUNT_ID_COLUMN => ['required', 'integer'],
                Profile::USERNAME_COLUMN => ['required', ...self::USERNAME_RULES],
            ],
            self::ACTION_UPDATE => [
                Profile::USERNAME_COLUMN => ['sometimes', ...self::USERNAME_RULES],
            ],
            self::ACTION_FETCH => [
                Profile::USERNAME_COLUMN => ['required', ...self::USERNAME_RULES],
            ],
        };
    }
}
