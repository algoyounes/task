<?php

declare(strict_types=1);

if (! function_exists('common_path')) {
    function common_path(string $path = ''): string
    {
        return __DIR__.($path === '' ? '' : DIRECTORY_SEPARATOR.ltrim($path, DIRECTORY_SEPARATOR));
    }
}
