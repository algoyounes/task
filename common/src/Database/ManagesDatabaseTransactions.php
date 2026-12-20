<?php

declare(strict_types=1);

namespace FansApi\Common\Database;

use Illuminate\Database\DatabaseManager;
use Throwable;

trait ManagesDatabaseTransactions
{
    private DatabaseManager $databaseManager;

    /**
     * @throws Throwable
     */
    protected function databaseTransaction(callable $callback): mixed
    {
        if (! isset($this->databaseManager)) {
            $this->databaseManager = app(DatabaseManager::class);
        }

        return $this->databaseManager->transaction($callback);
    }
}
