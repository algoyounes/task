<?php

declare(strict_types=1);

namespace FansApi\Common\Validators;

use Illuminate\Validation\Factory;

abstract class Validator
{
    public const ACTION_CREATE = 'create';
    public const ACTION_UPDATE = 'update';

    public function __construct(private Factory $validatorFactory)
    {
    }

    abstract public function rules(string $action): array;

    public function validate(array $attributes, string $action = self::ACTION_CREATE): void
    {
        $this->validatorFactory->make($attributes, $this->rules($action))->validate();
    }
}
