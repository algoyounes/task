<?php

declare(strict_types=1);

namespace FansApi\Common\Validators\Account;

use FansApi\Common\Models\Account;
use FansApi\Common\Validators\Validator;

class AccountValidator extends Validator
{
    public function rules(string $action): array
    {
        return [
            Account::NAME_COLUMN => ['required', 'string', 'max:255'],
            Account::BROWSER_ID_COLUMN => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            Account::USER_AGENT_COLUMN => ['required', 'string', 'max:512'],
        ];
    }
}
