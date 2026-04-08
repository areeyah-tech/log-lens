<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Facades;

use Illuminate\Support\Facades\Facade;
use Areeyah\LogLens\Services\LogQueryService;

/**
 * @method static \Areeyah\LogLens\Services\LogQueryService query()
 *
 * @see LogQueryService
 */
class LogLens extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LogQueryService::class;
    }
}
